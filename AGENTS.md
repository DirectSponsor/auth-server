# auth-server — agent guide

Shared rules: `../../AGENTS.md` (house) and `../AGENTS.md` (network — shared auth, ads, deploy).

## Index

| Section | Use it for |
|---|---|
| **Brief** | What this is and who depends on it |
| **Current** | Live state as of 2026-11-29 |
| **Data** | Code path, database, flat files, secrets, backups |
| **Endpoints** | Every URL and what it does |
| **Auth model** | JWT, redirects, revocation — the part sites rely on |
| **Deploy** | `deploy.sh`, and the three ways it bites |
| **Gotchas** | Known traps, dated |
| **Open** | Tracked work, with pointers |
| **Archive** | Superseded history |

## Brief

The login system for every site in the network. One account works on roflfaucet, clickforcharity,
faucetlist, directsponsor and satoshihost: the user authenticates here, and the sites receive a
shared JWT plus synced profile/balance data. Plain PHP against MySQL, no framework.

If this is down, nobody can log in anywhere. Treat it as the most fragile piece of the network.

## Current (2026-11-29)

| Thing | State |
|---|---|
| Live | `https://auth.directsponsor.org/` — `/` answers **403 by design** (`index.php`), the entry point is `/jwt-login.php` (200) |
| Server | `es3-auth` — `86.38.200.119`, root over key `hp3`. The alias `hub` is **the same box** (same machine-id, same IP); the older docs use `hub` |
| Stack | PHP 8.2.36, Apache, MySQL `directsponsor_oauth`, plus flat files under `/var/directsponsor-data/` |
| Users | 293 rows in `users`, 647 in `login_log` (2026-11-29) |
| Code (local) | `~/work/projects/auth-server/auth/website/` → 26 files |
| Code (live) | `/var/www/auth.directsponsor.org/public_html/` → 27 files: the same 26 plus `config.local.php`, which is never in git |
| Admin | `https://auth.directsponsor.org/admin-users.php`, password from `config.local.php` |
| Backups | Weekly full (Sun 02:00), nightly DB (Mon–Sat 02:00), verified daily 06:00, to two servers |

## Data

| Path | What it is |
|---|---|
| `auth/website/` | All the code. `api/` holds the endpoints the sites call |
| `/var/www/auth.directsponsor.org/public_html/config.local.php` | Live secrets: `$auth_db_*`, `$jwt_secret`, `$jwt_issuer`, `$jwt_expiry`, `$jwt_algorithm`, admin password. Not in git, excluded from the deploy, mode 0644 in the docroot (PHP executes it, so it does not leak — but do not rely on that) |
| `~/secrets/auth-server/config.local.php` (on hp3) | The editable master of that file, since 2026-10-21 |
| MySQL `directsponsor_oauth` | `users` (credentials, `token_version`, reset/magic/verification tokens) and `login_log` |
| `/var/directsponsor-data/userdata/` | `balances/` (433 files), `avatars/`, `balance-tiers/` |
| `/var/directsponsor-data/users/` | Three `*.txt.backup` files from the pre-database era — nothing reads them |
| `/var/directsponsor-data/logs/`, `sync.log*` | Logs. `conflict-resolver.log` is 29 MB of a dead cron (see Gotchas). `sync.log` was 50 MB on 2026-11-29; `/root/rotate_logs.sh` only rotates it once it passes a size threshold, so it grows for days at a time |
| `/etc/ds-balance-secret`, `/etc/ds-notify-secret` | Shared secrets for site-to-site pushes, `root:apache` 0640 |

**Two stores, on purpose.** Logins and account metadata live in MySQL; **balances, avatars and
profiles are still flat files**, not database rows. A new site can therefore join with a JWT and a
file-sync call, without a schema. When changing anything that touches both, check both still agree
for a test user.

**What syncthing actually moves (2026-11-29).** One folder, id `userdata`, label `UserData`,
type `sendreceive`, fsWatcher plus an hourly rescan. It is shared by three machines, each mapping
the same folder id to **its own** path:

| Node | Syncthing home | Local folder path |
|---|---|---|
| `es3-auth` (this box) | `/var/directsponsor-data/.config/syncthing` | `/var/directsponsor-data/userdata` |
| `es7-roflfaucet` (device "ROFLFaucet") | `/var/roflfaucet-data/.config/syncthing` | `/var/roflfaucet-data/userdata` |
| `es1` (device "ClickForCharity") | `/var/clickforcharity-data/.config/syncthing` | `/var/clickforcharity-data/userdata` |

All three are connected and error-free (checked 2026-11-29, syncthing v1.30.0), and the copies are
live — balances updated that same day.

