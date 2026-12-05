# Delta: dashboard

## ADDED Requirements

### Requirement: A Dashboard without filinq widgets loads none of their code

filinq's Nextcloud Dashboard widgets SHALL load their components, Vue, pinia,
the shared library chunks and filinq's translation catalogue only when the
Dashboard draws a filinq widget. The script every Dashboard loads for them
SHALL only register the widget ids with `OCA.Dashboard`, and SHALL be added
without filinq's catalogue.

#### Scenario: No filinq widget on the layout

- **GIVEN** a Dutch user whose Dashboard layout holds no filinq widget
- **WHEN** the Dashboard loads
- **THEN** filinq-shared-nc-vue.js, filinq-shared-vendor.js and apps/filinq/l10n/nl.js are not requested

#### Scenario: A filinq widget on the layout

- **GIVEN** a Dutch user whose Dashboard layout holds the file entities widget
- **WHEN** the Dashboard draws it
- **THEN** the widgets module and apps/filinq/l10n/nl.js load once, before the widget mounts, and the widget renders as before

#### Scenario: The catalogue does not load

- **GIVEN** the catalogue answers with an error
- **WHEN** the Dashboard draws a filinq widget
- **THEN** the widget mounts with its English texts
