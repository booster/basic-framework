# Recipe API simulation

Created 2026-12-10 from `postman/openai-upstream.openapi.yaml`, a local subset of the official OpenAI Responses contract, not an OpenAI-owned mock. The HTML-error fixture models a proxy failure.

## Purpose

Exercise the actual PHP pipeline and cURL against local stand-ins, without real API credentials, photos or paid calls.

## Execution

```bash
postman simulation run postman/simulations/recipe-api.sim.yaml --port 4900 --output ndjson > postman/recipe-api.ndjson 2> postman/recipe-api.log
```

In another terminal:

```bash
RECIPE_SIMULATION_URL=http://127.0.0.1:4900 vendor/bin/phpunit tests/Simulation/OpenAIHttpTest.php
```

Confirm the `listening` event and returned port in the log. Stop with Ctrl-C or `pkill -INT -f 'simulation run postman/simulations/recipe-api.sim.yaml'`.

## Assumptions

- Observed 2026-12-10 with CLI 1.77.0: loopback path routing preserves `/v1/responses` after the member prefix. The test only allows loopback URLs.
- Observed 2026-12-10: conditions inject 429/500 before the mock handler, so those calls have no `request` log event. The delayed call times out before its handler is reached. Judge these paths by the PHP test assertions, not a missing handler log.
- This proves transport/error handling, not Luna availability, extraction quality, production TLS or one.com timeout/rewrite/private-file behavior. No live OpenAI call was made (2026-12-10).

## Observations

<!-- begin:observations -->
- 2026-12-10: after replacing bearer authentication with App Attest, the cURL simulation passed again (14 assertions). Tests enroll a synthetic certified key, sign the uploaded-image-bound request, then run real PHP/cURL against stand-ins. `openai` and `html-error` served; conditioned members were intercepted/delayed. A test CA is injected only through a test application, never production configuration.
- 2026-12-10: after upgrading dependencies to PHPUnit 13.5.2 on PHP 8.4.28, the simulation test passed again (14 assertions). `openai` and `html-error` served in the log; conditioned 429/500 and timeout members were intercepted/delayed before handlers.
- 2026-12-10: full pipeline/cURL test passed for success, 429, JSON 500, timeout and HTML 500. `openai` and `html-error` served in the log; conditioned members were intercepted/delayed before handlers. A separate local PHP-server multipart upload also returned 200 recipe JSON through `openai`, confirming SAPI upload parsing.
- 2026-12-10: initial run passed success, 429, JSON 500 and timeout before adding the HTML member. Only `openai` served in the handler log; the conditioned members did not.
<!-- end:observations -->
