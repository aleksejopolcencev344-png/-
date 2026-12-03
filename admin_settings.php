<?php
session_start();
if (empty($_SESSION['panel_user']) || !$_SESSION['panel_user']['is_admin']) {
    die('Доступ запрещён');
}
require_once __DIR__ . '/../includes/db.php';
$admin = $_SESSION['panel_user'];
$message = '';

// ===== Уведомления =====
$notifications = [];
$unreadCount = 0;
$stmt = $pdo->prepare("SELECT id, title, message, created_at, is_read FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 5");
$stmt->execute([$admin['id']]);
$notifications = $stmt->fetchAll();
$stmt = $pdo->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0");
$stmt->execute([$admin['id']]);
$unreadCount = $stmt->fetchColumn();

// ========== НАСТРОЙКИ САЙТА (panel_settings) ==========
$stmt = $pdo->query("SELECT * FROM panel_settings WHERE id = 1");
$settings = $stmt->fetch();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_site'])) {
    $housing_visible = isset($_POST['housing_visible']) ? 1 : 0;
    $site_closed = isset($_POST['site_closed']) ? 1 : 0;
    $button_esten_panel = isset($_POST['button_esten_panel']) ? 1 : 0;
    $button_rules_milkyway = isset($_POST['button_rules_milkyway']) ? 1 : 0;
    $button_rules_clan = isset($_POST['button_rules_clan']) ? 1 : 0;
    $button_gallery = isset($_POST['button_gallery']) ? 1 : 0;
    $button_apply = isset($_POST['button_apply']) ? 1 : 0;
    $clan_rules_text = $_POST['clan_rules_text'] ?? '';

    $stmt = $pdo->prepare("UPDATE panel_settings SET 
        housing_visible = ?, 
        site_closed = ?, 
        button_esten_panel = ?, 
        button_rules_milkyway = ?, 
        button_rules_clan = ?, 
        button_gallery = ?, 
        button_apply = ?, 
        clan_rules_text = ?
        WHERE id = 1");
    $stmt->execute([
        $housing_visible,
        $site_closed,
        $button_esten_panel,
        $button_rules_milkyway,
        $button_rules_clan,
        $button_gallery,
        $button_apply,
        $clan_rules_text
    ]);
    $message = 'Настройки сайта сохранены.';
}

// ========== ТИКЕТЫ ==========
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_tickets'])) {
    $ticketsEnabled = isset($_POST['tickets_enabled']) ? 1 : 0;
    $categoryId = trim($_POST['ticket_category_id'] ?? '');
    $channelId = trim($_POST['ticket_channel_id'] ?? '');
    $supportRoleId = trim($_POST['ticket_support_role_id'] ?? '');
    $logChannelId = trim($_POST['ticket_log_channel_id'] ?? '');
    $welcomeMsg = trim($_POST['ticket_welcome_message'] ?? '');

    $botSettings = [
        'tickets_enabled' => $ticketsEnabled,
        'ticket_category_id' => $categoryId,
        'ticket_channel_id' => $channelId,
        'ticket_support_role_id' => $supportRoleId,
        'ticket_log_channel_id' => $logChannelId,
        'ticket_welcome_message' => $welcomeMsg,
    ];

    foreach ($botSettings as $key => $value) {
        $stmt = $pdo->prepare("INSERT INTO bot_settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = ?");
        $stmt->execute([$key, $value, $value]);
    }
    $message = 'Настройки тикетов сохранены.';
}

// ========== ПРИВЕТСТВИЯ ==========
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_welcome'])) {
    $welcomeEnabled = isset($_POST['welcome_enabled']) ? 1 : 0;
    $welcomeChannelId = trim($_POST['welcome_channel_id'] ?? '');
    $welcomeMessage = trim($_POST['welcome_message'] ?? '');
    $farewellEnabled = isset($_POST['farewell_enabled']) ? 1 : 0;
    $farewellChannelId = trim($_POST['farewell_channel_id'] ?? '');
    $farewellMessage = trim($_POST['farewell_message'] ?? '');

    $botSettings = [
        'welcome_enabled' => $welcomeEnabled,
        'welcome_channel_id' => $welcomeChannelId,
        'welcome_message' => $welcomeMessage,
        'farewell_enabled' => $farewellEnabled,
        'farewell_channel_id' => $farewellChannelId,
        'farewell_message' => $farewellMessage,
    ];

    foreach ($botSettings as $key => $value) {
        $stmt = $pdo->prepare("INSERT INTO bot_settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = ?");
        $stmt->execute([$key, $value, $value]);
    }
    $message = 'Настройки приветствий сохранены.';
}

// ========== МОДЕРАЦИЯ ==========
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_moderation'])) {
    $modEnabled = isset($_POST['moderation_enabled']) ? 1 : 0;
    $modLogChannel = trim($_POST['mod_log_channel_id'] ?? '');
    $ignoreRoles = trim($_POST['mod_ignore_roles'] ?? '');
    $autoInvites = isset($_POST['auto_block_invites']) ? 1 : 0;
    $autoProfanity = isset($_POST['auto_block_profanity']) ? 1 : 0;
    $autoCaps = isset($_POST['auto_block_caps']) ? 1 : 0;
    $maxRepeating = intval($_POST['auto_max_repeating_chars'] ?? 0);
    $autoDelete = isset($_POST['auto_delete_offending']) ? 1 : 0;
    $muteRoleId = trim($_POST['mute_role_id'] ?? '');

    $botSettings = [
        'moderation_enabled' => $modEnabled,
        'mod_log_channel_id' => $modLogChannel,
        'mod_ignore_roles' => $ignoreRoles,
        'auto_block_invites' => $autoInvites,
        'auto_block_profanity' => $autoProfanity,
        'auto_block_caps' => $autoCaps,
        'auto_max_repeating_chars' => $maxRepeating,
        'auto_delete_offending' => $autoDelete,
        'mute_role_id' => $muteRoleId,
    ];

    foreach ($botSettings as $key => $value) {
        $stmt = $pdo->prepare("INSERT INTO bot_settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = ?");
        $stmt->execute([$key, (string)$value, (string)$value]);
    }
    $message = 'Настройки модерации сохранены.';
}

// ========== АВТОРИЗАЦИЯ ==========
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_auth'])) {
    $authEnabled = isset($_POST['auth_enabled']) ? 1 : 0;
    $authRoleId = trim($_POST['auth_role_id'] ?? '');
    $unauthRoleId = trim($_POST['unauth_role_id'] ?? '');

    $botSettings = [
        'auth_enabled' => $authEnabled,
        'auth_role_id' => $authRoleId,
        'unauth_role_id' => $unauthRoleId,
    ];

    foreach ($botSettings as $key => $value) {
        $stmt = $pdo->prepare("INSERT INTO bot_settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = ?");
        $stmt->execute([$key, (string)$value, (string)$value]);
    }
    $message = 'Настройки авторизации сохранены.';
}

// ========== ИВЕНТЫ ==========
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_events'])) {
    $eventChannelId = trim($_POST['event_channel_id'] ?? '');
    $stmt = $pdo->prepare("INSERT INTO bot_settings (setting_key, setting_value) VALUES ('event_channel_id', ?) ON DUPLICATE KEY UPDATE setting_value = ?");
    $stmt->execute([$eventChannelId, $eventChannelId]);
    $message = 'Настройки ивентов сохранены.';
}

// ========== ГОЛОСОВЫЕ КОМНАТЫ ==========
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_voice_rooms'])) {
    $voiceCreateChannel = trim($_POST['voice_create_channel'] ?? '');
    $voiceCategory = trim($_POST['voice_category'] ?? '');
    $stmt = $pdo->prepare("INSERT INTO bot_settings (setting_key, setting_value) VALUES ('voice_create_channel', ?) ON DUPLICATE KEY UPDATE setting_value = ?");
    $stmt->execute([$voiceCreateChannel, $voiceCreateChannel]);
    $stmt = $pdo->prepare("INSERT INTO bot_settings (setting_key, setting_value) VALUES ('voice_category', ?) ON DUPLICATE KEY UPDATE setting_value = ?");
    $stmt->execute([$voiceCategory, $voiceCategory]);
    $message = 'Настройки голосовых комнат сохранены.';
}

// ===== ЗАГРУЗКА НАСТРОЕК БОТА =====
$botSettings = [];
$stmt = $pdo->query("SELECT setting_key, setting_value FROM bot_settings");
while ($row = $stmt->fetch()) {
    $botSettings[$row['setting_key']] = $row['setting_value'];
}

$channels = json_decode($botSettings['guild_channels_cache'] ?? '[]', true);
$roles = json_decode($botSettings['guild_roles_cache'] ?? '[]', true);

