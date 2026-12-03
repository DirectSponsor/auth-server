# Auth Server TODOs

- [ ] Verify the remote snapshot at the next authorised deploy (no test deploy).
  The local `deploy.sh` now expands `$REMOTE_BACKUP_DIR` locally and `$ts` on
  es3. Confirm a dated archive under `/var/backups/auth-server/code/`; the
  only archive there at the read-only 2026-12-01 check was the old literal
  `auth-server-$ts.tar.gz` (dated 2026-11-29). The local fix has not yet been
  run on es3. (Local script fixed 2026-12-01)
- [ ] **Remove the junk empty `<folder id="">` entry from Syncthing's `config.xml`** — harmless, but
  it is an entry with no ID. Back the file up before editing it. (Found 2026-11-29)

## Account deletion — live & tested (deployed 2026-11-02)

- [x] End-to-end tested by Andy (request → email → cancel) 2026-11-02
- [ ] Deploy site links: clickforcharity `deploy.sh`, directsponsor `deploy.sh --auto`
      (roflfaucet already live)
- [ ] Cross-site data removal — pull model agreed: `api/deleted-users.php?since=TS`
      endpoint + per-site cron. Design in `account-deletion/README.md` §Follow-up.
- [ ] Optional: block sign-in while a deletion is pending (check
      `.deletion-requests/` at login)

See `~/work/projects/servers/SERVERS_OVERVIEW.md` for server state.

---

## Moved out of AGENTS.md (2026-11-30)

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
