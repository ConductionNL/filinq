# An intention to extend reads as a sentence on the employer statement

## Why

The seeded "Werkgeversverklaring (standaard)" prints `statement.extensionIntended` as it comes. humaniq sends a boolean, so a statement for a fixed-term contract read "Voornemen tot verlenging of vast dienstverband: 1". A bank or landlord cannot read that.

## What changes

- The template prints a Dutch sentence for `true` and for `false`, prints a text value as it is, and keeps "niet opgegeven" for a missing value.
- The seed stays at `@self.version` 1.0.0, so an organisation that edited the template keeps its edit (REQ-TES-003). New installs get the fixed wording; an existing install that never edited the template can take it from the docs.

## Impact

- `lib/Settings/filinq_register.json` (seeded template content)
- `tests/unit/Settings/EmployerStatementTemplateTest.php`
- Story: ConductionNL/filinq#3242
