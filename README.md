# LiquidRazor/DtoApiBundle

> **DTO-first API toolkit for Symfony 7.x / 8.x**  
> Attributes for request/response contracts, automatic validation, safe (de)serialization, streaming (NDJSON/SSE), OpenAPI generation, and Symfony Profiler integration.

---

[![Latest Stable Version](https://poser.pugx.org/liquidrazor/dto-api-bundle/v/stable)](https://packagist.org/packages/liquidrazor/dto-api-bundle)
[![Total Downloads](https://poser.pugx.org/liquidrazor/dto-api-bundle/downloads)](https://packagist.org/packages/liquidrazor/dto-api-bundle)
[![License](https://poser.pugx.org/liquidrazor/dto-api-bundle/license)](LICENCE)

---

## ✨ Features

- **Attributes** for requests, responses, operations, and properties
- **Validation bridge**: property metadata → Symfony constraints (no YAML/XML)
- **Safe request hydration** via events (no fatals, no leaks)
- **Response mapping** with global defaults (422/500)
- **Error handling**: exceptions on `#[DtoApi]` routes → RFC 9457 problem details (`application/problem+json`)
- **Streaming helpers**: NDJSON (`application/x-ndjson`) and SSE (`text/event-stream`)
- **OpenAPI 3.1/3.0.3** generator with Swagger UI + Redoc
- **Profiler panel**: metadata, DTOs, violations, and the actual response used

---

## 🧰 Requirements

- PHP **8.3+**
- Symfony **7.0** or **8.0**
- packages: (already present in composer.json)
  - `ext-json`
  - `symfony/dependency-injection`
  - `symfony/config`
  - `symfony/http-kernel`
  - `symfony/serializer`
  - `symfony/property-access`
  - `symfony/options-resolver`
  - `symfony/validator`
  - `monolog/monolog` 

---

## 📦 Install

```bash
composer require liquidrazor/dto-api-bundle
```

Enable the bundle (if Flex doesn’t auto-register):

config/bundles.php

```php 
return [
    ...
    LiquidRazor\DtoApiBundle\LiquidRazorDtoApiBundle::class => ['all' => true],
];
```

## ⚙️ Configuration

### Responses

```yaml
# config/packages/liquidrazor_dto_api.yaml
liquidrazor_dto_api:
  normalizer_priority: 10
  strict_types: true
  openapi_version: '3.1.0'   # or '3.0.3' for Redoc OSS compatibility
  operation_id: route_name    # or method_path — see "Query parameters and wire names"
  default_responses:
    422:
        class: LiquidRazor\DtoApiBundle\Response\ValidationErrorResponse
        description: 'Validation error'
    500:
        class: LiquidRazor\DtoApiBundle\Response\ErrorResponse
        description: 'Server error'
```

These two classes document the runtime error shape: every error on a `#[DtoApi]`
route is rendered as an RFC 9457 problem (`application/problem+json`). When
`default_responses` is left empty the bundle falls back to exactly these two
entries, and entries using either class get `contentType:
application/problem+json` automatically unless you pin one yourself.

Edit the file and set up any custom response classes (and|or descriptions)

This is the default configuration and should be there if flex auto-registered the bundle. Otherwise it's probably missing and should be added.

### Routes

add the following to your routes.yaml (if not already added by symfony flex)

```yaml
# config/routes/liquidrazor_dto_api.yaml
liquidrazor_dto_api:
  resource: '@LiquidRazorDtoApiBundle/Resources/config/routes.php'

```

You now get:

- `/_schema/openapi.json` — OpenAPI spec
- `/_docs/swagger` — Swagger UI
- `/_docs/redoc` — Redoc UI

## 🚀 Usage Guides

### 1. Request DTO

```php
use LiquidRazor\DtoApiBundle\Lib\Attributes\{DtoApiRequest, DtoApiProperty};

#[DtoApiRequest(name: 'UserInput')]
final readonly class UserInputDto
{
    public function __construct(
        #[DtoApiProperty(type: 'string', required: true, minLength: 3)]
        public ?string $name = null,

        #[DtoApiProperty(type: 'integer', required: true, minimum: 18, maximum: 100)]
        public ?int $age = null,
    ) {}
}
```
Validation is automatic — missing/invalid fields trigger a 422 ValidationErrorResponse (unless you override the default response).


### 2. Response DTO

```php
use LiquidRazor\DtoApiBundle\Lib\Attributes\{DtoApiResponse, DtoApiProperty};

#[DtoApiResponse(status: 200, description: 'User created')]
final readonly class UserResponse
{
    public function __construct(
        #[DtoApiProperty(type: 'string')] public string $id,
        #[DtoApiProperty(type: 'string')] public string $name,
    ) {}
}
```

### 3. Controller

```php
use LiquidRazor\DtoApiBundle\Lib\Attributes\{DtoApi, DtoApiOperation};
use Symfony\Component\Routing\Attribute\Route;

#[DtoApi]
final class UserController
{
    #[DtoApiOperation(
        summary: 'Create user',
        description: 'Accepts a UserInputDto and returns a UserResponse',
        request: UserInputDto::class,
        response: [UserResponse::class] // 422/500 added by defaults
    )]
    #[Route('/users', methods: ['POST'])]
    public function create(UserInputDto $request): UserResponse
    {
        return new UserResponse(id: uniqid(), name: $request->name);
    }
}
```

### 4. Query parameters and wire names

Every query-string input of a `#[DtoApiOperation]` is documented in the OpenAPI
document — one `parameters` entry per input:

- `#[MapQueryString] MyQueryDto $q` — one parameter per constructor parameter of
  the DTO that has a class property of the same name, promoted or declared;
  constructor-only arguments are not documented. Several `#[MapQueryString]`
  arguments merge; on a name clash the later argument wins.
- `#[MapQueryParameter] int $page = 1` — one parameter for the scalar argument.
  The attribute's `name:` overrides the argument name
  (`#[MapQueryParameter(name: 'q')] ?string $search` → parameter `q`).

Wire-name precedence (the name the serializer accepts): `#[SerializedName]` on
the backing property or the constructor parameter, then
`#[DtoApiProperty(serializedName:)]`, then `#[DtoApiProperty(name:)]`, then the
PHP name. A query parameter that collides with a `{path}` placeholder is
dropped in favour of the path parameter.

Types map to JSON Schema (`int` → `integer`, `float` → `number`, `bool` →
`boolean`, `array` → `array` with `items`, backed enums → backing type with
`enum`); nullable types use the OpenAPI 3.1 union form `type: [<type>, "null"]`.
Defaults, `#[DtoApiProperty(required:)]`, `itemsType`, `description` and
`example` are honoured. Symfony validator attributes on the property and the
constructor parameter become schema keywords, combined to the tightest bound
when several apply:

| Constraint | Schema keyword |
|---|---|
| `Length(min, max)` | `minLength`, `maxLength` |
| `Range(min, max)`, `GreaterThanOrEqual`, `LessThanOrEqual` | `minimum`, `maximum` |
| `Positive` / `PositiveOrZero` | `minimum: 1` / `minimum: 0` |
| `GreaterThan` / `LessThan` | `exclusiveMinimum` / `exclusiveMaximum` (3.1 numeric form) |
| `Count(min, max)` | `minItems`, `maxItems` |
| `Choice(choices: [...])` | `enum` (unless a backed enum already supplied one) |

Bounds that are not plain numbers (property paths, expressions) and attributes
that fail to instantiate are skipped.

`#[SerializedName]` also applies to request and response bodies: the schema
property name uses `#[DtoApiProperty(serializedName:)]`, then
`#[SerializedName]`, then `#[DtoApiProperty(name:)]`, then the PHP name.

#### operationId style

`liquidrazor_dto_api.operation_id` chooses how operationIds are generated:

- `route_name` (default): the Symfony route name, plus a `_{method}` suffix on
  multi-method routes.
- `method_path`: `{method}_{path}` — `GET /api/incidents/{id}/actions` →
  `get_api_incidents_id_actions`. Matches `^[a-zA-Z0-9_-]+$`, so operations are
  usable as LLM tool names. Unique by construction.

### 5. Error Handling

Every exception thrown on a `#[DtoApi]` route is rendered as an RFC 9457 problem
(`application/problem+json`) by the bundle's `ExceptionSubscriber`:

```json
{
  "type": "about:blank",
  "title": "Not Found",
  "status": 404,
  "detail": "Thing 7 not found",
  "instance": "/things/7"
}
```

- Scope: requests stamped with `_dtoapi.meta`, or a resolved `#[DtoApi]`
  controller (covers pre-controller exceptions like firewall denials). Every
  other request is left untouched for Symfony to handle.
- Validation failures render Symfony's native shape: `type:
  https://symfony.com/errors/validation`, `title: Validation Failed`, plus
  `violations: [{propertyPath, title, template, parameters, type?}]`. An invalid
  request DTO is a 422; a malformed body is a 400 whose detail never leaks
  serializer internals.
- Headers carried by `HttpExceptionInterface` (`Allow`, `Retry-After`,
  `WWW-Authenticate`, ...) are kept on the response.
- Only 5xx is logged, at `critical` with the throwable under the `exception` key.
- With `kernel.debug` on, `class` and `trace` are added and `detail` carries the
  real exception message; production never exposes it for 5xx.

### 6. Streaming

#### 6.1  NDJSON
```php
#[DtoApiOperation(summary: 'NDJSON counter')]
#[DtoApiResponse(status: 200, stream: true, contentType: 'application/x-ndjson')]
#[Route('/stream/ndjson', methods: ['GET'])]
public function streamNdjson(): iterable
{
    for ($i=1; $i<=5; $i++) {
        yield ['i' => $i, 'ts' => (new \DateTimeImmutable())->format(DATE_ATOM)];
        usleep(200_000);
    }
}
```
#### 6.2  SSE
```php
use LiquidRazor\DtoApiBundle\Lib\Streaming\SseEvent;

#[DtoApiOperation(summary: 'SSE clock')]
#[DtoApiResponse(status: 200, stream: true, contentType: 'text/event-stream')]
#[Route('/stream/sse', methods: ['GET'])]
public function sseClock(): iterable
{
    for ($i=0; $i<5; $i++) {
        yield new SseEvent(['now' => date(DATE_ATOM)], 'tick', (string)$i, 3000);
        sleep(1);
    }
}
```

### 7. Profiler

Symfony Profiler panel shows:

Operation metadata (summary, request/response DTOs)

Request violations (422 errors)

Which response mapping was actually used.


## 🧩 Extensibility

- Custom constraints: tag dtoapi.constraint_contributor to translate custom hints into Symfony constraints
- Global defaults: override liquidrazor_dto_api.default_responses
- OpenAPI hooks: extend components, security, servers, parameters

## 📍 Known limitations
- Very strict CSP may require self-hosting Swagger/Redoc assets instead of using CDNs

## 📝 License

MIT

## 🙌 Credits

Built by LiquidRazor with help from Symfony’s excellent components.