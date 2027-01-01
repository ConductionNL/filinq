# Declarative pages, group 1 and 2: the endpoint index and detail pages

## Why

Five Filinq pages (Shared links, Dossiers, Dossier detail, Contract detail, Publications) are hand-written views. Every page of every Conduction app becomes manifest config over shared widgets (decision of 29 Dec 2026), so they share the fleet's header, actions, tabs and cards.

## What changes (this slice: Shared links)

- `SharedLinks` is a manifest `type: "index"` page over the endpoint source `GET api/shares`. Take back is a row action that DELETEs `api/shares/{id}`.
- `GET api/shares` is new: it lists the links the user made, or every link for an admin, with `what` and `mayTakeBack` worked out on the server. Until now the page filtered on the user in the browser.
- `SharedLinksIndex.vue`, its registry entry and its service helpers are removed.
- `@conduction/nextcloud-vue` goes to `2.313.0-dev.50`, which carries the endpoint index and the api-call row action.

The other four pages follow in later slices of the same story.
