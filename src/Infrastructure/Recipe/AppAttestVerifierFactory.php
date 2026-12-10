<?php
declare(strict_types=1);

namespace Basic\Infrastructure\Recipe;

use AppAttest\AppId;
use AppAttest\CategoryPolicy;
use AppAttest\Environment;
use AppAttest\ValidationCategory;
use AppAttest\Verifier;

class AppAttestVerifierFactory
{
    public function make(RecipeApiConfiguration $config): Verifier
    {
        $environment = Environment::from($config->appAttestEnvironment);
        $categories = $environment === Environment::Production
            ? [ValidationCategory::AppStore, ValidationCategory::TestFlight]
            : [ValidationCategory::Development];
        // The default verifier pins Apple's root. No configurable trust-anchor bypass.
        return new Verifier(
            new AppId($config->appIdPrefix, $config->bundleId),
            $environment,
            CategoryPolicy::onlyOrMissing(...$categories),
        );
    }
}
