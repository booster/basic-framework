# Basic Framework

A lightweight PHP framework skeleton with PSR-7 request handling, PSR-15 middleware, dependency injection (PHP-DI), DTO mapping, and Latte templates.

## Recipe extraction API

The recipe API uses automatic Apple App Attest verification in the existing framework pipeline. No user-entered token is required. See the
[API contract](docs/recipe-api.openapi.yaml) and
[one.com deployment/security checklist](docs/recipe-api-deployment.md).
It is disabled until private server configuration is supplied. No iOS key migration or deployment is performed by these files.

## What You Get

- PSR-7 request/response primitives (`nyholm/psr7`)
- PSR-15 middleware pipeline
- Simple in-memory routing
- Method-based handlers (`GET`, `POST`)
- DTO mapping + validation chain
- HTML/JSON response negotiation

## Requirements

- PHP `>= 8.4.1`
- Composer

## Installation

```bash
composer install
composer dump-autoload -o
```

## Run Locally

```bash
php -S 127.0.0.1:8000 index.php
```

Open:

- `http://127.0.0.1:8000/`
- `http://127.0.0.1:8000/contact`

## Quick Verify

```bash
curl -i -H "Accept: text/html" "http://127.0.0.1:8000/?firstname=Jane"
curl -i -H "Accept: application/json" "http://127.0.0.1:8000/?firstname=Jane"
```

`Accept` controls whether the framework returns HTML or JSON.

## Request Flow

Pipeline:

`BasicMiddlewareHandler -> RouteMiddleware -> RouteDispatcher -> BasicRequestHandler`

Then:

1. Method handler resolves route (`GET` / `POST`)
2. DTO factory maps and validates input (when controller expects a DTO)
3. ResponderFactory picks `HtmlResponder` or `JsonResponder`

## Current Routes

Defined in `src/Bootstrap/BootstrapApp.php`.

Note: this framework currently wires `GET` and `POST` handlers by default.

| Method | Path | Controller | Purpose |
|---|---|---|---|
| `GET` | `/` | `Basic\Http\Controller\Frontpage` | Front page |
| `GET` | `/contact` | `Basic\Http\Controller\Contact` | Contact page |
| `POST` | `/contact` | `Basic\Http\Controller\NewContact` | Create contact payload |

## Feature Walkthroughs (GET / POST)

### GET Feature (HTML + JSON)

Goal: add `GET /hello` that renders HTML and can also return JSON.

1) Create `src/Http/Controller/Hello.php`:

```php
<?php
declare(strict_types=1);

namespace Basic\Http\Controller;

use Basic\Contracts\Http\BasicControllerInterface;

final class Hello implements BasicControllerInterface
{
    public function __construct(private string $template = 'hello.latte')
    {
    }

    public function getResponse(): array
    {
        return ['message' => 'Hello from your first feature!'];
    }

    public function getTemplate(): ?string
    {
        return $this->template;
    }
}
```

2) Register route in `src/Bootstrap/BootstrapApp.php` (inside `bootRoutes()`), plus import:

```php
use Basic\Http\Controller\Hello;

$router->get('/hello', fn() => $this->container->make(Hello::class));
```

If you switch to stricter container rules, register controller definitions in bootstrap/provider wiring as well.

3) Create `resources/templates/hello.latte`:

```latte
{layout 'layout.latte'}

{block content}
    <h1>{$message}</h1>
{/block}
```

4) Verify:

```bash
curl -i -H "Accept: text/html" "http://127.0.0.1:8000/hello"
curl -i -H "Accept: application/json" "http://127.0.0.1:8000/hello"
```

### POST Feature (DTO + Validation)

Goal: add `POST /signup` using DTO mapping and validation.

1) Create `src/Http/Request/DTO/SignupRequestDTO.php`:

```php
<?php
declare(strict_types=1);

namespace Basic\Http\Request\DTO;

use Basic\Contracts\Request\RequestDTOInterface;

final class SignupRequestDTO implements RequestDTOInterface
{
    private function __construct(
        private readonly string $firstname,
        private readonly string $lastname,
    ) {
    }

    public static function fromArray(array $data): self
    {
        return new self(
            firstname: $data['firstname'],
            lastname: $data['lastname'],
        );
    }

    public function getFullname(): string
    {
        return $this->firstname . ' ' . $this->lastname;
    }
}
```

2) Create `src/Http/Controller/Signup.php`:

```php
<?php
declare(strict_types=1);

namespace Basic\Http\Controller;

use Basic\Contracts\Http\BasicControllerInterface;
use Basic\Http\Request\DTO\SignupRequestDTO;

final class Signup implements BasicControllerInterface
{
    public function getResponse(SignupRequestDTO $requestDTO): array
    {
        return [
            'status' => 200,
            'message' => 'Signed up: ' . $requestDTO->getFullname(),
        ];
    }

    public function getTemplate(): ?string
    {
        return null;
    }
}
```

3) Register route in `src/Bootstrap/BootstrapApp.php` (inside `bootRoutes()`), plus import:

```php
use Basic\Http\Controller\Signup;

$router->post('/signup', fn() => $this->container->make(Signup::class));
```

4) Verify:

```bash
curl -i \
  -X POST "http://127.0.0.1:8000/signup" \
  -H "Accept: application/json" \
  -H "Content-Type: application/json" \
  -d '{"firstname":"Jane","lastname":"Doe"}'
```

Tip: DTO constructor parameter names must match request keys.

Common failure cases: missing `Content-Type: application/json`, invalid JSON payload, or DTO/request key mismatch.

## Testing

```bash
vendor/bin/phpunit
vendor/bin/phpunit --testsuite Unit
vendor/bin/phpunit --testsuite Integration
vendor/bin/phpunit tests/Integration/ReepTest.php
vendor/bin/phpunit --filter testReep tests/Integration/ReepTest.php
vendor/bin/phpunit --filter 'Integration\\ReepTest::testReep'
```

## Useful Dev Commands

```bash
php -l src/Http/Routing/Router.php
find src tests -name '*.php' -print0 | xargs -0 -n1 php -l
```

## Project Structure

```text
index.php
src/
  Contracts/            # Shared interfaces/contracts
  Bootstrap/            # App wiring, routes, middleware setup
  Http/                 # HTTP layer (controllers, routing, handlers, request/response)
  Infrastructure/       # DI/container, providers, template engine
  Support/              # Facades and support utilities
resources/
  templates/            # Latte templates
storage/
  cache/templates/      # Generated template cache
tests/
  Integration/
  Unit/
```

## Notes

- Keep controllers thin; format output in responders.
- Keep DTO mapping/validation centralized in `RequestDTOFactory` and `RequestDTOValidator`.
- When adding new methods (like `PUT`), update handler + provider mapping together.
