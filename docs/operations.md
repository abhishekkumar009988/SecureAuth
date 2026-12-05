# Operations

## Environments

Use distinct keys, databases, Redis instances, buckets and sender credentials in staging and production. Set the externally visible origin in APP_URL and FRONTEND_URL. Set APP_ENV=production, APP_DEBUG=false, AUTH_COOKIE_SECURE=true and SESSION_SECURE_COOKIE=true. The same keys must reach every web instance and queue worker.

For the TLS overlay set FRONTEND_URL, TLS_DIR, SMTP_HOST, SMTP_PORT, SMTP_USERNAME, SMTP_PASSWORD and SMTP_FROM in the root environment. TLS_DIR contains fullchain.pem and privkey.pem. Only the HTTPS entry point should be reachable publicly. Set TRUSTED_PROXIES in backend/.env to the controlled TLS proxy's actual IP or CIDR so rate limiting sees the client address. Configure SMTP transport security and renew certificates at the edge.

~~~sh
docker compose -f docker-compose.yml -f docker-compose.production.yml up -d --build
~~~

Use a secrets manager for hosted environments. Pin deployment image digests after testing. Check /health/live and /health/ready before switching traffic. Adjust FPM worker count using measured RSS, bcrypt cost and available database connections. The manual GitHub deployment workflow requires the DEPLOY_ENABLED repository variable and an authorized HTTPS DEPLOY_HOOK secret in the production environment.

## Mail, sign-in providers and photos

Set GOOGLE_CLIENT_ID and GOOGLE_CLIENT_SECRET or GITHUB_CLIENT_ID and GITHUB_CLIENT_SECRET. Configure the precise public callback ending in /oauth/google/callback or /oauth/github/callback. Only enabled providers appear on login. Link an existing account from Connected accounts after signing in. GitHub must return a verified primary email. Apple sign-in is unavailable.

With AVATAR_DISK=s3 configure AWS_ACCESS_KEY_ID, AWS_SECRET_ACCESS_KEY, AWS_DEFAULT_REGION, AWS_BUCKET, AWS_ENDPOINT and AWS_USE_PATH_STYLE_ENDPOINT for a private bucket. Local photos use the persistent accounts volume. Periodically refresh the packaged disposable-domain list and review the diff. The upstream license accompanies the data.

## Monitoring

Set METRICS_ENABLED=true and METRICS_TOKEN in backend/.env. Save the same token in an operator-controlled file readable by Prometheus. Point METRICS_TOKEN_FILE at that file and set GRAFANA_PASSWORD. The monitoring overlay binds ports 9090 and 3000 to loopback. Grafana provisions the Prometheus data source. Query secureauth_http_requests_total, secureauth_http_duration_seconds_total, secureauth_identity_queue_depth and secureauth_failed_jobs for live data.

~~~sh
docker compose -f docker-compose.yml -f docker-compose.monitoring.yml up -d
docker compose exec worker php artisan queue:failed
~~~

The default worker uses queue:work. Horizon is included for operators who enable its supervisors. The supplied Horizon config consumes the identity and default queues. Enable its Compose profile with docker compose --profile horizon up -d horizon. Horizon routes require a current administrator bearer token. Liveness and readiness expose minimal status.

## Backups and recovery

Install age and keep the decrypting identity away from the app host. Set BACKUP_RECIPIENT to the public key and run sh scripts/backup.sh. It writes an encrypted InnoDB snapshot. Copy it to separate storage and schedule retention against a recovery-point target. A daily snapshot schedule has an up-to-24-hour recovery-point target. Binary-log archiving can reduce it.

Rehearse a restore with AGE_IDENTITY, RESTORE_DATABASE=restore_drill and sh scripts/restore.sh followed by the encrypted filename. The script creates a fresh database and stops if the name is already taken. Verify account counts, photo ownership, profile reads and revocation. Back up photos and encryption keys separately. Measure the actual recovery time in a rehearsal.
