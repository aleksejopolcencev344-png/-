<?php
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

require_once __DIR__ . '/../includes/db.php';

$BOT_TOKEN = '8915062953:AAFO_K5uhvLTxPUKID173P_25xmCZOyGkE4';
$action = $_GET['action'] ?? '';

switch ($action) {
    case 'telegram_auth':
        $input = json_decode(file_get_contents('php://input'), true);
        $initData = $input['init_data'] ?? '';
        if (!$initData) {
            echo json_encode(['success' => false, 'error' => 'No init data']);
            exit;
        }

        $data = [];
        parse_str($initData, $data);
        $hash = $data['hash'] ?? '';
        unset($data['hash']);
        $checkString = implode("\n", array_map(function($k) use ($data) {
            return "$k=" . ($data[$k] ?? '');
        }, array_keys($data)));
        $secretKey = hash_hmac('sha256', $BOT_TOKEN, 'WebAppData', true);
        $computedHash = bin2hex(hash_hmac('sha256', $checkString, $secretKey, true));
        if (!hash_equals($computedHash, $hash)) {
            echo json_encode(['success' => false, 'error' => 'Invalid signature']);
            exit;
        }

        $tgUser = json_decode($data['user'] ?? '{}', true);
        $tgUserId = $tgUser['id'] ?? 0;
        $tgUsername = $tgUser['username'] ?? '';
        $firstName = $tgUser['first_name'] ?? '';

        if (!$tgUserId) {
            echo json_encode(['success' => false, 'error' => 'No telegram id']);
            exit;
        }

        $stmt = $pdo->prepare("SELECT * FROM panel_users WHERE telegram_id = ?");
        $stmt->execute([$tgUserId]);
        $user = $stmt->fetch();

        if (!$user) {
            $username = $tgUsername ?: ('tg_' . $tgUserId);
            $stmt = $pdo->prepare("INSERT INTO panel_users (username, telegram_id, role, created_at) VALUES (?, ?, 'Participant', NOW())");
            $stmt->execute([$username, $tgUserId]);
            $userId = $pdo->lastInsertId();
            $user = [
                'id' => $userId,
                'username' => $username,
                'role' => 'Participant',
                'telegram_id' => $tgUserId
            ];
        }

        $token = bin2hex(random_bytes(32));
        $stmt = $pdo->prepare("INSERT INTO user_sessions (user_id, token, expires_at) VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 7 DAY))");
        $stmt->execute([$user['id'], $token]);

        echo json_encode([
            'success' => true,
            'session_token' => $token,
            'user' => [
                'id' => $user['id'],
                'username' => $user['username'],
                'role' => $user['role']
            ]
        ]);
        break;

    case 'login':
        $input = json_decode(file_get_contents('php://input'), true);
        $username = trim($input['username'] ?? '');
        $password = $input['password'] ?? '';

        if (!$username || !$password) {
            echo json_encode(['success' => false, 'error' => 'Логин и пароль обязательны']);
            exit;
        }

        $stmt = $pdo->prepare("SELECT * FROM panel_users WHERE username = ?");
        $stmt->execute([$username]);
        $user = $stmt->fetch();

        if (!$user || !password_verify($password, $user['password_hash'])) {
            echo json_encode(['success' => false, 'error' => 'Неверный логин или пароль']);
            exit;
        }

        $token = bin2hex(random_bytes(32));
        $stmt = $pdo->prepare("INSERT INTO user_sessions (user_id, token, expires_at) VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 7 DAY))");
        $stmt->execute([$user['id'], $token]);

        echo json_encode([
            'success' => true,
            'session_token' => $token,
            'user' => [
                'id' => $user['id'],
                'username' => $user['username'],
                'role' => $user['role']
            ]
        ]);
        break;

    case 'apply_for_project':
        $headers = getallheaders();
        $authHeader = $headers['Authorization'] ?? '';
        $token = str_replace('Bearer ', '', $authHeader);
        if (!$token) {
            echo json_encode(['success' => false, 'error' => 'No token']);
            exit;
        }

        $stmt = $pdo->prepare("SELECT user_id FROM user_sessions WHERE token = ? AND expires_at > NOW()");
        $stmt->execute([$token]);
        $session = $stmt->fetch();
        if (!$session) {
            echo json_encode(['success' => false, 'error' => 'Invalid token']);
            exit;
        }
        $userId = $session['user_id'];

        $input = json_decode(file_get_contents('php://input'), true);
        $projectId = (int)($input['project_id'] ?? 0);
        $message = trim($input['message'] ?? '');
        if (!$projectId || !$message) {
            echo json_encode(['success' => false, 'error' => 'Missing fields']);
            exit;
        }

        $stmt = $pdo->prepare("SELECT id FROM panel_projects WHERE id = ?");
        $stmt->execute([$projectId]);
        if (!$stmt->fetch()) {
            echo json_encode(['success' => false, 'error' => 'Project not found']);
            exit;
        }

        $stmt = $pdo->prepare("SELECT id FROM project_applications WHERE project_id = ? AND user_id = ?");
        $stmt->execute([$projectId, $userId]);
        if ($stmt->fetch()) {
            echo json_encode(['success' => false, 'error' => 'Already applied']);
            exit;
        }

        $stmt = $pdo->prepare("INSERT INTO project_applications (project_id, user_id, message, created_at) VALUES (?, ?, ?, NOW())");
        $stmt->execute([$projectId, $userId, $message]);

        echo json_encode(['success' => true]);
        break;

    case 'get_projects':
        $stmt = $pdo->query("SELECT id, title, description, status FROM panel_projects WHERE status = 'open' ORDER BY created_at DESC");
        echo json_encode($stmt->fetchAll());
        break;

    default:
        http_response_code(400);
        echo json_encode(['error' => 'Unknown action']);
}