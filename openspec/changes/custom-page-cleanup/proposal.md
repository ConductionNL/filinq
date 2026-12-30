# Remove the component gallery and print preview pages

Two custom pages have no entry point. The component gallery is a developer showcase
that belongs in the nextcloud-vue styleguide, and the print preview page is launched
by nothing in the app (no menu entry, no `router.push`, no link). Both are removed
with their manifest entries, registry entries, components and tests. The preview and
PDF/A endpoints stay, because print jobs use them.

Story: ConductionNL/filinq#3430.
