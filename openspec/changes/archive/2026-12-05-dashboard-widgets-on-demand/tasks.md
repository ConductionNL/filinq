# Tasks: dashboard-widgets-on-demand

- [x] 1.1 The dashboard entry registers the widget ids only and loads `src/dashboardWidgetsApp.js` and the catalogue on the first drawn widget (`src/dashboard.js`, `src/dashboardWidgetsApp.js`)
- [x] 1.2 `FilinqDashboardWidget::load()` adds only the registrar, under a file name holding "l10n" (`webpack.config.js`)
- [x] 1.3 Tests (`tests/vitest/entryBundles.spec.js`, `tests/unit/Dashboard/FilinqDashboardWidgetTest.php`)
- [x] 2.1 Live: core Dashboard before/after on the sandbox reference stack, and both filinq widgets render when drawn (PR body)
