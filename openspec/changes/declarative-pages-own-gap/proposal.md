# Pages with a one-off widget gap are manifest config

## Why

Ruben decided on 29 Dec 2026 that every page in every Conduction app becomes
manifest config over shared nc-vue page types and widgets. Two filinq pages are
still hand-written `type: "custom"` views: `EntitySearch` on `/entity-search`
and `Versions` on `/versions`. Story ConductionNL/filinq#3432.

## What changes

- `EntitySearch` becomes a `type: "index"` page over nc-vue's `endpoint`
  source, reading filinq's own `GET api/entity-search`. The search box sends the
  term as `query`, and `type` and `category` narrow the list. A refused read
  (403) says so instead of showing an empty list.
- A new `EntitySearchDetail` page on `/entity-search/:id` is a `type: "detail"`
  page over the same source (`GET api/entity-search/{uuid}`), with one section
  widget, `EntityOccurrences`, that lists where the value occurs. Readable
  documents are a table; unreadable ones stay a count.
- The `EntitySearch` component is deleted. The audit thought the endpoint
  source was missing for this page, but nc-vue already has it, so this part
  needs no nc-vue change.
- `Versions` follows in a later commit on this branch: it needs a file-versions
  source in nc-vue, because filinq's version routes take the file id in the path.

## Out of scope

The gate, the processing log and the organisation scope stay in
`EntitySearchController` and are unchanged.
