<?php
/**
 * One-shot migration: adds token_version column to users table.
 * Run once on the server, then delete (or just leave — it's harmless to re-run).
 *
 * Usage (from the server):
 *   php /var/www/auth.directsponsor.org/public_html/../scripts/run-migrate-token-version.php
 *
 * Or run remotely from your laptop:
 *   ssh es3-auth "php /var/www/auth.directsponsor.org/scripts/run-migrate-token-version.php"
 */

// Load auth server config (gets DB credentials from config.local.php)
define('RUNNING_MIGRATION', true);
require_once __DIR__ . '/../auth/website/config.php';

try {
    $db = getAuthDB();

    // Check if column already exists (safe to re-run)
    $cols = $db->query("SHOW COLUMNS FROM users LIKE 'token_version'")->fetchAll();
    if ($cols) {
        echo "OK: token_version column already exists. Nothing to do.\n";
        exit(0);
    }

    $db->exec("ALTER TABLE users ADD COLUMN token_version INT NOT NULL DEFAULT 1
               COMMENT 'Incremented on password change to revoke outstanding JWTs'");

    // Verify
    $count = $db->query("SELECT COUNT(*) FROM users")->fetchColumn();
    echo "OK: token_version column added. {$count} existing users set to version 1.\n";

} catch (Exception $e) {
    echo "ERROR: " . $e->getMessage() . "\n";
    exit(1);
}
