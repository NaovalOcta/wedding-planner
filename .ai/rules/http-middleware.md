---
paths:
  - '{bootstrap/app.php,app/Http/Middleware/GuestRsvpWeb.php}'
---

# Http Middleware

## Render Guest failures through scoped framework exception callbacks
Laravel's routing pipeline can render exceptions inside $next before a route middleware catch sees them. Keep Guest validation redirects token-free, input unflashed, and exception logs payload-free in framework callbacks scoped to the named Guest/credential routes. Preserve normal Auth and management exception behavior elsewhere; apply no-store/no-referrer to both success and error responses.
