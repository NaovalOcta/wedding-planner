---
paths:
  - 'app/Actions/{Weddings,Guests}/**'
---

# Weddings Guests

## Preserve invitation invalidity across date changes
Guest invitation expiry is exclusive next-day midnight Asia/Jakarta, stored in UTC. Within one credential generation the persisted expiry ceiling may only tighten; date writers must evaluate the old current state under the Wedding lock before changing dates and persist terminal invalidation when already invalid. Never resurrect via postponement, rotate on detail updates, or automatically extend. Only explicit Owner recovery replacement can start a new generation; full writer integration is required before public access is enabled.
