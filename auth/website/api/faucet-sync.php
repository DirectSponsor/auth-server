<?php
/**
 * Faucet List Sync Endpoint
 * Simple JSON file storage for faucetlist.org user data
 * 
 * GET ?user_id=xxx - Load user's faucet data
 * POST - Save user's faucet data
 */

require_once __DIR__ . '/../config.php';

header('Content-Type: application/json');
setCorsHeaders();
header('Access-Control-Allow-Methods: GET, POST, OPTIONS', true);
header('Access-Control-Allow-Headers: Content-Type, Authorization', true);

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

// Use directory relative to script location for better portability
$faucetDataDir = __DIR__ . '/../../data/faucetlist';

if (!is_dir($faucetDataDir)) {
    if (!@mkdir($faucetDataDir, 0755, true)) {
        http_response_code(500);
        echo json_encode(['success' => false, 'error' => 'Failed to create data directory: ' . $faucetDataDir]);
        exit;
    }
}

$userId = $_GET['user_id'] ?? '';
$userId = preg_replace('/[^a-zA-Z0-9_-]/', '_', $userId);

if (empty($userId)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Missing user_id']);
    exit;
}

$filePath = $faucetDataDir . '/' . $userId . '.json';

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    if (file_exists($filePath)) {
        $data = json_decode(file_get_contents($filePath), true);
        echo json_encode(['success' => true, 'faucets' => $data]);
    } else {
        echo json_encode(['success' => true, 'faucets' => []]);
    }
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Require a valid JWT and ensure it covers this user_id
    $auth = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
    if (!preg_match('/Bearer\s+(.+)$/i', $auth, $m)) {
        http_response_code(401);
        echo json_encode(['success' => false, 'error' => 'Authentication required']);
        exit;
    }
    $jwtPayload = validateJWTVersion($m[1]);
    if (!$jwtPayload) {
        http_response_code(401);
        echo json_encode(['success' => false, 'error' => 'Invalid or expired token']);
        exit;
    }
    // JWT sub is numeric; $userId here may be "id-username" or plain id
    $jwtSub = (string)($jwtPayload['sub'] ?? '');
    $userNumeric = strtok($userId, '-');
    if ($jwtSub === '' || $userNumeric !== $jwtSub) {
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => 'Forbidden']);
        exit;
    }

    $input = json_decode(file_get_contents('php://input'), true);
    $faucets = $input['faucets'] ?? [];

    $json = json_encode($faucets, JSON_PRETTY_PRINT);
    $result = @file_put_contents($filePath, $json);

    if ($result === false) {
        $error = error_get_last();
        http_response_code(500);
        echo json_encode([
            'success' => false, 
            'error' => 'Failed to save data',
            'details' => $error ? $error['message'] : 'Unknown error',
            'path' => $filePath,
            'writable' => is_writable($faucetDataDir)
        ]);
    } else {
        echo json_encode(['success' => true]);
    }
    exit;
}

http_response_code(405);
echo json_encode(['success' => false, 'error' => 'Method not allowed']);
