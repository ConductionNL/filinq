# Prohibition refusal spec

The scenarios "Prohibition match short-circuits", "Both surfaces match, prohibition wins" and "Multiple prohibitions match" still said a `publicationConsent` record is stored with `consentStatus: "anonymized"`. Since `consent-create-idempotency-and-notes` task 6 the consent service refuses such a create with `PolicyRejectedException` carrying the rule, and stores nothing.

This change brings the three scenarios and the conflict-resolution requirement in line with that, and links each scenario to the test that proves it. No code changes; two unit tests cover the matcher half of the scenarios that had none.

Refs ConductionNL/filinq#3367
