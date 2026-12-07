# Plan: RFC 9457 problem details from one exception subscriber

Status: **approved** (Petru, 2026-12-07). Base: `origin/main` @ `68ce66c`.
Branch: `petru.szemereczki/rfc9457-problem-details`.

## Goal

Every error raised on a `#[DtoApi]` route is rendered as an RFC 9457 problem
(`application/problem+json`) by **one** producer: the bundle's
`ExceptionSubscriber`. The change must be upstreamable to `LiquidRazor/DTOApi`, so it
stays generic (no consumer-specific behaviour).

The first consumer, mycm-next, carries its own `DtoApiExceptionSubscriber` that works
around the bundle's bugs. That code moves here, and mycm-next deletes its copy in a
follow-up (see "Follow-up in mycm-next", not part of this work).

## What is wrong today

`src/EventSubscriber/ExceptionSubscriber.php` (priority 50):

1. **Global scope.** It handles every exception in the application, including Twig
   pages and the web profiler, not just `#[DtoApi]` routes.
2. **No violations.** A `ValidationFailedException` (thrown by Symfony's
   `#[MapRequestPayload]` / `#[MapQueryString]` wrapped in an HttpException, or thrown
   bare) is rendered as a generic error without `violations`.
3. **Headers dropped.** `HttpExceptionInterface::getHeaders()` (`Allow`, `Retry-After`,
   `WWW-Authenticate`, ...) never reach the response.
4. **Noisy, traceless logging.** Every exception, including each 404, is logged at
   `error`, and the log context carries the class name as a string instead of the
   exception, so the stack trace is lost. Because `setResponse()` stops propagation,
   Symfony's `ErrorListener` never logs it either.
5. **Body truncated by the mapping DTO.** It denormalizes the payload into the operation's
   error mapping class. The default `ErrorResponse` only has `message`, so clients get
   `{"message": ...}` and lose `status`, `detail`, and the rest.
6. **Not RFC 9457.** `type` is free text (`"Internal server error"`) or an
   httpstatuses.com link, `message` duplicates `detail`, and the content type is
   `application/json`.

`src/EventSubscriber/RequestDtoSubscriber.php` (`onController`, lines ~118-131) does not
throw on invalid or malformed request DTOs. It swaps in its own controller that returns a
hand-built `JsonResponse` (`buildValidationErrorPayload()`, `buildRequestErrorPayload()`),
so these 400/422s bypass `ExceptionSubscriber` entirely and use a third shape
(`violations: [{property, message}]`).

`src/Response/ErrorResponse.php` documents only `message` (and carries a leftover
`#[DtoApiResponse(name: 'testA', description: 'initial test ...')]`), so the OpenAPI
error schema disagrees with the runtime body.

`DtoApiExtension::load()` falls back to `422`/`500` defaults with `??`, but the config
tree always yields an array for `default_responses`, so the fallback never applies.

## Design

Render with Symfony's own `ProblemNormalizer` (`symfony/serializer`) on a
`FlattenException` (`symfony/error-handler`, already required through `http-kernel`).
Do not hand-roll a payload. The framework serializer already registers
`ProblemNormalizer` and `ConstraintViolationListNormalizer`.

### Response body

| Case | `type` | `title` | `status` | `detail` | extras |
|---|---|---|---|---|---|
| Validation failure | `https://symfony.com/errors/validation` (native) | `Validation Failed` (native) | from the exception (422 by default) | native: `"path: message"` lines | `violations` (native shape, below) |
| Other 4xx | `about:blank` | HTTP status text (`Response::$statusTexts`) | the status | the exception message, or the status text when it is empty | — |
| 5xx | `about:blank` | HTTP status text | the status | status text; the exception message only in debug | — |

- Every problem carries `instance` = the request URI.
- Debug (`%kernel.debug%`, the existing `$debug` constructor argument) keeps Symfony's
  native behaviour: `ProblemNormalizer` adds `class` and `trace`. Production never does.
- `violations` items are Symfony's native shape:
  `{propertyPath, title, template, parameters, type?}`. Do not add `property` or
  `message` aliases.
- Drop the `message` and `errors` keys. Drop the debug `errors` hint (the debug `class`
  and `trace` replace it).
- Response header `Content-Type: application/problem+json`. Keep every header from an
  `HttpExceptionInterface`.

### `ExceptionSubscriber`

- **Scope:** act only when `_dtoapi.meta` is set on the request, or the resolved
  `_controller` class (string `Class::method`, invokable `Class`, `[object|class, method]`,
  or object) has the `#[DtoApi]` attribute. The attribute check covers exceptions thrown
  before `kernel.controller`, such as firewall denials. Otherwise return without touching
  the event.
- **Validation:** find a `ValidationFailedException` anywhere in the previous-chain.
  `ProblemNormalizer` only renders violations when the outer exception is an
  `HttpExceptionInterface` whose **direct** previous is the `ValidationFailedException`,
  so re-wrap when needed: keep the outer HttpException's status, message, and headers;
  if the outer is not an HttpException, wrap it as `UnprocessableEntityHttpException`.
- **Status:** keep the existing `resolveStatusCode()` (HttpException status, FQCN
  `is_a()` checks for `AccessDeniedException` → 403 and `AuthenticationException` → 401,
  otherwise 500). Keep the bundle free of a hard `symfony/security-core` dependency.
