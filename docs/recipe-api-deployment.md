# Recipe API: App Attest deployment on one.com

## What this delivers

- `POST /api/v1/recipe-extractions`: authenticated multipart `images[]`, returning the existing iOS recipe JSON fields.
- `GET /api/v1/health`: routing/process liveness, not an OpenAI/configuration readiness check.
- Server-only Luna model, prompt, schema and OpenAI key; no client-supplied model, prompt, tools or image URLs.
- Automatic Apple App Attest enrollment, request-bound signatures, one-use challenges and atomic replay counters, with per-installation and global allowances.
- Safe JSON errors, no application photo persistence and no automatic paid retries.

**No user setup or app account is needed.** The app enrolls a Secure Enclave key after AI consent. The server verifies Apple's attestation and every extraction assertion. Old bearer tokens are not accepted, even if an old `clients` entry remains in configuration. Delete that obsolete entry. CORS is not authentication.

Deploy the coordinated iOS client and API changes. The app preserves consent, review, local photos and explicit saving; it sends no provider credential and never retries a paid POST automatically.

## 1. Confirm hosting capabilities before uploading secrets

Ask/check with one.com for this specific hosting plan:

- PHP **8.4.1+** for the app and PHPUnit 13. Verify CLI and web PHP separately.
- Enabled `curl`, `gd` (JPEG, PNG and WebP support), `mbstring`, `json`, `openssl`, **PDO SQLite**, and 64-bit PHP.
- Outgoing verified HTTPS to `https://api.openai.com/v1/responses`.
- Apache `.htaccess` / rewrite support, App Attest header forwarding and whether document root can point at `public/`.
- A private writable directory on persistent local storage, supporting SQLite transactions, `flock()` and atomic rename; an accurate server clock for certificate/nonce expiry checks.
- At least `256M` PHP memory, `upload_max_filesize=6M`, `post_max_size=17M`, `max_file_uploads=5`.
- PHP execution and front-proxy request timeouts comfortably longer than the configured **90-second** provider timeout, e.g. 120 seconds. Hosting may prevent changing these.
- HTTPS certificate and no HTTP proof/photo transmission. The app rejects non-HTTPS production requests and all redirects.

These are requirements to verify, not claims about one.com's current limits. If the hosting timeout is too short, keep the endpoint private and reduce/test the timeout or design a background-job system; none is included here.

## 2. Build the production dependency directory

Commit `composer.json` **and the tracked `composer.lock`** with the implementation. On a clean release copy, using a compatible PHP runtime:

```bash
composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction
composer check-platform-reqs --no-dev
composer audit --no-dev
```

If Composer/SSH is unavailable on the hotel, build locally against the target PHP version/extensions and upload `vendor/` too. Do not use `--ignore-platform-reqs`. Do not run `composer update` on the production server.

Upload `src/`, `vendor/`, `resources/`, `public/`, bootstrap/configuration files and the required writable storage directory. Do not upload `.git/`, tests, Postman logs, `.env`, IDE files or development credentials.

## 3. Choose and verify the public boundary

**Preferred:** upload the application outside the public directory and set the domain document root to the application's `public/`. Include `public/.htaccess`. Source, configuration and storage must not be URL-accessible.

**Shared-host fallback:** if the repository root must be the web root, upload the root `.htaccess` as well. It denies hidden files and private directories and routes requests to `public/index.php`. This fallback depends on Apache actually honoring those rules. Do not assume it works merely because the health endpoint responds.

Before adding secrets, create a harmless `private/protection-check.txt` containing only `protection-check`. From an external connection verify these return **403/404**, never their contents:

```text
/private/protection-check.txt
/.git/config
/.env
/composer.json
/src/Bootstrap/BootstrapApp.php
/storage/recipe-api/usage.json
/storage/recipe-api/app-attest.sqlite
/vendor/autoload.php
```

