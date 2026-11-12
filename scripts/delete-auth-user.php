<?php
/**
 * Delete Auth Server User
 * Run on auth.directsponsor.org via: php delete-auth-user.php <username>
 */

$username = $argv[1] ?? '';
if (!$username) {
    echo "Usage: php delete-auth-user.php <username>\n";
    echo "Example: php delete-auth-user.php evans\n";
    exit(1);
}

echo "Deleting user from auth server: $username\n";
echo "=========================================\n";

require_once '/var/www/auth.directsponsor.org/public_html/config.php';

try {
    $pdo = new PDO(
        "mysql:host=$auth_db_host;dbname=$auth_db_name",
        $auth_db_user,
        $auth_db_pass
    );
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    // First, look up the user to confirm they exist
    $stmt = $pdo->prepare("SELECT id, username, email FROM users WHERE username = ?");
    $stmt->execute([$username]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$user) {
        echo "⚠️  User '$username' not found in auth server\n";
        exit(0);
    }

    echo "Found user: ID={$user['id']}, username={$user['username']}, email={$user['email']}\n";

    $pdo->beginTransaction();

    // Delete from users table (main record)
    $stmt = $pdo->prepare("DELETE FROM users WHERE username = ?");
    $stmt->execute([$username]);
    echo "✅ Deleted from users table\n";

    $pdo->commit();

    echo "\n✅ User '$username' (ID: {$user['id']}) deleted from auth server\n";
    echo "Note: Run delete-user.sh on RN1 to clean up site data.\n";

} catch (PDOException $e) {
    if (isset($pdo)) $pdo->rollBack();
    echo "❌ Database error: " . $e->getMessage() . "\n";
    exit(1);
}
