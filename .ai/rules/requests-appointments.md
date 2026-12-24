---
paths:
  - 'app/Http/Requests/Appointments/**'
---

# Requests Appointments

## Keep Appointment mutation bodies separate from table query context
Appointment mutation URLs carry whitelisted table query state, including status. Store/Update FormRequests must normalize and validate only the body input bag (JSON or form), since Request::all() merges query status into forbidden body fields. Preserve body forbidden-field rules; read query context separately for canonical redirects.
