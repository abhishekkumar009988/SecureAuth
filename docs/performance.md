# Performance measurements

These are local HTTP measurements on December 5, 2026. Four PHP 8.4.27 development-server workers with OPcache served real MySQL 8.4.7 and Redis 8.0.2. The host reported 9 logical CPUs and about 9.7 GiB of RAM. The client, server, queue and database shared the test machine. No external email or OAuth provider received load-test requests.

Each virtual user repeatedly read the protected profile, devices and activity of a synthetic verified account, then paused for one second. Each request checked the signature and active session. The proposed 300 ms p95 gate was applied to the combined read workload.

| Virtual users | Scheduled duration | Requests | Requests/s | Mean | p95 | p99 | HTTP errors | Gate |
|---:|---:|---:|---:|---:|---:|---:|---:|---|
| 10 | 10 s | 300 | 28.45 | 16.04 ms | 33.29 ms | 60.62 ms | 0 | PASS |
| 100 | 6 s | 1,485 | 210.33 | 99.06 ms | 297.37 ms | 327.49 ms | 0 | PASS |
| 500 | 6 s | 3,000 | 301.44 | 1,126.11 ms | 1,625.92 ms | 1,679.48 ms | 0 | FAIL |

The 500-user stage crossed the latency threshold. The 1,000-user stage was withheld after that failure. Login and registration load at scale, a sustained soak, failover, resource-utilization time series and production capacity remain unmeasured. These short stages do not establish sustained throughput or tail latency on an independent multi-host deployment.

An earlier 10-user run without OPcache returned 213 successful responses and a p95 of 319.89 ms. Local bcrypt cost 12 took 233.3 ms per hash on average across three hashes. Functional tests used a lower bcrypt cost. The read workload did not perform bcrypt hashing.

## Reproduce the read test

Start the local stack, verify a synthetic account through Mailpit, and obtain a short-lived access token from the login API. Set TEST_JWT in your shell session. Choose a local BASE_URL, VUS and DURATION, then run the following command from the repository root.

~~~sh
k6 run load-tests/read.js
~~~

For registration, verification and refresh races, run `python3 scripts/concurrency.py` against a local test stack. It creates a fresh account and reads its code from Mailpit. The expected concurrent results are 201/422 for duplicate registration, 204/422 for code verification, and 200/401 for refresh rotation. Production email DNS and breach-service checks are disabled only for deterministic integration runs.
