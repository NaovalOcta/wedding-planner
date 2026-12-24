---
paths:
  - 'app/{Actions/Auth,Http/Controllers/Auth}/**'
---

# Auth

## Bind first local password pending operations to stateful OAuth
First-local-password pending intent must expire independently and bind User, session, linked Google subject, operation ID and the hash of Socialite-generated state. Reject replaced callbacks before Socialite consumes the current state; never override reserved state or resolve/create accounts for confirmation. All Google intent redirects, callback and first-password proof consumption share session blocking; bound provider HTTP requests below the lock lease and fail retryably on lock timeout. Guest or deleted sessions use native unauthenticated feedback; concurrent-password attribution requires a proven credential mismatch.
