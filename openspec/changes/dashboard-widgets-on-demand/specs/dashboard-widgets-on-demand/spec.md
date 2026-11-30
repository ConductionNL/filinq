# dashboard-widgets-on-demand

## ADDED Requirements

### Requirement: A Dashboard without filinq widgets loads none of their code

filinq's Nextcloud Dashboard widgets SHALL load Vue, pinia, their
components, nextcloud-vue only when the Dashboard
draws a filinq widget. The scripts every Dashboard loads for them SHALL only
register the widget ids with `OCA.Dashboard`.

#### Scenario: No filinq widget on the layout

- **GIVEN** a user whose Dashboard layout holds no filinq widget
- **WHEN** the Dashboard loads
- **THEN** filinq-shared-nc-vue.js and filinq-shared-vendor.js are not requested

#### Scenario: A filinq widget on the layout

- **GIVEN** a user whose Dashboard layout holds the anonymization widget
- **WHEN** the Dashboard draws it
- **THEN** its component loads and the widget renders as before
