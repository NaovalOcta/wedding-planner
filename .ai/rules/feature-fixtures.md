---
paths:
  - 'tests/{Feature,Fixtures}/**'
---

# Feature Fixtures

## Concurrency tests need performance_schema SELECT
The Guest concurrency suites (GuestManagementConcurrencyTest, GuestRsvpConcurrencyTest, GuestOtpConcurrencyTest) and tests/Fixtures/GuestRsvpWorker.php verify lock waits with SELECT .. FROM performance_schema.data_lock_waits JOIN performance_schema.threads WHERE t.PROCESSLIST_ID = ?. The testing MySQL user (wedding_planner_testing) needs SELECT on exactly those two tables; without it every concurrency test fails with SQLSTATE[42000]/1142 before its domain assertions run. Granted 2026-11-13 as ctm_test@127.0.0.1 (authorization: developer). Also note: the worker helpers treat any failure there as fatal — keep the process-stop-before-throw behaviour so orphaned workers never race fixture cleanup.

## InnoDB deadlock evidence limits in wedding_planner_testing
ctm_test@127.0.0.1 has SELECT on performance_schema.data_lock_waits JOIN threads only; data_locks, SHOW ENGINE INNODB STATUS (needs PROCESS) and events_errors_summary_global_by_error (1142) are denied. Prove real deadlocks via driver errorInfo (SQLSTATE 40001 / errno 1213), data_lock_waits-based blocking, and in-test witnesses (parent lock request granted vs thrown). Deterministic victim targeting: adversary transaction holds root + INSERT weight rows; Reset-side transaction is weightless and loses victim selection. Nested RefreshDatabase savepoints cannot exercise real deadlock retry — use the committed WeddingWriterFixture + two processes (tests/Fixtures/WeddingResetWrite.php reset-wedding). Deadline-bounded file barriers (go-N/got-users-N) synchronize attempts; innodb_deadlock_detect must read back 1.
