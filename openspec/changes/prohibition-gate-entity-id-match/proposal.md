# Prohibition gate accepts an entity named by its id

## Why
A request that names a prohibited person by a different spelling is refused by the gate even when the caller names the right entity. Ruben decided on 27 Dec 2026: `entities[]` carries `entityId`, an id covers a match only when the file's relations hold it, and the anonymiser redacts every recorded occurrence in the same change.

## What changes
- `ProhibitionGateService` counts a request entity's `entityId` as covering the match with that id.
- `EntityIdExpander` replaces an id-only entry by one entry per occurrence the entity relations record for the file, before the gate and the redaction run, so a covered match is never left in the output.
- An id the file holds no relation for expands to nothing and covers nothing.

## Impact
Request schema: `entities[].entityId` (integer). Text matching is unchanged.
