# Proposal: dashboard-widgets-on-demand

## Why

Nextcloud's Dashboard runs `load()` of every enabled widget on every Dashboard
page, whether the user shows the widget or not. filinq's
`FilinqDashboardWidget::load()` added the shared vendor chunk, the shared
nextcloud-vue chunk and the dashboard bundle, and `Util::addScript()` added
filinq's whole translation catalogue with them, so every Dashboard of every
user paid for filinq's widgets: measured on the sandbox reference stack (Dutch
reader, no filinq widget on the layout) 5.68 MB of decoded JavaScript
(filinq-shared-nc-vue.js 4.01 MB, filinq-dashboard.js 0.83 MB, l10n/nl.js
0.52 MB, filinq-shared-vendor.js 0.32 MB). dossiq made the same move on 30 Nov
(its archived dashboard-widgets-on-demand change).

## What

`load()` adds only the dashboard registrar, written and added as
`filinq-dashboard-l10nOnDemand.js` so core adds no catalogue with it. The
registrar registers the two widget ids with `OCA.Dashboard` and imports
nothing from Vue, pinia or the library. When the Dashboard draws a filinq
widget it loads `dashboardWidgetsApp.js` (the components, Vue, pinia and the
shared chunks, as an async chunk) and filinq's catalogue in the page's language
(`apps/filinq/l10n/<lang>.js`, next to its own script, with its cache key and
CSP nonce), once, and mounts the widget when both are in.