- **Logging:** log only `status >= 500`, at `critical`, with the original throwable under
  the `exception` key, plus method and URI. Don't log 4xx.
- **Delete** the denormalize-into-mapping-class path and `pickMappingForStatus()`. Still
  set `_dtoapi.response_selected` (the profiler collector reads it) with
  `contentType: application/problem+json`, `class: null`, `source: 'exception'`.
- Inject `NormalizerInterface` instead of `SerializerInterface`.
- Keep priority 50.

### `RequestDtoSubscriber`

- Keep setting `_dtoapi.request_invalid`, `_dtoapi.request_violations` and
  `_dtoapi.request_error` (the profiler collector reads them).
- Instead of `setController(...)`:
  - invalid DTO → throw `UnprocessableEntityHttpException('', new ValidationFailedException($dto, $violations))`,
    passing the original `ConstraintViolationList`;
  - hydration error → throw `BadRequestHttpException('Malformed request body.', $e)` (keep
    the original throwable as previous; never put its message in `detail`, because it can
    leak serializer internals).
- Delete `buildValidationErrorPayload()`, `buildRequestErrorPayload()` and
  `selectResponseMapping()`, and any imports left unused.

### OpenAPI documentation DTOs

- `ErrorResponse`: `type`, `title`, `status`, `detail`, `instance`. Replace the `testA`
  attribute with a real name and description.
- `ValidationErrorResponse`: the same fields plus `violations` (`itemsRef: Violation`).
- `Violation`: `propertyPath`, `title`, `template`, `parameters` (object), `type`
  (nullable).
- `DtoApiExtension`: use the documented fallback (`422` → `ValidationErrorResponse`, `500`
  → `ErrorResponse`) when `default_responses` is empty, and give default responses whose
  class is one of these two DTOs `contentType: application/problem+json` when none is
  configured. Check that `OpenApiBuilder` then emits `application/problem+json` for them.

### README

Update "Error handling" (feature list line ~20 and section "4. Error Handling" ~161) and
the default-responses example (~72) to describe the problem+json behaviour, the scope
rule, and that only 5xx is logged.

## Tests (PHPUnit, `tests/Unit/EventSubscriber/`)

Build a real `Serializer` with `ProblemNormalizer` and `ConstraintViolationListNormalizer`,
and a `NullLogger` or test logger. One test per behaviour:

1. A non-DtoApi request (no `_dtoapi.meta`, a controller without `#[DtoApi]`) is ignored:
   no response set.
2. A `#[DtoApi]` controller without `_dtoapi.meta` (a firewall-time exception) is handled.
3. `NotFoundHttpException('Thing 7 not found')` → 404, `type: about:blank`,
   `title: Not Found`, `detail: Thing 7 not found`, `instance`, problem+json content type.
4. `HttpException(422, '', ValidationFailedException)` → native violations, native
   validation `type` and `title`.
5. A `ValidationFailedException` two levels deep, and thrown bare, still yields
   `violations` (422 when bare).
6. `MethodNotAllowedHttpException(['GET'])` keeps its `Allow` header.
7. `RuntimeException` → 500, the message is not in the body when debug is off, and
   `critical` is logged with the throwable. A 404 logs nothing.
8. Debug on → `class` and `trace` present; debug off → absent.
9. FQCN status mapping for `AccessDeniedException` → 403 and `AuthenticationException` → 401
   (needs `symfony/security-core` as a `require-dev` only; skip if you prefer to stub
   classes in `tests/Fixtures`).
10. `RequestDtoSubscriber`: an invalid request DTO throws `UnprocessableEntityHttpException`
    wrapping `ValidationFailedException`. A malformed body throws `BadRequestHttpException`
    whose message doesn't contain the serializer error.

Reuse `tests/Fixtures/` for controllers; add one `#[DtoApi]` and one plain controller if
none fit.

## Verification

Host PHP is not installed. Run inside the mycm-next PHP image:

```sh
podman run --rm -v "$PWD":/app:Z -w /app --entrypoint sh localhost/mycm_php:latest \
  -c 'vendor/bin/phpunit'
```

Baseline at `68ce66c`: green. After the change: green, and the new tests above pass.
If `composer require --dev symfony/security-core` is needed, run composer in the same
image and commit `composer.json` and `composer.lock`.

## Out of scope

- Custom problem `type` URIs per error kind (later, if consumers need them).
- Any consumer code (mycm-next).
- Tagging a release.

## Follow-up in mycm-next (separate session, after this merges)

Bump the fork pin in `composer.json`/`composer.lock`. Delete
`src/EventSubscriber/DtoApiExceptionSubscriber.php`. Make `SecurityExceptionSubscriber`
throw HttpExceptions (it keeps the anonymous-denied → 401 and `SignedUriException` → 403
rules) instead of returning `{error: ...}`. Add `contentType: application/problem+json` to
`config/packages/liquidrazor_dto_api.yaml`. Move the ~38 test files asserting
`message`/`errors`/`error`/`property` to the new shape, keeping every assertion. Add a contract test
that all `#[DtoApi]` 4xx/5xx are problem+json. The 43 inline `JsonResponse` error sites in
controllers move later, module by module.
