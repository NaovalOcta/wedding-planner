---
paths:
  - 'app/Actions/WeddingVendors/**'
---

# Wedding Vendors

## Persisted Vendor scope snapshots and dependency deletion
Discover a persisted parent before opening the write transaction, then lock the current Wedding before ordinary authority reads; an earlier MySQL repeatable-read snapshot can retain revoked membership. Reload Vendor and omitted PATCH fields under that lock. Shared categories belong to global/current Wedding; inline creation is atomic with Vendor persistence. Confirmed Vendor deletion rechecks all current dependencies, rejects foreign references, explicitly detaches only Expense FK while preserving historical name/money, hard-deletes linked Appointments, then deletes Vendor in one transaction. Appointment FK is RESTRICT; payment remains inactive and price never synchronizes finance.