The harmless private-file check is essential: a missing file returning 404 does not prove access protection. Remove the probe afterwards. If protection fails, stop and fix the document root/rules; do not upload keys. Do not use the PHP development server in production.

## 4. Configure the server and signed app

1. Create a **new server-only OpenAI project key**. Do not reuse the embedded TestFlight key. Restrict its project permissions and configure provider-side spend monitoring/limits; request quotas are not a currency budget.
2. Update the ignored `private/recipe-api.php` from `config/recipe-api.example.php`. The loader does **not** load `.env`. Keep the existing new server-only OpenAI key, not the old embedded prototype key.
3. Configure `appIdPrefix` as the signed app's App ID prefix (normally Team ID, currently `LJZ922N2DJ`) and `bundleId` as `dk.mineopskrifter`. Verify these against the signed build/Apple Developer App ID, rather than a caller's input.
4. Set `appAttestEnvironment` to **production** for TestFlight/App Store. Debug uses development: test it on a separate deployment with `development` and separate state. Production rejects development keys and inappropriate signing categories. Devices before iOS 27 lack category extensions, so `onlyOrMissing` retains iOS 17+ compatibility.
5. In Apple Developer/Xcode, ensure the App ID and provisioning profile enable **App Attest**. The app entitlement is `com.apple.developer.devicecheck.appattest-environment`, set by `APP_ATTEST_ENVIRONMENT` (Debug development, Release production). Refresh signing profiles before archiving.
6. Use an absolute private persistent `stateDirectory`; set `local` to **false** and keep the production OpenAI URL. Never deploy test roots/configs or `tests/`. The verification library pins Apple's App Attestation root; production has no configurable test-root bypass.

The only API secret to supply is the server's OpenAI key (`OPENAI_API_KEY` in the real host environment, or `apiKey` in the private PHP config). No shared owner token, `.env` entry in the app, private-beta build flag or end-user Settings field is used.

Where possible, put configuration outside the web root and set `RECIPE_API_CONFIG` to its absolute path through the host environment. Otherwise the protected `private/recipe-api.php` fallback is supported. Restrict file/directory permissions to the PHP account as far as the host permits (typically 0600/0700); never use 0777.

Never paste credentials, attestation objects or assertions into logs/reports. Keep `display_errors=Off` and disable host/proxy request-body and sensitive-header logging.

## 5. Understand and preserve the limits

Existing conservative defaults remain: **2 attempts/installation/minute**, **20/installation/UTC day**, **50 globally/UTC day**, **100 global lifetime attempts**. Before broad launch the owner must deliberately set a suitable allowance/spending policy; App Attest is not an unlimited free API or proof of a unique human. One extraction can run at a time on this host; another gets `429 service_busy`.

A verified assertion and valid image bytes are required before reserving extraction allowance. Later field-validation failures, refusals, timeouts and provider errors may consume allowance. A timeout does not establish that OpenAI did not bill.

Keep `stateDirectory/usage.json` and `app-attest.sqlite` across deployments and back them up privately. Deleting usage state resets spending limits; deleting verification state requires re-enrollment. Corrupt/unwritable storage fails closed. Increase the lifetime ceiling deliberately; do not routinely delete files to reset quotas.

Challenges expire in 300 seconds and are bound to a key and purpose. SQLite transactions consume challenges and advance assertion counters atomically. Rejected proofs consume their challenge without reaching OpenAI. Matching registration retries are idempotent and never reset counters. Enrollment/challenge requests have salted-IP and global rate limits, a 10,000 pending-challenge bound, a configurable key-registration ceiling, and bounded JSON/CBOR sizes. Only the server's `REMOTE_ADDR` is trusted, never arbitrary forwarded headers; configure trusted proxy handling separately if the host hides real client IPs.

Reinstallation creates a new key and hence a new per-installation allowance. Global caps still apply. The library's fraud-risk receipts are not used; additional receipt verification/fraud-metric analysis, user entitlements or payment/account policy may be needed for more aggressive abuse control at scale.

