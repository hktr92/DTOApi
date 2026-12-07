# Plan: native query parameters, `#[SerializedName]`, and configurable operationIds

Status: **approved** (Petru, 2026-12-07). Base: `origin/main` @ `3f925e5`.
Branch: `petru.szemereczki/openapi-query-params-operation-ids`.

## Goal

The OpenAPI document produced by `OpenApiBuilder` describes every query-string input a
`#[DtoApiOperation]` accepts, uses the wire names the serializer uses, and lets the consumer
choose the `operationId` style. The change must be upstreamable to `LiquidRazor/DTOApi`, so it
stays generic.

The first consumer, mycm-next, post-processes the document with two classes that this work
makes redundant: `QueryParameterInjector` (query parameters) and `OperationIdUniquifier`
(`{method}_{path}` operationIds, which the Evo connector uses as tool names). mycm-next deletes
both in a follow-up (see "Follow-up in mycm-next", not part of this work).

## What is wrong today

`src/OpenApi/OpenApiBuilder.php`:

1. **One query DTO only.** `queryParameters()` returns after the first `#[MapQueryString]`
   argument. A method that binds two (e.g. a filter DTO plus a paging DTO) loses the second.
2. **No `#[MapQueryParameter]`.** Scalar query arguments
   (`#[MapQueryParameter] int $page = 1`, `#[MapQueryParameter(name: 'q')] ?string $search`)
   are not documented at all.
3. **No `#[SerializedName]`.** Query parameters use the PHP constructor parameter name. A DTO
   with `#[SerializedName('per_page')] public int $perPage` is documented as `perPage` although
   the serializer only accepts `per_page`.
   Request bodies (`Schema/DtoSchemaFactory::build()`) honour only
   `#[DtoApiProperty(serializedName:)]`, not Symfony's `#[SerializedName]` attribute.
4. **No validation constraints.** Query parameter schemas carry no `minimum`/`maxLength`/...,
   so `#[Assert\Range(min: 1, max: 1000)] int $perPage` shows as an unbounded integer.
5. **Wrong `required` for an explicit `#[DtoApiProperty(required: ...)]`.** It is ignored for
   query parameters.
6. **Fixed operationId style.** operationId is always the route name
   (`api.incidents.list`). Consumers that turn operations into LLM tools need
   `^[a-zA-Z0-9_-]+$` names. mycm-next's connector tools are already named
   `{method}_{path}` (`get_api_incidents`) and must keep those names.

## Design

### Query parameters (`OpenApiBuilder`)

Collect query parameters from **every** argument of the controller method, in declaration order:

