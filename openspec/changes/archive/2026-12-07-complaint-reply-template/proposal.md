# Antwoord op klacht template

## Why

dossiq's complaint case type (`klacht-behandeling`, board DqComplaints)
ends with step 5 Antwoordbrief. Its Oordeel card already says the reply
letter is "made from the template Antwoord op klacht (filinq)", but filinq
shipped no such template, so the reply-letter flow had nothing to render.

## What Changes

- Seed one template `antwoord-op-klacht` (namespace `dossiq`, category
  `klachten`, nl/en name and description) in `filinq_register.json`.
- It renders from a `complaint` block: number, subject, received date,
  letter date, complainant name, verdict key and label, explanation,
  organisation, signatory, ombudsman.
- New capability spec `complaint-reply-template`.

## Impact

- filinq register seed only; no code path changes.
- dossiq's reply-letter flow (coordinator approval, then Antwoordbrief
  maken) can now generate through `filinq.generate-document` with this
  template; that flow is dossiq's half and not part of this change.
