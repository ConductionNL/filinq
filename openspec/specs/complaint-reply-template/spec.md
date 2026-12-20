# complaint-reply-template Specification

## Purpose

filinq ships the reply letter dossiq makes for a complaint once its
verdict is approved (board DqComplaints, step 5 Antwoordbrief; dossiq
case type `klacht-behandeling`). dossiq's Oordeel card names it: "made
from the template Antwoord op klacht (filinq): complaint number, subject,
verdict and explanation".

## Requirements

### Requirement: filinq ships one Antwoord op klacht template dossiq can find (REQ-CRT-001)

The register MUST seed exactly one `template` object in namespace
`dossiq` named `Antwoord op klacht` (en: `Reply to a complaint`), slug
`antwoord-op-klacht`, category `klachten`, A4 portrait, at
`@self.version` 1.0.0, so an edit lands in place and dossiq never sees
two matches.

#### Scenario: one match on a fresh install

- GIVEN a fresh install of filinq
- WHEN the templates in namespace `dossiq` are listed
- THEN exactly one is named `Antwoord op klacht`
- @e2e exclude seed shape, covered by PHPUnit on the register

### Requirement: The letter renders from the complaint block dossiq sends (REQ-CRT-002)

The template MUST render in filinq's Twig sandbox from a `complaint`
block: `number`, `subject`, `receivedAt`, `date`, `complainantName`,
`verdict` (a `findingVerdicts` key: `upheld`, `partly-upheld`,
`dismissed`, `inadmissible`), `verdictLabel`, `motivation`,
`organisation`, `signatory` and optionally `ombudsman`. The verdict MUST
read in words (gegrond, deels gegrond, ongegrond); an inadmissible
complaint MUST read as not taken into treatment; an unknown key falls
back to `verdictLabel`. The letter MUST point to the ombudsman (Awb
9:12, default "de Nationale ombudsman"). A missing explanation reads
"niet opgegeven"; the letter MUST NOT print a BSN, and the explanation
is escaped.

#### Scenario: an upheld complaint

- GIVEN complaint KL-2026-0042 "Wachttijd aan de balie", verdict `upheld`, an explanation of two lines
- WHEN filinq renders the template with that block
- THEN the letter reads "Klachtnummer: KL-2026-0042", "Wij vinden uw klacht gegrond." and the explanation with its line break
- AND it names de Nationale ombudsman and no BSN
- @e2e exclude rendered through the real TemplateRenderer in PHPUnit; dossiq's Antwoordbrief maken button is dossiq's half

#### Scenario: an inadmissible complaint

- GIVEN verdict `inadmissible`
- WHEN filinq renders the template
- THEN the letter reads "Uw klacht is niet-ontvankelijk." and does not say the complaint is judged
- @e2e exclude rendered through the real TemplateRenderer; covered by PHPUnit `ComplaintReplyTemplateTest::testEachVerdictReadsInWords`
