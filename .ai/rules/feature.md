---
paths:
  - 'tests/Feature/**'
---

# Feature

## One mutating suite at a time on wedding_planner_testing
Tests may only run against the disposable wedding_planner_testing database. Never launch two mutating Laravel/Pest suites or browser fixtures concurrently against it: RefreshDatabase drops and recreates tables, and parallel runs corrupt it (tables reported missing/existing). Restore with: php artisan migrate:fresh --env=testing --force. Run suites serially; if a run looks unusual, re-run a single file to reproduce before broadening.
