---
paths:
    - '{app/Actions/Weddings/DetermineWeddingLifecycleStatus.php,routes/console.php,config/app.php}'
---

# Weddings

## Separate Wedding calendar time from account retention

Keep the application and account retention on UTC, including the strict 30-day deletion boundary. Wedding lifecycle dates use Asia/Jakarta explicitly, including conversion of supplied instants. Register Wedding synchronization once at 00:01 Asia/Jakarta and account deletion once hourly UTC with overlap protection; neither schedule replaces the other.
