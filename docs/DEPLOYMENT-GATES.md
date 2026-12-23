# Max VPN friends portal: remaining stages

This plan is for the new friends service. It grants no permission to change
the owner's existing sing-box/Reality service.

## 1. Finish isolated integration

The offline application suite covers registration → pending review → admin
approval → mocked node confirmation → user login → subscription. Next, use a
disposable MySQL database and a separate test 3x-ui/Xray instance to verify
the real panel API, concurrent-source-IP setting, traffic counters, budget
pauses, retry behavior, and CSRF in a browser. Verify Shadowrocket imports the
subscription on a test device. No personal node credentials are used.

## 2. Read-only VPS inventory

Before choosing ports or container limits, inspect current listeners, service
ownership, firewall policy, Docker availability, memory, disk, public traffic
allowance and billing cycle. Record the personal service's process, ports and
data paths as protected. This stage makes no VPS changes.

## 3. Present and approve a concrete VPS change set

The VPS will need a new, separate friends proxy instance (Xray/3x-ui), a new
inbound port, the portal's PHP application, its own database, worker and
scheduler, separate persistent volumes, and an HTTPS entry for the website.
DNS changes are needed if a new domain is chosen. The 3x-ui management API
should be reachable only from the portal's private network, not from the
public Internet. Exact ports, paths, resource limits and rollback commands
must be filled in after stage 2 and shown to the owner before any write.

Do not use the upstream `install.sh` or `docker/docker-compose.yml`: they
install a combined stack, bind port 8080 broadly, set an empty MySQL root
password, and the Dockerfile's PHP 8.3 does not satisfy the current lockfile.
The friends deployment must use new service names, credentials, network and
volumes. It must not mount, restart or modify the personal proxy's files.

## 4. Live acceptance and rollback

Open one disposable friend account, verify registration, admin review,
subscription QR/import, connectivity, one-user quota, source-IP limit,
traffic accounting, shared budget cutoff and recovery. Confirm the personal
service is still reachable, compare VPS memory/CPU/network use, and verify the
provider's traffic meter separately. Rollback stops only the new friends
services and removes only their new firewall/DNS entries; personal processes
and files stay untouched.

## Current limits

The 700 GB friend budget is a periodic proxy-counter cutoff, not a hard cap on
provider-billed transfer. The 200 GB personal allowance is a planning reserve,
not a separate VPS bandwidth partition. Sharing one VPS still shares CPU,
RAM, public IP and the provider's traffic allowance. Paid subscriptions are a
later phase and are not part of this private MVP.
