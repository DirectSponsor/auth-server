-- Migration: add token_version column to users table
-- Run once on the auth server:
--   mysql -u <user> -p <dbname> < scripts/migrate-token-version.sql
--
-- Effect: existing users get version 1. When a user changes their password,
-- change-password.php increments this. Any JWT containing tok_ver != current
-- value is rejected by validateJWTVersion() and jwt-refresh.php.
-- Tokens issued before this migration lack tok_ver entirely; those are still
-- accepted by validateJWT() (signature+expiry only) but rejected by
-- validateJWTVersion(). They expire naturally within the normal jwt_expiry window.

ALTER TABLE users
    ADD COLUMN token_version INT NOT NULL DEFAULT 1
    COMMENT 'Incremented on password change to revoke outstanding JWTs';
