# Auth Server Repository

[![Ask DeepWiki](https://deepwiki.com/badge.svg)](https://deepwiki.com/DirectSponsor/auth-server)

This repository mirrors the PHP authentication stack that runs on `auth.directsponsor.org`. It keeps the **code** (`auth/website/`) and the **runtime data** (`/var/directsponsor-data/` on the server) apart, so a deploy can never overwrite user data. The data directory is continuously synced by **`syncthing-hub.service`** (runs as user `apache`, home `/var/directsponsor-data/.config/syncthing`), which can leave `*.sync-conflict-*` files behind; the weekly backups are the recovery point.

> Agent-facing conventions, endpoint map and gotchas: **`AGENTS.md`** in this folder.

## Layout

```
auth-server/
├── auth/
│   └── website/           # PHP endpoints and helpers copied from backup
├── data/                  # Optional extracted copy of live JSON data (untracked)
├── deploy.sh              # Auth deploy script (see below)
└── README.md              # This file
```

- **`auth/website/`** is the source of truth for the code. Keep it under version control and push it to GitHub like any other site. The live copy is `/var/www/auth.directsponsor.org/public_html/`, which also holds `config.local.php` — that one file is never in git and never deployed.
- **`data/`** stays out of Git. When you need a local snapshot for testing, copy it with `rsync` from the production server into this folder, but never write it back through the deploy script.

## Deploy script

`deploy.sh` automates the usual workflow:

1. Ensures you are in the repo root and the `auth/website/` folder exists.
2. Auto-commits local changes (prompting for a message) and pushes to the GitHub remote.
3. Creates a timestamped tarball of `auth/website/` inside `$HOME/backups/auth-server-deploys`.
4. Backs up the remote copy (`/var/www/auth-server/website/`) before pushing.
5. `rsync`s the code to the remote host, excluding any `data/` folder to avoid overwriting live profiles/balances.
6. Sets permissions on the remote host to keep PHP runnable (matching the patterns from the other deploy script).

The configuration block at the top is already set for this network:

```bash
REMOTE_HOST="es3-auth"
REMOTE_CODE_PATH="/var/www/auth.directsponsor.org/public_html"
REMOTE_BACKUP_DIR="/var/backups/auth-server/code"
LOCAL_CODE_DIR="auth/website"
LOCAL_BACKUP_DIR="$HOME/backups/auth-server-deploys"
GIT_REMOTE="origin"
GIT_BRANCH="main"
```

It is interactive (two prompts) and needs a real terminal. Note that its deletion preview omits the
`config.local.php` exclude that the real rsync has, so it can claim the live config will be deleted
when it will not — `AGENTS.md` §Deploy has the details.

## Rebuilding the server

If the production server is wiped:

1. Clone this repo and copy `auth/website/` onto the server (e.g., `/var/www/auth-server/website/`).
2. Restore `config.local.php` — the JWT secret, database credentials and admin password — from the
   hp3 master (`~/secrets/auth-server/config.local.php`). `$allowed_redirects` is in the committed
   `config.php`.
3. Restore `/var/directsponsor-data` from the latest weekly archive in `/root/hub_backups/` on either
   backup server.
4. Run `deploy.sh` from the repo root to push any remaining tweaks and confirm the code works.

Add any new docs or scripts under this folder so your AI or colleagues know where to look.

## Backup to remote

`backup-to-remote.sh` runs weekly (Sunday 02:00) via cron on the production server and pushes a full snapshot to **two** backup servers. It captures:

- MySQL database dump (`directsponsor_oauth`) — all users, login_log, etc.
- Web files (`/var/www/auth.directsponsor.org/public_html/`)
- User data (`/var/directsponsor-data/`) — includes `users/` and `userdata/` flat-file profiles and balances

| Server | Host | Port | Notes |
|---|---|---|---|
| `backup-server` (servarica1) | `209.209.10.41` | 5829 | Primary |
| `backup-server-2` (dr4) | `198.23.194.19` | 22 | DediRock, 2.5TB |

Backups land in `/root/hub_backups/` on each server. The last 4 weekly archives are kept per server; older ones are pruned automatically. Logs go to `/var/log/hub-backup.log` on the auth server.

### TODO: backup improvements

- **More frequent incremental backups**: Weekly full backups may be too infrequent given active user signups and balance changes. Consider a daily or hourly incremental backup of just `/var/directsponsor-data/` and a nightly DB dump — these are small and fast. The weekly full backup can remain as the recovery snapshot.

To run a manual backup:
```bash
ssh hub 'bash /root/backup-to-remote.sh'
```

To restore from a backup, extract the archive and restore each component:
```bash
# On the auth server:
tar -xzf hub-full-YYYYMMDD-HHMMSS.tar.gz
tar -xzf hub-backup-*/webfiles.tar.gz -C /
mysql -u directsponsor_oauth -p directsponsor_oauth < hub-backup-*/database.sql
tar -xzf hub-backup-*/userdata.tar.gz -C /
```

## Admin dashboard

`auth/website/admin-users.php` is a password-protected admin page at `https://auth.directsponsor.org/admin-users.php`. It shows:

- Total users, new signups (7/30 day), email verification stats
- **Active users** — distinct users who logged in within 7/30 days
- **Never logged in** count — likely spam registrations
- Signups broken down by which site the user first registered from
- Login activity counts per site
- Searchable, sortable, paginated user table with signup date, signup site, login count, and last login
- **Filter dropdown** — filter by: all users, active (logged in), never logged in, unverified email

The admin password is set via `define('ADMIN_PASSWORD', '...')` in `config.local.php` (never committed to git).

> `config.local.php` must never live in `~/work` — as of 2026-10-21 the editable
> master is `~/secrets/auth-server/config.local.php` (hp3) and the live copy is
> `/var/www/auth.directsponsor.org/public_html/config.local.php` on es3-auth.
> `config.local.php.example` in this repo documents the variable names only.

## Monitoring

Site health checks (including the PTC page task-render check) live in a **separate repo**:

```
~/work/monitors/
├── check_links.py          # Playwright check: loads ptc.html, verifies tasks render
└── .github/workflows/      # GitHub Actions schedules (daily 9 AM UTC)
```

Telegram alerts are sent via the bot configured in GitHub Secrets (`TELEGRAM_BOT_TOKEN`, `TELEGRAM_CHAT_ID`). The VPS-based backup alerts (`/root/telegram-notify.sh`) are separate and live on the clickforcharity server itself.

---

## Spam protection

Signup (`jwt-signup.php`) checks the registering IP against [Project Honeypot's HTTP:BL](https://www.projecthoneypot.org/httpbl_api.php) DNS blacklist before creating an account.

- **How it works**: Fast DNS lookup against Honeypot's database — no HTTP calls, milliseconds per check
- **Thresholds**: Blocks IPs with threat score ≥ 25, active within last 60 days, with a non-zero visitor type (suspicious/harvester/spammer)
- **User experience**: Blocked users see a vague "not available" message; legitimate users are unaffected
- **Logging**: Blocked attempts are logged to the server error log with IP and threat details
- **Fail-safe**: If the API key is missing or DNS lookup fails, signups proceed normally

### Configuration

The API key is stored in `config.local.php` on the server (not in git):

```php
define('HTTPBL_API_KEY', 'your_key_here');
```

Get an API key at https://www.projecthoneypot.org/httpbl_configure.php

To test the key is working:
```bash
ssh hub 'php -r "echo gethostbyname(\"YOUR_KEY.1.1.1.127.dnsbl.httpbl.org\");"'
# Should return 127.1.1.1 (not the input string)
```
