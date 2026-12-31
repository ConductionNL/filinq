## ADDED Requirements

### Requirement: The shared links are listed by the server and shown as a declared page

The Shared links page SHALL be a manifest index page that reads `GET api/shares`. The server SHALL list only the links the user made, or every link when the user is an admin, newest first, and SHALL mark each row with whether the user may take it back. A link SHALL never appear in a row.

#### Scenario: A clerk sees only their own links

- **GIVEN** a clerk and another user have each shared a document by link
- **WHEN** the clerk opens Shared links
- **THEN** the page lists the clerk's links only, each with what left, who it is for and until when it works

#### Scenario: An admin sees every link

- **GIVEN** two users have shared documents by link
- **WHEN** an admin opens Shared links
- **THEN** the page lists both users' links

#### Scenario: Take back is offered only where it can work

- **GIVEN** an active link of the clerk and a link that has already been taken back
- **WHEN** the clerk opens the row actions of each
- **THEN** only the active link offers Take back, and taking it back asks for confirmation first

#### Scenario: Someone who is not signed in is refused

- **GIVEN** a request without a signed-in user
- **WHEN** it reads `GET api/shares`
- **THEN** the answer is 401
