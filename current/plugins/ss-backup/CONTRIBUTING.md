# Contributing

Use a disposable WordPress/database environment. The guarded tests reject arbitrary production paths/databases. Add behavioral regression coverage for changes to state transitions, path validation, provider protocol handling and restore/rollback invariants. Never add real credentials, site exports or provider responses containing access tokens.

Runtime code has no external package dependency. Developer formatting tools and browser tools are temporary development-only dependencies. Use readable namespaced PHP, explicit errors and WordPress capability/nonce checks. Do not silently omit unreadable data, accept partially verified backup sets, or automatically repeat ambiguous remote writes without offset/identity reconciliation.

Release packages exclude tests, QA credentials, screenshots, caches and developer tools. Update the validation report with the actual environment and test results; mock API success is not live-account acceptance.
