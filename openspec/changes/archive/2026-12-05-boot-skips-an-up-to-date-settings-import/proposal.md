# Proposal: boot-skips-an-up-to-date-settings-import

## Why

`Application::boot()` runs `SettingsService::initialize()` on every request to
the whole Nextcloud instance. When nothing is to be done it still built
`SettingsService` (OpenRegister's configuration service graph, ~3.4 ms) and
read and decoded `lib/Settings/filinq_register.json` (2.7 MB, ~9-12 ms) only to
compare its `info.version` with the stored `configuration_version`. Measured on
the sandbox reference stack: a plain launchpad API request took 44-46 ms with
filinq disabled and 62-70 ms with it enabled; `boot()` alone 15 ms (median of
30).

## What

`InitializationGate::upToDate()` answers from four stored markers
(`configuration_version`, `templateVersion_register`, `templateVersion_schema`,
`object_type_bindings_version`) and the shipped version, which it decodes once
per file version (path, mtime, size) and keeps in the local cache. `boot()`
returns when it says up to date; otherwise, or when the gate fails,
`initialize()` runs exactly as before.