**The sync is a read path, not drift checking.** Balances are *written* centrally here
(`api/update_balance.php`), but site PHP still reads its **local** copy, so removing syncthing would
break these:

- roflfaucet: `session-bridge.php:223`, `admin/manage-roles.php:21`,
  `scripts/daily-balance-rollup.php:17`
- clickforcharity: `api/update-user-platforms.php` (reads *and* writes balances),
  `api/get-skipped-tasks.php`, `api/backup-userdata.php`

Because a site can also write its own copy, conflicts are possible; they are rare because most
writes funnel through this box (one conflict file in the ten months to November 2026). With the
merger dead, a conflict now stays unresolved instead of being merged.

**Why files and not API reads** (Andy's recollection, 2026-11-29, not verified against the original
decision): the aim was to keep requests between the boxes to a minimum and stay resource-frugal —
a balance file the site already holds costs nothing to read, where an API call per page view does.
That reasoning still holds for the busy end of the network: **roflfaucet** is the only site with
high-frequency balance traffic (games, chat polling). The others are deliberately slow —
clickforcharity's PTC model does one action per visit and a visit takes at least 15 seconds. Any move
to API reads has to survive roflfaucet's request rate; that is the open design question, not the
file layout itself.

## Endpoints

| URL | Does |
|---|---|
| `jwt-login.php` | Username + password form, and the magic-link / forgot-password links |
| `jwt-signup.php` | Registration; checks the IP against Project Honeypot HTTP:BL first (score ≥ 25, seen ≤ 60 days). Fails open if the key or DNS is missing |
| `verify-email.php`, `resend-verification.php` | Email verification |
| `magic-login.php`, `verify-magic.php` | 5-minute magic link; token invalidated on use |
| `forgot-password.php`, `reset-password.php` | Password reset by username; link carries `redirect_uri` |
| `change-password.php` | Requires a session; increments `token_version`, which logs every site out |
| `jwt-refresh.php` | Issues a new JWT; rejects revoked versions |
| `session-check.php` | What a site calls to confirm a session is still valid |
| `sso-bridge.php` | iframe bridge; `postMessage` targets the verified referrer origin only |
| `admin-users.php` | Password-protected dashboard: signups, activity, never-logged-in, per-site counts |
| `changelog.php` | Aggregates the changelogs of every site |
| `api/sync.php` | Profile/balance sync. GET reads; **POST requires a Bearer JWT**, plus the site service secret |
| `api/get_balance.php` | Balance read with **no auth and wildcard CORS** — accepted as deliberate (H5 below) |
| `api/update_balance.php`, `api/faucet-sync.php`, `api/send-notification.php` | Balance writes and notifications between sites |
| `index.php` | Deliberately answers 403 |

## Auth model

- **HS256**, signed in `config.php` (`createJWT`). The secret is `$jwt_secret` in
  `config.local.php`; the `/etc/jwt-secret` file that the sites read is a **copy** of it, not the
  source. Rotating means changing both.
- **Shared session contract.** The JWT is handed back in the URL **fragment** (`#jwt=…`, never the
  query string — fixed 2026-11-12, it used to land in access logs and Referers). The client library
  stores `user_id`, `username`, `combined_user_id` and `directsponsor_session` in `localStorage`.
- **Redirects** are an exact scheme + host allowlist (`$allowed_redirects` in `config.php`) compared
  with `parse_url()`. Prefix matching was an open-redirect bug, fixed 2026-11-12. Adding a site means
  adding four entries: with and without `www`, with and without the trailing slash.
- **Revocation** is `token_version` in `users`. `change-password.php` increments it;
  `validateJWTVersion()` rejects older tokens, so a password change logs out every site at once.
- Client integration detail lives in `AUTH_SERVER_INTEGRATION.md`.

## Deploy

```bash
cd ~/work/projects/auth-server && ./deploy.sh
```

Three things bite:

1. **It is interactive.** Two prompts (`Continue?`, then a deletion confirmation if any). It needs a
   real TTY — piping stdin stalls at the `read -n 1`, so drive it with a PTY.
2. **`git add -A auth/website` only.** Unrelated edits elsewhere in the repo are left alone (good),
   but a deploy of a dirty `auth/website` sweeps whatever is in there into its automatic commit. If
   you have unrelated work in progress there, stash it first.
3. **The deletion preview lies about one file.** `preview_deletions()` lacks the
   `--exclude='config.local.php'` that `deploy_files()` has, so it can announce that the live config
   is about to be deleted; the real rsync keeps it. Answer `y` and check afterwards that
   `config.local.php` is still there.

