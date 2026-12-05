# SecureAuth delivery record

Test date · December 5, 2026

## Company requirements

| Acceptance item | Status | Evidence |
|---|---|---|
| Separate backend and frontend source | PASS | Laravel and Vite projects, both dependency lockfiles, migrations, configuration examples and setup instructions |
| Register with name, email and password | PASS | Compatibility endpoint accepts the three fields. Versioned forms enforce confirmation. |
| Server validation and bcrypt | PASS | PHPUnit checks invalid input, duplicate normalized email, local disposable domains, compromised-password rejection and the stored bcrypt hash. |
| Login and signed JWT | PASS | A verified account obtains a JWT. Invalid credentials, suspended accounts and pending verification are rejected. |
| Protected user endpoint | PASS | PHPUnit accepts a valid session and rejects missing, expired, invalid and revoked credentials. |
| React registration, sign-in and validation | PASS | Jest and desktop and mobile browser workflows |
| Protected account, real name and email | PASS | Live MySQL-backed registration, reload, profile edit and route-guard tests |
| Logout and server-side invalidation | PASS | Old access token rejected after logout. Protected navigation returns to sign-in. |
| Local setup and documentation | PASS | Native PHP/Vite/worker/Mailpit flow exercised. All five migrations ran on SQLite and MySQL. |
| Public GitHub repository | PASS | [https://github.com/abhishekkumar009988/SecureAuth](https://github.com/abhishekkumar009988/SecureAuth). The submission branch is main. |

## Execution record

| Area | Status | Command or observation |
|---|---|---|
| PHP tests | PASS | `vendor/bin/phpunit`. 18 tests and 136 assertions, including queued email timing and address-change confirmation. CI runs the suite on SQLite and MySQL. |
| Frontend tests | PASS | `npm test`. 10 Jest and React Testing Library tests. |
| Browser tests | PASS | `npm run e2e`. 4 Playwright cases across desktop and 390 × 844 mobile Chromium. Real Laravel, MySQL, Redis queue and Mailpit SMTP. Code and link verification both exercised. |
| Browser build | PASS | `npm run build`. TypeScript and Vite production bundles emitted. The separate Swagger UI bundle produces a size warning. |
| Concurrency | PASS | Two simultaneous requests per case. Registration returned 201/422, verification 204/422 and refresh 200/401. |
| Protected observability | PASS | Liveness and readiness succeeded, missing metric credentials returned 404, an authorized scrape succeeded and unauthenticated Horizon access returned 403. |
| Production dependency audits | PASS | Composer audit and npm audit --omit=dev returned zero advisories. Full npm audit reports 18 moderate advisories in the Jest/glob/minimatch development dependency chain. |
| Clean source archive | PASS | Extracted into an empty folder. Composer install and npm ci succeeded from the committed locks. Fresh SQLite migrations, PHPUnit, Jest and the production build were repeated. |
| Source scan | PASS | Gitleaks scanned the Git history and found no leaks. The archive contains source and configuration examples. |
| Configuration | PASS | Base, production TLS and monitoring Compose files passed Compose config validation. |
| Docker build and startup | PASS | GitHub Actions built and started Compose, checked readiness and migrations, and ran four desktop and mobile browser cases through Nginx. Concurrent registration, email verification and token refresh also passed. [CI run](https://github.com/abhishekkumar009988/SecureAuth/actions/runs/47508951571) |
| Load | PASS / FAIL | 10 and 100 virtual users met the 300 ms read gate with OPcache enabled. 500 missed it. The 1,000-user stage was withheld. See performance notes. |
| External OAuth | BLOCKED | Google and GitHub routes implemented. Google callback and account-collision behavior tested with provider fixtures. Actual provider credentials and a real callback deployment are required for live verification. |
| Gmail OTP | NEEDS SENDER | The Gmail launcher checks the sender's App Password using SMTP over TLS before starting the app. Registration and six-digit verification passed with a test inbox. Delivery to an actual Gmail inbox still needs a configured sender and recipient. |
| Production TLS and S3 | BLOCKED | The app served private local photos in testing. A production certificate and optional object storage were unavailable. |

## Implementation phases

| Phase | Status | Coverage and remaining items |
|---|---|---|
| 1 · Architecture | PASS | Relational schema, API contracts, authorization model and setup |
| 2 · Core assignment | PASS | Mandatory application behavior, automated tests and source publication. |
| 3 · Advanced authentication | PASS for tested flows | Verification by code or link, resend limits, recovery, password change, refresh rotation and revocation |
| 4 · Frontend | PASS for tested flows | The app opens directly to sign-in on desktop and mobile. Registration, recovery and account management use separate screens. The optional Three.js introduction is at `/welcome`. |
| 5 · Account management | PASS for tested flows | Profile photo, name and email changes, security activity, devices, preferences and admin restrictions. External OAuth requires live provider testing. |
| 6 · Database and concurrency | PASS for tested flows | MySQL row locks, uniqueness, per-user queries, scoped privileges, Redis and concrete concurrent-operation results |
| 7 · Validation and load | FAIL at 500-user latency target | Functional suites pass. Sustained, spike, failover and higher-load authentication measurements remain open. |
| 8 · Infrastructure | PASS for local and CI stacks | The default Compose deployment passed hosted integration tests. Production hosting, TLS, monitoring and backup restoration still need testing in the target environment. |
| 9 · Documentation and submission | PASS | Public repository URL, setup, diagrams, screenshots, interactive OpenAPI, Postman collection, performance notes and an unsent submission draft are included. |

Optional TOTP, Apple sign-in, transactional outbox, a dedicated idempotency-key store, automated backup retention, Sentry, full analytics and high-availability infrastructure are not implemented. Social-only accounts can sign in with their linked provider. Password-based reauthentication currently limits some changes for these accounts. Full independent security review and benchmarking on the intended deployment remain pending.

## Source locations

- `backend/app/Services` and `backend/app/Http` contain authentication rules, challenge consumption, access checks, sessions and API controllers.
- `backend/database/migrations` contains the schema. `backend/tests/Feature` contains the PHP test suites.
- `frontend/src` contains the actual pages, API client and access guard. `frontend/tests` contains unit and browser tests.
- `infrastructure`, `scripts`, `load-tests` and `.github/workflows` contain runtime configuration, operational tools and verification workflows.
- `docs` contains the API, setup supporting material, benchmarks, screenshots and submission draft.
