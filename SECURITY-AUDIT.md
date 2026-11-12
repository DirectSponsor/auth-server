# Auth Server Security Audit
Static analysis of auth/website/ + client auth.js — September 2026
DO NOT COMMIT secrets or credential values into this file.

---

## Still to do


**H2. JWT stored in localStorage**
XSS on any network site can steal the shared session.
Fix: HttpOnly cookies. Bigger architectural change — low priority vs other work.

**H5. api/get_balance.php — no auth, wildcard CORS**
Anyone can read any user's balance.
Accepted as a public read for now — revisit if needed.

**M1. validateJWT() doesn't check iss or aud claims**
Low exploitability with a strong secret, but worth tightening eventually.

**M2. No CSRF tokens on login/signup/change-password forms**
Also: set session cookie SameSite=Lax explicitly.

**M3. JWT accepted as GET parameter in change-password.php**
Ends up in server logs. Fix: accept token only in Authorization header.

**M4. SMTP TLS certificate verification disabled**
verify_peer => false in email-helper.php. Magic links can be intercepted on a compromised network.
Fix: remove the verify_peer overrides.

**M5. .htaccess CORS header conflicts with PHP dynamic CORS**
Fix: remove CORS headers from .htaccess, let PHP own it entirely.

**M6. localhost and 127.0.0.1 in production redirect whitelist**
Remove from live server config.

**L1. Admin panel not IP-restricted**
admin-users.php reachable from any IP, password-only protection.
Fix: add IP allowlist in .htaccess.

**L2. No rate limiting on password login form**
Magic link has rate limiting; password form does not.
Fix: apply same checkRateLimit() pattern from magic-login.php.

**L3. $jwt_algorithm config variable silently ignored**
createJWT() hardcodes HS256. Remove the variable or use it.

---

## Done

**C1 + C2. JWT secret was in git and was weak** (fixed 2026-10-21)
Was "simple_secret_2025" written verbatim in roflfaucet/AGENTS.md.
Rotated to 64-char random value stored in /etc/jwt-secret. Removed from all docs.

**H1. JWT delivered in URL query parameter (?jwt=)** (fixed 2026-11-12)
Appeared in Apache access logs, browser history, Referer headers.
Fixed: auth server now redirects with #jwt= fragment (never reaches server); all four
network sites (roflfaucet, directsponsor.net, clickforcharity.net, faucetlist.org) updated
to read from location.hash and strip it after use.

**C3. api/sync.php had no authentication and wildcard CORS** (fixed 2026-11-12)
Any browser could POST to grant any user admin role or any balance.
Fixed: POST now requires Bearer JWT (validateJWTVersion); CORS uses setCorsHeaders().

**C4. Open redirect in validateRedirectUri()** (fixed 2026-11-12)
strpos() prefix check allowed https://roflfaucet.com.evil.com as a redirect target.
Fixed: config.php now uses parse_url() + exact host allowlist.

**H3. SSO bridge postMessage used target '*'** (fixed 2026-11-12)
Any page iframing the bridge received user_id, username, email.
Fixed: postMessage now targets the verified referrer origin only.

**H4. api/faucet-sync.php had no auth and wildcard CORS** (fixed 2026-11-12)
Fixed: POST now requires Bearer JWT; CORS uses setCorsHeaders().

**H6. Password change did not invalidate outstanding JWTs** (fixed 2026-11-12)
Stolen token stayed valid for up to 1 hour after password change.
Fixed: token_version column in users table (migration: scripts/migrate-token-version.sql,
already run on es3-auth). change-password.php increments it; validateJWTVersion() checks it;
jwt-refresh.php rejects revoked tokens. Tested end-to-end — password change immediately
logs out active sessions on all sites.