4. **The remote snapshot never accumulates.** `backup_remote_code()` escapes the timestamp inside
the ssh string, so it writes `auth-server-$ts.tar.gz` literally: every deploy overwrites the same
file in `/var/backups/auth-server/code/`. There is one remote rollback point, not a history — the
local tarballs in `~/backups/auth-server-deploys/` (last 6 kept) are the real snapshots.

It also pushes to `origin main` **before** the pre-deploy checks, so a failed deploy still leaves
commits pushed.

## Gotchas

- **Never mix PHP `date()`/`time()` with MySQL `NOW()` on this server.** PHP runs UTC, MySQL runs the
  local clock, so during BST every magic/reset/verification link was stored an hour expired. Fixed
  October 2026 by computing expiry DB-side (`DATE_ADD(NOW(), INTERVAL …)`). One clock only.
- **`config.local.php` is not in the repo and must never be.** Deployments exclude it; the live copy
  is edited on the server (or from the hp3 master) and survives every deploy.
- **`.htaccess` sends `Access-Control-Allow-Origin: https://roflfaucet.com` for every response**,
  while PHP sets CORS dynamically per origin. The two conflict (audit item M5); PHP wins in practice,
  but do not add another static CORS header there.
- **The conflict-resolver cron has been dead since 2026-01-18 16:00.** `/root`'s crontab runs
  `api/resolve-conflicts.php` every 10 minutes. The log shows it working until that minute, then
  43,070 consecutive `Could not open input file` lines (29.6 MB) — about 300 days of noise in
  `/var/directsponsor-data/logs/conflict-resolver.log`. The file is missing from the live docroot and
  the tracked copy sits at the **repo root**, not in `auth/website/api/`, and is deleted in the
  working tree. Decide: restore it properly, or drop the cron line and the log. This matters more
  than it looks: `syncthing-hub.service` still creates conflict files (one on 2026-11-24), so for
  roughly 300 days conflicts have been piling up with nothing merging them.
- **The sync daemon is `syncthing-hub.service`, not `syncthing` (2026-11-29).** It runs as user
  `apache` with home `/var/directsponsor-data/.config/syncthing` and is enabled. Checking
  `systemctl is-active syncthing` returns *inactive* and tells you nothing — use
  `systemctl status syncthing-hub`. It is what produces the `*.sync-conflict-*` files in
  `userdata/`; one appeared as recently as 2026-11-24.
- **Two names for one server.** `hub` and `es3-auth` are aliases for the same machine. Use `es3-auth`
  in new writing; `servers/AGENTS.md` holds the fleet naming.

## Open

- `SECURITY-AUDIT.md` — open items H2 (JWT in localStorage), H5 (`get_balance.php` public),
  M1–M6, L1–L3, each with the planned fix. Read it before touching auth code.
- `TODO.md` — account deletion is live; the cross-site data removal (pull model,
  `api/deleted-users.php?since=TS`) and the optional sign-in block are still to do.
- `README.md` §"TODO: backup improvements" — wants daily/hourly incremental copies of
  `/var/directsponsor-data/` instead of weekly-only.
- The dead conflict-resolver cron above, and what should replace it. A periodic *checker* (count
  `*.sync-conflict-*`, alert on any) probably fits the current rate better than a merger — decide
  after the tidy-up, not during it.
- **Retiring syncthing** would mean repointing the local-file readers listed under Data to API calls
  first. Bigger than it sounds; not a docs task.
- **How to keep balances updating reliably without a request per page view** — the reason the file
  sync exists. Split the two halves when this is taken up: writes already go through
  `api/update_balance.php` per event (roflfaucet's games are the only high-rate writer); reads are
  the cheap part today and are what would get expensive. Undecided, deliberately deferred.

## Archive

### 2026-11-29 — six abandoned scripts deleted

`full-system-cleanup.php`, `setup-id-recycling.php`, `clean-setup-id-recycling.php`,
`test-id-recycling.php`, `test-email.php`, `test-email-debug.php`. They were a September 2025
experiment in reusing deleted user IDs, abandoned; nothing referenced them, signup relies on
`AUTO_INCREMENT`, and recycling IDs is itself a privacy problem. Deployed and verified gone.

### 2026-11-12 — security sweep

JWT out of the query string (H1), `sync.php` and `faucet-sync.php` authenticated (C3/H4), open
redirect closed (C4), SSO bridge `postMessage` narrowed (H3), `token_version` revocation (H6).
Details in `SECURITY-AUDIT.md` under **Done**.

### 2026-10-21 — secret rotation

The JWT secret had been committed to git and was weak; rotated to a 64-character value and removed
from every doc (C1/C2).

*Last updated: 2026-11-29*
