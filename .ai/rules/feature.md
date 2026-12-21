---
paths:
  - 'tests/Feature/**'
---

# Feature

## One mutating suite at a time on wedding_planner_testing
`wedding_planner_testing` shares the development MySQL instance and volume; it is not a disposable scratch target. Run mutating Laravel/Pest suites serially and never launch two suites or browser fixtures concurrently against it: RefreshDatabase drops and recreates tables, and parallel runs corrupt it (tables reported missing/existing). Destructive suites, migration runs and RefreshDatabase require a separately proven isolated target plus explicit owner authorization; never fall back to development or SQLite. Run suites serially; if a run looks unusual, re-run a single file to reproduce before broadening.
