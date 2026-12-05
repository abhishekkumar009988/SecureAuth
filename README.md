# SecureAuth

A React and Laravel account app. Register with an email address, verify it and sign in to a private dashboard. The dashboard shows the account's name, email, devices and recent activity.

![Sign in on desktop](docs/screenshots/login-desktop.png)

## Get the source

~~~sh
git clone https://github.com/abhishekkumar009988/SecureAuth.git
cd SecureAuth
~~~

## Run with Gmail OTP

Open [SecureAuth in GitHub Codespaces](https://github.com/codespaces/new?repo=1484349967&ref=main). Fill in `GMAIL_ADDRESS` and `GMAIL_APP_PASSWORD` on the creation page. Use a [Google App Password](https://myaccount.google.com/apppasswords) for the sender account. Choose **Create codespace**, then open **SecureAuth** on port **8080**. Register with an address you can check and enter the six-digit code from the email.

For local Docker, run `python3 scripts/start_gmail.py` from a terminal. It prompts privately for the App Password, checks the SMTP login and starts the app at `http://localhost:8080`. The Gmail configuration gives the sender credential only to the queue workers.

## Run locally with Docker

Requires Docker with Compose v2.24 or newer and Python 3. From the repository root run the following commands. On Windows, `py` can be used in place of `python3`.

~~~sh
python3 scripts/setup.py
docker compose up --build
~~~

Open [SecureAuth](http://localhost:8080) to sign in. To register, select **Create an account**. Open [the local inbox](http://localhost:8025), enter the six-digit code or follow the verification link, then sign in. Mailpit captures local email without sending to a real address. The local API reference is at [Swagger UI](http://localhost:8080/docs/).

The setup script creates private environment files and generates separate application, JWT, MySQL and Redis secrets. Re-running it keeps existing values. Compose waits for MySQL and Redis, runs migrations, starts two PHP-FPM instances and a queue worker, and serves React through Nginx. Persistent volumes hold MySQL, Redis and photos. The [delivery record](PROJECT_STATUS.md) identifies which deployment configurations were exercised.

## Run the services separately

Use PHP 8.4 with Composer 2, Node 22.12+ or Node 24 with npm, and Mailpit. PHP needs PDO SQLite or PDO MySQL, mbstring, XML/DOM, bcmath, GD with WebP, zip, curl, fileinfo, OpenSSL, pcntl and posix. Linux or WSL works for the queue and Horizon packages. The default manual setup uses SQLite, a file cache and a database queue.

~~~sh
python3 scripts/setup.py
cd backend
composer install
php -r "if (!is_file('database/database.sqlite')) touch('database/database.sqlite');"
php artisan migrate
php artisan serve --host=127.0.0.1 --port=8000
~~~

In separate terminals, run the worker from `backend/`, Mailpit on SMTP port 1025 and HTTP port 8025, and Vite from `frontend/`.

~~~sh
# Terminal 2, from backend/
php artisan queue:work --queue=identity,default --sleep=1
~~~

~~~sh
# Terminal 3
mailpit
~~~

~~~sh
# Terminal 4, from frontend/
npm ci
npm run dev
~~~

Open [the Vite app](http://localhost:5173). Its proxy forwards `/api` and `/oauth` to Laravel. Keep the browser origin and `FRONTEND_URL` identical, including the hostname and port. DNS and the Have I Been Pwned range API need outbound connectivity for registration. An unavailable password service returns a retryable error. For an isolated test environment set `EMAIL_CHECK_DNS=false` and `PASSWORD_BREACH_CHECK=false` **only in that test environment**. Ownership verification, the local disposable-domain list, password strength and bcrypt still apply.

To use a separate MySQL database, create an empty utf8mb4 database, grant an application user access to it, set `DB_CONNECTION=mysql`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME` and `DB_PASSWORD` in `backend/.env`, then run `php artisan migrate`. For Redis set `REDIS_CLIENT=predis`, the host and password, `CACHE_STORE=redis`, `SESSION_DRIVER=redis` and `QUEUE_CONNECTION=redis`. Restart workers after configuration changes.

## Recruitment requirements

| Requirement | Implementation |
|---|---|
| Registration and validation | `POST /api/register` accepts name, email and password. The versioned form additionally requires confirmation. |
| bcrypt | Laravel hashes passwords on the server and verifies them during login. |
| Login and JWT | `POST /api/login` returns a signed access token after email verification. |
| Protected profile | `GET /api/user` checks the bearer token, account and active session. |
| React screens and route guard | `/register`, `/verify`, `/login` and `/account`. A protected link returns visitors to sign-in. |
| Logout | `POST /api/logout` revokes the device session. React clears its token and redirects. |
| Separate source and setup | `backend/` for Laravel, `frontend/` for React, committed dependency locks and this guide. |

The API uses JSON and the browser sends `X-SecureAuth: 1` on authentication requests. Protected calls also send `Authorization: Bearer <access_token>`. Refresh uses the HttpOnly cookie from the same origin. Use the [Postman collection](docs/postman/SecureAuth.postman_collection.json) and [local environment](docs/postman/Local.postman_environment.json) to try the endpoints. Set a test email on a mail-capable domain and supply the password and verification code locally. The login request saves the JWT into the current Postman environment. [OpenAPI specification](docs/openapi.json)

## Account features

- Email verification by code or single-use confirmation link, recovery by email, password changes and verified changes of email.
- Remember me, session restoration after reload, refresh rotation, device-specific or all-device logout and security activity.
- Profile name and photo, light and dark themes, connected accounts and administrator-only account controls.
- Optional Google and GitHub login through Socialite. Configure actual provider credentials to show their buttons. An existing email account requires an explicit link from its settings.
- To grant admin access to an existing verified account, run `php artisan identity:admin reviewer@example.org` from a trusted backend console.

## Tests

~~~sh
# backend/
vendor/bin/phpunit
vendor/bin/pint --test
composer audit

# frontend/
npm test
npm run build
npm audit --omit=dev
npx playwright install chromium
~~~

For the browser suite start the API, worker, Mailpit and Vite as above using disposable test data. For the default test URL set `FRONTEND_URL=http://127.0.0.1:5173` in the test backend and the two external test checks to false. Run `npm run e2e` from `frontend/`. Set `TEST_ORIGIN` and `MAILPIT_URL` to use different loopback ports. Tests cover both a desktop and a phone viewport. The local inbox receives real queued messages.

Use `python3 scripts/concurrency.py --port 5173` on that test stack to exercise simultaneous registration, verification and refresh. On a configured Compose stack change the port to 8080 and use the testing email settings with a fresh rate-limit window. The load scenario and measured results are in [performance notes](docs/performance.md).

[Architecture and schema](docs/architecture.md) · [Deployment, monitoring and recovery](docs/operations.md) · [Delivery record](PROJECT_STATUS.md) · [Mobile screenshot](docs/screenshots/login-mobile.png)
