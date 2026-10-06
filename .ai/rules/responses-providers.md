---
paths:
  - 'app/{Actions/Auth,Http/Controllers/Auth,Http/Responses,Providers}/**'
---

# Responses Providers

## Preserve authentication entry through registration and verification
Owner and Member entry is validated navigation context only, never Wedding permission. Preserve a valid unbound guest entry on Register GET and bind the newly authenticated user on successful registration. Promote only for the matching active and verified user. Verification notice, signed verification, and already-verified resend share the application destination response, including JSON 204. Do not consume ready handoff at the generic dashboard; the actual Wedding consumer is downstream.
