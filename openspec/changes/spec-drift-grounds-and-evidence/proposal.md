# Spec drift: the seeded grounds and a document as its own evidence

## Why
Two more scenarios disagree with the code (ConductionNL/filinq#3572, comments of 2 Jan 2027).

- "The 19 grounds are seeded" says filinq's register seeds the 19 Woo Art. 5 grounds. It does not: the change `grondslagen-read-from-dossiq` retired those seeds, and the grounds come from `GET /apps/filinq/api/grounds`, answered by dossiq's list or a read-only snapshot.
- "A document may not be its own evidence" is a writing rule for ADR authors. No code or documentation structure reads an ADR's claims, so no test can assert it.

## What changes
- The anonymization requirement becomes "The Woo Art. 5 grounds MUST come from the grounds resolver, not a seed in the register", with one scenario that `testNoWooBaseIsSeeded` and `testTheEndpointAnswersTheResolver` assert.
- The evidence scenario stays as a rule and carries an `@e2e exclude` that says it is checked when an ADR is reviewed.

Behaviour does not change.
