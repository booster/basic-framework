# AGENTS.md

Guidance for coding agents working in `basic-framework`.

## Scope

- This file applies to the entire repository.
- Prefer minimal, focused changes that match existing architecture.
- Do not rewrite unrelated style inconsistencies unless asked.

## Repository Snapshot

- Language: PHP `>=8.4.1`.
- Tests: PHPUnit `^13.5`.
- HTTP stack: PSR-7 / PSR-15 (`nyholm/psr7`, `laminas-httphandlerrunner`).
- DI: PHP-DI via `src/Infrastructure/Container/PhpDIAdapter.php`.
- Templates: Latte (`resources/templates`).

## Rule Files Check (Cursor/Copilot)

- `.cursorrules`: not present.
- `.cursor/rules/`: not present.
- `.github/copilot-instructions.md`: not present.
- If any of these files appear later, treat them as higher-priority instructions.

## Setup Commands

- Install dependencies: `composer install`
- Refresh autoload maps: `composer dump-autoload -o`

## Run Commands

- Run app directly: `php index.php`
- Run built-in dev server: `php -S 127.0.0.1:8000 index.php`

## Test Commands

- Run all tests: `vendor/bin/phpunit`
- Run Unit suite: `vendor/bin/phpunit --testsuite Unit`
- Run Integration suite: `vendor/bin/phpunit --testsuite Integration`
- Run one file: `vendor/bin/phpunit tests/Integration/ReepTest.php`
- Run one method (preferred single-test flow):
  - `vendor/bin/phpunit --filter testReep tests/Integration/ReepTest.php`
  - `vendor/bin/phpunit --filter 'Integration\\ReepTest::testReep'`

## Lint / Static Analysis

- No dedicated linter/static analyzer is configured.
- Keep tooling additions non-invasive unless requested.
- Syntax check one file: `php -l src/Http/Routing/Router.php`
- Optional syntax sweep: `find src tests -name '*.php' -print0 | xargs -0 -n1 php -l`

## Build / CI Flow

- There is no compile step.
- CI-equivalent local flow:
  1. `composer install`
  2. `composer dump-autoload -o`
  3. `vendor/bin/phpunit`

## Core Architecture

- Keep request pipeline intact:
  - `BasicMiddlewareHandler` -> `RouteMiddleware` -> `RouteDispatcher` -> `BasicRequestHandler`.
- Keep method dispatch through `HandlerProvider` + `RequestProviderDispatcher`.
- Keep controllers thin: map input DTO, return payload array.
- Keep output formatting in responders (`HtmlResponder`, `JsonResponder`).
- Keep DTO mapping/validation centralized in `RequestDTOFactory` + `RequestDTOValidator`.

## Code Style Baseline

- Follow local style in touched files.
- Start PHP files with:
  - `<?php`
  - `declare(strict_types=1);`
- Use 4 spaces for indentation; avoid tabs.
- Keep one class/interface/enum per file.
- Prefer small methods and early returns over nested conditionals.

## Imports and Namespaces

- Namespace root is `Basic\\` under `src/`.
- Use imports instead of fully-qualified names in method bodies.
- Keep one `use` import per line.
- Remove unused imports when touching files.
- Keep `use function ...` imports where needed (e.g. `DI\\autowire`).

## Formatting Conventions

- Braces on new line for classes and methods.
- Use trailing commas in multiline arrays/argument lists.
- Keep lines readable; wrap long signatures.
- Avoid broad formatting-only rewrites unless requested.

## Types and Interfaces

- Add explicit parameter/return types where practical.
- Prefer concrete types over `mixed`.
- Use nullable types explicitly (`?Type`) when null is valid.
- Prefer `readonly` for immutable services and DTOs.
- Keep contracts PSR-compatible in HTTP-facing code.

## Naming Conventions

- Classes/interfaces/traits/enums: `PascalCase`.
- Methods: `camelCase`.
- Constants/enum cases: `UPPER_SNAKE_CASE`.
- Local variable nuance:
  - Existing code mixes `snake_case` and `camelCase`.
  - Match prevailing style in the file you edit to avoid noisy diffs.

## Error Handling

- Do not introduce `echo` + `exit` in services/library code.
- Throw typed exceptions for invalid input/state.
- Include actionable messages with parameter + expected/received type.
- Let app boundaries decide rendering/logging behavior.
- Return `null` only where existing contracts explicitly expect nullable outcomes.

## DTO and Validation Rules

- Build DTOs via `fromArray()` factories.
- Keep validation inside `RequestDTOValidator` rule chain.
- New validation rules should:
  - Implement `RequestDTOValidatorRuleInterface`.
  - Stay side-effect free.
  - Call `$next(...)` only when rule passes.
- Keep DTO constructor parameter names aligned with request keys.

## HTTP and Response Rules

- Respect PSR interfaces (`ServerRequestInterface`, `ResponseInterface`).
- JSON responses must set `Content-Type: application/json`.
- HTML responses must set `Content-Type: text/html`.
- Keep content negotiation logic in `ResponderFactory`.

## Dependency Injection Rules

- Register services in bootstrap/provider layers, not controllers.
- Prefer constructor injection.
- Keep container lookups at composition/dispatch boundaries.
- If adding new HTTP methods (e.g. `PUT`), update provider mapping and handler resolution together.

## Testing Guidelines

- Put new tests under `tests/Unit` or `tests/Integration`.
- Use class names ending in `*Test`.
- Use method names starting with `test...`.
- Cover happy path plus at least one failure/edge case.
- Run focused tests first, then full suite.

## Templates and Generated Files

- Keep Latte templates in `resources/templates`.
- Do not commit generated template cache artifacts from `storage/cache/templates`.
- Keep `getTemplate()` values aligned with real template filenames.

## Change Management for Agents

- Prefer small, reviewable patches.
- Avoid broad refactors unless requested.
- If architecture issues are discovered, note them in your response and keep edits scoped.
