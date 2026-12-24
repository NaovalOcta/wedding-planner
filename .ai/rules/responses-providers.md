---
paths:
  - 'app/{Actions/Auth,Http/Controllers/Auth,Http/Responses,Providers}/**'
---

# Responses Providers

## Preserve authentication entry through registration and verification
Owner and Member entry is validated navigation context only, never Wedding permission. Preserve a valid unbound guest entry on Register GET and bind the newly authenticated user on successful registration. Promote only for the matching active and verified user. Verification notice, signed verification, and already-verified resend share the application destination response, including JSON 204. Do not consume ready handoff at the generic dashboard; the actual Wedding consumer is downstream.

## Use latest-state credential locks and stamp native session hashes
Credential mutations share a User primary-key row lock. For native Fortify reset, resolve the candidate ID before the transaction, then lock/revalidate the User before broker validation; an earlier consistent read inside a MySQL repeatable-read transaction can preserve a consumed-token snapshot. Checked password/completion writes, session purge and native token consumption must commit together. Stamp the native password_hash_web at local/Google local-capable login completion so a guest login that validated old credentials before revocation cannot recreate an unstamped usable session afterwards. Preserve role-entry and verification destination contracts, Google-only sessions and same-linked operation proof.
