# The anonymise endpoint refuses a file whose skip-marked relations wait on a consent window

Before the engine runs, the endpoint reads the consent records of the file's skip-marked relations. A `pending` request inside its objection window, or an objection with the decision still `pending`, answers HTTP 422 with `blockingConsents[]` and changes nothing. A skipped relation with no record proceeds with a warning.

The check is a classifier (pure) and a gate (reads OpenRegister and the consent register), called from the controller after the file-access and prohibition checks. The success path and every other error keep their shape.

Story: ConductionNL/filinq#3309
