# Devin kickoff: native query parameters and operationId style (DTOApi fork)

Implement `docs/plans/openapi-query-params-operation-ids.md` in this repository. Read it in full
before editing. It is approved; don't redesign it. If something in it is wrong or impossible,
stop and say so instead of improvising.

## Pinned state: verify before editing, stop if it differs

- Repository: `~/@LiquidRazor/DTOApi` (remote `origin` = `git@github.com:hktr92/DTOApi.git`).
- Branch: `petru.szemereczki/openapi-query-params-operation-ids`, with no upstream set yet.
- HEAD: the commit that adds this plan, directly on top of `origin/main` @ `3f925e5`.
- Working tree clean.

## Rules

- Work only in this repository. Don't touch mycm-next or any other checkout.
- Never push to `main`, never force-push, never merge. Only a human merges. Push with
  `git push -u origin petru.szemereczki/openapi-query-params-operation-ids`.
- Small commits, one concern each (query parameter factory + builder, `#[SerializedName]` in
  bodies, operationId option, README; tests ride with the code they cover).
- Host PHP is not installed. Run everything in the PHP image:
  `podman run --rm -v "$PWD":/app:Z -w /app --entrypoint sh localhost/mycm_php:latest -c '<cmd>'`.
- The suite is green at `3f925e5`. It must be green when you finish, with the plan's tests
  added. Don't delete or weaken existing tests; change an assertion only where the plan allows
  it, and say which in the PR.

## Done means

1. Every plan section implemented, plan tests added, `vendor/bin/phpunit` green.
2. Branch pushed to `origin`, and a **draft** PR opened against `hktr92/DTOApi` `main`. Leave it in draft.
3. The PR body lists: each of the six problems and where it is fixed, every changed assertion,
   and anything you couldn't do.
