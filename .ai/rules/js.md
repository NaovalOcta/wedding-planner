---
paths:
  - 'resources/js/**'
---

# Js

## Keep Settings forms and presentation scoped
Profile saves only name, email and nullable phone_number from the server Profile DTO. Photo and account lifecycle requests are independent; password creation/change belong only on Security and use server capability/readiness props without exposing proofs. Preserve Authentication/global primitives; Settings visual overrides and portal dialogs opt in explicitly. Sensitive Google callbacks for active accounts offer Profile continuation and never auto-submit deactivation.
