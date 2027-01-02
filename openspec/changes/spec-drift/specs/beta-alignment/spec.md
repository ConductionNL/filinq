## REMOVED Requirements

### Requirement: info.xml, product page, and docs MUST agree on version and release status
The version and the Beta or Stable label on the conduction.nl product page are built in ConductionNL/conduction-website, not in this repository.

## MODIFIED Requirements

### Requirement: Every marketing or compliance claim on a public surface

#### Scenario: A claim about output format matches the code's supported set
- GIVEN `DocumentService::VALID_FORMATS` defines the supported document generation output formats
- WHEN a product-page or docs claim describes document generation output formats
- THEN the claim SHALL list only formats present in `VALID_FORMATS` (PDF, ODF, HTML, DOCX) and SHALL NOT claim unsupported formats (e.g. Excel/.xlsx)