// ===== Статусы для виджета =====
$statusList = [
    'site_closed' => ['Сайт закрыт', 'info', (bool)($settings['site_closed'] ?? 0)],
    'housing_visible' => ['Недвижимость видна', 'success', (bool)($settings['housing_visible'] ?? 0)],
    'tickets_enabled' => ['Тикеты включены', 'success', ($botSettings['tickets_enabled'] ?? '1') == '1'],
    'moderation_enabled' => ['Модерация включена', 'success', ($botSettings['moderation_enabled'] ?? '1') == '1'],
    'auth_enabled' => ['Авторизация включена', 'success', ($botSettings['auth_enabled'] ?? '1') == '1'],
];
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>Настройки | Esten Admin</title>

    <link rel="icon" type="image/png" sizes="32x32" href="/favicon-32x32.png">
    <link rel="icon" type="image/png" sizes="48x48" href="/favicon-48x48.png">
    <link rel="icon" type="image/png" sizes="96x96" href="/favicon-96x96.png">
    <link rel="apple-touch-icon" sizes="180x180" href="/favicon-180x180.png">
    <link rel="shortcut icon" type="image/x-icon" href="/favicon.ico">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:opsz,wght@14..32,300;14..32,400;14..32,500;14..32,600;14..32,700&family=Playfair+Display:ital,wght@0,500;0,600;1,500;1,600&display=swap" rel="stylesheet">

    <style>
        *, *::before, *::after { margin: 0; padding: 0; box-sizing: border-box; }

        :root {
            --bg: #050810; --text: #e8f0fa; --muted: #7a8ba3; --muted-soft: #5a6a80;
            --accent: #5eead4; --accent-2: #7c5ce0; --accent-3: #3b82f6;
            --border: rgba(255,255,255,0.08); --border-hover: rgba(94,234,212,0.35);
            --glass: rgba(255,255,255,0.025); --glass-hover: rgba(255,255,255,0.05);
            --error: #ff6b6b; --warning: #ffc107; --success: #4ade80;
            --sidebar-w: 260px; --topbar-h: 68px; --widgets-w: 340px;
            --sidebar-bg: linear-gradient(180deg, rgba(10,18,36,0.96), rgba(5,8,16,0.96));
        }

        html { scroll-behavior: smooth; }

        body {
            font-family: 'Inter', sans-serif; background: var(--bg); color: var(--text);
            min-height: 100vh; overflow-x: hidden; line-height: 1.5;
            -webkit-font-smoothing: antialiased;
        }

        body::before {
            content: ''; position: fixed; inset: 0;
            background:
                radial-gradient(ellipse 80% 50% at 50% -10%, rgba(94,234,212,0.12), transparent 60%),
                radial-gradient(ellipse 60% 40% at 80% 100%, rgba(124,92,224,0.10), transparent 60%),
                radial-gradient(ellipse 60% 40% at 10% 90%, rgba(59,130,246,0.08), transparent 60%);
            pointer-events: none; z-index: 0;
        }

        body::after {
            content: ''; position: fixed; inset: 0;
            background-image:
                linear-gradient(rgba(255,255,255,0.02) 1px, transparent 1px),
                linear-gradient(90deg, rgba(255,255,255,0.02) 1px, transparent 1px);
            background-size: 60px 60px;
            mask-image: radial-gradient(ellipse 100% 80% at 50% 0%, black 30%, transparent 80%);
            -webkit-mask-image: radial-gradient(ellipse 100% 80% at 50% 0%, black 30%, transparent 80%);
            pointer-events: none; z-index: 0;
        }

        #molecularCanvas { position: fixed; inset: 0; z-index: 0; pointer-events: none; opacity: 0.3; }

        /* SIDEBAR */
        .admin-sidebar {
            position: fixed; top: 0; left: 0; bottom: 0;
            width: var(--sidebar-w);
            background: var(--sidebar-bg);
            backdrop-filter: blur(24px); -webkit-backdrop-filter: blur(24px);
            border-right: 1px solid var(--border);
            padding: 1.3rem 0.9rem;
            display: flex; flex-direction: column;
            z-index: 200;
            transition: transform 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            overflow-y: auto;
        }
        .admin-sidebar::-webkit-scrollbar { width: 4px; }
        .admin-sidebar::-webkit-scrollbar-thumb { background: rgba(94,234,212,0.2); border-radius: 2px; }

        .sidebar-brand {
            display: flex; align-items: center; gap: 0.7rem;
            padding: 0.5rem 0.7rem 1.3rem;
            border-bottom: 1px solid var(--border);
            margin-bottom: 1rem;
        }
        .sidebar-brand-logo {
            width: 36px; height: 36px; border-radius: 10px;
            background: linear-gradient(135deg, rgba(94,234,212,0.2), rgba(59,130,246,0.1));
            border: 1px solid rgba(94,234,212,0.35);
            display: flex; align-items: center; justify-content: center;
            font-family: 'Playfair Display', serif; font-style: italic;
            font-size: 1.15rem; color: var(--accent); font-weight: 600;
            box-shadow: 0 0 20px rgba(94,234,212,0.15);
        }
        .sidebar-brand-text {
            font-family: 'Playfair Display', serif; font-size: 1.05rem;
            color: var(--text); line-height: 1.15;
        }
        .sidebar-brand-text small {
            display: block; font-family: 'Inter', sans-serif;
            font-size: 0.65rem; color: var(--muted-soft);
            letter-spacing: 1px; text-transform: uppercase;
            margin-top: 2px; font-weight: 500;
        }

        .sidebar-nav { display: flex; flex-direction: column; gap: 0.1rem; flex: 1; }
        .nav-group-title {
            font-size: 0.65rem; font-weight: 600;
            letter-spacing: 1.2px; text-transform: uppercase;
            color: var(--muted-soft);
            padding: 1rem 0.7rem 0.4rem;
        }
        .nav-group:first-child .nav-group-title { padding-top: 0.2rem; }

        .sidebar-nav a {
            display: flex; align-items: center; gap: 0.7rem;
            padding: 0.6rem 0.75rem; border-radius: 10px;
            color: var(--muted); text-decoration: none;
            font-size: 0.86rem; font-weight: 500;
            transition: all 0.2s;
            border: 1px solid transparent;
            position: relative;
        }
        .sidebar-nav a:hover { color: var(--text); background: var(--glass-hover); }
        .sidebar-nav a.active {
            color: var(--accent); background: rgba(94,234,212,0.1);
            border-color: rgba(94,234,212,0.25);
            font-weight: 600;
        }
        .sidebar-nav a.active::before {
            content: ''; position: absolute; left: -0.9rem; top: 20%; bottom: 20%;
            width: 3px; background: linear-gradient(180deg, var(--accent), var(--accent-3));
            border-radius: 0 3px 3px 0;
            box-shadow: 0 0 12px rgba(94,234,212,0.6);
        }
        .sidebar-nav a svg { width: 17px; height: 17px; flex-shrink: 0; stroke: currentColor; opacity: 0.85; }
        .sidebar-nav a.active svg { opacity: 1; }

        .sidebar-footer {
            margin-top: auto; padding-top: 1rem;
            border-top: 1px solid var(--border);
            display: flex; flex-direction: column; gap: 0.3rem;
        }
        .sidebar-footer a {
            display: flex; align-items: center; gap: 0.7rem;
            padding: 0.6rem 0.75rem; border-radius: 10px;
            color: var(--muted); text-decoration: none;
            font-size: 0.85rem; font-weight: 500;
            transition: all 0.2s;
        }
        .sidebar-footer a:hover { color: var(--text); background: var(--glass-hover); }
        .sidebar-footer a.logout { color: var(--error); }
        .sidebar-footer a.logout:hover { background: rgba(255,107,107,0.1); color: #ff8888; }
        .sidebar-footer a svg { width: 17px; height: 17px; flex-shrink: 0; }

        .admin-overlay {
            position: fixed; inset: 0; z-index: 190;
            background: rgba(0,0,0,0.6); backdrop-filter: blur(4px);
            opacity: 0; visibility: hidden;
            transition: opacity 0.3s, visibility 0.3s;
        }
        .admin-overlay.active { opacity: 1; visibility: visible; }

        /* TOPBAR */
        .admin-topbar {
            position: fixed; top: 0;
            left: var(--sidebar-w); right: 0;
            height: var(--topbar-h);
            background: rgba(5,8,16,0.72);
            backdrop-filter: blur(24px); -webkit-backdrop-filter: blur(24px);
            border-bottom: 1px solid var(--border);
            padding: 0 2rem;
            display: flex; align-items: center; justify-content: space-between;
            gap: 1.5rem;
            z-index: 150;
            transition: left 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        }
        .mobile-menu-btn {
            display: none;
            width: 40px; height: 40px;
            border-radius: 10px;
            background: var(--glass); border: 1px solid var(--border);
            cursor: pointer; align-items: center; justify-content: center;
            transition: all 0.2s; color: var(--accent);
            flex-shrink: 0;
        }
        .mobile-menu-btn:hover { background: var(--glass-hover); border-color: rgba(94,234,212,0.35); }
        .mobile-menu-btn svg { width: 20px; height: 20px; }

        .topbar-breadcrumb {
            display: flex; align-items: center; gap: 0.6rem;
            font-size: 0.9rem; min-width: 0;
        }
        .topbar-label { color: var(--muted-soft); font-weight: 500; }
        .topbar-sep { color: var(--muted-soft); opacity: 0.5; }
        .topbar-current {
            color: var(--text); font-weight: 600;
            font-family: 'Playfair Display', serif; font-size: 1.05rem;
            white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
        }
        .topbar-actions { display: flex; align-items: center; gap: 0.6rem; }
        .topbar-link {
            display: inline-flex; align-items: center; gap: 0.45rem;
            padding: 0.55rem 0.95rem;
            background: var(--glass); border: 1px solid var(--border);
            border-radius: 10px; color: var(--muted); text-decoration: none;
            font-size: 0.82rem; font-weight: 500;
            transition: all 0.2s;
        }
        .topbar-link:hover {
            background: var(--glass-hover); color: var(--accent);
            border-color: rgba(94,234,212,0.35);
        }
        .topbar-link svg { width: 14px; height: 14px; }

        .header-bell {
            position: relative; width: 40px; height: 40px;
            display: flex; align-items: center; justify-content: center;
            border-radius: 12px; background: var(--glass); border: 1px solid var(--border);
            cursor: pointer; transition: all 0.2s; flex-shrink: 0;
        }
        .header-bell:hover { background: var(--glass-hover); border-color: rgba(94,234,212,0.35); }
        .header-bell svg { width: 20px; height: 20px; stroke: var(--accent); transition: stroke 0.2s; }
        .header-bell:hover svg { stroke: #fff; }
        .header-bell .badge {
            position: absolute; top: -4px; right: -4px; background: var(--error); color: #fff;
            border-radius: 50%; width: 20px; height: 20px; font-size: 0.7rem;
            display: flex; align-items: center; justify-content: center; font-weight: 600;
            box-shadow: 0 2px 8px rgba(255,77,77,0.5);
        }

        /* MAIN */
        .admin-main {
            margin-left: var(--sidebar-w);
            padding: calc(var(--topbar-h) + 2rem) 2rem 5rem;
            position: relative; z-index: 1;
            transition: margin-left 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        }
        .admin-layout {
            display: grid;
            grid-template-columns: minmax(0, 1fr) var(--widgets-w);
            gap: 2rem;
            align-items: start;
            max-width: 1500px;
            margin: 0 auto;
        }
        .admin-content { min-width: 0; }

        /* HERO */
        .admin-hero {
            display: flex; align-items: flex-end; justify-content: space-between;
            gap: 1.5rem; flex-wrap: wrap; margin-bottom: 1.5rem;
        }
        .admin-hero h1 {
            font-family: 'Playfair Display', serif;
            font-size: clamp(1.8rem, 3.5vw, 2.5rem);
            font-weight: 500; line-height: 1.1;
            letter-spacing: -0.02em; margin-bottom: 0.4rem;
        }
        .admin-hero h1 .gradient-text {
            background: linear-gradient(120deg, #ffffff 0%, #c8fff0 30%, var(--accent) 55%, var(--accent-3) 80%, var(--accent-2) 100%);
            -webkit-background-clip: text; background-clip: text; -webkit-text-fill-color: transparent;
            background-size: 200% 200%; animation: gradientShift 8s ease infinite;
        }
        .admin-hero p { color: var(--muted); font-size: 0.92rem; }
        @keyframes gradientShift { 0%, 100% { background-position: 0% 50%; } 50% { background-position: 100% 50%; } }

        /* Alert */
        .alert {
            display: flex; align-items: center; gap: 0.6rem;
            padding: 0.9rem 1.1rem; border-radius: 12px;
            font-size: 0.88rem; margin-bottom: 1.5rem;
            animation: alertIn 0.4s ease;
        }
        @keyframes alertIn {
            from { opacity: 0; transform: translateY(-8px); }
            to { opacity: 1; transform: translateY(0); }
        }
        .alert svg { width: 18px; height: 18px; flex-shrink: 0; }
        .alert-success { background: rgba(74,222,128,0.08); border: 1px solid rgba(74,222,128,0.25); color: var(--success); }

        /* TABS */
        .settings-tabs {
            display: flex; gap: 0.3rem;
            padding: 0.4rem;
            background: var(--glass);
            border: 1px solid var(--border);
            border-radius: 16px;
            margin-bottom: 1.5rem;
            overflow-x: auto;
            scrollbar-width: none;
            backdrop-filter: blur(20px);
        }
        .settings-tabs::-webkit-scrollbar { display: none; }
        .settings-tab {
            display: inline-flex; align-items: center; gap: 0.5rem;
            padding: 0.65rem 1.1rem;
            font-family: inherit;
            font-size: 0.84rem; font-weight: 500;
            color: var(--muted);
            background: transparent;
            border: 1px solid transparent;
            border-radius: 12px;
            cursor: pointer;
            transition: all 0.2s;
            white-space: nowrap;
            flex-shrink: 0;
        }
        .settings-tab:hover { color: var(--text); background: rgba(255,255,255,0.03); }
        .settings-tab.active {
            color: var(--accent);
            background: rgba(94,234,212,0.1);
            border-color: rgba(94,234,212,0.25);
            font-weight: 600;
        }
        .settings-tab svg { width: 15px; height: 15px; stroke: currentColor; }

        /* Tab content */
        .settings-tab-content { display: none; }
        .settings-tab-content.active { display: block; animation: tabFade 0.25s ease; }
        @keyframes tabFade { from { opacity: 0; transform: translateY(6px); } to { opacity: 1; transform: translateY(0); } }

        /* Settings card */
        .settings-card {
            background: linear-gradient(160deg, rgba(10,18,36,0.7), rgba(5,8,16,0.7));
            backdrop-filter: blur(20px); -webkit-backdrop-filter: blur(20px);
            border: 1px solid var(--border);
            border-radius: 20px;
            padding: 1.5rem 1.6rem;
            margin-bottom: 1.2rem;
            position: relative;
            overflow: hidden;
        }
        .settings-card::before {
            content: ''; position: absolute; top: 0; left: 0; right: 0; height: 1px;
            background: linear-gradient(90deg, transparent, rgba(94,234,212,0.35), transparent);
        }
        .settings-card-title {
            font-family: 'Playfair Display', serif;
            font-size: 1.1rem; font-weight: 500; color: var(--text);
            display: flex; align-items: center; gap: 0.6rem;
            margin-bottom: 1.2rem;
            padding-bottom: 0.85rem;
            border-bottom: 1px solid var(--border);
        }
        .settings-card-title::before {
            content: ''; width: 3px; height: 1rem;
            background: linear-gradient(180deg, var(--accent), var(--accent-3));
            border-radius: 2px; box-shadow: 0 0 8px rgba(94,234,212,0.5);
        }
        .settings-card-title .settings-card-hint {
            margin-left: auto;
            font-family: 'Inter', sans-serif;
            font-size: 0.7rem; font-weight: 500;
            color: var(--muted-soft);
            text-transform: none;
            letter-spacing: 0;
        }

        /* Section heading */
        .settings-subtitle {
            font-size: 0.75rem; font-weight: 700;
            letter-spacing: 0.7px; text-transform: uppercase;
            color: var(--muted-soft);
            margin: 1.3rem 0 0.7rem;
            padding-bottom: 0.4rem;
        }
        .settings-subtitle:first-child { margin-top: 0; }

        /* Toggle rows */
        .toggle-row {
            display: flex; align-items: center; justify-content: space-between;
            gap: 1rem;
            padding: 0.85rem 1rem;
            background: rgba(255,255,255,0.02);
            border: 1px solid var(--border);
            border-radius: 12px;
            margin-bottom: 0.5rem;
            transition: all 0.2s;
        }
        .toggle-row:hover {
            border-color: rgba(94,234,212,0.2);
            background: rgba(94,234,212,0.02);
        }
        .toggle-row-info { flex: 1; min-width: 0; }
        .toggle-label {
            font-size: 0.88rem; color: var(--text);
            font-weight: 500; line-height: 1.3;
            margin-bottom: 0.15rem;
        }
        .toggle-desc {
            font-size: 0.72rem; color: var(--muted-soft);
            line-height: 1.4;
        }

        /* Toggle switch */
        .toggle-switch {
            position: relative; display: inline-block;
            width: 44px; height: 24px;
            flex-shrink: 0;
        }
        .toggle-switch input { opacity: 0; width: 0; height: 0; }
        .slider {
            position: absolute; cursor: pointer; inset: 0;
            background: rgba(255,255,255,0.12);
            border: 1px solid var(--border);
            transition: .3s; border-radius: 24px;
        }
        .slider:before {
            position: absolute; content: "";
            height: 16px; width: 16px;
            left: 3px; bottom: 3px;
            background-color: #fff;
            transition: .3s; border-radius: 50%;
            box-shadow: 0 2px 6px rgba(0,0,0,0.4);
        }
        .toggle-switch input:checked + .slider {
            background: linear-gradient(135deg, var(--accent), #4ad4be);
            border-color: transparent;
            box-shadow: 0 0 16px rgba(94,234,212,0.4);
        }
        .toggle-switch input:checked + .slider:before {
            transform: translateX(20px);
            background: #041418;
        }

        /* Form groups */
        .form-group { margin-bottom: 1rem; }
        .form-group label {
            display: block; color: var(--muted); font-size: 0.72rem;
            font-weight: 600; letter-spacing: 0.6px; text-transform: uppercase;
            margin-bottom: 0.45rem;
        }
        .form-group input[type="text"],
        .form-group input[type="number"],
        .form-group textarea {
            width: 100%; padding: 0.8rem 1rem;
            background: rgba(255,255,255,0.04);
            border: 1px solid var(--border); border-radius: 12px;
            color: var(--text); font-family: 'Inter', sans-serif;
            font-size: 0.9rem; transition: all 0.25s; outline: none;
            resize: vertical;
        }
        .form-group input::placeholder,
        .form-group textarea::placeholder { color: var(--muted-soft); }
        .form-group input:focus,
        .form-group textarea:focus {
            border-color: rgba(94,234,212,0.6);
            background: rgba(94,234,212,0.04);
            box-shadow: 0 0 0 3px rgba(94,234,212,0.1);
        }
        .form-group textarea { min-height: 100px; line-height: 1.55; }
        .form-group textarea.tall { min-height: 220px; font-family: 'Inter', sans-serif; }

        .helper-text {
            color: var(--muted-soft);
            font-size: 0.74rem; line-height: 1.5;
            margin-top: 0.4rem;
        }

        /* Save button */
        .save-button {
            display: inline-flex; align-items: center; justify-content: center; gap: 0.55rem;
            padding: 0.85rem 1.8rem;
            font-family: 'Inter', sans-serif;
            font-size: 0.88rem; font-weight: 600; letter-spacing: 0.3px;
            border-radius: 12px; cursor: pointer;
            border: none;
            background: linear-gradient(135deg, var(--accent) 0%, #4ad4be 100%);
            color: #041418;
            box-shadow: 0 6px 20px rgba(94,234,212,0.3), inset 0 1px 0 rgba(255,255,255,0.4);
            transition: all 0.25s cubic-bezier(0.4, 0, 0.2, 1);
            margin-top: 1rem;
            white-space: nowrap;
        }
        .save-button:hover {
            transform: translateY(-2px);
            box-shadow: 0 12px 32px rgba(94,234,212,0.45);
            filter: brightness(1.08);
        }
        .save-button svg { width: 16px; height: 16px; }

        /* Custom select */
        .custom-select { position: relative; user-select: none; width: 100%; }
        .custom-select-trigger {
            display: flex; align-items: center; justify-content: space-between;
            gap: 0.8rem;
            padding: 0.8rem 1rem;
            background: rgba(255,255,255,0.04);
            border: 1px solid var(--border);
            border-radius: 12px;
            color: var(--text);
            cursor: pointer;
            font-size: 0.9rem;
            transition: all 0.25s;
        }
        .custom-select-trigger:hover { border-color: rgba(94,234,212,0.5); }
        .custom-select.open .custom-select-trigger {
            border-color: rgba(94,234,212,0.6);
            background: rgba(94,234,212,0.04);
            box-shadow: 0 0 0 3px rgba(94,234,212,0.1);
        }
        .custom-select-trigger .arrow {
            font-size: 0.7rem; color: var(--accent);
            transition: transform 0.25s;
            flex-shrink: 0;
        }
        .custom-select.open .custom-select-trigger .arrow { transform: rotate(180deg); }
        .custom-options {
            position: absolute;
            top: calc(100% + 6px);
            left: 0; right: 0;
            background: linear-gradient(160deg, rgba(10,18,36,0.98), rgba(5,8,16,0.98));
            backdrop-filter: blur(15px);
            border: 1px solid rgba(94,234,212,0.25);
            border-radius: 12px;
            overflow: hidden;
            display: none;
            z-index: 100;
            max-height: 220px;
            overflow-y: auto;
            box-shadow: 0 20px 40px rgba(0,0,0,0.6);
            animation: dropdownIn 0.2s ease;
        }
        @keyframes dropdownIn {
            from { opacity: 0; transform: translateY(-6px); }
            to { opacity: 1; transform: translateY(0); }
        }
        .custom-select.open .custom-options { display: block; }
        .custom-options::-webkit-scrollbar { width: 5px; }
        .custom-options::-webkit-scrollbar-thumb { background: rgba(94,234,212,0.25); border-radius: 3px; }
        .custom-option {
            padding: 0.7rem 1rem;
            color: var(--muted);
            cursor: pointer;
            transition: all 0.15s;
            font-size: 0.88rem;
        }
        .custom-option:hover { background: rgba(94,234,212,0.1); color: var(--accent); }
        .custom-option.selected {
            background: rgba(94,234,212,0.12);
            color: var(--accent);
            font-weight: 500;
        }

        .role-multi-select .custom-options { max-height: 280px; }

        /* WIDGETS */
        .admin-widgets {
            display: flex; flex-direction: column;
            gap: 1.2rem;
            position: sticky;
            top: calc(var(--topbar-h) + 1.5rem);
        }
        .widget {
            background: linear-gradient(160deg, rgba(10,18,36,0.7), rgba(5,8,16,0.7));
            backdrop-filter: blur(20px); -webkit-backdrop-filter: blur(20px);
            border: 1px solid var(--border);
            border-radius: 18px;
            padding: 1.2rem 1.3rem;
            position: relative;
            overflow: hidden;
            transition: all 0.25s;
        }
        .widget::before {
            content: ''; position: absolute; top: 0; left: 0; right: 0; height: 1px;
            background: linear-gradient(90deg, transparent, rgba(94,234,212,0.35), transparent);
            opacity: 0;
            transition: opacity 0.3s;
        }
        .widget:hover { border-color: rgba(94,234,212,0.2); }
        .widget:hover::before { opacity: 1; }

        .widget-title {
            font-family: 'Playfair Display', serif;
            font-size: 0.98rem; font-weight: 500; color: var(--text);
            display: flex; align-items: center; gap: 0.55rem;
            margin-bottom: 1rem;
            padding-bottom: 0.75rem;
            border-bottom: 1px solid var(--border);
        }
        .widget-title::before {
            content: ''; width: 3px; height: 0.9rem;
            background: linear-gradient(180deg, var(--accent), var(--accent-3));
            border-radius: 2px; box-shadow: 0 0 8px rgba(94,234,212,0.5);
        }
        .widget-title .widget-count {
            margin-left: auto;
            font-family: 'Inter', sans-serif;
            font-size: 0.68rem; font-weight: 600;
            color: var(--accent);
            background: rgba(94,234,212,0.1);
            border: 1px solid rgba(94,234,212,0.25);
            padding: 0.15rem 0.55rem;
            border-radius: 999px;
            letter-spacing: 0.3px;
        }

        .widget-profile {
            display: flex; align-items: center; gap: 0.85rem;
            padding-bottom: 1rem;
            margin-bottom: 0.9rem;
            border-bottom: 1px solid var(--border);
        }
        .widget-avatar {
            width: 48px; height: 48px; border-radius: 50%;
            border: 2px solid var(--accent);
            background: linear-gradient(135deg, rgba(94,234,212,0.2), rgba(59,130,246,0.1));
            display: flex; align-items: center; justify-content: center;
            font-family: 'Playfair Display', serif; font-size: 1.3rem;
            font-weight: 600; color: var(--accent);
            flex-shrink: 0;
            box-shadow: 0 0 20px rgba(94,234,212,0.2);
            overflow: hidden;
        }
        .widget-avatar img { width: 100%; height: 100%; object-fit: cover; }
        .widget-name {
            font-family: 'Playfair Display', serif; font-size: 1.02rem;
            color: var(--text); font-weight: 500; line-height: 1.2;
            word-break: break-word;
            margin-bottom: 0.2rem;
        }
        .widget-role {
            font-size: 0.68rem; color: var(--accent);
            text-transform: uppercase; letter-spacing: 0.7px;
            font-weight: 700;
        }

        /* Status list widget */
        .status-list { display: flex; flex-direction: column; gap: 0.4rem; }
        .status-item {
            display: flex; align-items: center; gap: 0.7rem;
            padding: 0.6rem 0.7rem;
            background: rgba(255,255,255,0.02);
            border: 1px solid var(--border);
            border-radius: 10px;
            transition: all 0.2s;
        }
        .status-item:hover { border-color: rgba(94,234,212,0.2); }
        .status-dot {
            width: 8px; height: 8px; border-radius: 50%;
            flex-shrink: 0;
        }
        .status-dot.on { background: var(--success); box-shadow: 0 0 8px rgba(74,222,128,0.6); }
        .status-dot.off { background: var(--muted-soft); }
        .status-dot.warn { background: var(--warning); box-shadow: 0 0 8px rgba(255,193,7,0.6); }
        .status-text {
            font-size: 0.82rem; color: var(--muted);
            line-height: 1.3;
            flex: 1; min-width: 0;
        }

        .widget-actions { display: flex; flex-direction: column; gap: 0.35rem; }
        .widget-action {
            display: flex; align-items: center; gap: 0.7rem;
            padding: 0.65rem 0.8rem; border-radius: 10px;
            color: var(--muted); text-decoration: none;
            font-size: 0.83rem; font-weight: 500;
            background: rgba(255,255,255,0.02);
            border: 1px solid transparent;
            transition: all 0.2s;
            cursor: pointer;
            font-family: inherit;
            text-align: left;
            width: 100%;
        }
        .widget-action:hover {
            color: var(--accent); background: rgba(94,234,212,0.06);
            border-color: rgba(94,234,212,0.2);
            transform: translateX(3px);
        }
        .widget-action svg { width: 15px; height: 15px; flex-shrink: 0; }
        .widget-action .arrow {
            margin-left: auto; opacity: 0.5; transition: all 0.2s;
        }
        .widget-action:hover .arrow { opacity: 1; transform: translateX(2px); }

        /* NOTIFICATIONS MODAL */
        .notif-modal-overlay {
            display: none; position: fixed; inset: 0; z-index: 1300;
            background: rgba(0,0,0,0.75); backdrop-filter: blur(8px);
            -webkit-backdrop-filter: blur(8px);
            align-items: center; justify-content: center; padding: 20px;
        }
        .notif-modal-overlay.active { display: flex; animation: modalFadeIn 0.25s ease; }
        @keyframes modalFadeIn { from { opacity: 0; } to { opacity: 1; } }
        @keyframes modalIn {
            from { opacity: 0; transform: translateY(24px) scale(0.96); }
            to { opacity: 1; transform: translateY(0) scale(1); }
        }
        .notif-modal {
            background: linear-gradient(160deg, rgba(10,18,36,0.98), rgba(5,8,16,0.98));
            backdrop-filter: blur(24px); border: 1px solid rgba(94,234,212,0.2);
            border-radius: 24px;
            box-shadow: 0 32px 80px rgba(0,0,0,0.7), 0 0 40px rgba(94,234,212,0.08);
            max-width: 420px; width: 100%; height: 70vh; max-height: 620px;
            display: flex; flex-direction: column; overflow: hidden;
            animation: modalIn 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        }
        .notif-modal-header {
            padding: 1.2rem 1.5rem; border-bottom: 1px solid var(--border);
            display: flex; justify-content: space-between; align-items: center; flex-shrink: 0;
        }
        .notif-modal-header h3 {
            font-family: 'Playfair Display', serif; font-size: 1.2rem;
            font-weight: 500; color: var(--accent);
            display: flex; align-items: center; gap: 0.6rem; margin: 0;
        }
        .notif-modal-header h3::before {
            content: ''; width: 3px; height: 1rem;
            background: linear-gradient(180deg, var(--accent), var(--accent-3));
            border-radius: 2px; box-shadow: 0 0 10px rgba(94,234,212,0.6);
        }
        .notif-modal-header button {
            background: var(--glass); border: 1px solid var(--border); color: var(--muted);
            width: 32px; height: 32px; border-radius: 50%; font-size: 1.3rem; line-height: 1;
            cursor: pointer; display: flex; align-items: center; justify-content: center;
            transition: all 0.2s;
        }
        .notif-modal-header button:hover { color: #fff; background: var(--glass-hover); }
        .notif-modal-body {
            flex: 1; overflow-y: auto; padding: 1rem;
            display: flex; flex-direction: column; gap: 0.6rem;
        }
        .notif-modal-body::-webkit-scrollbar { width: 6px; }
        .notif-modal-body::-webkit-scrollbar-thumb { background: rgba(94,234,212,0.25); border-radius: 3px; }
        .notif-item {
            background: var(--glass); border: 1px solid var(--border);
            border-radius: 14px; padding: 0.9rem 1rem; cursor: pointer;
            transition: all 0.2s; position: relative;
        }
        .notif-item.read { opacity: 0.55; }
        .notif-item:hover {
            background: rgba(94,234,212,0.05);
            border-color: rgba(94,234,212,0.25);
            transform: translateX(3px);
        }
        .notif-item::before {
            content: ''; position: absolute; left: 0; top: 12px; bottom: 12px; width: 3px;
            background: var(--accent); border-radius: 0 2px 2px 0;
            opacity: 0; transition: opacity 0.2s;
        }
        .notif-item:not(.read)::before { opacity: 1; }
        .notif-title { color: var(--accent); font-weight: 600; font-size: 0.86rem; margin-bottom: 0.3rem; padding-left: 0.5rem; }
        .notif-message { color: var(--muted); font-size: 0.8rem; line-height: 1.5; margin-bottom: 0.4rem; padding-left: 0.5rem; }
        .notif-date { color: var(--muted-soft); font-size: 0.7rem; text-align: right; }
        .notif-empty { text-align: center; padding: 3rem 1rem; color: var(--muted-soft); }
        .notif-empty-icon { font-size: 2.5rem; margin-bottom: 0.8rem; opacity: 0.5; }

        /* RESPONSIVE */
        @media (max-width: 1280px) {
            .admin-layout { grid-template-columns: 1fr; }
            .admin-widgets {
                position: static;
                display: grid;
                grid-template-columns: repeat(2, 1fr);
                gap: 1rem;
            }
        }
        @media (max-width: 1024px) {
            .admin-sidebar { transform: translateX(-100%); }
            .admin-sidebar.open { transform: translateX(0); }
            .admin-topbar { left: 0; padding: 0 1rem; }
            .admin-main { margin-left: 0; padding: calc(var(--topbar-h) + 1.5rem) 1.2rem 4rem; }
            .mobile-menu-btn { display: flex; }
            .topbar-label, .topbar-sep { display: none; }
            .topbar-link span { display: none; }
            .topbar-link { padding: 0.55rem; width: 40px; height: 40px; justify-content: center; }
        }
        @media (max-width: 768px) {
            .admin-widgets { grid-template-columns: 1fr; }
            .settings-tabs { padding: 0.3rem; }
            .settings-tab { padding: 0.55rem 0.9rem; font-size: 0.78rem; }
            .settings-card { padding: 1.2rem 1.2rem; border-radius: 16px; }
            .settings-card-title { font-size: 1rem; }
        }
        @media (max-width: 640px) {
            :root { --topbar-h: 60px; }
            .admin-hero { margin-bottom: 1.2rem; }
            .admin-hero h1 { font-size: 1.6rem; }
            .toggle-row { padding: 0.75rem 0.85rem; }
            .save-button { width: 100%; }
            .notif-modal { max-width: 100%; height: 80vh; border-radius: 20px; }
        }
    </style>
</head>
<body>
<canvas id="molecularCanvas"></canvas>

<!-- SIDEBAR -->
<aside class="admin-sidebar" id="adminSidebar">
    <div class="sidebar-brand">
        <div class="sidebar-brand-logo">E</div>
        <div class="sidebar-brand-text">
            Estén
            <small>Admin</small>
        </div>
    </div>

    <nav class="sidebar-nav">
        <div class="nav-group">
            <div class="nav-group-title">Основное</div>
            <a href="dashboard">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/></svg>
                Dashboard
            </a>
            <a href="admin_projects">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 7v10a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V7"/><path d="M3 7l9-4 9 4"/><path d="M3 7l9 4 9-4"/><path d="M12 11v8"/></svg>
                Проекты
            </a>
        </div>

        <div class="nav-group">
            <div class="nav-group-title">Пользователи</div>
            <a href="admin_clan_applications">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M16 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="8.5" cy="7" r="4"/><line x1="20" y1="8" x2="20" y2="14"/><line x1="23" y1="11" x2="17" y2="11"/></svg>
                Заявки в клан
            </a>
            <a href="admin_users">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
                Пользователи
            </a>
            <a href="admin_user_projects">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="12" y1="18" x2="12" y2="12"/><line x1="9" y1="15" x2="15" y2="15"/></svg>
                Проекты юзеров
            </a>
            <a href="admin_support">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
                Поддержка
            </a>
        </div>

        <div class="nav-group">
            <div class="nav-group-title">Контент</div>
            <a href="admin_public_files">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 19a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5l2 3h9a2 2 0 0 1 2 2z"/></svg>
                Файлы
            </a>
            <a href="admin_gallery">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="2" ry="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/></svg>
                Галерея
            </a>
            <a href="admin_housing">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/></svg>
                Недвижимость
            </a>
        </div>

        <div class="nav-group">
            <div class="nav-group-title">Система</div>
            <a href="admin_settings" class="active">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg>
                Настройки
            </a>
        </div>
    </nav>

    <div class="sidebar-footer">
        <a href="/" target="_blank">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg>
            На сайт
        </a>
        <a href="logout" class="logout">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
            Выход
        </a>
    </div>
</aside>

<div class="admin-overlay" id="adminOverlay"></div>

<!-- TOPBAR -->
<header class="admin-topbar">
    <button class="mobile-menu-btn" id="mobileMenuBtn" aria-label="Меню">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round">
            <line x1="3" y1="6" x2="21" y2="6"/>
            <line x1="3" y1="12" x2="21" y2="12"/>
            <line x1="3" y1="18" x2="21" y2="18"/>
        </svg>
    </button>

    <div class="topbar-breadcrumb">
        <span class="topbar-label">Админ-панель</span>
        <span class="topbar-sep">/</span>
        <span class="topbar-current">Настройки</span>
    </div>

    <div class="topbar-actions">
        <a href="dashboard" class="topbar-link" title="К панели">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M19 12H5"/><polyline points="12 19 5 12 12 5"/></svg>
            <span>К панели</span>
        </a>

        <div class="header-bell" onclick="openNotificationsModal()" title="Уведомления">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"></path>
                <path d="M13.73 21a2 2 0 0 1-3.46 0"></path>
            </svg>
            <?php if ($unreadCount > 0): ?>
                <span class="badge"><?= $unreadCount ?></span>
            <?php endif; ?>
        </div>
    </div>
</header>

<!-- MAIN -->
<main class="admin-main">
    <div class="admin-layout">

        <!-- CONTENT -->
        <div class="admin-content">

            <div class="admin-hero">
                <div>
                    <h1><span class="gradient-text">Настройки</span></h1>
                    <p>Управление сайтом и Discord-ботом</p>
                </div>
            </div>

            <?php if ($message): ?>
                <div class="alert alert-success">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/>
                        <polyline points="22 4 12 14.01 9 11.01"/>
                    </svg>
                    <span><?= htmlspecialchars($message) ?></span>
                </div>
            <?php endif; ?>

            <!-- Tabs -->
            <div class="settings-tabs">
                <button class="settings-tab active" data-tab="site">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="2" y1="12" x2="22" y2="12"/><path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"/></svg>
                    Сайт
                </button>
                <button class="settings-tab" data-tab="tickets">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
                    Тикеты
                </button>
                <button class="settings-tab" data-tab="welcome">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg>
                    Приветствия
                </button>
                <button class="settings-tab" data-tab="moderation">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
                    Модерация
                </button>
                <button class="settings-tab" data-tab="auth">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                    Авторизация
                </button>
                <button class="settings-tab" data-tab="events">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
                    Ивенты
                </button>
                <button class="settings-tab" data-tab="voice">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 1a3 3 0 0 0-3 3v8a3 3 0 0 0 6 0V4a3 3 0 0 0-3-3z"/><path d="M19 10v2a7 7 0 0 1-14 0v-2"/><line x1="12" y1="19" x2="12" y2="23"/><line x1="8" y1="23" x2="16" y2="23"/></svg>
                    Голосовые
                </button>
            </div>

            <!-- ============================================
                 TAB: САЙТ
            ============================================ -->
            <div class="settings-tab-content active" id="tab-site">
                <form method="post">
                    <input type="hidden" name="save_site" value="1">

                    <div class="settings-card">
                        <div class="settings-card-title">Основные настройки</div>

                        <div class="toggle-row">
                            <div class="toggle-row-info">
                                <div class="toggle-label">🔒 Режим технических работ</div>
                                <div class="toggle-desc">Полностью закрывает сайт для посетителей — они увидят заглушку</div>
                            </div>
                            <label class="toggle-switch">
                                <input type="checkbox" name="site_closed" <?= $settings['site_closed'] ? 'checked' : '' ?>>
                                <span class="slider"></span>
                            </label>
                        </div>

                        <div class="toggle-row">
                            <div class="toggle-row-info">
                                <div class="toggle-label">🏠 Показывать раздел «Недвижимость»</div>
                                <div class="toggle-desc">Вкладка появится в панели пользователей</div>
                            </div>
                            <label class="toggle-switch">
                                <input type="checkbox" name="housing_visible" <?= $settings['housing_visible'] ? 'checked' : '' ?>>
                                <span class="slider"></span>
                            </label>
                        </div>
                    </div>

                    <div class="settings-card">
                        <div class="settings-card-title">Кнопки на главной странице</div>

                        <div class="toggle-row">
                            <div class="toggle-row-info">
                                <div class="toggle-label">Esten Panel</div>
                                <div class="toggle-desc">Кнопка входа в личный кабинет</div>
                            </div>
                            <label class="toggle-switch">
                                <input type="checkbox" name="button_esten_panel" <?= $settings['button_esten_panel'] ? 'checked' : '' ?>>
                                <span class="slider"></span>
                            </label>
                        </div>

                        <div class="toggle-row">
                            <div class="toggle-row-info">
                                <div class="toggle-label">Правила Milky-Way</div>
                                <div class="toggle-desc">Ссылка на правила сервера</div>
                            </div>
                            <label class="toggle-switch">
                                <input type="checkbox" name="button_rules_milkyway" <?= $settings['button_rules_milkyway'] ? 'checked' : '' ?>>
                                <span class="slider"></span>
                            </label>
                        </div>

                        <div class="toggle-row">
                            <div class="toggle-row-info">
                                <div class="toggle-label">Правила клана</div>
                                <div class="toggle-desc">Ссылка на правила клана Estén</div>
                            </div>
                            <label class="toggle-switch">
                                <input type="checkbox" name="button_rules_clan" <?= $settings['button_rules_clan'] ? 'checked' : '' ?>>
                                <span class="slider"></span>
                            </label>
                        </div>

                        <div class="toggle-row">
                            <div class="toggle-row-info">
                                <div class="toggle-label">Галерея</div>
                                <div class="toggle-desc">Публичная галерея изображений</div>
                            </div>
                            <label class="toggle-switch">
                                <input type="checkbox" name="button_gallery" <?= $settings['button_gallery'] ? 'checked' : '' ?>>
                                <span class="slider"></span>
                            </label>
                        </div>

                        <div class="toggle-row">
                            <div class="toggle-row-info">
                                <div class="toggle-label">Подать заявку</div>
                                <div class="toggle-desc">Кнопка подачи заявки в клан</div>
                            </div>
                            <label class="toggle-switch">
                                <input type="checkbox" name="button_apply" <?= $settings['button_apply'] ? 'checked' : '' ?>>
                                <span class="slider"></span>
                            </label>
                        </div>
                    </div>

                    <div class="settings-card">
                        <div class="settings-card-title">
                            Редактор правил клана
                            <span class="settings-card-hint">HTML разрешён</span>
                        </div>
                        <div class="form-group" style="margin-bottom:0;">
                            <textarea name="clan_rules_text" class="tall" placeholder="Введите текст правил клана..."><?= htmlspecialchars($settings['clan_rules_text'] ?? '') ?></textarea>
                            <p class="helper-text">Этот текст отображается на странице правил клана. Можно использовать HTML-теги для форматирования.</p>
                        </div>
                    </div>

                    <button type="submit" class="save-button">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                            <polyline points="20 6 9 17 4 12"/>
                        </svg>
                        Сохранить настройки сайта
                    </button>
                </form>
            </div>

            <!-- ============================================
                 TAB: ТИКЕТЫ
            ============================================ -->
            <div class="settings-tab-content" id="tab-tickets">
                <form method="post">
                    <input type="hidden" name="save_tickets" value="1">

                    <div class="settings-card">
                        <div class="settings-card-title">🎫 Система тикетов</div>

                        <div class="toggle-row">
                            <div class="toggle-row-info">
                                <div class="toggle-label">Включить тикеты</div>
                                <div class="toggle-desc">Пользователи смогут создавать обращения</div>
                            </div>
                            <label class="toggle-switch">
                                <input type="checkbox" name="tickets_enabled" <?= ($botSettings['tickets_enabled'] ?? '1') == '1' ? 'checked' : '' ?>>
                                <span class="slider"></span>
                            </label>
                        </div>

                        <div class="form-group" style="margin-top:1rem;">
                            <label>Канал для создания тикетов</label>
                            <div class="custom-select" id="ticketChannelSelect" data-current="<?= $botSettings['ticket_channel_id'] ?? '' ?>">
                                <div class="custom-select-trigger"><span class="selected-text">Не выбран</span><span class="arrow">▼</span></div>
                                <div class="custom-options">
                                    <div class="custom-option" data-value="">Не выбран</div>
                                    <?php foreach ($channels as $ch): if ($ch['type'] == 0): ?>
                                        <div class="custom-option" data-value="<?= $ch['id'] ?>"><?= htmlspecialchars($ch['name']) ?></div>
                                    <?php endif; endforeach; ?>
                                </div>
                            </div>
                            <input type="hidden" name="ticket_channel_id" id="ticketChannelInput" value="<?= $botSettings['ticket_channel_id'] ?? '' ?>">
                        </div>

                        <div class="form-group">
                            <label>Категория для каналов тикетов</label>
                            <div class="custom-select" id="ticketCategorySelect" data-current="<?= $botSettings['ticket_category_id'] ?? '' ?>">
                                <div class="custom-select-trigger"><span class="selected-text">Не выбрана</span><span class="arrow">▼</span></div>
                                <div class="custom-options">
                                    <div class="custom-option" data-value="">Не выбрана</div>
                                    <?php foreach ($channels as $ch): if ($ch['type'] == 4): ?>
                                        <div class="custom-option" data-value="<?= $ch['id'] ?>"><?= htmlspecialchars($ch['name']) ?></div>
                                    <?php endif; endforeach; ?>
                                </div>
                            </div>
                            <input type="hidden" name="ticket_category_id" id="ticketCategoryInput" value="<?= $botSettings['ticket_category_id'] ?? '' ?>">
                        </div>

                        <div class="form-group">
                            <label>Роль поддержки</label>
                            <div class="custom-select" id="ticketSupportRoleSelect" data-current="<?= $botSettings['ticket_support_role_id'] ?? '' ?>">
                                <div class="custom-select-trigger"><span class="selected-text">Не выбрана</span><span class="arrow">▼</span></div>
                                <div class="custom-options">
                                    <div class="custom-option" data-value="">Не выбрана</div>
                                    <?php foreach ($roles as $role): ?>
                                        <div class="custom-option" data-value="<?= $role['id'] ?>"><?= htmlspecialchars($role['name']) ?></div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                            <input type="hidden" name="ticket_support_role_id" id="ticketSupportRoleInput" value="<?= $botSettings['ticket_support_role_id'] ?? '' ?>">
                        </div>

                        <div class="form-group">
                            <label>Канал логов тикетов</label>
                            <div class="custom-select" id="ticketLogChannelSelect" data-current="<?= $botSettings['ticket_log_channel_id'] ?? '' ?>">
                                <div class="custom-select-trigger"><span class="selected-text">Не выбран</span><span class="arrow">▼</span></div>
                                <div class="custom-options">
                                    <div class="custom-option" data-value="">Не выбран</div>
                                    <?php foreach ($channels as $ch): if ($ch['type'] == 0): ?>
                                        <div class="custom-option" data-value="<?= $ch['id'] ?>"><?= htmlspecialchars($ch['name']) ?></div>
                                    <?php endif; endforeach; ?>
                                </div>
                            </div>
                            <input type="hidden" name="ticket_log_channel_id" id="ticketLogChannelInput" value="<?= $botSettings['ticket_log_channel_id'] ?? '' ?>">
                        </div>

                        <div class="form-group" style="margin-bottom:0;">
                            <label>Приветственное сообщение (embed)</label>
                            <textarea name="ticket_welcome_message" rows="6" placeholder="Заголовок|Описание"><?= htmlspecialchars($botSettings['ticket_welcome_message'] ?? 'Добро пожаловать в тикет поддержки!|Опишите вашу проблему, и мы скоро ответим.') ?></textarea>
                            <p class="helper-text">Используйте разделитель <strong style="color: var(--accent);">|</strong> между заголовком и описанием embed-сообщения.</p>
                        </div>
                    </div>

                    <button type="submit" class="save-button">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                            <polyline points="20 6 9 17 4 12"/>
                        </svg>
                        Сохранить настройки тикетов
                    </button>
                </form>
            </div>

            <!-- ============================================
                 TAB: ПРИВЕТСТВИЯ
            ============================================ -->
            <div class="settings-tab-content" id="tab-welcome">
                <form method="post">
                    <input type="hidden" name="save_welcome" value="1">

                    <div class="settings-card">
                        <div class="settings-card-title">👋 Приветствие новых участников</div>

                        <div class="toggle-row">
                            <div class="toggle-row-info">
                                <div class="toggle-label">Включить приветствия</div>
                                <div class="toggle-desc">Бот будет приветствовать новых участников</div>
                            </div>
                            <label class="toggle-switch">
                                <input type="checkbox" name="welcome_enabled" <?= ($botSettings['welcome_enabled'] ?? '1') == '1' ? 'checked' : '' ?>>
                                <span class="slider"></span>
                            </label>
                        </div>

                        <div class="form-group" style="margin-top:1rem;">
                            <label>Канал для приветствий</label>
                            <div class="custom-select" id="welcomeChannelSelect" data-current="<?= $botSettings['welcome_channel_id'] ?? '' ?>">
                                <div class="custom-select-trigger"><span class="selected-text">Не выбран</span><span class="arrow">▼</span></div>
                                <div class="custom-options">
                                    <div class="custom-option" data-value="">Не выбран</div>
                                    <?php foreach ($channels as $ch): if ($ch['type'] == 0): ?>
                                        <div class="custom-option" data-value="<?= $ch['id'] ?>"><?= htmlspecialchars($ch['name']) ?></div>
                                    <?php endif; endforeach; ?>
                                </div>
                            </div>
                            <input type="hidden" name="welcome_channel_id" id="welcomeChannelInput" value="<?= $botSettings['welcome_channel_id'] ?? '' ?>">
                        </div>

                        <div class="form-group" style="margin-bottom:0;">
                            <label>Текст приветствия</label>
                            <textarea name="welcome_message" rows="3" placeholder="Добро пожаловать, {user}, на сервер {server}!"><?= htmlspecialchars($botSettings['welcome_message'] ?? 'Добро пожаловать, {user}, на сервер {server}!') ?></textarea>
                            <p class="helper-text">Доступные переменные: <strong style="color: var(--accent);">{user}</strong> — имя участника, <strong style="color: var(--accent);">{server}</strong> — название сервера.</p>
                        </div>
                    </div>

                    <div class="settings-card">
                        <div class="settings-card-title">👋 Прощания с ушедшими</div>

                        <div class="toggle-row">
                            <div class="toggle-row-info">
                                <div class="toggle-label">Включить прощания</div>
                                <div class="toggle-desc">Бот будет сообщать об уходе участников</div>
                            </div>
                            <label class="toggle-switch">
                                <input type="checkbox" name="farewell_enabled" <?= ($botSettings['farewell_enabled'] ?? '1') == '1' ? 'checked' : '' ?>>
                                <span class="slider"></span>
                            </label>
                        </div>

                        <div class="form-group" style="margin-top:1rem;">
                            <label>Канал для прощаний</label>
                            <div class="custom-select" id="farewellChannelSelect" data-current="<?= $botSettings['farewell_channel_id'] ?? '' ?>">
                                <div class="custom-select-trigger"><span class="selected-text">Не выбран</span><span class="arrow">▼</span></div>
                                <div class="custom-options">
                                    <div class="custom-option" data-value="">Не выбран</div>
                                    <?php foreach ($channels as $ch): if ($ch['type'] == 0): ?>
                                        <div class="custom-option" data-value="<?= $ch['id'] ?>"><?= htmlspecialchars($ch['name']) ?></div>
                                    <?php endif; endforeach; ?>
                                </div>
                            </div>
                            <input type="hidden" name="farewell_channel_id" id="farewellChannelInput" value="<?= $botSettings['farewell_channel_id'] ?? '' ?>">
                        </div>

                        <div class="form-group" style="margin-bottom:0;">
                            <label>Текст прощания</label>
                            <textarea name="farewell_message" rows="3" placeholder="{user} покинул(а) сервер."><?= htmlspecialchars($botSettings['farewell_message'] ?? '{user} покинул(а) сервер.') ?></textarea>
                            <p class="helper-text">Доступные переменные: <strong style="color: var(--accent);">{user}</strong> и <strong style="color: var(--accent);">{server}</strong>.</p>
                        </div>
                    </div>

                    <button type="submit" class="save-button">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                            <polyline points="20 6 9 17 4 12"/>
                        </svg>
                        Сохранить приветствия
                    </button>
                </form>
            </div>

            <!-- ============================================
                 TAB: МОДЕРАЦИЯ
            ============================================ -->
            <div class="settings-tab-content" id="tab-moderation">
                <form method="post">
                    <input type="hidden" name="save_moderation" value="1">

                    <div class="settings-card">
                        <div class="settings-card-title">🛡️ Основные настройки модерации</div>

                        <div class="toggle-row">
                            <div class="toggle-row-info">
                                <div class="toggle-label">Включить модерационные команды</div>
                                <div class="toggle-desc">Бот будет принимать команды модерации</div>
                            </div>
                            <label class="toggle-switch">
                                <input type="checkbox" name="moderation_enabled" <?= ($botSettings['moderation_enabled'] ?? '1') == '1' ? 'checked' : '' ?>>
                                <span class="slider"></span>
                            </label>
                        </div>

                        <div class="form-group" style="margin-top:1rem;">
                            <label>Канал логов модерации</label>
                            <div class="custom-select" id="modLogChannelSelect" data-current="<?= $botSettings['mod_log_channel_id'] ?? '' ?>">
                                <div class="custom-select-trigger"><span class="selected-text">Не выбран</span><span class="arrow">▼</span></div>
                                <div class="custom-options">
                                    <div class="custom-option" data-value="">Не выбран</div>
                                    <?php foreach ($channels as $ch): if ($ch['type'] == 0): ?>
                                        <div class="custom-option" data-value="<?= $ch['id'] ?>"><?= htmlspecialchars($ch['name']) ?></div>
                                    <?php endif; endforeach; ?>
                                </div>
                            </div>
                            <input type="hidden" name="mod_log_channel_id" id="modLogChannelInput" value="<?= $botSettings['mod_log_channel_id'] ?? '' ?>">
                        </div>

                        <div class="form-group">
                            <label>Роль для мута</label>
                            <div class="custom-select" id="muteRoleSelect" data-current="<?= $botSettings['mute_role_id'] ?? '' ?>">
                                <div class="custom-select-trigger"><span class="selected-text">Не выбрана</span><span class="arrow">▼</span></div>
                                <div class="custom-options">
                                    <div class="custom-option" data-value="">Не выбрана</div>
                                    <?php foreach ($roles as $role): ?>
                                        <div class="custom-option" data-value="<?= $role['id'] ?>"><?= htmlspecialchars($role['name']) ?></div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                            <input type="hidden" name="mute_role_id" id="muteRoleInput" value="<?= $botSettings['mute_role_id'] ?? '' ?>">
                        </div>

                        <div class="form-group" style="margin-bottom:0;">
                            <label>Игнорируемые роли</label>
                            <div class="custom-select role-multi-select" id="modIgnoreRolesSelect" data-current="<?= $botSettings['mod_ignore_roles'] ?? '' ?>" multiple>
                                <div class="custom-select-trigger"><span class="selected-text">Не выбраны</span><span class="arrow">▼</span></div>
                                <div class="custom-options">
                                    <?php foreach ($roles as $role): ?>
                                        <div class="custom-option" data-value="<?= $role['id'] ?>"><?= htmlspecialchars($role['name']) ?></div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                            <input type="hidden" name="mod_ignore_roles" id="modIgnoreRolesInput" value="<?= $botSettings['mod_ignore_roles'] ?? '' ?>">
                            <p class="helper-text">Пользователи с этими ролями не будут подвергаться автомодерации.</p>
                        </div>
                    </div>

                    <div class="settings-card">
                        <div class="settings-card-title">🤖 Автомодерация</div>

                        <div class="toggle-row">
                            <div class="toggle-row-info">
                                <div class="toggle-label">Блокировать ссылки</div>
                                <div class="toggle-desc">Автоматически удалять сообщения с приглашениями на другие серверы</div>
                            </div>
                            <label class="toggle-switch">
                                <input type="checkbox" name="auto_block_invites" <?= ($botSettings['auto_block_invites'] ?? '0') == '1' ? 'checked' : '' ?>>
                                <span class="slider"></span>
                            </label>
                        </div>

                        <div class="toggle-row">
                            <div class="toggle-row-info">
                                <div class="toggle-label">Блокировать мат</div>
                                <div class="toggle-desc">Автоматически удалять нецензурные сообщения</div>
                            </div>
                            <label class="toggle-switch">
                                <input type="checkbox" name="auto_block_profanity" <?= ($botSettings['auto_block_profanity'] ?? '0') == '1' ? 'checked' : '' ?>>
                                <span class="slider"></span>
                            </label>
                        </div>

                        <div class="toggle-row">
                            <div class="toggle-row-info">
                                <div class="toggle-label">Анти-капс</div>
                                <div class="toggle-desc">Блокировать сообщения, написанные капсом</div>
                            </div>
                            <label class="toggle-switch">
                                <input type="checkbox" name="auto_block_caps" <?= ($botSettings['auto_block_caps'] ?? '0') == '1' ? 'checked' : '' ?>>
                                <span class="slider"></span>
                            </label>
                        </div>

                        <div class="form-group" style="margin-top:0.8rem;">
                            <label>Максимум повторяющихся символов (0 — выкл)</label>
                            <input type="number" name="auto_max_repeating_chars" value="<?= intval($botSettings['auto_max_repeating_chars'] ?? 0) ?>" min="0" max="100">
                            <p class="helper-text">Например, «ааааааа» из 7 символов будет заблокировано при значении 5.</p>
                        </div>

                        <div class="toggle-row">
                            <div class="toggle-row-info">
                                <div class="toggle-label">Авто-удаление</div>
                                <div class="toggle-desc">Удалять нарушающее правило сообщение автоматически</div>
                            </div>
                            <label class="toggle-switch">
                                <input type="checkbox" name="auto_delete_offending" <?= ($botSettings['auto_delete_offending'] ?? '1') == '1' ? 'checked' : '' ?>>
                                <span class="slider"></span>
                            </label>
                        </div>
                    </div>

                    <button type="submit" class="save-button">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                            <polyline points="20 6 9 17 4 12"/>
                        </svg>
                        Сохранить модерацию
                    </button>
                </form>
            </div>

            <!-- ============================================
                 TAB: АВТОРИЗАЦИЯ
            ============================================ -->
            <div class="settings-tab-content" id="tab-auth">
                <form method="post">
                    <input type="hidden" name="save_auth" value="1">

                    <div class="settings-card">
                        <div class="settings-card-title">🔐 Авторизация участников</div>

                        <div class="toggle-row">
                            <div class="toggle-row-info">
                                <div class="toggle-label">Включить автоматическую авторизацию</div>
                                <div class="toggle-desc">Бот автоматически выдает роли при входе и выходе с сервера</div>
                            </div>
                            <label class="toggle-switch">
                                <input type="checkbox" name="auth_enabled" <?= ($botSettings['auth_enabled'] ?? '1') == '1' ? 'checked' : '' ?>>
                                <span class="slider"></span>
                            </label>
                        </div>

                        <div class="form-group" style="margin-top:1rem;">
                            <label>Роль для авторизованных пользователей</label>
                            <div class="custom-select" id="authRoleSelect" data-current="<?= $botSettings['auth_role_id'] ?? '' ?>">
                                <div class="custom-select-trigger"><span class="selected-text">Не выбрана</span><span class="arrow">▼</span></div>
                                <div class="custom-options">
                                    <div class="custom-option" data-value="">Не выбрана</div>
                                    <?php foreach ($roles as $role): ?>
                                        <div class="custom-option" data-value="<?= $role['id'] ?>"><?= htmlspecialchars($role['name']) ?></div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                            <input type="hidden" name="auth_role_id" id="authRoleInput" value="<?= $botSettings['auth_role_id'] ?? '' ?>">
                            <p class="helper-text">Эта роль выдаётся участникам после успешной авторизации.</p>
                        </div>

                        <div class="form-group" style="margin-bottom:0;">
                            <label>Роль для неавторизованных</label>
                            <div class="custom-select" id="unauthRoleSelect" data-current="<?= $botSettings['unauth_role_id'] ?? '' ?>">
                                <div class="custom-select-trigger"><span class="selected-text">Не выбрана</span><span class="arrow">▼</span></div>
                                <div class="custom-options">
                                    <div class="custom-option" data-value="">Не выбрана</div>
                                    <?php foreach ($roles as $role): ?>
                                        <div class="custom-option" data-value="<?= $role['id'] ?>"><?= htmlspecialchars($role['name']) ?></div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                            <input type="hidden" name="unauth_role_id" id="unauthRoleInput" value="<?= $botSettings['unauth_role_id'] ?? '' ?>">
                            <p class="helper-text">Ограничивает доступ неавторизованных участников.</p>
                        </div>
                    </div>

                    <button type="submit" class="save-button">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                            <polyline points="20 6 9 17 4 12"/>
                        </svg>
                        Сохранить авторизацию
                    </button>
                </form>
            </div>

            <!-- ============================================
                 TAB: ИВЕНТЫ
            ============================================ -->
            <div class="settings-tab-content" id="tab-events">
                <form method="post">
                    <input type="hidden" name="save_events" value="1">

                    <div class="settings-card">
                        <div class="settings-card-title">📅 Ивенты</div>

                        <div class="form-group" style="margin-bottom:0;">
                            <label>Канал для уведомлений об ивентах</label>
                            <div class="custom-select" id="eventChannelSelect" data-current="<?= $botSettings['event_channel_id'] ?? '' ?>">
                                <div class="custom-select-trigger"><span class="selected-text">Не выбран</span><span class="arrow">▼</span></div>
                                <div class="custom-options">
                                    <div class="custom-option" data-value="">Не выбран</div>
                                    <?php foreach ($channels as $ch): if ($ch['type'] == 0): ?>
                                        <div class="custom-option" data-value="<?= $ch['id'] ?>"><?= htmlspecialchars($ch['name']) ?></div>
                                    <?php endif; endforeach; ?>
                                </div>
                            </div>
                            <input type="hidden" name="event_channel_id" id="eventChannelInput" value="<?= $botSettings['event_channel_id'] ?? '' ?>">
                            <p class="helper-text">Бот отправляет сюда объявления о создании и напоминания о начале ивентов.</p>
                        </div>
                    </div>

                    <button type="submit" class="save-button">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                            <polyline points="20 6 9 17 4 12"/>
                        </svg>
                        Сохранить ивенты
                    </button>
                </form>
            </div>

            <!-- ============================================
                 TAB: ГОЛОСОВЫЕ
            ============================================ -->
            <div class="settings-tab-content" id="tab-voice">
                <form method="post">
                    <input type="hidden" name="save_voice_rooms" value="1">

                    <div class="settings-card">
                        <div class="settings-card-title">🔊 Приватные голосовые комнаты</div>

                        <div class="form-group">
                            <label>Канал для создания комнат</label>
                            <div class="custom-select" id="voiceCreateChannelSelect" data-current="<?= $botSettings['voice_create_channel'] ?? '' ?>">
                                <div class="custom-select-trigger"><span class="selected-text">Не выбран</span><span class="arrow">▼</span></div>
                                <div class="custom-options">
                                    <div class="custom-option" data-value="">Не выбран</div>
                                    <?php foreach ($channels as $ch): if ($ch['type'] == 2): ?>
                                        <div class="custom-option" data-value="<?= $ch['id'] ?>"><?= htmlspecialchars($ch['name']) ?></div>
                                    <?php endif; endforeach; ?>
                                </div>
                            </div>
                            <input type="hidden" name="voice_create_channel" id="voiceCreateChannelInput" value="<?= $botSettings['voice_create_channel'] ?? '' ?>">
                            <p class="helper-text">Когда пользователь заходит в этот канал — создаётся его личная комната.</p>
                        </div>

                        <div class="form-group" style="margin-bottom:0;">
                            <label>Категория для новых комнат</label>
                            <div class="custom-select" id="voiceCategorySelect" data-current="<?= $botSettings['voice_category'] ?? '' ?>">
                                <div class="custom-select-trigger"><span class="selected-text">Не выбрана</span><span class="arrow">▼</span></div>
                                <div class="custom-options">
                                    <div class="custom-option" data-value="">Не выбрана</div>
                                    <?php foreach ($channels as $ch): if ($ch['type'] == 4): ?>
                                        <div class="custom-option" data-value="<?= $ch['id'] ?>"><?= htmlspecialchars($ch['name']) ?></div>
                                    <?php endif; endforeach; ?>
                                </div>
                            </div>
                            <input type="hidden" name="voice_category" id="voiceCategoryInput" value="<?= $botSettings['voice_category'] ?? '' ?>">
                            <p class="helper-text">Новые комнаты будут создаваться в выбранной категории.</p>
                        </div>
                    </div>

                    <button type="submit" class="save-button">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                            <polyline points="20 6 9 17 4 12"/>
                        </svg>
                        Сохранить голосовые
                    </button>
                </form>
            </div>

        </div>

        <!-- WIDGETS -->
        <aside class="admin-widgets">

            <div class="widget">
                <div class="widget-profile">
                    <div class="widget-avatar">
                        <?php if (!empty($admin['avatar']) && file_exists(__DIR__ . '/../avatars/' . $admin['avatar'])): ?>
                            <img src="../avatars/<?= htmlspecialchars($admin['avatar']) ?>" alt="">
                        <?php else: ?>
                            <?= htmlspecialchars(mb_strtoupper(mb_substr($admin['username'], 0, 1))) ?>
                        <?php endif; ?>
                    </div>
                    <div style="min-width: 0;">
                        <div class="widget-name"><?= htmlspecialchars($admin['username']) ?></div>
                        <div class="widget-role">Администратор</div>
                    </div>
                </div>

                <div class="widget-title">Статус системы</div>
                <div class="status-list">
                    <?php foreach ($statusList as $key => $info):
                        [$label, $type, $enabled] = $info;
                        $dotCls = $enabled ? ($type === 'info' ? 'warn' : 'on') : 'off';
                    ?>
                        <div class="status-item">
                            <span class="status-dot <?= $dotCls ?>"></span>
                            <span class="status-text"><?= htmlspecialchars($label) ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="widget">
                <div class="widget-title">Быстрые действия</div>
                <div class="widget-actions">
                    <a href="admin_users" class="widget-action">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/></svg>
                        Пользователи
                        <svg class="arrow" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 18 15 12 9 6"/></svg>
                    </a>
                    <a href="admin_support" class="widget-action">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
                        Поддержка
                        <svg class="arrow" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 18 15 12 9 6"/></svg>
                    </a>
                    <a href="admin_projects" class="widget-action">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 7v10a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V7"/><path d="M3 7l9-4 9 4"/></svg>
                        Проекты
                        <svg class="arrow" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 18 15 12 9 6"/></svg>
                    </a>
                    <a href="/" target="_blank" class="widget-action">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg>
                        Открыть сайт
                        <svg class="arrow" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 18 15 12 9 6"/></svg>
                    </a>
                </div>
            </div>

            <div class="widget">
                <div class="widget-title">💡 Подсказка</div>
                <p style="color: var(--muted); font-size: 0.82rem; line-height: 1.6;">
                    Все настройки сохраняются <strong style="color: var(--accent);">отдельно по разделам</strong>.
                    Не забудьте нажать кнопку сохранения в каждом табе после изменений.
                </p>
            </div>

        </aside>
    </div>
</main>

<!-- NOTIFICATIONS MODAL -->
<div class="notif-modal-overlay" id="notifModalOverlay" onclick="closeNotifListOnOverlay(event)">
    <div class="notif-modal">
        <div class="notif-modal-header">
            <h3>Уведомления</h3>
            <button onclick="closeNotificationsModal()">&times;</button>
        </div>
        <div class="notif-modal-body" id="notifModalBody">
            <?php if (empty($notifications)): ?>
                <div class="notif-empty">
                    <div class="notif-empty-icon">🔕</div>
                    <p>Нет уведомлений</p>
                </div>
            <?php else: ?>
                <?php foreach ($notifications as $notif): ?>
                    <div class="notif-item <?= $notif['is_read'] ? 'read' : '' ?>" onclick="markNotificationRead(<?= $notif['id'] ?>)">
                        <div class="notif-title"><?= htmlspecialchars($notif['title']) ?></div>
                        <div class="notif-message"><?= nl2br(htmlspecialchars($notif['message'])) ?></div>
                        <div class="notif-date"><?= date('d.m.y H:i', strtotime($notif['created_at'])) ?></div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>
</div>

<script>
// ===== TABS =====
document.querySelectorAll('.settings-tab').forEach(tab => {
    tab.addEventListener('click', function() {
        const tabName = this.dataset.tab;
        document.querySelectorAll('.settings-tab').forEach(t => t.classList.toggle('active', t.dataset.tab === tabName));
        document.querySelectorAll('.settings-tab-content').forEach(c => c.classList.toggle('active', c.id === 'tab-' + tabName));
    });
});

// ===== CUSTOM SELECTS =====
function initCustomSelect(containerId, inputId) {
    const container = document.getElementById(containerId);
    if (!container) return;
    const trigger = container.querySelector('.custom-select-trigger');
    const selectedSpan = container.querySelector('.selected-text');
    const options = container.querySelectorAll('.custom-option');
    const hiddenInput = document.getElementById(inputId);
    const isMultiple = container.hasAttribute('multiple');
    const current = container.dataset.current;

    if (isMultiple) {
        const saved = (hiddenInput.value || '').split(',').filter(v => v);
        options.forEach(opt => { if (saved.includes(opt.dataset.value)) opt.classList.add('selected'); });
        function updateText() {
            const sel = Array.from(container.querySelectorAll('.custom-option.selected')).map(o => o.textContent);
            selectedSpan.textContent = sel.length ? sel.join(', ') : 'Не выбраны';
        }
        updateText();
        trigger.addEventListener('click', (e) => {
            e.stopPropagation();
            document.querySelectorAll('.custom-select.open').forEach(s => { if (s !== container) s.classList.remove('open'); });
            container.classList.toggle('open');
        });
        options.forEach(opt => {
            opt.addEventListener('click', (e) => {
                e.stopPropagation();
                opt.classList.toggle('selected');
                updateText();
                const vals = Array.from(container.querySelectorAll('.custom-option.selected')).map(o => o.dataset.value);
                hiddenInput.value = vals.join(',');
            });
        });
    } else {
        options.forEach(opt => {
            if (opt.dataset.value === current) {
                opt.classList.add('selected');
                selectedSpan.textContent = opt.textContent;
            }
        });
        trigger.addEventListener('click', (e) => {
            e.stopPropagation();
            document.querySelectorAll('.custom-select.open').forEach(s => { if (s !== container) s.classList.remove('open'); });
            container.classList.toggle('open');
        });
        options.forEach(opt => {
            opt.addEventListener('click', (e) => {
                e.stopPropagation();
                const val = opt.dataset.value;
                selectedSpan.textContent = opt.textContent;
                hiddenInput.value = val;
                options.forEach(o => o.classList.remove('selected'));
                opt.classList.add('selected');
                container.classList.remove('open');
            });
        });
    }
}

document.addEventListener('click', () => document.querySelectorAll('.custom-select.open').forEach(s => s.classList.remove('open')));

// Init all selects
initCustomSelect('ticketChannelSelect', 'ticketChannelInput');
initCustomSelect('ticketCategorySelect', 'ticketCategoryInput');
initCustomSelect('ticketSupportRoleSelect', 'ticketSupportRoleInput');
initCustomSelect('ticketLogChannelSelect', 'ticketLogChannelInput');
initCustomSelect('welcomeChannelSelect', 'welcomeChannelInput');
initCustomSelect('farewellChannelSelect', 'farewellChannelInput');
initCustomSelect('modLogChannelSelect', 'modLogChannelInput');
initCustomSelect('muteRoleSelect', 'muteRoleInput');
initCustomSelect('modIgnoreRolesSelect', 'modIgnoreRolesInput');
initCustomSelect('authRoleSelect', 'authRoleInput');
initCustomSelect('unauthRoleSelect', 'unauthRoleInput');
initCustomSelect('eventChannelSelect', 'eventChannelInput');
initCustomSelect('voiceCreateChannelSelect', 'voiceCreateChannelInput');
initCustomSelect('voiceCategorySelect', 'voiceCategoryInput');

// ===== MOBILE SIDEBAR =====
(function() {
    const sidebar = document.getElementById('adminSidebar');
    const overlay = document.getElementById('adminOverlay');
    const btn = document.getElementById('mobileMenuBtn');
    if (!sidebar || !overlay || !btn) return;

    function open() { sidebar.classList.add('open'); overlay.classList.add('active'); document.body.style.overflow = 'hidden'; }
    function close() { sidebar.classList.remove('open'); overlay.classList.remove('active'); document.body.style.overflow = ''; }

    btn.addEventListener('click', open);
    overlay.addEventListener('click', close);

    document.addEventListener('keydown', e => {
        if (e.key === 'Escape' && sidebar.classList.contains('open')) close();
    });
    window.addEventListener('resize', () => {
        if (window.innerWidth > 1024) close();
    });
})();

// ===== NOTIFICATIONS =====
function lockBodyScroll(lock) {
    document.body.style.overflow = lock ? 'hidden' : '';
}

function openNotificationsModal() {
    document.getElementById('notifModalOverlay').classList.add('active');
    lockBodyScroll(true);
}
function closeNotificationsModal() {
    document.getElementById('notifModalOverlay').classList.remove('active');
    lockBodyScroll(false);
}
function closeNotifListOnOverlay(e) {
    if (e.target === e.currentTarget) closeNotificationsModal();
}

function markNotificationRead(notifId) {
    const notifItem = document.querySelector(`.notif-item[onclick*="${notifId}"]`);
    if (!notifItem || notifItem.classList.contains('read')) return;
    fetch('../mark_notification_read.php?id=' + notifId).then(() => {
        document.querySelectorAll('.header-bell .badge').forEach(badge => {
            let count = parseInt(badge.textContent) - 1;
            if (count > 0) badge.textContent = count;
            else badge.style.display = 'none';
        });
        notifItem.classList.add('read');
    });
}

function updateNotifications() {
    fetch('../ajax_notifications.php').then(r => r.json()).then(data => {
        const bell = document.querySelector('.header-bell');
        if (!bell) return;
        const badge = bell.querySelector('.badge');
        if (data.unread > 0) {
            if (badge) { badge.textContent = data.unread; badge.style.display = 'flex'; }
            else {
                const span = document.createElement('span');
                span.className = 'badge'; span.textContent = data.unread; bell.appendChild(span);
            }
        } else if (badge) badge.style.display = 'none';
        const body = document.getElementById('notifModalBody');
        if (body && document.getElementById('notifModalOverlay').classList.contains('active')) {
            body.innerHTML = data.html;
        }
    }).catch(() => {});
}
setInterval(updateNotifications, 5000);

// ===== ESCAPE =====
document.addEventListener('keydown', e => {
    if (e.key !== 'Escape') return;
    const notifList = document.getElementById('notifModalOverlay');
    if (notifList && notifList.classList.contains('active')) { closeNotificationsModal(); }
});

// ===== МОЛЕКУЛЯРНЫЙ ФОН =====
const canvas = document.getElementById('molecularCanvas');
const ctx = canvas.getContext('2d');
let width, height, particles = [];
const PARTICLE_COUNT = 50, CONNECTION_DIST = 130;

function resizeCanvas() {
    width = window.innerWidth; height = window.innerHeight;
    canvas.width = width; canvas.height = height; initParticles();
}
window.addEventListener('resize', resizeCanvas);
resizeCanvas();

function initParticles() {
    particles = [];
    for (let i = 0; i < PARTICLE_COUNT; i++) {
        particles.push({
            x: Math.random() * width, y: Math.random() * height,
            vx: (Math.random() - 0.5) * 0.3, vy: (Math.random() - 0.5) * 0.3,
            radius: Math.random() * 2 + 1
        });
    }
}

function animate() {
    ctx.clearRect(0, 0, width, height);
    for (let p of particles) {
        p.x += p.vx; p.y += p.vy;
        if (p.x < 0) p.x = width; if (p.x > width) p.x = 0;
        if (p.y < 0) p.y = height; if (p.y > height) p.y = 0;
    }
    for (let i = 0; i < particles.length; i++) {
        for (let j = i + 1; j < particles.length; j++) {
            const a = particles[i], b = particles[j];
            const dx = a.x - b.x, dy = a.y - b.y;
            const dist = Math.sqrt(dx * dx + dy * dy);
            if (dist < CONNECTION_DIST) {
                const opacity = 1 - dist / CONNECTION_DIST;
                ctx.beginPath(); ctx.moveTo(a.x, a.y); ctx.lineTo(b.x, b.y);
                ctx.strokeStyle = `rgba(94, 234, 212, ${opacity * 0.25})`;
                ctx.lineWidth = 0.8; ctx.stroke();
            }
        }
    }
    for (let p of particles) {
        ctx.beginPath(); ctx.arc(p.x, p.y, p.radius, 0, Math.PI * 2);
        ctx.fillStyle = 'rgba(94, 234, 212, 0.7)'; ctx.fill();
    }
    requestAnimationFrame(animate);
}
animate();
</script>
<script src="assets/support-widget.js"></script>
</body>
</html>