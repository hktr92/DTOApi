# Plan: document only property-backed constructor parameters as query parameters

Status: **approved** (Petru, 2026-12-07, "go"). Base: `origin/main` @ `e13c276`.
Branch: `petru.szemereczki/query-params-property-backed`.

## Problem

`src/OpenApi/Schema/QueryParameterFactory.php` (added in #4) turns **every** constructor
parameter of a `#[MapQueryString]` DTO into a query parameter, and only finds the matching
property when the parameter is promoted. Two consequences:

1. **Constructor-only arguments leak into the document.** A DTO that keeps deprecated input
   aliases as plain constructor arguments, normalised into real properties in the constructor,
   gets the aliases documented as first-class parameters. mycm-next's `PageRequest` is the first
   case:

   ```php
   final class PageRequest
   {
       public int $page;
       public int $perPage;

       public function __construct(int $page = 1, int $perPage = 25, ?int $limit = null, ?int $offset = null) { ... }
   }
   ```

   Expected parameters: `page`, `perPage`. Today: `page`, `perPage`, `limit`, `offset`.
2. **Property attributes are lost on non-promoted DTOs.** For `page`/`perPage` above the
   factory never looks at the `public int $page` property, so `#[SerializedName]`,
   `#[DtoApiProperty]` and validator constraints declared on the property are ignored.

## Fix

In `QueryParameterFactory`, for DTO arguments only (`#[MapQueryString]`):

- Document a constructor parameter **only when the class declares a property with the same
  name** (promoted or not). This is the rule mycm-next's MCP schema factory already uses
  (`inputSchemaFor()`: properties that have a matching constructor parameter), so the next plan
  (one engine for body, query and MCP schemas) inherits a single rule.
- Resolve that property for every documented parameter, not only promoted ones: rename
  `promotedProperty()` to `backingProperty()` and drop the `isPromoted()` check. Everything that
  reads the property (wire name, `#[DtoApiProperty]`, constraints) then works for
  non-promoted DTOs too.
- `#[MapQueryParameter]` scalars are unchanged (they have no backing property).

Keep the order: constructor parameter order, as today.

Update the README's query-parameter section with the rule in one sentence.

## Tests (`tests/Unit/OpenApi/OpenApiBuilderParametersTest.php`)

Add one fixture DTO shaped like `PageRequest` (two non-promoted public properties assigned in
the constructor, plus two constructor-only alias arguments), with `#[SerializedName]` and an
`#[Assert\Range]` on one of the properties.

1. Only the two property-backed parameters are documented; the aliases are absent.
2. The `#[SerializedName]` on the non-promoted property sets the wire name.
3. The `Range` on the non-promoted property becomes `minimum`/`maximum`.

All existing tests stay green and unchanged.

## Verification

```sh
podman run --rm -v "$PWD":/app:Z -w /app --entrypoint sh localhost/mycm_php:latest \
  -c 'vendor/bin/phpunit'
```

Baseline at `e13c276`: green (48 tests).

## Out of scope

Body schemas, MCP, anything in mycm-next. The mycm-next pin bump waits for this to merge.
