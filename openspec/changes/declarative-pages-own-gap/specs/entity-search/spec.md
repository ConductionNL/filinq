## ADDED Requirements

### Requirement: Entity search is manifest configuration

The entity search page (`/entity-search`) SHALL be a `type: "index"` page over
the `endpoint` source reading `GET api/entity-search`, with the search term sent
as `query` and `type` and `category` as filters. The page SHALL send no
search until a value, a type or a category is chosen, because the API refuses
an empty search. A row SHALL open
`/entity-search/{uuid}`, a `type: "detail"` page over `GET
api/entity-search/{uuid}` that mounts the `EntityOccurrences` section. That
section SHALL list the readable documents with their dossier, anonymisation
state, risk and confidence, SHALL show the unreadable documents only as a count,
and SHALL name the other occurrences per kind. No `type: "custom"` page SHALL
remain for entity search.

#### Scenario: A permitted user searches a value
@e2e exclude the endpoint source and the detail page are nc-vue's own, covered there; tests/vitest/entitySearch.spec.js covers the section's rows
- GIVEN a user in `entity_search.allowed_groups`
- WHEN they search "Jansen" on the entity search page
- THEN the list shows the matching entities with value, type, category and occurrences

#### Scenario: Opening an entity shows where it occurs
@e2e exclude covered by tests/vitest/entitySearch.spec.js
- GIVEN an entity that occurs in two readable documents and one unreadable one
- WHEN the user opens it
- THEN the detail page lists the two documents and says "Documents you have no access to: 1"

#### Scenario: A user outside the gate is refused
@e2e exclude the controller's refusal is covered by the PHP unit tests of EntitySearchController
- GIVEN a user outside the gate
- WHEN they open the entity search page directly
- THEN the page says "You may not search detected entities." instead of an empty list

#### Scenario: The page waits for a search value
@e2e exclude nc-vue's endpointSourceRequiresInput.spec.js covers the wait; tests/vitest/entitySearch.spec.js asserts the page sets it
- GIVEN a permitted user
- WHEN they open the entity search page without typing a value or choosing a filter
- THEN no search is sent and the page says "No entity found. Type a value, or pick a type or category."
