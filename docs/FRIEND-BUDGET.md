# Friends traffic budget — local implementation, not deployed

Default proposal: **700,000,000,000 bytes per cycle** (decimal 700 GB), measured as
proxy upload + download across users belonging to this independent database.
This is separate from per-user quotas. Configuration is in `backend/config/friend_budget.php`.

## Behavior

- Each accepted traffic delta is recorded in `friend_budget_periods` in the same
  database transaction as the source snapshot and user counters. Repeated samples
  do not spend the budget twice. Atomic increments protect concurrent node totals.
- Both single-user and batch sampling feed the ledger. A removed plan or disabled
  account does not exclude its observed traffic. Foreign node client names are ignored.
- User deletion and per-user quota resets do not erase already observed usage.
  The ledger has no foreign key to users and has no public reset endpoint.
- On exhaustion, all approved friends (including idle ones) receive a budget hold.
  Node updates target their `ch_user_<id>` client identifiers. Account logins remain
  available to enabled, approved users; fetching a subscription is blocked.
- New provisioning, queued provisioning, protocol switches, renewals and manual
  enables check the same budget before allowing traffic. Pending users cannot be
  provisioned through the queued or node-initialization paths.
- Failed node pauses are retried each minute; `traffic_disabled_at` is recorded only
  after the configured nodes acknowledge the update. No acknowledgement is not success.
- At a new cycle, only budget-held accounts that remain approved, enabled, unexpired
  and within their own quotas are resumed. Old ledger rows remain intact.
- `GET /admin-api/friend-budget` is admin-session-protected and reports usage and holds.
- New clients default to two concurrent source IPs through 3x-ui `limitIp`.
  This is not a reliable physical-device count; NAT can merge devices and one
  moving device can use multiple IPs. Live 3x-ui enforcement needs verification.

## Billing and enforcement limitations

This is **periodically sampled enforcement**, not a byte-perfect bandwidth firewall.
Overshoot can occur during the sampling interval, API failures, scheduler outages,
long-running connections or races with a concurrent node update. Proxy counters do
not necessarily include protocol overhead or equal the provider's billed transfer.
Acknowledging a client update also needs a live test to establish whether the chosen
Xray version immediately terminates already established connections.

The provisional cycle is day 1 at 00:00 UTC. `FRIEND_BUDGET_CYCLE_DAY` accepts 1–28;
`FRIEND_BUDGET_TIMEZONE` and `FRIEND_BUDGET_BYTES` are configurable. Confirm provider
period and units before deploying; do not change them mid-cycle without reconciling
the ledger. A sample spanning a cycle boundary is attributed to the new cycle in full.
Counter resets can hide traffic that was never sampled; deleting accounts/nodes before
their final sample can likewise lose unobserved bytes. Strict provider-budget protection
will need independent friend-egress metering and a service-specific network cutoff.

The 200 GB personal reserve is a planning allocation, not a reserved provider partition.
Two services on the same VPS still share CPU, RAM, network, public IP and billing.
Separate files/processes do not guarantee zero performance impact.

## Local verification

`backend/phpunit.budget.xml` uses SQLite in memory and mocked node drivers. It uses
the feature's real migrations but does not run unrelated upstream MySQL-only migrations.
Tests must run in a container with `--network none`; no real node credentials are loaded.
Production MySQL concurrency and live Xray enforcement still need isolated integration
tests before deployment. Never point this application at the personal service.

On 2026-09-30, `sh scripts/test-friend-budget.sh` passed: 20 tests and 77 assertions
with PHP 8.5.11 and SQLite in memory. `git diff --check` also passed. This verifies
the local application logic with mocked node responses, not production enforcement.

## Next gates

1. Verify the new frontend's CSRF cookie/header flow against a disposable
   end-to-end backend. The upstream `/admin-api/*` exemption has been removed;
   domain-helper task dispatch, retry and execution are disabled locally.
2. Supply an isolated MySQL/3x-ui integration environment.
3. Validate provider billing and actual flow termination with test clients.
4. Present explicit new ports, resource caps and rollback procedure before requesting
   permission for any VPS deployment. No present action authorizes changes to personal configuration.
