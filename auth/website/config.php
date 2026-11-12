<?php
// Auth Server Configuration
// For auth.directsponsor.org

// Load sensitive credentials from local config (not in git)
if (file_exists(__DIR__ . '/config.local.php')) {
    require_once __DIR__ . '/config.local.php';
} else {
    // Fallback defaults for template/documentation purposes
    $auth_db_host = 'localhost';
    $auth_db_name = 'directsponsor_oauth';
    $auth_db_user = 'directsponsor_oauth';
    $auth_db_pass = 'YOUR_DATABASE_PASSWORD_HERE';
    
    $jwt_secret = 'YOUR_JWT_SECRET_HERE';
    $jwt_algorithm = 'HS256';
    $jwt_issuer = 'roflfaucet';
    $jwt_expiry = 3600; // 1 hour
}

// Known redirect URIs (our own sites only)
$allowed_redirects = [
    'https://roflfaucet.com',
    'https://roflfaucet.com/',
    'https://www.roflfaucet.com',
    'https://www.roflfaucet.com/',
    'https://staging.roflfaucet.com',
    'https://staging.roflfaucet.com/',
    'https://clickforcharity.net',
    'https://clickforcharity.net/',
    'https://www.clickforcharity.net',
    'https://www.clickforcharity.net/',
    'https://satoshihost.top',
    'https://satoshihost.top/',
    'https://www.satoshihost.top',
    'https://www.satoshihost.top/',
    // Add localhost for testing
    'http://localhost',
    'https://satoshihost.ddns.net',
    'https://satoshihost.ddns.net/',
    'https://satoshihost.duckdns.org',
    'https://satoshihost.duckdns.org/',
    'http://127.0.0.1',
    'https://faucetlist.org',
    'https://faucetlist.org/',
    'https://www.faucetlist.org',
    'https://www.faucetlist.org/',
    'https://directsponsor.net',
    'https://directsponsor.net/',
    'https://www.directsponsor.net',
    'https://www.directsponsor.net/'
];

// Database connection function
function getAuthDB() {
    global $auth_db_host, $auth_db_name, $auth_db_user, $auth_db_pass;
    
    try {
        $pdo = new PDO(
            "mysql:host=$auth_db_host;dbname=$auth_db_name;charset=utf8mb4",
            $auth_db_user,
            $auth_db_pass,
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]
        );
        return $pdo;
    } catch (PDOException $e) {
        error_log("Auth DB Connection failed: " . $e->getMessage());
        die("Database connection failed");
    }
}

// Simple JWT functions
function base64UrlEncode($data) {
    return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
}

function base64UrlDecode($data) {
    return base64_decode(str_pad(strtr($data, '-_', '+/'), strlen($data) % 4, '=', STR_PAD_RIGHT));
}

function createJWT($payload) {
    global $jwt_secret;
    
    $header = json_encode(['typ' => 'JWT', 'alg' => 'HS256']);
    $payload = json_encode($payload);
    
    $base64Header = base64UrlEncode($header);
    $base64Payload = base64UrlEncode($payload);
    
    $signature = hash_hmac('sha256', $base64Header . "." . $base64Payload, $jwt_secret, true);
    $base64Signature = base64UrlEncode($signature);
    
    return $base64Header . "." . $base64Payload . "." . $base64Signature;
}

// Validate a JWT string; returns payload array on success, false on failure.
// Checks signature and expiry only — callers must verify sub/iss/aud as needed.
function validateJWT($token) {
    global $jwt_secret;
    $parts = explode('.', $token);
    if (count($parts) !== 3) return false;
    list($h, $p, $sig) = $parts;
    $expected = base64UrlEncode(hash_hmac('sha256', "$h.$p", $jwt_secret, true));
    if (!hash_equals($expected, $sig)) return false;
    $payload = json_decode(base64UrlDecode($p), true);
    if (!$payload || empty($payload['exp']) || $payload['exp'] < time()) return false;
    return $payload;
}

