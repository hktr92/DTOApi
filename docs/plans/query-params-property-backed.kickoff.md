# Devin kickoff: property-backed query parameters (DTOApi fork)

Implement `docs/plans/query-params-property-backed.md` in this repository. Read it in full
before editing. It is approved; don't redesign it. If something in it is wrong or impossible,
stop and say so instead of improvising.

## Pinned state: verify before editing, stop if it differs

- Repository: `~/@LiquidRazor/DTOApi` (remote `origin` = `git@github.com:hktr92/DTOApi.git`).
- Branch: `petru.szemereczki/query-params-property-backed`, with no upstream set yet.
- HEAD: the commit that adds this plan, directly on top of `origin/main` @ `e13c276`.
- Working tree clean.

## Rules

- Work only in this repository.
- Never push to `main`, never force-push, never merge. Push with
  `git push -u origin petru.szemereczki/query-params-property-backed`.
- One commit for the fix and its tests, one for the README line.
- Host PHP is not installed. Run everything in the PHP image:
  `podman run --rm -v "$PWD":/app:Z -w /app --entrypoint sh localhost/mycm_php:latest -c '<cmd>'`.
- Existing tests stay green and unchanged.

## Done means

1. Fix and the three plan tests in place, `vendor/bin/phpunit` green.
2. Branch pushed, **draft** PR against `hktr92/DTOApi` `main`. Leave it in draft.
3. The PR body says what changed and confirms no existing assertion changed.
