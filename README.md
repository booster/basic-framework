# Basic Framework

A lightweight PHP framework skeleton with PSR-7 request handling, PSR-15 middleware, dependency injection (PHP-DI), DTO mapping, and Latte templates.

## What You Get

- PSR-7 request/response primitives (`nyholm/psr7`)
- PSR-15 middleware pipeline
- Simple in-memory routing
- Method-based handlers (`GET`, `POST`)
- DTO mapping + validation chain
- HTML/JSON response negotiation

## Requirements

- PHP `>= 8.3`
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
| `GET` | `/` | `Basic\Controller\Frontpage` | Front page |
| `GET` | `/contact` | `Basic\Controller\Contact` | Contact page |
| `POST` | `/contact` | `Basic\Controller\NewContact` | Create contact payload |

## Feature Walkthroughs (GET / POST)

### GET Feature (HTML + JSON)

Goal: add `GET /hello` that renders HTML and can also return JSON.

1) Create `src/Controller/Hello.php`:

```php
<?php
declare(strict_types=1);

namespace Basic\Controller;

use Basic\Interface\BasicControllerInterface;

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
use Basic\Controller\Hello;

$router->get('/hello', fn() => $this->container->make(Hello::class));
```

If you switch to stricter container rules, register controller definitions in bootstrap/provider wiring as well.

3) Create `src/TemplateEngine/Templates/hello.latte`:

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

1) Create `src/RequestDTO/SignupRequestDTO.php`:

```php
<?php
declare(strict_types=1);

namespace Basic\RequestDTO;

use Basic\Interface\RequestDTOInterface;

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

2) Create `src/Controller/Signup.php`:

```php
<?php
declare(strict_types=1);

namespace Basic\Controller;

use Basic\Interface\BasicControllerInterface;
use Basic\RequestDTO\SignupRequestDTO;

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
use Basic\Controller\Signup;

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
vendor/bin/phpunit tests/Integration/test.php
vendor/bin/phpunit --filter testReep tests/Integration/test.php
vendor/bin/phpunit --filter 'Integration\\ReepTest::testReep'
```

## Useful Dev Commands

```bash
php -l src/Route/Router.php
find src tests -name '*.php' -print0 | xargs -0 -n1 php -l
```

## Project Structure

```text
index.php
src/
  Adapter/              # Container adapter (PHP-DI)
  Bootstrap/            # App wiring, routes, middleware setup
  Controller/           # Controllers returning payload arrays
  Dispatcher/           # Request dispatch orchestration
  Handler/              # Method-specific request handlers
  Middleware/           # PSR-15 middleware
  Provider/             # Service/provider registration
  RequestDTO/           # Input DTOs
  RequestDTOValidation/ # DTO validation rules
  Responder/            # HTML/JSON responders + selection
  Route/                # Router and route model
  TemplateEngine/       # Latte engine + templates
tests/
  Integration/
  Unit/
```

## Notes

- Keep controllers thin; format output in responders.
- Keep DTO mapping/validation centralized in `RequestDTOFactory` and `RequestDTOValidator`.
- When adding new methods (like `PUT`), update handler + provider mapping together.