// Like validateJWT but also checks tok_ver against the DB.
// Use for write operations so a password change immediately invalidates outstanding tokens.
// Requires the token_version column added by migration: scripts/migrate-token-version.sql
function validateJWTVersion($token) {
    $payload = validateJWT($token);
    if (!$payload) return false;
    $userId = $payload['sub'] ?? null;
    $tokVer = $payload['tok_ver'] ?? null;
    if (!$userId || $tokVer === null) return false;
    try {
        $db = getAuthDB();
        $stmt = $db->prepare("SELECT token_version FROM users WHERE id = ?");
        $stmt->execute([$userId]);
        $row = $stmt->fetch();
        if (!$row || (int)$row['token_version'] !== (int)$tokVer) return false;
    } catch (Exception $e) {
        error_log("validateJWTVersion DB error: " . $e->getMessage());
        return false;
    }
    return $payload;
}

function validateRedirectUri($uri) {
    // Parse the candidate URI and compare scheme+host exactly against an allowlist.
    // A prefix/strpos check is unsafe: "https://roflfaucet.com.evil.com" would pass.
    $parsed = parse_url($uri);
    if (!$parsed || empty($parsed['scheme']) || empty($parsed['host'])) {
        return false;
    }
    $scheme = strtolower($parsed['scheme']);
    $host   = strtolower($parsed['host']);

    // Only allow https (except localhost/127 for dev)
    $isLocal = ($host === 'localhost' || $host === '127.0.0.1');
    if ($scheme !== 'https' && !$isLocal) {
        return false;
    }

    $allowedHosts = [
        'roflfaucet.com',
        'www.roflfaucet.com',
        'staging.roflfaucet.com',
        'clickforcharity.net',
        'www.clickforcharity.net',
        'satoshihost.top',
        'www.satoshihost.top',
        'satoshihost.ddns.net',
        'satoshihost.duckdns.org',
        'faucetlist.org',
        'www.faucetlist.org',
        'directsponsor.net',
        'www.directsponsor.net',
        'localhost',
        '127.0.0.1',
    ];

    return in_array($host, $allowedHosts, true);
}

// CORS headers for our known domains
function setCorsHeaders() {
    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
    
    $allowed_origins = [
        'https://roflfaucet.com',
        'https://www.roflfaucet.com',
        'https://clickforcharity.net',
        'https://www.clickforcharity.net',
        'https://satoshihost.top',
        'https://www.satoshihost.top',
        'https://faucetlist.org',
        'https://www.faucetlist.org',
        'https://directsponsor.net',
        'https://www.directsponsor.net',
        'http://localhost',
        'https://satoshihost.ddns.net',
        'https://satoshihost.ddns.net/',
        'https://satoshihost.duckdns.org',
        'https://satoshihost.duckdns.org/',
        'http://127.0.0.1'
    ];
    
    // Always set CORS headers to prevent Apache defaults
    if (in_array($origin, $allowed_origins)) {
        header("Access-Control-Allow-Origin: $origin", true); // true = replace
    } else {
        // Fallback: send clickforcharity if no origin or unknown origin
        header("Access-Control-Allow-Origin: https://clickforcharity.net", true);
    }
    
    header("Access-Control-Allow-Methods: GET, POST, OPTIONS", true);
    header("Access-Control-Allow-Headers: Content-Type, Authorization", true);
    header("Access-Control-Allow-Credentials: true", true);
}

// Extract a short site label from a redirect URI (e.g. "roflfaucet.com")
function siteFromRedirectUri($uri) {
    if (empty($uri)) return 'direct';
    $host = parse_url($uri, PHP_URL_HOST);
    if (!$host) return 'direct';
    // Strip leading www.
    $host = preg_replace('/^www\./', '', strtolower($host));
    return $host ?: 'direct';
}

// Record a login event in login_log
function logLoginEvent($db, $user_id, $site, $method = 'password') {
    try {
        $stmt = $db->prepare("INSERT INTO login_log (user_id, site, method) VALUES (?, ?, ?)");
        $stmt->execute([(int)$user_id, $site, $method]);
    } catch (Exception $e) {
        error_log("logLoginEvent failed: " . $e->getMessage());
    }
}
?>