This file-based limiter is for **one persistent host**, not multiple replicas or ephemeral filesystems. It cannot stop unauthenticated upload-bandwidth abuse before PHP parses the request; configure host/web-server upload and abuse limits too.

Image bounds: 1–5 JPEG/PNG/WebP files, 6 MiB and 12 megapixels each, 16 MiB combined, 17 MiB multipart request. Normalize orientation on the phone first; GD does not apply EXIF rotation. The server strips metadata, scales to a 2048-pixel longest edge and re-encodes JPEG quality 85. Test representative real photos for legibility before relying on extraction quality.

Uploaded files exist transiently in PHP-managed upload storage; normalized image data is not retained by this application. OpenAI receives the image content and uses `store:false`; this is **not** a guarantee of zero provider retention. Keep the existing AI consent and describe the provider processing accurately.

## 6. Verify before connecting the app

1. `GET https://onkel-minecraft.dk/api/v1/health` → 200 JSON with `status:"ok"`.
2. Multipart POST without an App Attest proof → 401 JSON, no provider call. Old bearer tokens also fail.
3. Test an authorized invalid upload → a safe 400/413/422, never a stack trace.
4. Install a properly signed device/TestFlight build and test automatic enrollment plus one synthetic, non-personal recipe photo. Expect the fields documented in [the contract](recipe-api.openapi.yaml). Simulators cannot produce real Apple attestations; there is no bypass on the public server.
5. Check extracted quantities, Danish fractions, page ordering, transcription, warnings, optional ingredients/steps and photo legibility against originals. Local mock tests do not establish Luna quality.
6. Confirm quota responses and HTTPS enforcement. Re-run private-file protection checks after the final upload.

A generic cURL client cannot impersonate an installed app. Use a signed physical build for live positive-path testing and synthetic test authorities only in local PHP tests. Unsupported devices retain manual/photo-only/offline features, not an unauthenticated paid endpoint. Do not upload private real photos to local simulations.

Machine-readable errors have `error.code`, `error.message`, `requestId`; `X-Request-ID` matches the body ID. `Retry-After` is returned for local rate/busy limits and transient upstream unavailability. Lifetime exhaustion requires owner intervention, not timed retries. Web-server/PHP rejections before application dispatch can instead be HTML; the phone must handle that safely.

Only after a key-free iOS build has been installed and verified should you revoke the embedded prototype key and expire old internal builds. Before public launch, complete a real Apple attestation test, approve spending limits/privacy disclosures and migrate to the intended domain.

## Local verification

```bash
vendor/bin/phpunit
postman simulation run postman/simulations/recipe-api.sim.yaml --port 4900 --output ndjson
```

In another terminal:

```bash
RECIPE_SIMULATION_URL=http://127.0.0.1:4900 vendor/bin/phpunit tests/Simulation/OpenAIHttpTest.php
```

The simulation runs only fake upstream services; PHP, routing, validation, quotas and cURL run for real. See [simulation evidence](../postman/simulations/recipe-api.context.md). No Postman workspace publication or hosted mock is needed.

Local verification on 2026-12-10: 63 PHP tests / 277 assertions passed, including genuine synthetic certificate/ECDSA checks, replay, altered images, stale counters, expired/wrong-purpose challenges, wrong app/environment/category, Apple's pinned-root rejection of a test CA, idempotent enrollment retries and anonymous rate limiting. The real cURL upstream simulation also passed (14 assertions). No live Apple attestation or paid provider call is established by these local tests.

OpenAPI syntax: Postman CLI 1.77.0 fails to resolve the existing external `../resources/api/recipe.schema.json` reference. A temporary bundle made by substituting the actual JSON schema into the spec passed syntax lint with no issues; the committed spec keeps its standard relative reference and single schema source. Composer strict validation, audit and local platform checks also passed.
