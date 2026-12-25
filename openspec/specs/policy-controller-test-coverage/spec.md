# policy-controller-test-coverage Specification

## Purpose
Close a zero-coverage gap on the RBAC-gated `PolicyController` /
`PolicyCrudService` pair — the security-relevant surface that lets
`docudesk-policy-admins` manage publication prohibitions and
`docudesk-standing-consent-admins` manage standing consents — so a future
regression in the group-membership guard is caught by CI rather than
shipping silently ("phantom green").

## Requirements

### Requirement: PolicyCrudService RBAC guards MUST have unit test coverage

`PolicyCrudService::requireProhibitionPermission()` and `requireStandingConsentPermission()` MUST each have unit test coverage.

The tests MUST verify: an authorized group member succeeds, an unauthorized
user is rejected, and an unauthenticated request is rejected.

#### Scenario: Authorized prohibition-admin succeeds

<!-- @e2e exclude covered by tests/unit/Service/PolicyCrudServiceTest.php::testMemberOfTheSurfaceGroupPasses (phpunit) — a controller answer without a rendered surface; the test asserts a member of the surface's own group passes every action without an exception -->

- GIVEN a current user who is a member of `docudesk-policy-admins`
- WHEN `requireProhibitionPermission('create')` is called
- THEN no exception SHALL be thrown

#### Scenario: Unauthorized user is rejected

<!-- @e2e exclude covered by tests/unit/Service/PolicyCrudServiceTest.php::testOutsiderIsRefused (phpunit) — a controller answer without a rendered surface; the test asserts a signed-in outsider is refused with a message naming the action and the group -->

- GIVEN a current user who is NOT a member of `docudesk-policy-admins`
- WHEN `requireProhibitionPermission('create')` is called
- THEN a `RuntimeException` SHALL be thrown

#### Scenario: Standing-consent guard checks its own group

<!-- @e2e exclude covered by tests/unit/Service/PolicyCrudServiceTest.php::testTheOtherSurfacesGroupDoesNotCount (phpunit) — a controller answer without a rendered surface; the test asserts membership of the other surface's group does not grant access -->

- GIVEN a current user who is a member of `docudesk-policy-admins` but NOT
  `docudesk-standing-consent-admins`
- WHEN `requireStandingConsentPermission('create')` is called
- THEN a `RuntimeException` SHALL be thrown (prohibition-group membership
  does not grant standing-consent access)

### Requirement: PolicyController endpoints MUST have unit test coverage

Every one of `PolicyController`'s 10 routed methods MUST have a test
asserting the success response and a test asserting the authorization-
rejection response. The 10 methods are: `indexProhibitions`,
`showProhibition`, `createProhibition`, `updateProhibition`,
`deleteProhibition`, `indexStandingConsents`, `showStandingConsent`,
`createStandingConsent`, `updateStandingConsent`, `deleteStandingConsent`.

#### Scenario: Unauthenticated request is rejected before the service is called

<!-- @e2e exclude covered by tests/unit/Controller/PolicyControllerTest.php::testIndexProhibitionsRejectsAnonymousCaller, tests/unit/Controller/PolicyControllerTest.php::testShowProhibitionRejectsAnonymousCaller, tests/unit/Controller/PolicyControllerTest.php::testCreateProhibitionRejectsAnonymousCaller, tests/unit/Controller/PolicyControllerTest.php::testUpdateProhibitionRejectsAnonymousCaller and tests/unit/Controller/PolicyControllerTest.php::testDeleteProhibitionRejectsAnonymousCaller (phpunit) — a controller answer without a rendered surface; the tests assert a 401 for every verb with no permission check and no service call -->

- GIVEN no current user is set on `IUserSession`
- WHEN any `PolicyController` method is invoked
- THEN the response SHALL be 401 and `PolicyCrudService` SHALL NOT be
  called

#### Scenario: Service-level RuntimeException maps to a rejection response

<!-- @e2e exclude covered by tests/unit/Controller/PolicyControllerTest.php::testIndexProhibitionsSurfacesPermissionFailureAsError and tests/unit/Controller/PolicyControllerTest.php::testEveryVerbAnswersARefusedPermissionWith403 (phpunit) — a controller answer without a rendered surface; the tests assert a refused permission becomes an error response on every verb and is never swallowed into a success -->

- GIVEN `PolicyCrudService::requireProhibitionPermission()` throws
  `RuntimeException`
- WHEN `createProhibition()` is invoked
- THEN the controller SHALL return a non-2xx error response and MUST NOT
  swallow the exception into a success response

#### Scenario: Invalid input on create returns 400

<!-- @e2e exclude covered by tests/unit/Controller/PolicyControllerTest.php::testCreateProhibitionRejectsInvalidBody (phpunit) — a controller answer without a rendered surface; the test asserts an InvalidArgumentException from the service answers 400 with its message -->

- GIVEN `PolicyCrudService::createProhibition()` throws
  `InvalidArgumentException` for malformed input
- WHEN `PolicyController::createProhibition()` is invoked
- THEN the response SHALL be 400 with the exception message
