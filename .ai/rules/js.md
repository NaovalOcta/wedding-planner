---
paths:
  - 'resources/js/**'
---

# Js

## Keep Settings forms and presentation scoped
Profile saves only name, email and nullable phone_number from the server Profile DTO. Photo and account lifecycle requests are independent; password creation/change belong only on Security and use server capability/readiness props without exposing proofs. Preserve Authentication/global primitives; Settings visual overrides and portal dialogs opt in explicitly. Sensitive Google callbacks for active accounts offer Profile continuation and never auto-submit deactivation.

## Global appearance stays light
WIT.ID supports Light Mode only. Keep initial Blade markup, use-appearance, native controls and overlays light regardless of OS, localStorage or appearance cookie. Do not restore system-theme listeners or dark/system controls; preserve existing light styles and dormant dark variants.
