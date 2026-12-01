# Redaction and what leaves the building

## What this is for

A black rectangle over live text is the commonest Woo failure. The page looks
redacted. Select the text underneath, and the name is still there.

Filinq answers that in three parts, and none of them is filinq's alone.
OpenRegister is the engine every Conduction app redacts through, filinq and
opencatalogi alike, and the guarantees live there: a person checks the result
before anything is written, the copy that is written is verified against the
routes a name can come back through, and the always-redact and never-redact
lists apply on every path. Filinq is the workbench where a handler reviews,
decides and marks a document checked. What gets published references the copy
and never the original.

## The engine is the guarantee

Two gates that can disagree are worse than one. So filinq no longer verifies or
gates anything of its own: it asks OpenRegister, and stores OpenRegister's
answer.

The administrator sets the guarantees in OpenRegister's settings
(**Administration settings → OpenRegister**). Filinq's settings page links
there, under Anonymisation. What filinq still shows, it reads from the engine,
with the engine named as its source.

An OpenRegister too old to return a verification is refused outright: nothing
is written, and the message names the release that is needed.

## A person checks it first

Detection is a machine's opinion about where the names are. It is a good
opinion. It is not a decision.

When OpenRegister requires review, it refuses to write a redacted copy until
somebody has marked the document checked. The refusal lives in the engine, not
on the screen, so it holds for the API, for a batch run and for every other app
just as it does for a person clicking. A batch of fifty-five thousand documents
is exactly where a screen-only gate stops being a gate. In a batch, the refusal
is shown per document and the batch goes on with the next one.

The handler's include and skip decisions in the workbench are written to the
engine as `redact` and `release`, and "mark as reviewed" is the engine's review
mark. The mark covers one detection run: run the detection again and the
earlier check no longer applies, because it was about a different set of
findings.

An installation that upgrades keeps its review: where filinq enforced its own
check before, the upgrade switches OpenRegister's review requirement on, unless
an administrator already chose otherwise there.

A check that does not say who made it is refused too. Nobody can be asked about
an unsigned approval.

## The copy is verified, not merely claimed

A claim that a redaction is irreversible is worth what verifies it.
OpenRegister checks the bytes it wrote, on every route a removed value can come
back through: the text under the mark, embedded thumbnails and previews,
document properties, earlier revisions, annotations and form fields, and files
attached inside the PDF.

Filinq records the engine's verdict on the `anonymizationLink`, the row that
pairs the original with its copy. Ask six months later whether a published copy
was checked, and there is an answer: `clean`, `leaking` or `unverifiable`.

`unverifiable` is recorded too, also when the engine gave no verdict at all. An
empty field and a clean verdict look the same to anyone filtering on "was this
checked", and one of them means nobody looked. Only a `clean` copy can be
published.

## The term lists and the Woo profile live in the engine

An always-redact entry that only filinq knows protects only what filinq
redacts. So filinq's publication prohibitions and standing consents move to
OpenRegister's always-redact and never-redact lists, and the Woo profile (which
entity types are redacted and which stay visible) becomes the OpenRegister
profile "Woo (filinq)". The move runs once, as part of the upgrade, and a
second run moves nothing.

Nothing is deleted from filinq. Each engine rule remembers the filinq rule it
came from. A rule the engine's lists cannot express stays in filinq, filinq
keeps applying it, and the upgrade names it. A rule an officer saves in filinq
afterwards is copied to the engine straight away; a rule deleted in filinq is
switched off there.

The review workbench shows what the engine will do: a filinq rule is matched as
the engine holds it, and the engine's own list entries apply as well.

## The publication list references copies

A Woo-publicatielijst composes itself over the records a saved view returns.
Each entry resolves to the redacted copy through the link that pairs it with
its source. The original is never linked, never embedded and never named.

A record in the view with no redacted copy stops the list. Leaving it out and
publishing the rest is tempting, and it is worse: afterwards nobody can tell a
record that was excluded from one that was never in the view. Filinq reports
which records are not ready and produces nothing.

## A download can wait for conditions

Publish a document under a hergebruiksvoorwaarde and the reader accepts the
terms before the file arrives. Filinq records who accepted, when, and which
version.

Change the terms and readers are asked again. Acceptance of an older text is
acceptance of a different text.

If the acceptance cannot be written, the file is not served. An unrecorded
acceptance is the same as none, and serving first would produce exactly the
file the terms exist to account for.

## API

| Method | URL | Description |
|--------|-----|-------------|
| POST | `/api/redaction/documents/{fileId}/checked` | Record that you checked this detection run |
| POST | `/api/redaction/publication-list` | Compose a list over a saved view |
| GET | `/api/redaction/agreement` | The conditions a document is gated on |
| POST | `/api/redaction/agreement/accept` | Accept them, and unlock the download |

Marking a document checked is restricted to `filinq-woo-officers` and
`filinq-policy-admins`. Both ship empty, so nobody signs an approval by
default. The checker is taken from the session, never from the request, so no
caller can sign in somebody else's name.

## What lives elsewhere

Detecting entities, verifying copies, the review requirement and the term
lists are OpenRegister's. Publishing the result is opencatalogi's.
The screen where a handler adds and removes markings is the anonymisation
review workbench. Recovering an original is the reversible pseudonymisation
path, which is gated and audited and is the only place recovery is allowed at
all.

## Screenshots

None yet. The surfaces this change ships are the API and the refusal messages;
the review screen belongs to the anonymisation review workbench and is captured
there once it lands.
