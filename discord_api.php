<?php
$apiKey = $_GET['key'] ?? '';
if ($apiKey !== 'dR7!kLpQw8') {
    http_response_code(403);
    die('Unauthorized');
}

require_once __DIR__ . '/../includes/db.php';

// Запускаем сессию для авторизации
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$action = $_GET['action'] ?? '';

switch ($action) {
    // ===== СТАРЫЕ МЕТОДЫ =====
    case 'get_users':
        $users = $pdo->query("SELECT id, discord_id FROM panel_users WHERE discord_id IS NOT NULL AND discord_id != ''")->fetchAll();
        echo json_encode($users);
        break;

    case 'get_application_status':
        $userId = (int)($_GET['user_id'] ?? 0);
        $stmt = $pdo->prepare("SELECT 'clan' as type, status, admin_message, created_at 
                               FROM applications 
                               WHERE user_id = ? 
                               ORDER BY created_at DESC LIMIT 5");
        $stmt->execute([$userId]);
        echo json_encode($stmt->fetchAll());
        break;

    case 'subscribe':
        $input = json_decode(file_get_contents('php://input'), true);
        $username = $input['discord_id'] ?? '';
        $stmt = $pdo->prepare("UPDATE panel_users SET receive_discord_notifications = 1 WHERE discord_id = ?");
        $stmt->execute([$username]);
        echo json_encode(['success' => true]);
        break;

    case 'get_pending_notifications':
        $notifs = $pdo->query("SELECT n.id, n.title, n.message, u.discord_id 
                               FROM notifications n 
                               JOIN panel_users u ON n.user_id = u.id 
                               WHERE n.discord_sent = 0 AND u.discord_id IS NOT NULL AND u.discord_id != '' 
                               LIMIT 20")->fetchAll();
        echo json_encode($notifs);
        break;

    case 'mark_notification_sent':
        $input = json_decode(file_get_contents('php://input'), true);
        $notifId = (int)($input['notification_id'] ?? 0);
        if ($notifId > 0) {
            $stmt = $pdo->prepare("UPDATE notifications SET discord_sent = 1 WHERE id = ?");
            $stmt->execute([$notifId]);
            echo json_encode(['success' => true]);
        } else {
            echo json_encode(['error' => 'Invalid notification_id']);
        }
        break;

    case 'broadcast':
        $input = json_decode(file_get_contents('php://input'), true);
        $title = $input['title'] ?? '';
        $message = $input['message'] ?? '';
        $users = $pdo->query("SELECT id FROM panel_users WHERE receive_discord_notifications = 1 AND discord_id IS NOT NULL AND discord_id != ''")->fetchAll();
        $stmt = $pdo->prepare("INSERT INTO notifications (user_id, title, message, discord_sent) VALUES (?, ?, ?, 0)");
        foreach ($users as $user) {
            $stmt->execute([$user['id'], $title, $message]);
        }
        echo json_encode(['success' => true, 'count' => count($users)]);
        break;

    case 'get_bot_config':
        $stmt = $pdo->query("SELECT setting_key, setting_value FROM bot_settings");
        $config = [];
        while ($row = $stmt->fetch()) {
            $config[$row['setting_key']] = $row['setting_value'];
        }
        echo json_encode($config);
        break;

    case 'save_guild_data':
        $input = json_decode(file_get_contents('php://input'), true);
        if (isset($input['channels'])) {
            $stmt = $pdo->prepare("INSERT INTO bot_settings (setting_key, setting_value) VALUES ('guild_channels_cache', ?) ON DUPLICATE KEY UPDATE setting_value = ?");
            $stmt->execute([json_encode($input['channels']), json_encode($input['channels'])]);
        }
        if (isset($input['roles'])) {
            $stmt = $pdo->prepare("INSERT INTO bot_settings (setting_key, setting_value) VALUES ('guild_roles_cache', ?) ON DUPLICATE KEY UPDATE setting_value = ?");
            $stmt->execute([json_encode($input['roles']), json_encode($input['roles'])]);
        }
        echo json_encode(['success' => true]);
        break;

    case 'save_settings':
        $inputRaw = file_get_contents('php://input');
        $input = json_decode($inputRaw, true);
        if (!is_array($input) && !empty($inputRaw)) {
            parse_str($inputRaw, $input);
        }
        if (is_array($input) && count($input) > 0) {
            foreach ($input as $key => $value) {
                $valueStr = is_array($value) ? json_encode($value) : (string)$value;
                $stmt = $pdo->prepare("INSERT INTO bot_settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = ?");
                $stmt->execute([$key, $valueStr, $valueStr]);
            }
            echo json_encode(['success' => true]);
        } else {
            echo json_encode(['error' => 'Invalid data, no keys found']);
        }
        break;

    case 'create_mod_action':
        $input = json_decode(file_get_contents('php://input'), true);
        $actionType = $input['action_type'] ?? '';
        $discordId = $input['discord_id'] ?? '';
        $moderatorId = $input['moderator_id'] ?? 0;
        $reason = $input['reason'] ?? '';
        $duration = isset($input['duration']) ? (int)$input['duration'] : null;

        if (empty($actionType) || empty($discordId)) {
            echo json_encode(['error' => 'Missing action_type or discord_id']);
            break;
        }

        $stmt = $pdo->prepare("INSERT INTO mod_actions (action_type, discord_id, moderator_id, reason, duration, status) VALUES (?, ?, ?, ?, ?, 'pending')");
        $stmt->execute([$actionType, $discordId, $moderatorId, $reason, $duration]);
        echo json_encode(['success' => true, 'action_id' => $pdo->lastInsertId()]);
        break;

    case 'get_pending_mod_actions':
        $stmt = $pdo->query("SELECT * FROM mod_actions WHERE status = 'pending' ORDER BY id ASC LIMIT 50");
        echo json_encode($stmt->fetchAll());
        break;

    case 'mark_mod_action_completed':
        $input = json_decode(file_get_contents('php://input'), true);
        $actionId = (int)($input['action_id'] ?? 0);
        $status = $input['status'] ?? 'completed';
        if ($actionId > 0) {
            $stmt = $pdo->prepare("UPDATE mod_actions SET status = ?, completed_at = NOW() WHERE id = ?");
            $stmt->execute([$status, $actionId]);
            echo json_encode(['success' => true]);
        } else {
            echo json_encode(['error' => 'Invalid action_id']);
        }
        break;

    // ===== НОВЫЕ МЕТОДЫ ДЛЯ ТЕЛЕГРАМ-БОТА =====
    case 'check_auth':
        if (isset($_SESSION['panel_user']) && $_SESSION['panel_user']['id']) {
            $user = $_SESSION['panel_user'];
            echo json_encode([
                'success' => true,
                'user' => [
                    'id' => $user['id'],
                    'username' => $user['username'],
                ]
            ]);
        } else {
            echo json_encode(['success' => false, 'user' => null]);
        }
        break;

    case 'login':
        $input = json_decode(file_get_contents('php://input'), true);
        $username = $input['username'] ?? '';
        $password = $input['password'] ?? '';

        if (!$username || !$password) {
            echo json_encode(['success' => false, 'error' => 'Введите логин и пароль']);
            break;
        }

        $stmt = $pdo->prepare("SELECT * FROM panel_users WHERE username = ?");
        $stmt->execute([$username]);
        $user = $stmt->fetch();

        if (!$user || !password_verify($password, $user['password_hash'])) {
            echo json_encode(['success' => false, 'error' => 'Неверный логин или пароль']);
            break;
        }

        $_SESSION['panel_user'] = $user;
        echo json_encode(['success' => true, 'user' => ['id' => $user['id'], 'username' => $user['username']]]);
        break;

    case 'logout':
        session_destroy();
        echo json_encode(['success' => true]);
        break;

    case 'link_telegram':
        $input = json_decode(file_get_contents('php://input'), true);
        $telegramId = $input['telegram_id'] ?? null;

        if (!$telegramId) {
            echo json_encode(['success' => false, 'error' => 'Не передан telegram_id']);
            break;
        }

        if (!isset($_SESSION['panel_user']) || !$_SESSION['panel_user']['id']) {
            echo json_encode(['success' => false, 'error' => 'Пользователь не авторизован']);
            break;
        }

        $userId = $_SESSION['panel_user']['id'];
        $stmt = $pdo->prepare("UPDATE panel_users SET telegram_id = ? WHERE id = ?");
        $stmt->execute([$telegramId, $userId]);

        echo json_encode(['success' => true]);
        break;

    case 'get_project':
        $projectId = (int)($_GET['project_id'] ?? 0);
        if (!$projectId) {
            echo json_encode(['success' => false, 'error' => 'Не указан project_id']);
            break;
        }
        $stmt = $pdo->prepare("SELECT * FROM panel_projects WHERE id = ?");
        $stmt->execute([$projectId]);
        $project = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$project) {
            echo json_encode(['success' => false, 'error' => 'Проект не найден']);
            break;
        }
        echo json_encode(['success' => true, 'project' => $project]);
        break;

    case 'apply':
        $input = json_decode(file_get_contents('php://input'), true);
        $projectId = (int)($input['project_id'] ?? 0);
        $minecraftNick = trim($input['minecraft_nick'] ?? '');
        $age = (int)($input['age'] ?? 0);
        $experience = trim($input['experience'] ?? '');
        $motivation = trim($input['motivation'] ?? '');
        $role = trim($input['role'] ?? 'Participant');

        if (!$projectId || !$minecraftNick || !$motivation) {
            echo json_encode(['success' => false, 'error' => 'Заполните все обязательные поля']);
            break;
        }

        if (!isset($_SESSION['panel_user']) || !$_SESSION['panel_user']['id']) {
            echo json_encode(['success' => false, 'error' => 'Вы не авторизованы']);
            break;
        }

        $userId = $_SESSION['panel_user']['id'];

        $stmt = $pdo->prepare("SELECT id FROM panel_projects WHERE id = ?");
        $stmt->execute([$projectId]);
        if (!$stmt->fetch()) {
            echo json_encode(['success' => false, 'error' => 'Проект не найден']);
            break;
        }

        $stmt = $pdo->prepare("INSERT INTO applications 
            (project_id, user_id, minecraft_nick, age, experience, motivation, role, status, created_at) 
            VALUES (?, ?, ?, ?, ?, ?, ?, 'pending', NOW())");
        $stmt->execute([$projectId, $userId, $minecraftNick, $age, $experience, $motivation, $role]);

        echo json_encode(['success' => true, 'message' => 'Заявка подана']);
        break;

    default:
        http_response_code(400);
        echo json_encode(['error' => 'Unknown action']);
        break;
}