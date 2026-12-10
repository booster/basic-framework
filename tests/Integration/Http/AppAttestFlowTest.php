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
use Basic\Contracts\Recipe\OpenAITransportInterface;
use Basic\Http\Middleware\BasicMiddlewareHandler;
use Basic\Infrastructure\Recipe\AppAttestService;
use Nyholm\Psr7\ServerRequest;
use Nyholm\Psr7\UploadedFile;
use PDO;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use ReflectionClass;
use Tests\Fixtures\AttestedTestApp;
use Tests\Fixtures\RecordingOpenAITransport;

#[CoversNothing]
final class AppAttestFlowTest extends TestCase
{
    private string $directory;
    private string|false $previousConfig;
    private TestAuthority $authority;
    private TestDevice $device;
    private Verifier $verifier;
    private RecordingOpenAITransport $transport;
    private bool $appleRootOnly = false;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/app-attest-flow-' . bin2hex(random_bytes(8));
        mkdir($this->directory, 0700);
        $this->previousConfig = getenv('RECIPE_API_CONFIG');
        file_put_contents($this->directory . '/config.php', '<?php return ' . var_export([
            'apiKey' => 'fake-never-call-live', 'stateDirectory' => $this->directory,
            'authRequestsPerMinute' => 100,
        ], true) . ';');
        putenv('RECIPE_API_CONFIG=' . $this->directory . '/config.php');
        $this->authority = TestAuthority::create();
        $app = new AppId('LJZ922N2DJ', 'dk.mineopskrifter');
        $this->device = $this->authority->device($app);
        $this->verifier = new Verifier($app, Environment::Production,
            CategoryPolicy::onlyOrMissing(ValidationCategory::AppStore, ValidationCategory::TestFlight), $this->authority->rootPem());
        $this->transport = new RecordingOpenAITransport();
        $this->transport->response = ['status' => 'completed', 'output' => [['type' => 'message', 'content' => [[
            'type' => 'output_text', 'text' => file_get_contents(dirname(__DIR__, 2) . '/Fixtures/recipe.json'),
        ]]]]];
    }

    protected function tearDown(): void
    {
        putenv($this->previousConfig === false ? 'RECIPE_API_CONFIG' : 'RECIPE_API_CONFIG=' . $this->previousConfig);
        foreach (glob($this->directory . '/*') as $file) {
            unlink($file);
        }
        rmdir($this->directory);
    }

    private function send(ServerRequest $request): ResponseInterface
    {
        $app = $this->appleRootOnly ? new BootstrapApp() : new AttestedTestApp($this->verifier);
        $container = (new ReflectionClass(BootstrapApp::class))->getProperty('container')->getValue($app);
        $container->set(OpenAITransportInterface::class, $this->transport);
        return $container->get(BasicMiddlewareHandler::class)->handle($request);
    }

    private function json(string $path, array $body): ResponseInterface
    {
        return $this->send((new ServerRequest('POST', 'https://example.test/api/v1/app-attest/' . $path, [
            'Content-Type' => 'application/json',
        ], json_encode($body, JSON_THROW_ON_ERROR), serverParams: ['REMOTE_ADDR' => '203.0.113.1'])));
    }

    private function payload(ResponseInterface $response, int $status = 200): array
    {
        self::assertSame($status, $response->getStatusCode(), (string) $response->getBody());
        return json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);
    }

    private function challenge(string $purpose = 'assert', ?TestDevice $device = null): array
    {
        return $this->payload($this->json('challenges', [
            'keyId' => base64_encode(($device ?? $this->device)->keyId), 'purpose' => $purpose,
        ]));
    }

    private function enrollment(?TestDevice $device = null): array
    {
        $device ??= $this->device;
        $challenge = $this->challenge('attest', $device);
        return [
            'keyId' => base64_encode($device->keyId), 'challengeId' => $challenge['challengeId'],
            'attestation' => base64_encode($device->attest(hash('sha256', base64_decode($challenge['challenge']), true))),
        ];
    }

    private function register(): array
    {
        $body = $this->enrollment();
        self::assertTrue($this->payload($this->json('registrations', $body))['registered']);
        return $body;
    }

    private function image(int $colour = 0): UploadedFile
    {
        $image = imagecreatetruecolor(2, 2);
        imagesetpixel($image, 0, 0, $colour);
        $stream = fopen('php://temp', 'w+b');
        imagepng($image, $stream);
        imagedestroy($image);
        $size = ftell($stream);
        rewind($stream);
        return new UploadedFile($stream, $size, UPLOAD_ERR_OK);
    }

    private function signed(?array $challenge = null): ServerRequest
    {
        $challenge ??= $this->challenge();
        $key = base64_encode($this->device->keyId);
        $request = (new ServerRequest('POST', 'https://example.test/api/v1/recipe-extractions', [
            'Content-Type' => 'multipart/form-data; boundary=example',
        ], serverParams: ['REMOTE_ADDR' => '203.0.113.1']))->withUploadedFiles(['images' => [$this->image()]]);
        $data = AppAttestService::clientData($challenge['challengeId'], $challenge['challenge'], $key, AppAttestService::imagesDigest($request->getUploadedFiles()));
        return $request->withHeader('X-App-Attest-Key-ID', $key)
            ->withHeader('X-App-Attest-Challenge-ID', $challenge['challengeId'])
            ->withHeader('X-App-Attest-Assertion', base64_encode($this->device->assert($data)));
    }

    public function testFullEnrollmentExtractionAndOneTimeProof(): void
    {
        $this->register();
        $request = $this->signed();
        self::assertSame('Tomatsuppe', $this->payload($this->send($request))['title']);
        self::assertSame('challenge_expired', $this->payload($this->send($request), 401)['error']['code']);
        self::assertSame(1, $this->transport->calls);
    }

    public function testTamperedImageConsumesProofWithoutCallingProvider(): void
    {
        $this->register();
        $request = $this->signed();
        $tampered = $request->withUploadedFiles(['images' => [$this->image(0xFFFFFF)]]);
        self::assertSame('verification_failed', $this->payload($this->send($tampered), 401)['error']['code']);
        $this->payload($this->send($request), 401);
        self::assertSame(0, $this->transport->calls);
    }

    public function testFreshChallengeCannotReuseAnOldCounter(): void
    {
        $this->register();
        $this->payload($this->send($this->signed()));
        (new ReflectionClass($this->device))->getProperty('counter')->setValue($this->device, 0);
        self::assertSame('verification_failed', $this->payload($this->send($this->signed()), 401)['error']['code']);
        self::assertSame(1, $this->transport->calls);
    }

    public function testExpiredAndWrongPurposeChallengesAreRejected(): void
    {
        $this->register();
        $request = $this->signed();
        $db = new PDO('sqlite:' . $this->directory . '/app-attest.sqlite');
        $db->exec('UPDATE challenges SET expires=0');
        $this->payload($this->send($request), 401);
        $this->payload($this->send($this->signed($this->challenge('attest'))), 401);
        self::assertSame(0, $this->transport->calls);
    }

    public function testRegistrationRetryDoesNotResetCounter(): void
    {
        $registration = $this->register();
        $this->payload($this->send($this->signed()));
        $this->payload($this->json('registrations', $registration));
        $db = new PDO('sqlite:' . $this->directory . '/app-attest.sqlite');
        self::assertSame(1, $db->query('SELECT counter FROM keys')->fetchColumn());
        self::assertSame(1, $this->transport->calls);
    }

    public function testWrongAppAndDevelopmentKeysFailProductionVerification(): void
    {
        foreach ([
            $this->authority->device(new AppId('LJZ922N2DJ', 'wrong.app')),
            $this->authority->device(new AppId('LJZ922N2DJ', 'dk.mineopskrifter'), Environment::Development, ValidationCategory::Development),
            $this->authority->device(new AppId('LJZ922N2DJ', 'dk.mineopskrifter'), Environment::Production, ValidationCategory::Other),
        ] as $device) {
            $this->payload($this->json('registrations', $this->enrollment($device)), 401);
        }
        self::assertSame(0, $this->transport->calls);
    }

    public function testProductionFactoryRejectsUntrustedCertificateAuthority(): void
    {
        $body = $this->enrollment();
        $this->appleRootOnly = true;
        self::assertSame('verification_failed', $this->payload($this->json('registrations', $body), 401)['error']['code']);
        self::assertSame(0, $this->transport->calls);
    }

    public function testForgedAndUnknownKeysCannotRequestPaidExtraction(): void
    {
        $request = (new ServerRequest('POST', 'https://example.test/api/v1/recipe-extractions', [
            'Content-Type' => 'multipart/form-data; boundary=test',
            'X-App-Attest-Key-ID' => base64_encode(random_bytes(32)),
            'X-App-Attest-Challenge-ID' => str_repeat('a', 32),
            'X-App-Attest-Assertion' => base64_encode('forged'),
        ]))->withUploadedFiles(['images' => [$this->image()]]);
        self::assertSame('key_not_registered', $this->payload($this->send($request), 401)['error']['code']);
        self::assertSame(0, $this->transport->calls);
    }

    public function testAnonymousIssuanceIsRateLimited(): void
    {
        $this->challenge('attest');
        $db = new PDO('sqlite:' . $this->directory . '/app-attest.sqlite');
        $db->exec('UPDATE limits SET count=100000');
        $response = $this->json('challenges', ['keyId' => base64_encode($this->device->keyId), 'purpose' => 'attest']);
        self::assertSame('rate_limited', $this->payload($response, 429)['error']['code']);
        self::assertSame(0, $this->transport->calls);
    }

    public function testMalformedAndOversizedRegistrationNeverCallsProvider(): void
    {
        $this->payload($this->json('registrations', ['keyId' => 'bad', 'challengeId' => 'bad', 'attestation' => 'bad']), 401);
        $this->payload($this->json('registrations', ['keyId' => 'bad', 'challengeId' => 'bad', 'attestation' => str_repeat('A', 70000)]), 413);
        self::assertSame(0, $this->transport->calls);
    }
}