- `#[MapQueryString] Dto $x`: one parameter per constructor parameter of `Dto` (current
  behaviour). With several `#[MapQueryString]` arguments, merge them; on a name clash the later
  argument wins (same as mycm-next's injector).
- `#[MapQueryParameter] T $x`: one parameter. Name = the attribute's `name` when set, otherwise
  the argument name.

Per parameter:

| Field | Rule |
|---|---|
| `name` | DTO: `#[SerializedName]` on the promoted property or the constructor parameter, else `#[DtoApiProperty(serializedName:)]`, else `#[DtoApiProperty(name:)]`, else the PHP name. Scalar: as above. |
| `in` | `query` |
| `required` | `#[DtoApiProperty(required:)]` when set; otherwise neither nullable nor defaulted (current rule). |
| `schema.type` | `int`→`integer`, `float`→`number`, `bool`→`boolean`, `array`→`array` with `items: {type: string}`, backed enum → backing type with `enum` (current), anything else `string`. Nullable types use the OpenAPI 3.1 form `type: [<type>, "null"]`, never `nullable: true`. |
| `schema.default` | Constructor or argument default (current rule: enums by value, `null` and arrays omitted). |
| `schema.items` | For `array`: `#[DtoApiProperty(itemsType:)]` when set, else `string`. |
| constraints | From Symfony validator attributes on the property and the constructor parameter (see below). |
| `description`, `example` | From `#[DtoApiProperty]` when set. |

Constraint mapping (combine several attributes by taking the tightest bound):

| Attribute | Schema keyword |
|---|---|
| `Length(min, max)` | `minLength`, `maxLength` |
| `Range(min, max)`, `GreaterThanOrEqual`, `LessThanOrEqual` | `minimum`, `maximum` |
| `Positive` / `PositiveOrZero` | `minimum: 1` / `minimum: 0` |
| `GreaterThan` / `LessThan` | `exclusiveMinimum` / `exclusiveMaximum` (3.1 numeric form) |
| `Count(min, max)` | `minItems`, `maxItems` |
| `Choice(choices: [...])` | `enum` (only when no backed enum already supplied one) |

Skip any constraint whose bound is not a plain int/float (property paths, expressions), and any
attribute whose class does not exist or fails to instantiate.

Put the per-parameter logic in **one** new class, `src/OpenApi/Schema/QueryParameterFactory.php`
(constructor-parameter based, no `#[DtoApiProperty]` required), injected into `OpenApiBuilder`.
Delete the builder's private `queryParametersForDto()`, `queryParameterSchema()` and
`enumSchema()` once the factory replaces them. Don't touch `DtoSchemaFactory` apart from the
`#[SerializedName]` fix below. A later plan unifies the schema engines (body, query, MCP), so keep
the factory self-contained and free of `OpenApiBuilder` internals.

Path parameters: unchanged. When a query parameter has the same name as a path placeholder, keep
the path parameter and drop the query one (current de-duplication).

### `#[SerializedName]` in request and response bodies (`Schema/DtoSchemaFactory`)

Wire name precedence becomes: `#[DtoApiProperty(serializedName:)]`, then Symfony's
`#[SerializedName]` on the property, then `#[DtoApiProperty(name:)]`, then the PHP name. Only the
name changes; which properties are documented stays the same (still only `#[DtoApiProperty]`
properties).

### operationId style (configuration)

New bundle option:

```yaml
liquidrazor_dto_api:
    operation_id: route_name   # route_name (default) | method_path
```

- `route_name`: current behaviour, unchanged, including the `_{method}` suffix for multi-method
  routes. The default, so upstream users see no change.
- `method_path`: `{method}_{path}`, lowercase method, the OpenAPI path with every run of
  non-alphanumerics replaced by `_` and leading/trailing `_` trimmed:
  `GET /api/incidents/{id}/actions` → `get_api_incidents_id_actions`. This is exactly the
  algorithm of mycm-next's `OperationIdUniquifier::buildOperationId()`, so connector tool names
  stay byte-identical. Unique by construction: one operation per (method, path).

Use an `enumNode` in `Configuration`, pass it to `OpenApiBuilder` as a constructor argument from
`DtoApiExtension` (default `route_name`), and keep `OpenApiBuilder` usable without it (default
argument value) so existing direct constructions in tests keep working.

### README

Document: query parameter sources (`#[MapQueryString]`, `#[MapQueryParameter]`), the wire-name
precedence, the constraint mapping table, and the `operation_id` option.

## Tests (PHPUnit, `tests/Unit/OpenApi/`)

Extend `OpenApiBuilderParametersTest` and `OpenApiBuilderOperationIdTest`. Add fixtures to
`tests/Fixtures/` as needed (a second query DTO, a controller with `#[MapQueryParameter]`
arguments, a DTO with `#[SerializedName]` and constraints). One test per behaviour:

1. Two `#[MapQueryString]` DTOs on one method: both sets of parameters, later wins on a clash.
2. `#[MapQueryParameter] int $page = 1`: `{name: page, in: query, required: false, schema: {type: integer, default: 1}}`.
3. `#[MapQueryParameter(name: 'q')] ?string $search`: parameter named `q`, `type: [string, "null"]`, not required.
4. `#[SerializedName('per_page')]` on a query DTO property: parameter named `per_page`.
5. `#[SerializedName]` on a body DTO property with `#[DtoApiProperty]`: schema property uses the serialized name; `#[DtoApiProperty(serializedName:)]` still wins over it.
6. Constraints: `Range(min: 1, max: 1000)` → `minimum`/`maximum`; `Length(max: 255)` → `maxLength`; `Positive` → `minimum: 1`; `GreaterThan(0)` → `exclusiveMinimum: 0`; `Count(max: 50)` on an array → `maxItems`; `Choice(['a','b'])` → `enum`; two bounds combine to the tightest.
7. `#[DtoApiProperty(required: true)]` on a defaulted query property: `required: true`.
8. A query parameter named like a path placeholder: only the path parameter remains.
9. `operation_id: method_path`: `GET /things/{id}` → `get_things_id`; a multi-method route yields `get_…` and `post_…`; default config keeps the route name (existing tests stay green).
10. `DtoApiExtension`: `operation_id` defaults to `route_name`, accepts `method_path`, rejects anything else.

Existing tests: keep them all. The only assertion allowed to change is the nullable query
parameter form (`nullable: true` → `type: [x, "null"]`), if an existing test pins the old form.
Say so in the PR if it does.

## Verification

Host PHP is not installed. Run inside the mycm-next PHP image:

```sh
podman run --rm -v "$PWD":/app:Z -w /app --entrypoint sh localhost/mycm_php:latest \
  -c 'vendor/bin/phpunit'
```

Baseline at `3f925e5`: green. After the change: green, with the tests above.

## Out of scope

- Unifying the body, query and MCP schema engines, and moving `#[McpDto]` into the bundle (next plan).
- Request-body schemas for DTOs without `#[DtoApiProperty]`.
- Any OpenAPI 3.0 output or downgrade.
- Any consumer code (mycm-next). Tagging a release.

## Follow-up in mycm-next (separate session, after this merges)

- Bump the fork pin. Set `operation_id: method_path` in `config/packages/liquidrazor_dto_api.yaml`.
- Delete `OperationIdUniquifier`, `QueryParameterInjector`, `PathParameterInjector` (already
  redundant) and the dead `OpenApiDowngrader`. Keep `src/Service/OpenApi/DtoSchemaFactory`
  (MCP still uses it until the engine plan lands).
- Mark `OpenApiModuleFilter` `@deprecated`: removed together with the admin-endpoint cleanup.
- `/_schema/openapi-3.0-unrestricted.json`: permanent redirect (301) to `/_schema/openapi.json`.
  `/_schema/openapi-3.0.json`: keeps serving the filtered document until the filter is removed,
  then redirects in that same change.
- Snapshot check: connector tool names (operationIds) unchanged; the connector document's
  parameters differ only by the 3.1 nullable form, `exclusiveMinimum`/`exclusiveMaximum`,
  `Choice` enums and `required` fixes listed above.
