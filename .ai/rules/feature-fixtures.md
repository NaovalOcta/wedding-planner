---
paths:
  - 'tests/{Feature,Fixtures}/**'
---

# Feature Fixtures

## Concurrency tests need performance_schema SELECT
The Guest concurrency suites (GuestManagementConcurrencyTest, GuestRsvpConcurrencyTest, GuestOtpConcurrencyTest) and tests/Fixtures/GuestRsvpWorker.php verify lock waits with SELECT .. FROM performance_schema.data_lock_waits JOIN performance_schema.threads WHERE t.PROCESSLIST_ID = ?. The testing MySQL user (wedding_planner_testing) needs SELECT on exactly those two tables; without it every concurrency test fails with SQLSTATE[42000]/1142 before its domain assertions run. Granted 2026-11-13 as ctm_test@127.0.0.1 (authorization: developer). Also note: the worker helpers treat any failure there as fatal — keep the process-stop-before-throw behaviour so orphaned workers never race fixture cleanup.
