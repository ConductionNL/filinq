# Declarative pages, mixed: email ingestion, intake, classification, signing request form

## Why

Four Filinq pages (Email ingestion, Intake, Classification suggestions, New signing request) are hand-written views. Every page of every Conduction app becomes manifest config over shared widgets (decision of 29 Dec 2026), so they share the fleet's header, actions, tabs and cards.

## What changes (this slice: Classification suggestions)

- `ClassificationPending` is a manifest `type: "index"` page over the endpoint source `GET api/classification/pending`, with Document, Type, Sender and Dossier columns.
- Confirm and Reject are `api-call` row actions on `api/classification/{fileId}/confirm` and `.../reject`. Correct opens `ClassificationCorrectDialog`, a registered modal that wraps the existing correction pickers, confirms with only the changed fields and refreshes the page.
- Confirm selected is a bulk `api-call` that confirms each selected row.
- `ClassificationPending.vue` and its registry entry are removed.

Known differences from the old page: the Type cell no longer shows the confidence percentage, the Dossier cell shows the dossier's id instead of its name, and Confirm all shown became Confirm selected (select all rows, then confirm). The server still decides what each decision writes.

The other three pages follow in later slices of the same story.
