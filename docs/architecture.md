# Architecture

React Router and Laravel share one origin. Vite proxies API requests during development. In Compose, Nginx serves the compiled client and sends requests to either PHP-FPM instance.

~~~mermaid
flowchart TD
  B["Browser"] --> N["Nginx"]
  N --> A["Laravel instance 1"]
  N --> C["Laravel instance 2"]
  A --> M["MySQL primary"]
  C --> M
  A --> R["Redis"]
  C --> R
  R --> W["Mail worker"]
  W --> P["Mailpit or SMTP"]
~~~

~~~mermaid
erDiagram
  USERS ||--o{ USER_SESSIONS : opens
  USER_SESSIONS ||--o{ REFRESH_TOKENS : rotates
  USERS ||--o{ VERIFICATION_CHALLENGES : verifies
  USERS ||--o{ ACTIVITY_LOGS : records
  USERS ||--o{ SOCIAL_ACCOUNTS : connects
  USERS ||--o{ MODEL_HAS_ROLES : holds
  ROLES ||--o{ MODEL_HAS_ROLES : grants
~~~

The database enforces unique email addresses, provider identities and account-purpose challenges. Account rows are locked when consuming challenges, changing passwords and rotating cookies. Profile edits carry a version number. An outdated version yields HTTP 409.

**Tokens.** React keeps a 15-minute access JWT in memory. Its signed claims identify the issuer, audience, account, device session, unique token and validity window. Protected requests check current account and session state. Redis stores positive revocations when configured as the cache store. MySQL remains authoritative. Each successful refresh replaces the opaque cookie. Only a digest is stored. Replay revokes the device session. Remember me extends the maximum session from 7 to 30 days. Web Locks serialize refreshes across tabs in supported browsers.

**Email.** Registration creates a pending user. An encrypted job sends a code and a verification link. Both reference the same challenge. A deliberate POST consumes the link after the browser removes the token from the URL fragment. Codes last 5 minutes. Links last 15 minutes. The worker drops stale verification messages. After-commit dispatch has a crash window between commit and enqueue. The user can resend after a minute. A durable outbox would close the dispatch window.

**Storage and scaling.** Photos are decoded, resized and re-encoded to WebP. A shared volume serves one machine. Configure a private S3-compatible disk when running multiple hosts. Keep security reads on the primary. Reporting replicas, a connection proxy and activity archives can be added when measurements justify them. The Compose demonstration runs two application instances on a single host.
