---
paths:
  - 'app/Actions/Events/**'
  - 'tests/{Feature/Events/**,Fixtures/{EventContext,EventWrite}.php}'
---

# Events

## Keep Event writes inside the locked Wedding aggregate and planning cycle
Event/Rundown mutations enter through WithEventLock and lock in one order: current actor User row first, then the current persisted Wedding, then current locking membership/authorization, then the scoped Event and its Rundown children. Never acquire a new User lock after the Wedding. Every mutation requires a string `expected_cycle` (unsigned BIGINT, no leading zeros), validated with RequireCurrentWeddingCycle::isValid at the request edge and re-checked against the locked root's planning_cycle_version inside the transaction; mismatches throw StaleWeddingCycle (409). Parent onboarding must be completed: Planning/In Progress/Completed permits Owner mutations, ready legacy Cancelled permits Owner reads only, and trashed/incomplete parents deny Event Management. Require live actor eligibility (isEligibleForWeddingInvitation) under the actor lock before any Wedding data is touched. Preserve expected_version/lock_version optimistic concurrency: compare once against the locked Event and increment lock_version exactly once per committed operation (EventConflict on mismatch). Normalize Jakarta/offset input to UTC before assigning DATETIME; warning acknowledgment binds the proposed final aggregate and current comparator set. Preserve Task/pivot delete refusal and the separate Event lifecycle. SyncEventLifecycle runs via `events:sync-lifecycle` every minute Asia/Jakarta withoutOverlapping.

## Keep stale-cycle responses scoped, never raw
HandlesEventPersistence rethrows StaleWeddingCycle unchanged. The JSON boundary answers 409 {"message":"The planning cycle has changed."}; the Inertia boundary answers a scoped 303 back to weddings.events.index (events routes) with an expected_cycle error and toast flash. Event read surfaces render from ListEvents, which returns the locked/loaded root alongside the paginator/projection; the controller attaches ResolveNavigationContext for that root and discards any projection whose planning_cycle_version changed mid-read or whose view capability is gone (owners redirect to weddings.show, everyone else 403/404). Never let a projection built from a stale root cross the response boundary.

## Test Event writes with explicit epochs
Event feature and concurrency tests must pass expected_cycle explicitly: eventCycle($wedding) (tests/Fixtures/EventContext.php) for the current epoch, a hardcoded '999' for stale-epoch cases, and the maximum unsigned BIGINT ('18446744073709551615') to prove the format check accepts it. Concurrency workers (tests/Fixtures/EventWrite.php) print ATTEMPT:USER / ATTEMPT:WEDDING markers under beforeExecuting and prove blocking through performance_schema.data_lock_waits (SELECT only), not innodb_trx. Inertia contract tests swap HandleInertiaRequests::rootView to the inertia-testing view because Event pages are not built; assert component names and props, never rendered assets. Keep the reset-vs-Event interleaving notes in EventEpochTest honest: deterministic victim targeting is only partially verified.
