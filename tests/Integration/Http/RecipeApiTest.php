<?php
declare(strict_types=1);

namespace Integration\Http;

use AppAttest\AppId;
use AppAttest\CategoryPolicy;
use AppAttest\Environment;
use AppAttest\Testing\TestAuthority;
use AppAttest\Testing\TestDevice;
use AppAttest\ValidationCategory;
use AppAttest\Verifier;
use Basic\Bootstrap\BootstrapApp;
use Basic\Infrastructure\Recipe\AppAttestService;
use Basic\Infrastructure\Recipe\AppAttestStore;
use Basic\Infrastructure\Recipe\RecipeApiConfigurationLoader;
use Basic\Contracts\Recipe\OpenAITransportInterface;
use Basic\Http\Exception\RecipeApiException;
use Basic\Http\Middleware\BasicMiddlewareHandler;
use Basic\Infrastructure\Recipe\RecipeApiConfiguration;
use Nyholm\Psr7\ServerRequest;
use Nyholm\Psr7\Stream;
use Nyholm\Psr7\UploadedFile;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use ReflectionClass;
use Tests\Fixtures\RecordingOpenAITransport;
use Tests\Fixtures\AttestedTestApp;
use Tests\Fixtures\TestAppAttestVerifierFactory;

#[CoversNothing]
final class RecipeApiTest extends TestCase
{
    private string $directory;
    private string|false $previousConfig;
    private RecordingOpenAITransport $transport;
    private const TOKEN = 'test-owner-token-with-at-least-32-characters';
    private TestDevice $device;
    private Verifier $verifier;
    private bool $registered = false;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/recipe-api-test-' . bin2hex(random_bytes(8));
        mkdir($this->directory, 0700);
        $this->previousConfig = getenv('RECIPE_API_CONFIG');
        $this->configure();
        $authority = TestAuthority::create();
        $appId = new AppId('LJZ922N2DJ', 'dk.mineopskrifter');
        $this->device = $authority->device($appId);
        $this->verifier = new Verifier($appId, Environment::Production, CategoryPolicy::onlyOrMissing(ValidationCategory::TestFlight), $authority->rootPem());
        $this->transport = new RecordingOpenAITransport();
        $this->transport->response = [
            'status' => 'completed',
            'output' => [['type' => 'message', 'content' => [[
                'type' => 'output_text',
                'text' => file_get_contents(dirname(__DIR__, 2) . '/Fixtures/recipe.json'),
            ]]]],
        ];
    }

    protected function tearDown(): void
    {
        putenv($this->previousConfig === false ? 'RECIPE_API_CONFIG' : 'RECIPE_API_CONFIG=' . $this->previousConfig);
        foreach (glob($this->directory . '/*') as $file) {
            unlink($file);
        }
        rmdir($this->directory);
    }

    private function configure(array $overrides = []): void
    {
        $config = array_replace([
            'apiKey' => 'fake-never-call-live',
            'clients' => ['owner' => hash('sha256', self::TOKEN)],
            'stateDirectory' => $this->directory,
        ], $overrides);
        $path = $this->directory . '/config.php';
        file_put_contents($path, '<?php return ' . var_export($config, true) . ';');
        putenv('RECIPE_API_CONFIG=' . $path);
    }

    private function image(): UploadedFile
    {
        // A genuine decodable 1x1 PNG; no real user photo or metadata.
        $image = imagecreatetruecolor(1, 1);
        $stream = fopen('php://temp', 'w+b');
        imagepng($image, $stream);
        imagedestroy($image);
        $size = ftell($stream);
        rewind($stream);
        return new UploadedFile($stream, $size, UPLOAD_ERR_OK, 'photo.png', 'image/png');
    }

    private function request(): ServerRequest
    {
        $request = (new ServerRequest('POST', 'https://example.test/api/v1/recipe-extractions', [
            'Content-Type' => 'multipart/form-data; boundary=test',
        ]))->withUploadedFiles(['images' => [$this->image()]]);
        $service = new AppAttestService(new RecipeApiConfigurationLoader(), new AppAttestStore(), new TestAppAttestVerifierFactory($this->verifier));
        $key = base64_encode($this->device->keyId);
        if (!$this->registered) {
            $challenge = $service->challenge($key, 'attest');
            $service->register($key, $challenge['challengeId'], base64_encode($this->device->attest(hash('sha256', base64_decode($challenge['challenge']), true))));
            $this->registered = true;
        }
        $challenge = $service->challenge($key, 'assert');
        $data = AppAttestService::clientData($challenge['challengeId'], $challenge['challenge'], $key, AppAttestService::imagesDigest($request->getUploadedFiles()));
        return $request->withHeader('X-App-Attest-Key-ID', $key)
            ->withHeader('X-App-Attest-Challenge-ID', $challenge['challengeId'])
            ->withHeader('X-App-Attest-Assertion', base64_encode($this->device->assert($data)));
    }

    private function send(ServerRequest $request): ResponseInterface
    {
        $app = new AttestedTestApp($this->verifier);
        $container = (new ReflectionClass(BootstrapApp::class))->getProperty('container')->getValue($app);
        $container->set(OpenAITransportInterface::class, $this->transport);
        return $container->get(BasicMiddlewareHandler::class)->handle($request);
    }

    private function assertError(int $status, string $code, ServerRequest $request): ResponseInterface
    {
        $response = $this->send($request);
        self::assertSame($status, $response->getStatusCode(), (string) $response->getBody());
        $body = json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);
        self::assertSame($code, $body['error']['code']);
        self::assertSame($response->getHeaderLine('X-Request-ID'), $body['requestId']);
        self::assertSame('no-store', $response->getHeaderLine('Cache-Control'));
        self::assertStringNotContainsString('fake-never-call-live', (string) $response->getBody());
        return $response;
    }

    public function testFullPipelineReturnsCompatibleRecipeAndControlsProviderRequest(): void
    {
        $response = $this->send($this->request());
        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        self::assertSame('application/json', $response->getHeaderLine('Content-Type'));
        self::assertSame('no-store', $response->getHeaderLine('Cache-Control'));
        self::assertSame(json_decode(file_get_contents(dirname(__DIR__, 2) . '/Fixtures/recipe.json'), true), json_decode((string) $response->getBody(), true));
        self::assertSame(1, $this->transport->calls);
        self::assertSame('gpt-6-luna', $this->transport->payload['model']);
        self::assertFalse($this->transport->payload['store']);
        self::assertSame([], $this->transport->payload['tools']);
        self::assertSame(12000, $this->transport->payload['max_output_tokens']);
        self::assertTrue($this->transport->payload['text']['format']['strict']);
        self::assertStringStartsWith('data:image/jpeg;base64,', $this->transport->payload['input'][0]['content'][1]['image_url']);
    }

    public function testUnauthorizedRequestsNeverCallProviderOrCreateUsageState(): void
    {
        $this->assertError(401, 'verification_failed', $this->request()->withoutHeader('X-App-Attest-Assertion'));
        $this->assertError(401, 'verification_failed', $this->request()->withoutHeader('X-App-Attest-Assertion')->withHeader('Authorization', 'Bearer ' . self::TOKEN));
        self::assertSame(0, $this->transport->calls);
        self::assertFileDoesNotExist($this->directory . '/usage.json');
    }

    public function testRejectsWrongMethodContentTypeAndOversizedBody(): void
    {
        $this->assertError(405, 'method_not_allowed', $this->request()->withMethod('GET'));
        $this->assertError(415, 'unsupported_media_type', $this->request()->withHeader('Content-Type', 'application/json'));
        $this->assertError(413, 'request_too_large', $this->request()->withHeader('Content-Length', '999999999'));
        self::assertSame(0, $this->transport->calls);
    }

    public function testRejectsInvalidImagesAndAdditionalFields(): void
    {
        $this->configure(['requestsPerMinute' => 20]);
        $this->assertError(422, 'invalid_images', $this->request()->withUploadedFiles(['images' => []]));
        $this->assertError(422, 'invalid_images', $this->request()->withUploadedFiles(['images' => array_fill(0, 6, $this->image())]));
        $this->assertError(422, 'invalid_image', $this->request()->withUploadedFiles([
            'images' => [new UploadedFile(Stream::create('not an image'), 12, UPLOAD_ERR_OK, 'recipe.jpg', 'image/jpeg')],
        ]));
        $this->assertError(400, 'invalid_request', $this->request()->withParsedBody(['model' => 'other-model']));
        self::assertSame(0, $this->transport->calls);
    }

    public function testMissingImagesAreSafeJsonErrors(): void
    {
        $this->assertError(422, 'invalid_images', $this->request()->withUploadedFiles([]));
        self::assertSame(0, $this->transport->calls);
    }

    public function testOversizedAndFailedUploadsNeverCallProvider(): void
    {
        $this->assertError(413, 'image_too_large', $this->request()->withUploadedFiles([
            'images' => [new UploadedFile(Stream::create('x'), RecipeApiConfiguration::MAX_IMAGE_BYTES + 1, UPLOAD_ERR_OK)],
        ]));
        $this->assertError(413, 'invalid_image', $this->request()->withUploadedFiles([
            'images' => [new UploadedFile('', 0, UPLOAD_ERR_INI_SIZE)],
        ]));
        self::assertSame(0, $this->transport->calls);
    }

    public function testRateLimitBlocksAdditionalPaidCalls(): void
    {
        $this->configure(['requestsPerMinute' => 1]);
        self::assertSame(200, $this->send($this->request())->getStatusCode());
        $response = $this->assertError(429, 'rate_limited', $this->request());
        self::assertSame('60', $response->getHeaderLine('Retry-After'));
        self::assertSame(1, $this->transport->calls);
    }

    public function testDailyAndLifetimeCaps(): void
    {
        $this->configure(['requestsPerDay' => 1]);
        self::assertSame(200, $this->send($this->request())->getStatusCode());
        $this->assertError(429, 'quota_exceeded', $this->request());
        $state = json_decode(file_get_contents($this->directory . '/usage.json'), true);
        $state['days'] = [];
        $state['clients'] = [];
        file_put_contents($this->directory . '/usage.json', json_encode($state));
        $this->configure(['globalLifetimeLimit' => 1]);
        $this->assertError(429, 'quota_exceeded', $this->request());
        self::assertSame(1, $this->transport->calls);
    }

    public function testCorruptStateFailsClosed(): void
    {
        file_put_contents($this->directory . '/usage.json', 'broken');
        $this->assertError(503, 'quota_unavailable', $this->request());
        self::assertSame(0, $this->transport->calls);
    }

    public function testConcurrentExtractionIsRejected(): void
    {
        $lock = fopen($this->directory . '/usage.lock', 'c');
        flock($lock, LOCK_EX);
        try {
            $this->assertError(429, 'service_busy', $this->request());
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
        self::assertSame(0, $this->transport->calls);
    }

    public function testRefusalAndIncompleteOutput(): void
    {
        $this->transport->response['output'][0]['content'] = [['type' => 'refusal', 'refusal' => 'private provider detail']];
        $this->assertError(422, 'extraction_refused', $this->request());
        $this->transport->response['status'] = 'incomplete';
        $this->assertError(502, 'incomplete_extraction', $this->request());
    }

    public function testInvalidRecipeIsNotReturned(): void
    {
        $this->transport->response['output'][0]['content'][0]['text'] = '{"schemaVersion":1,"status":"recipe"}';
        $this->assertError(502, 'invalid_upstream_response', $this->request());
    }

    public function testMalformedProviderEnvelopeIsNotAnInternalError(): void
    {
        $this->transport->response['output'][0]['content'] = 'not a content array';
        $this->assertError(502, 'invalid_upstream_response', $this->request());
    }

    public function testUnreadableResultUsesActionableErrorCode(): void
    {
        $recipe = json_decode($this->transport->response['output'][0]['content'][0]['text'], true);
        $recipe['status'] = 'unreadable';
        $this->transport->response['output'][0]['content'][0]['text'] = json_encode($recipe);
        $this->assertError(422, 'image_unreadable', $this->request());
    }

    public function testFailedUpstreamAttemptStillCounts(): void
    {
        $this->configure(['globalLifetimeLimit' => 1]);
        $this->transport->failure = new RecipeApiException(504, 'upstream_timeout', 'The AI service could not complete the request.');
        $this->assertError(504, 'upstream_timeout', $this->request());
        $this->assertError(429, 'quota_exceeded', $this->request());
        self::assertSame(1, $this->transport->calls);
    }

    public function testHealthDoesNotNeedConfigurationOrCallProvider(): void
    {
        $request = $this->request();
        putenv('RECIPE_API_CONFIG=' . $this->directory . '/missing.php');
        $response = $this->send(new ServerRequest('GET', 'https://example.test/api/v1/health'));
        self::assertSame(200, $response->getStatusCode());
        $this->assertError(503, 'service_unconfigured', $request);
        self::assertSame(0, $this->transport->calls);
    }

    public function testHttpsIsRequiredInProduction(): void
    {
        $this->assertError(400, 'https_required', $this->request()->withUri($this->request()->getUri()->withScheme('http')));
        self::assertSame(0, $this->transport->calls);
    }
}
