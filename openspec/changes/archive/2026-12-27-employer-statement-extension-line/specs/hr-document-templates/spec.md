# hr-document-templates (delta)

## MODIFIED Requirements

### Requirement: The statement renders from what humaniq sends (REQ-TES-002)

The template MUST render in filinq's Twig sandbox from the `Employee` and
`EmploymentContract` data references and the `employer` and `document`
ad-hoc blocks humaniq sends. It MUST read the items humaniq does not hold
from an optional `statement` block and MUST print "niet opgegeven" for a
missing item instead of failing. It MUST print `statement.extensionIntended`
as a sentence when it is a boolean, and as it is when it is a text. It MUST
NOT merge a BSN.

#### Scenario: A fixed-term contract with an intention to extend

- GIVEN a fixed-term contract ending 2027-02-28 and a `statement` block with `extensionIntended` true
- WHEN the template is rendered
- THEN the PDF shows the end date and the line that the employer intends to extend the contract
- @e2e exclude a rendering contract between two apps; covered by PHPUnit `EmployerStatementTemplateTest::testAnIntentionToExtendReadsAsASentence`

#### Scenario: No intention to extend

- GIVEN a `statement` block with `extensionIntended` false
- WHEN the template is rendered
- THEN the line says the employer does not intend to extend the contract
- @e2e exclude same as above; covered by PHPUnit `EmployerStatementTemplateTest::testNoIntentionToExtendReadsAsASentence`

#### Scenario: A text value is printed as it is

- GIVEN a `statement` block whose `extensionIntended` is "niet van toepassing", or no `extensionIntended` at all
- WHEN the template is rendered
- THEN the line shows "niet van toepassing", or "niet opgegeven" when the value is missing
- @e2e exclude same as above; covered by PHPUnit `EmployerStatementTemplateTest::testATextIntentionIsPrintedAsItIs`
