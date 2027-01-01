# Declarative pages, group 1 and 3: print jobs, legal holds, signing pages

## Why

Five Filinq pages (Print jobs, Legal holds, Signing folder, Signing request detail, Signature verification) are hand-written views. Every page of every Conduction app becomes manifest config over shared widgets (decision of 29 Dec 2026), so they share the fleet's header, actions, tabs and cards.

## What changes (this slice: Print jobs)

- `PrintJobs` is a manifest `type: "index"` page over the endpoint source `GET api/print/jobs`, read only, with Sent, File name, Letters, In total, Status, Status changed and Details columns.
- Download is a row action: a GET api-call on `api/print/jobs/{uuid}/download` that saves the PDF. It shows for a job with at least one rendered letter.
- `PrintJobs.vue` and its registry entry are removed.

Known differences from the old page: the list no longer reloads by itself once a minute (the page's refresh button and a reload do), and a job still rendering shows Download as soon as one letter is ready, where the old page waited for the render to end. The server still decides what the download holds.

The other four pages follow in later slices of the same story.
