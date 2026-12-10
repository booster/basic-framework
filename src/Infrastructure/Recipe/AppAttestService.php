<?php
declare(strict_types=1);

namespace Basic\Infrastructure\Recipe;

use AppAttest\Environment;
use AppAttest\Exception\VerificationException;
use Basic\Http\Exception\RecipeApiException;
use PDO;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\UploadedFileInterface;

final readonly class AppAttestService
{
    public function __construct(
        private RecipeApiConfigurationLoader $configuration,
        private AppAttestStore $store,
        private AppAttestVerifierFactory $verifiers,
    ) {
    }

    public function limitAnonymous(RecipeApiConfiguration $config, string $address): void
    {
        $this->store->transaction($config, static function (PDO $db) use ($config, $address): void {
            $now = time();
            AppAttestStore::query($db, 'DELETE FROM challenges WHERE expires < ?', [$now]);
            AppAttestStore::query($db, 'DELETE FROM limits WHERE expires < ?', [$now]);
            AppAttestStore::query($db, 'INSERT OR IGNORE INTO metadata VALUES (?, ?)', ['ip-salt', bin2hex(random_bytes(32))]);
            $salt = AppAttestStore::query($db, 'SELECT value FROM metadata WHERE id = ?', ['ip-salt'])->fetchColumn();
            $ip = hash_hmac('sha256', $address, $salt);
            foreach ([
                ['global-minute-' . intdiv($now, 60), $config->authGlobalRequestsPerMinute, $now + 120],
                ['global-day-' . intdiv($now, 86400), $config->authGlobalRequestsPerMinute * 60, $now + 86400],
                ['ip-minute-' . $ip . '-' . intdiv($now, 60), $config->authRequestsPerMinute, $now + 120],
                ['ip-day-' . $ip . '-' . intdiv($now, 86400), $config->authRequestsPerMinute * 60, $now + 86400],
            ] as [$id, $maximum, $expires]) {
                AppAttestStore::query($db, 'INSERT INTO limits VALUES (?, 1, ?) ON CONFLICT(id) DO UPDATE SET count = count + 1', [$id, $expires]);
                if (AppAttestStore::query($db, 'SELECT count FROM limits WHERE id = ?', [$id])->fetchColumn() > $maximum) {
                    throw new RecipeApiException(429, 'rate_limited', 'Too many verification requests. Try later.', 60);
                }
            }
        });
    }

    public function challenge(string $keyId, string $purpose): array
    {
        self::decode($keyId, 32, 32);
        if (!in_array($purpose, ['attest', 'assert'], true)) {
            throw new RecipeApiException(400, 'invalid_request', 'Invalid challenge purpose.');
        }
        $config = $this->configuration->load();
        return $this->store->transaction($config, static function (PDO $db) use ($keyId, $purpose): array {
            $key = AppAttestStore::query($db, 'SELECT id FROM keys WHERE id = ?', [$keyId])->fetchColumn();
            if ($purpose === 'assert' && $key === false) {
                throw new RecipeApiException(401, 'key_not_registered', 'App verification must be renewed.');
            }
            if (AppAttestStore::query($db, 'SELECT COUNT(*) FROM challenges')->fetchColumn() >= 10000) {
                throw new RecipeApiException(503, 'verification_unavailable', 'App verification is temporarily busy.');
            }
            $id = bin2hex(random_bytes(16));
            $value = base64_encode(random_bytes(32));
            AppAttestStore::query($db, 'INSERT INTO challenges VALUES (?, ?, ?, ?, ?)', [$id, $keyId, $purpose, $value, time() + 300]);
            return ['challengeId' => $id, 'challenge' => $value, 'expiresIn' => 300];
        });
    }

    public function register(string $keyId, string $challengeId, string $attestation): array
    {
        $keyBytes = self::decode($keyId, 32, 32);
        $bytes = self::decode($attestation, 1, 32768);
        $config = $this->configuration->load();
        $verifier = $this->verifiers->make($config);
        return $this->store->transaction($config, static function (PDO $db) use ($keyId, $keyBytes, $challengeId, $bytes, $config, $verifier): array {
            $existing = AppAttestStore::query($db, 'SELECT * FROM keys WHERE id = ?', [$keyId])->fetch(PDO::FETCH_ASSOC);
            if ($existing !== false) {
                // A lost registration response can be retried, but never reset its counter.
                if ($existing['registration_id'] === $challengeId && hash_equals($existing['attestation_hash'], hash('sha256', $bytes))) {
                    return ['registered' => true];
                }
                throw new RecipeApiException(401, 'verification_failed', 'App verification failed.');
            }
            $challenge = self::consume($db, $keyId, $challengeId, 'attest');
            try {
                $key = $verifier->verifyAttestation($bytes, $keyBytes, hash('sha256', base64_decode($challenge), true));
            } catch (VerificationException) {
                throw new RecipeApiException(401, 'verification_failed', 'App verification failed.');
            }
            if (AppAttestStore::query($db, 'SELECT COUNT(*) FROM keys')->fetchColumn() >= $config->maxAttestedKeys) {
                throw new RecipeApiException(503, 'verification_unavailable', 'App registration is temporarily unavailable.');
            }
            AppAttestStore::query($db, 'INSERT INTO keys VALUES (?, ?, ?, 0, ?, ?, ?)', [
                $keyId, $key->publicKey, $key->environment->value, $challengeId, hash('sha256', $bytes), time(),
            ]);
            // Receipts are not used as authorization or fraud evidence; don't store unverified receipts.
            return ['registered' => true];
        });
    }

    public function authenticate(ServerRequestInterface $request, RecipeApiConfiguration $config): string
    {
        $keyId = $request->getHeaderLine('X-App-Attest-Key-ID');
        self::decode($keyId, 32, 32);
        $challengeId = $request->getHeaderLine('X-App-Attest-Challenge-ID');
        $assertion = self::decode($request->getHeaderLine('X-App-Attest-Assertion'), 1, 4096);
        $verifier = $this->verifiers->make($config);
        return $this->store->transaction($config, static function (PDO $db) use ($keyId, $challengeId, $assertion, $request, $verifier): string {
            $key = AppAttestStore::query($db, 'SELECT * FROM keys WHERE id = ?', [$keyId])->fetch(PDO::FETCH_ASSOC);
            if ($key === false) {
                throw new RecipeApiException(401, 'key_not_registered', 'App verification must be renewed.');
            }
            $challenge = self::consume($db, $keyId, $challengeId, 'assert');
            $digest = self::imagesDigest($request->getUploadedFiles());
            try {
                $proof = $verifier->verifyAssertion(
                    $assertion,
                    self::clientData($challengeId, $challenge, $keyId, $digest),
                    $key['public_key'],
                    (int) $key['counter'],
                    Environment::from($key['environment']),
                );
            } catch (VerificationException) {
                throw new RecipeApiException(401, 'verification_failed', 'App verification failed.');
            }
            AppAttestStore::query($db, 'UPDATE keys SET counter = ? WHERE id = ?', [$proof->counter, $keyId]);
            return hash('sha256', $keyId);
        });
    }

    public static function clientData(string $id, string $challenge, string $keyId, string $digest): string
    {
        return "recipe-extraction-v1\n$id\n$challenge\n$keyId\nPOST\n/api/v1/recipe-extractions\n$digest";
    }

    public static function imagesDigest(array $uploads): string
    {
        $files = $uploads['images'] ?? null;
        if (!is_array($files) || !array_is_list($files) || count($files) < 1 || count($files) > 5) {
            throw new RecipeApiException(422, 'invalid_images', 'Upload one to five images.');
        }
        $hash = hash_init('sha256');
        $total = 0;
        foreach ($files as $file) {
            if (!$file instanceof UploadedFileInterface) {
                throw new RecipeApiException(422, 'invalid_images', 'Invalid image upload.');
            }
            $bytes = RecipeImage::read($file);
            $total += strlen($bytes);
            if ($total > RecipeApiConfiguration::MAX_TOTAL_IMAGE_BYTES) {
                throw new RecipeApiException(413, 'images_too_large', 'Combined image data must be at most 16 MiB.');
            }
            hash_update($hash, pack('N2', 0, strlen($bytes)) . $bytes);
        }
        return hash_final($hash);
    }

    private static function consume(PDO $db, string $key, string $id, string $purpose): string
    {
        if (!preg_match('/^[a-f0-9]{32}$/D', $id)) {
            throw new RecipeApiException(401, 'verification_failed', 'App verification failed.');
        }
        $row = AppAttestStore::query($db, 'SELECT * FROM challenges WHERE id = ?', [$id])->fetch(PDO::FETCH_ASSOC);
        AppAttestStore::query($db, 'DELETE FROM challenges WHERE id = ?', [$id]);
        if ($row === false || $row['expires'] < time() || $row['key_id'] !== $key || $row['purpose'] !== $purpose) {
            throw new RecipeApiException(401, 'challenge_expired', 'App verification must be renewed.');
        }
        return $row['value'];
    }

    private static function decode(string $value, int $minimum, int $maximum): string
    {
        if (strlen($value) > (int) ceil($maximum / 3) * 4) {
            throw new RecipeApiException(401, 'verification_failed', 'App verification failed.');
        }
        $bytes = base64_decode($value, true);
        if ($bytes === false || strlen($bytes) < $minimum || strlen($bytes) > $maximum || base64_encode($bytes) !== $value) {
            throw new RecipeApiException(401, 'verification_failed', 'App verification failed.');
        }
        return $bytes;
    }
}
