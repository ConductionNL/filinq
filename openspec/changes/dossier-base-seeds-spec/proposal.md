# Dossier base seeds spec

## Why
The dossier-register spec promised six seeded Woo Art. 5 grondslagen in the `base` schema. The change `grondslagen-read-from-dossiq` retired those seeds, so no test could honestly be linked to the scenario. The spec is corrected to what ships. Behaviour does not change.

## What changes
- The requirement "Base schema defines the Dutch Woo Art. 5 grondslagen vocabulary" becomes "Base schema holds a tenant's own legal bases".
- Its scenarios say that no Woo base is seeded, that `name` and `description` are required, and that tenants add their own bases.
- Each scenario names the PHPUnit test that asserts it.

Spec: ConductionNL/filinq#3191.
