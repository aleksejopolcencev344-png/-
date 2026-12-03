<?php
session_start();
if (empty($_SESSION['panel_user']) || !$_SESSION['panel_user']['is_admin']) {
    die(json_encode(['error' => 'Access denied']));
}
require_once __DIR__ . '/../includes/db.php';

$username = $_GET['username'] ?? '';
if (!$username) {
    die(json_encode(['error' => 'No username']));
}

// Получаем кэш участников из bot_settings (бот обновляет его каждые 20 минут)
$cacheRow = $pdo->query("SELECT setting_value FROM bot_settings WHERE setting_key = 'guild_members_cache'")->fetch();
$members = $cacheRow ? json_decode($cacheRow['setting_value'], true) : [];

// Ищем участника с таким именем
$discordUser = null;
foreach ($members as $m) {
    if ($m['name'] === $username) {
        $discordUser = $m;
        break;
    }
}

// Базовая структура ответа
$response = [
    'discord_id' => $username,
    'display_name' => $discordUser['display_name'] ?? $username,
    'avatar_url' => $discordUser['avatar_url'] ?? null,
    'on_server' => $discordUser !== null,
    'warnings' => [],
    'bans' => [],
    'active_mute' => null,
    'actions' => []
];

// Получаем предупреждения из БД (таблица warnings, поле discord_id = username)
if ($discordUser) {
    $stmt = $pdo->prepare("SELECT id, reason, created_at FROM warnings WHERE discord_id = ? ORDER BY created_at DESC LIMIT 10");
    $stmt->execute([$username]);
    $response['warnings'] = $stmt->fetchAll();
}

// Баны, муты, историю действий можно получить через API Discord или из таблиц бота.
// Здесь приведён упрощённый вариант: проверяем наличие активного мута в muted_users
$stmt = $pdo->prepare("SELECT until FROM muted_users WHERE user_id = ?");
$stmt->execute([$username]);
$mute = $stmt->fetch();
$response['active_mute'] = $mute ? ['until' => $mute['until']] : null;

// Баны через Discord API напрямую не получить, но можно хранить историю в mod_actions
$stmt = $pdo->prepare("SELECT action_type, reason, status, created_at FROM mod_actions WHERE discord_id = ? ORDER BY created_at DESC LIMIT 10");
$stmt->execute([$username]);
$response['actions'] = $stmt->fetchAll();

header('Content-Type: application/json');
echo json_encode($response);