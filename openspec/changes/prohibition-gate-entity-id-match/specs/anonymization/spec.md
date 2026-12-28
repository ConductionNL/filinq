## ADDED Requirements

### Requirement: A request may name an entity by its id
`entities[]` MAY carry `entityId` in place of the entity's text. The prohibition gate SHALL count the id as covering the prohibition match with that id, and the anonymiser SHALL redact every occurrence the entity relations record for that id in the file.

#### Scenario: An entity named by id covers its prohibition match
- GIVEN a file where a prohibition rule matches entity 42 ("J. de Vries") with high confidence
- WHEN an anonymise request lists `{ "entityId": 42 }` in `entities[]`, without that text
- THEN the gate lets the request through
- AND every occurrence the entity relations record for entity 42 in that file is redacted

#### Scenario: An id the file does not hold covers nothing
- GIVEN the same file
- WHEN the request lists `{ "entityId": 77 }`, an entity with no relation to this file
- THEN the gate still refuses with 422 and names entity 42 as missing

#### Scenario: Text matching keeps working
- GIVEN the same file
- WHEN the request lists `{ "value": "J. de Vries" }`
- THEN the gate behaves exactly as today
