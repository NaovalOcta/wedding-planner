---
paths:
  - tests/Fixtures/IsolatedGuestVerification.php
---

# Fixtures

## Own committed fixtures instead of requiring an empty test database
Earlier schema/concurrency cases can leave legitimate committed rows during a complete suite. After verifying testing/MySQL/wedding_planner_testing, snapshot existing IDs; scope new-record assertions and cleanup to this fixture's delta, preserving unrelated rows. Do not relax Tests\TestCase guards or clear other tests' data. Keep a regression case with pre-existing committed Guest/RSVP records.

## Use a real transaction manager for committed after-commit fixture scenarios
When a fixture rolls back RefreshDatabase's wrapper to exercise actual committed work, temporarily replace Laravel's testing transaction manager with the normal manager on both container and connection. Otherwise its skipped wrapper may execute afterCommit inside the domain transaction. Restore the testing manager before reopening the wrapper; keep delta-owned cleanup and challenge-before-Guest deletion for reconfirmation FKs.
