# Proposal: dashboard-widgets-on-demand

## Why

Nextcloud's Dashboard runs `load()` of every enabled widget on every Dashboard
page, whether the user shows the widget or not. filinq's two widgets added the
shared vendor chunk and the shared nextcloud-vue chunk next to the dashboard
entry, which itself imported both widget components, Vue and pinia, so every
Dashboard load of every user paid for filinq's widgets. Same lever as
dossiq#7480 and pipelinq#4408 (nextcloud-vue#2563 documents it).

## What

`load()` adds only the dashboard entry, which registers the two widget ids with
`OCA.Dashboard`. Vue, pinia, the widget components and nextcloud-vue load as
an async chunk (`src/dashboardWidgetApp.js`) when the Dashboard draws a filinq
widget.
