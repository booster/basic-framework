<?php
declare(strict_types=1);

namespace Tests\Simulation;

use Basic\Bootstrap\BootstrapApp;
use AppAttest\AppId;
use AppAttest\CategoryPolicy;
use AppAttest\Environment;
use AppAttest\Testing\TestAuthority;
use AppAttest\ValidationCategory;
use AppAttest\Verifier;
use Basic\Infrastructure\Recipe\AppAttestService;
use Basic\Infrastructure\Recipe\AppAttestStore;
use Basic\Infrastructure\Recipe\RecipeApiConfigurationLoader;
use Tests\Fixtures\AttestedTestApp;
use Tests\Fixtures\TestAppAttestVerifierFactory;
use Basic\Http\Middleware\BasicMiddlewareHandler;
use Nyholm\Psr7\ServerRequest;
use Nyholm\Psr7\Stream;
use Nyholm\Psr7\UploadedFile;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/** Run separately against the local Postman simulation; never uses real credentials. */
#[CoversNothing]
final class OpenAIHttpTest extends TestCase
{
    public function testRealPipelineAndCurlAgainstSimulation(): void
    {
        $base = getenv('RECIPE_SIMULATION_URL');
        self::assertIsString($base, 'Start the simulation and set RECIPE_SIMULATION_URL to its loopback URL.');
        self::assertMatchesRegularExpression('#^http://127\.0\.0\.1:[0-9]+$#D', $base);
        $directory = sys_get_temp_dir() . '/recipe-http-test-' . bin2hex(random_bytes(8));
        mkdir($directory, 0700);
        $previous = getenv('RECIPE_API_CONFIG');
        $authority = TestAuthority::create();
        $appId = new AppId('LJZ922N2DJ', 'dk.mineopskrifter');
        $device = $authority->device($appId);
        $verifier = new Verifier($appId, Environment::Production, CategoryPolicy::onlyOrMissing(ValidationCategory::TestFlight), $authority->rootPem());
        $registered = false;
        try {
            foreach ([
                ['openai', 200, null],
                ['rate-limited', 503, 'upstream_unavailable'],
                ['unavailable', 503, 'upstream_unavailable'],
                ['slow', 504, 'upstream_timeout'],
                ['html-error', 503, 'upstream_unavailable'],
            ] as [$member, $expectedStatus, $expectedCode]) {
                $path = $directory . '/config.php';
                file_put_contents($path, '<?php return ' . var_export([
                    'apiKey' => 'fake-simulation-key',
                    'stateDirectory' => $directory,
                    'openAIBaseUrl' => $base . '/' . $member . '/v1',
                    'local' => true,
                    'timeoutSeconds' => 1,
                    'requestsPerMinute' => 20,
                ], true) . ';');
                putenv('RECIPE_API_CONFIG=' . $path);
                $stream = fopen('php://temp', 'w+b');
                $image = imagecreatetruecolor(2, 2);
                imagepng($image, $stream);
                imagedestroy($image);
                $size = ftell($stream);
                rewind($stream);
                $request = (new ServerRequest('POST', 'http://127.0.0.1/api/v1/recipe-extractions', [
                    'Content-Type' => 'multipart/form-data; boundary=simulation',
                ]))->withUploadedFiles(['images' => [new UploadedFile(Stream::create($stream), $size, UPLOAD_ERR_OK)]]);
                $service = new AppAttestService(new RecipeApiConfigurationLoader(), new AppAttestStore(), new TestAppAttestVerifierFactory($verifier));
                $key = base64_encode($device->keyId);
                if (!$registered) {
                    $challenge = $service->challenge($key, 'attest');
                    $service->register($key, $challenge['challengeId'], base64_encode($device->attest(hash('sha256', base64_decode($challenge['challenge']), true))));
                    $registered = true;
                }
                $challenge = $service->challenge($key, 'assert');
                $data = AppAttestService::clientData($challenge['challengeId'], $challenge['challenge'], $key, AppAttestService::imagesDigest($request->getUploadedFiles()));
                $request = $request->withHeader('X-App-Attest-Key-ID', $key)
                    ->withHeader('X-App-Attest-Challenge-ID', $challenge['challengeId'])
                    ->withHeader('X-App-Attest-Assertion', base64_encode($device->assert($data)));
                $app = new AttestedTestApp($verifier);
                $container = (new ReflectionClass(BootstrapApp::class))->getProperty('container')->getValue($app);
                $response = $container->get(BasicMiddlewareHandler::class)->handle($request);
                self::assertSame($expectedStatus, $response->getStatusCode(), $member . ': ' . $response->getBody());
                $body = json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);
                if ($expectedCode !== null) {
                    self::assertSame($expectedCode, $body['error']['code']);
                } else {
                    self::assertSame('Tomatsuppe', $body['title']);
                    self::assertSame('1.5', $body['ingredientSections'][0]['ingredients'][0]['quantity']);
                }
            }
            self::assertSame(5, json_decode(file_get_contents($directory . '/usage.json'), true)['total']);
        } finally {
            putenv($previous === false ? 'RECIPE_API_CONFIG' : 'RECIPE_API_CONFIG=' . $previous);
            foreach (glob($directory . '/*') as $file) {
                unlink($file);
            }
            rmdir($directory);
        }
    }
}
