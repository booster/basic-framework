<?php
declare(strict_types=1);

namespace Basic\Infrastructure\Recipe;

use Basic\Http\Exception\RecipeApiException;

final class RecipeQuota
{
    /** One single-host file lock covers the full call: no concurrent paid requests. */
    public function run(RecipeApiConfiguration $config, string $client, callable $operation): mixed
    {
        $directory = $config->stateDirectory;
        if (!is_dir($directory) && !@mkdir($directory, 0700, true) && !is_dir($directory)) {
            throw new RecipeApiException(503, 'quota_unavailable', 'Usage controls are unavailable.');
        }
        $lock = @fopen($directory . '/usage.lock', 'c');
        if ($lock === false) {
            throw new RecipeApiException(503, 'quota_unavailable', 'Usage controls are unavailable.');
        }
        try {
            if (!flock($lock, LOCK_EX | LOCK_NB)) {
                throw new RecipeApiException(429, 'service_busy', 'Another extraction is running. Try later.', 5);
            }
            $path = $directory . '/usage.json';
            $state = ['total' => 0, 'days' => [], 'clients' => []];
            if (is_file($path)) {
                $raw = @file_get_contents($path);
                $state = is_string($raw) ? json_decode($raw, true) : null;
                if (!is_array($state) || !is_int($state['total'] ?? null) || $state['total'] < 0
                    || !is_array($state['days'] ?? null) || !is_array($state['clients'] ?? null)) {
                    throw new RecipeApiException(503, 'quota_unavailable', 'Usage controls are unavailable.');
                }
            }
            $day = gmdate('Y-m-d');
            $minute = gmdate('Y-m-d-H-i');
            $previous = $state['clients'][$client] ?? [];
            $daily = ($previous['day'] ?? '') === $day ? ($previous['daily'] ?? 0) : 0;
            $burst = ($previous['minute'] ?? '') === $minute ? ($previous['burst'] ?? 0) : 0;
            $globalDaily = $state['days'][$day] ?? 0;
            foreach ([$daily, $burst, $globalDaily] as $count) {
                if (!is_int($count) || $count < 0) {
                    throw new RecipeApiException(503, 'quota_unavailable', 'Usage controls are unavailable.');
                }
            }
            if ($daily >= $config->requestsPerDay || $globalDaily >= $config->globalDailyLimit
                || $state['total'] >= $config->globalLifetimeLimit) {
                throw new RecipeApiException(429, 'quota_exceeded', 'The extraction allowance is exhausted.', 3600);
            }
            if ($burst >= $config->requestsPerMinute) {
                throw new RecipeApiException(429, 'rate_limited', 'Too many extraction requests. Try later.', 60);
            }
            $state['total']++;
            $state['days'] = [$day => $globalDaily + 1];
            $state['clients'][$client] = ['day' => $day, 'daily' => $daily + 1, 'minute' => $minute, 'burst' => $burst + 1];
            $temporary = @tempnam($directory, '.usage-');
            try {
                if ($temporary === false || file_put_contents($temporary, json_encode($state, JSON_THROW_ON_ERROR)) === false
                    || !@rename($temporary, $path)) {
                    throw new RecipeApiException(503, 'quota_unavailable', 'Usage controls are unavailable.');
                }
                @chmod($path, 0600);
            } finally {
                if (is_string($temporary) && is_file($temporary)) {
                    @unlink($temporary);
                }
            }
            // Failed/aborted attempts still count: the provider may already have billed.
            return $operation();
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }
}
