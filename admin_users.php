<?php
error_reporting(E_ALL);
ini_set('log_errors', 1);
ini_set('error_log', __DIR__ . '/../error.log');
session_start();
if (empty($_SESSION['panel_user']) || !$_SESSION['panel_user']['is_admin']) {
    die('Доступ запрещён');
}
require_once __DIR__ . '/../includes/db.php';
$admin = $_SESSION['panel_user'];

// ===== Уведомления =====
$notifications = [];
$unreadCount = 0;
$stmt = $pdo->prepare("SELECT id, title, message, created_at, is_read FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 5");
$stmt->execute([$admin['id']]);
$notifications = $stmt->fetchAll();
$stmt = $pdo->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0");
$stmt->execute([$admin['id']]);
$unreadCount = $stmt->fetchColumn();

// ========== POST: уведомление ==========
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['send_notification'])) {
    $targetUserId = (int)($_POST['target_user_id'] ?? 0);
    $title = trim($_POST['notif_title'] ?? '');
    $message = trim($_POST['notif_message'] ?? '');
    if ($targetUserId && $title && $message) {
        $stmt = $pdo->prepare("INSERT INTO notifications (user_id, title, message) VALUES (?, ?, ?)");
        $stmt->execute([$targetUserId, $title, $message]);
    }
    header('Location: admin_users');
    exit;
}

// ========== ПАСПОРТ (AJAX) ==========
if (isset($_GET['passport_action']) && isset($_GET['user_id'])) {
    $userId = $_GET['user_id'];
    $action = $_GET['passport_action'];
    if ($action === 'give') {
        $stmt = $pdo->prepare("SELECT id FROM passports WHERE user_id = ?");
        $stmt->execute([$userId]);
        if (!$stmt->fetch()) {
            $stmt = $pdo->prepare("INSERT INTO passports (user_id, passport_number, issued_date) VALUES (?, ?, CURDATE())");
            $stmt->execute([$userId, 'TEMP-' . uniqid()]);
            $passportId = $pdo->lastInsertId();
            $year = date('Y');
            $passportNumber = 'EST-' . $year . '-' . str_pad($passportId, 4, '0', STR_PAD_LEFT);
            $stmt = $pdo->prepare("UPDATE passports SET passport_number = ? WHERE id = ?");
            $stmt->execute([$passportNumber, $passportId]);
        }
    } elseif ($action === 'revoke') {
        $stmt = $pdo->prepare("DELETE FROM passports WHERE user_id = ?");
        $stmt->execute([$userId]);
    }
    if (empty($_SERVER['HTTP_X_REQUESTED_WITH']) || strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) !== 'xmlhttprequest') {
        header('Location: admin_users');
        exit;
    }
    header('Content-Type: application/json');
    echo json_encode(['success' => true]);
    exit;
}

// ========== DELETE (AJAX) ==========
if (isset($_GET['delete'])) {
    $userId = $_GET['delete'];
    if ($userId != $_SESSION['panel_user']['id']) {
        $stmt = $pdo->prepare("DELETE FROM panel_users WHERE id = ?");
        $stmt->execute([$userId]);
    }
    if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') {
        header('Content-Type: application/json');
        echo json_encode(['success' => true]);
        exit;
    }
    header('Location: admin_users');
    exit;
}

// ========== DISCORD MOD ==========
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['discord_action'])) {
    $action = $_POST['discord_action'];
    $discordId = $_POST['discord_id'];
    $reason = trim($_POST['reason'] ?? '');
    $duration = isset($_POST['duration']) ? (int)$_POST['duration'] : null;
    $moderatorId = $_SESSION['panel_user']['id'];

    if ($action === 'warn') {
        $stmt = $pdo->prepare("INSERT INTO warnings (discord_id, reason, moderator_id) VALUES (?, ?, ?)");
        $stmt->execute([$discordId, $reason, $moderatorId]);
        header('Content-Type: application/json');
        echo json_encode(['success' => true]);
        exit;
    } elseif ($action === 'remove_warn') {
        $warnId = $_POST['warn_id'] ?? 0;
        if ($warnId) {
            $stmt = $pdo->prepare("DELETE FROM warnings WHERE id = ?");
            $stmt->execute([$warnId]);
        }
        header('Content-Type: application/json');
        echo json_encode(['success' => true]);
        exit;
    } else {
        $postData = [
            'action_type' => $action,
            'discord_id' => $discordId,
            'moderator_id' => $moderatorId,
            'reason' => $reason,
            'duration' => $duration
        ];
        $ch = curl_init('https://estenpanel.online/panel/discord_api.php?action=create_mod_action&key=dR7!kLpQw8');
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($postData));
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
        curl_exec($ch);
        curl_close($ch);
        header('Content-Type: application/json');
        echo json_encode(['success' => true]);
        exit;
    }
}

// ========== USERS ==========
$users = $pdo->query("SELECT u.*, p.id as passport_id FROM panel_users u LEFT JOIN passports p ON u.id = p.user_id ORDER BY u.created_at DESC")->fetchAll();
$userList = $pdo->query("SELECT id, username FROM panel_users ORDER BY username")->fetchAll();

$totalUsers = count($users);
$adminCount = 0;
$withPassport = 0;
$withDiscord = 0;
$recentUsers = array_slice($users, 0, 5);
$noPassportUsers = [];
foreach ($users as $u) {
    if (!empty($u['is_admin'])) $adminCount++;
    if (!empty($u['passport_id'])) $withPassport++;
    if (!empty($u['discord_id'])) $withDiscord++;
    if (empty($u['passport_id']) && count($noPassportUsers) < 4) $noPassportUsers[] = $u;
}
$withoutPassport = $totalUsers - $withPassport;
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>Пользователи | Esten Admin</title>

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

        /* ============================================
           SIDEBAR
        ============================================ */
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

        /* ============================================
           TOPBAR
        ============================================ */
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

        /* ============================================
           MAIN LAYOUT
        ============================================ */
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

        .hero-actions { display: flex; gap: 0.6rem; flex-wrap: wrap; align-items: center; }

        .btn {
            display: inline-flex; align-items: center; justify-content: center; gap: 0.5rem;
            padding: 0.75rem 1.4rem; font-family: 'Inter', sans-serif;
            font-size: 0.86rem; font-weight: 600; letter-spacing: 0.3px;
            border-radius: 12px; cursor: pointer; text-decoration: none;
            transition: all 0.25s cubic-bezier(0.4, 0, 0.2, 1);
            border: 1px solid transparent; white-space: nowrap;
        }
        .btn-primary {
            background: linear-gradient(135deg, var(--accent) 0%, #4ad4be 100%); color: #041418;
            box-shadow: 0 6px 20px rgba(94,234,212,0.3), inset 0 1px 0 rgba(255,255,255,0.4);
        }
        .btn-primary:hover { transform: translateY(-2px); box-shadow: 0 12px 32px rgba(94,234,212,0.45); filter: brightness(1.08); }
        .btn-ghost { background: var(--glass); color: var(--text); border: 1px solid var(--border); backdrop-filter: blur(10px); }
        .btn-ghost:hover { background: var(--glass-hover); border-color: rgba(94,234,212,0.35); color: var(--accent); transform: translateY(-2px); }
        .btn-danger {
            background: rgba(255,107,107,0.1); color: var(--error);
            border: 1px solid rgba(255,107,107,0.4);
        }
        .btn-danger:hover { background: rgba(255,107,107,0.2); transform: translateY(-2px); border-color: var(--error); }
        .btn svg { width: 16px; height: 16px; }

        /* Search */
        .search-input {
            padding: 0.75rem 1.1rem 0.75rem 2.6rem;
            border-radius: 12px;
            border: 1px solid var(--border);
            background: var(--glass);
            color: var(--text);
            width: 240px;
            outline: none;
            font-family: inherit;
            font-size: 0.86rem;
            transition: all 0.25s;
            background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='16' height='16' viewBox='0 0 24 24' fill='none' stroke='%237a8ba3' stroke-width='2.5' stroke-linecap='round' stroke-linejoin='round'%3E%3Ccircle cx='11' cy='11' r='8'/%3E%3Cline x1='21' y1='21' x2='16.65' y2='16.65'/%3E%3C/svg%3E");
            background-repeat: no-repeat;
            background-position: 0.9rem center;
        }
        .search-input:focus {
            border-color: rgba(94,234,212,0.5);
            background-color: rgba(94,234,212,0.03);
            box-shadow: 0 0 0 3px rgba(94,234,212,0.1);
        }
        .search-input::placeholder { color: var(--muted-soft); }

        /* Stats */
        .stats-row {
            display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
            gap: 0.9rem; margin-bottom: 1.8rem;
        }
        .stat-card {
            background: var(--glass); border: 1px solid var(--border);
            border-radius: 16px; padding: 1rem 1.1rem;
            backdrop-filter: blur(20px);
            transition: all 0.25s;
        }
        .stat-card:hover { border-color: rgba(94,234,212,0.25); transform: translateY(-2px); }
        .stat-label {
            font-size: 0.68rem; text-transform: uppercase; letter-spacing: 0.8px;
            color: var(--muted-soft); font-weight: 600; margin-bottom: 0.35rem;
        }
        .stat-value {
            font-family: 'Playfair Display', serif;
            font-size: 1.6rem; font-weight: 600; color: var(--accent);
            line-height: 1;
        }

        /* USERS LIST */
        .users-list { display: flex; flex-direction: column; gap: 0.7rem; }
        .user-row {
            display: grid;
            grid-template-columns: 54px 1fr auto;
            gap: 1.1rem;
            align-items: center;
            padding: 1rem 1.2rem;
            background: var(--glass);
            border: 1px solid var(--border);
            border-radius: 18px;
            backdrop-filter: blur(20px);
            transition: all 0.25s cubic-bezier(0.4, 0, 0.2, 1);
            position: relative;
        }
        .user-row::before {
            content: ''; position: absolute; left: 0; top: 15%; bottom: 15%;
            width: 3px; background: linear-gradient(180deg, var(--accent), var(--accent-3));
            border-radius: 0 3px 3px 0;
            opacity: 0; transition: opacity 0.25s;
            box-shadow: 0 0 12px rgba(94,234,212,0.6);
        }
        .user-row:hover {
            transform: translateX(4px);
            border-color: var(--border-hover);
            box-shadow: 0 12px 30px rgba(0,0,0,0.4), 0 0 0 1px rgba(94,234,212,0.15);
        }
        .user-row:hover::before { opacity: 1; }

        .user-avatar {
            width: 54px; height: 54px; border-radius: 50%;
            background: linear-gradient(135deg, rgba(94,234,212,0.2), rgba(59,130,246,0.1));
            border: 2px solid rgba(94,234,212,0.3);
            display: flex; align-items: center; justify-content: center;
            font-family: 'Playfair Display', serif;
            font-size: 1.4rem; font-weight: 600; color: var(--accent);
            text-transform: uppercase;
            flex-shrink: 0;
            overflow: hidden;
            transition: border-color 0.25s;
        }
        .user-row:hover .user-avatar { border-color: var(--accent); }
        .user-avatar img { width: 100%; height: 100%; object-fit: cover; }

        .user-info { min-width: 0; }
        .user-nick {
            font-family: 'Playfair Display', serif;
            font-size: 1.1rem; font-weight: 500;
            color: var(--text); line-height: 1.25;
            word-break: break-word;
            margin-bottom: 0.35rem;
            display: flex; align-items: center; gap: 0.5rem;
            flex-wrap: wrap;
        }
        .user-id-badge {
            font-family: 'Inter', sans-serif;
            font-size: 0.66rem; font-weight: 600;
            color: var(--muted-soft);
            background: rgba(255,255,255,0.03);
            border: 1px solid var(--border);
            padding: 0.15rem 0.5rem;
            border-radius: 999px;
            letter-spacing: 0.3px;
        }
        .user-meta {
            display: flex; align-items: center; gap: 0.5rem;
            flex-wrap: wrap; font-size: 0.74rem;
            color: var(--muted-soft);
        }
        .user-badge {
            display: inline-flex; align-items: center; gap: 0.3rem;
            padding: 0.2rem 0.65rem; border-radius: 999px;
            font-size: 0.66rem; font-weight: 700;
            letter-spacing: 0.4px; text-transform: uppercase;
            border: 1px solid;
        }
        .badge-role {
            background: rgba(124,92,224,0.12); color: #a78bfa;
            border-color: rgba(124,92,224,0.3);
        }
        .badge-admin {
            background: rgba(255,193,7,0.12); color: var(--warning);
            border-color: rgba(255,193,7,0.35);
        }
        .badge-passport-yes {
            background: rgba(94,234,212,0.12); color: var(--accent);
            border-color: rgba(94,234,212,0.35);
        }
        .badge-passport-no {
            background: rgba(122,139,163,0.08); color: var(--muted-soft);
            border-color: rgba(122,139,163,0.25);
        }
        .badge-discord {
            background: rgba(88,101,242,0.12); color: #818cf8;
            border-color: rgba(88,101,242,0.3);
        }

        .user-actions { display: flex; gap: 0.45rem; align-items: center; flex-shrink: 0; }
        .icon-button {
            display: inline-flex; align-items: center; justify-content: center;
            width: 38px; height: 38px; border-radius: 10px;
            background: var(--glass); border: 1px solid var(--border);
            color: var(--muted); transition: all 0.25s;
            text-decoration: none; cursor: pointer;
        }
        .icon-button:hover {
            background: var(--glass-hover);
            border-color: rgba(94,234,212,0.4);
            transform: translateY(-2px);
        }
        .icon-button svg { width: 16px; height: 16px; }
        .settings-icon:hover { color: var(--accent); border-color: rgba(94,234,212,0.5); }
        .delete-icon:hover { color: var(--error); border-color: rgba(255,107,107,0.5); background: rgba(255,107,107,0.08); }

        .no-results {
            text-align: center; padding: 3rem 2rem;
            color: var(--muted-soft); font-size: 0.9rem;
            display: none;
        }
        .no-results.show { display: block; }

        /* ============================================
           WIDGETS
        ============================================ */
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
            opacity: 0; transition: opacity 0.3s;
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

        .widget-stats {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 0.6rem;
        }
        .widget-stat {
            padding: 0.65rem 0.75rem;
            background: rgba(255,255,255,0.02);
            border: 1px solid var(--border);
            border-radius: 10px;
            transition: all 0.2s;
        }
        .widget-stat:hover { border-color: rgba(94,234,212,0.2); background: rgba(94,234,212,0.04); }
        .widget-stat-value {
            font-family: 'Playfair Display', serif;
            font-size: 1.25rem; font-weight: 600;
            line-height: 1; margin-bottom: 0.25rem;
        }
        .widget-stat-label {
            font-size: 0.62rem; color: var(--muted-soft);
            text-transform: uppercase; letter-spacing: 0.6px;
            font-weight: 600;
        }
        .ws-total .widget-stat-value { color: var(--accent); }
        .ws-admins .widget-stat-value { color: var(--warning); }
        .ws-passport .widget-stat-value { color: var(--success); }
        .ws-nopassport .widget-stat-value { color: var(--muted-soft); }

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

        .widget-list { display: flex; flex-direction: column; gap: 0.4rem; }
        .widget-item {
            display: flex; align-items: center; gap: 0.7rem;
            padding: 0.5rem 0.55rem; border-radius: 10px;
            text-decoration: none; color: inherit;
            transition: all 0.2s;
            border: 1px solid transparent;
            cursor: pointer;
            background: transparent;
            font-family: inherit;
            text-align: left;
            width: 100%;
        }
        .widget-item:hover {
            background: rgba(94,234,212,0.05);
            border-color: rgba(94,234,212,0.15);
        }
        .widget-thumb {
            width: 42px; height: 42px; border-radius: 50%;
            background: linear-gradient(135deg, rgba(94,234,212,0.15), rgba(59,130,246,0.1));
            border: 1px solid rgba(94,234,212,0.25);
            overflow: hidden; flex-shrink: 0;
            display: flex; align-items: center; justify-content: center;
            color: var(--accent); font-family: 'Playfair Display', serif;
            font-size: 1.05rem; font-weight: 600;
            text-transform: uppercase;
        }
        .widget-thumb img { width: 100%; height: 100%; object-fit: cover; }
        .widget-item-info { flex: 1; min-width: 0; }
        .widget-item-title {
            font-size: 0.82rem; color: var(--text);
            font-weight: 500; line-height: 1.25;
            white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
            margin-bottom: 0.2rem;
        }
        .widget-item-meta {
            font-size: 0.68rem; color: var(--muted-soft);
            display: flex; align-items: center; gap: 0.4rem;
        }
        .widget-dot {
            width: 6px; height: 6px; border-radius: 50%;
            background: var(--muted-soft); flex-shrink: 0;
        }
        .widget-dot.admin { background: var(--warning); box-shadow: 0 0 6px rgba(255,193,7,0.6); }
        .widget-dot.user { background: var(--accent); box-shadow: 0 0 6px rgba(94,234,212,0.6); }
        .widget-dot.danger { background: var(--error); box-shadow: 0 0 6px rgba(255,107,107,0.6); }

        .widget-empty {
            text-align: center; padding: 1.5rem 0.5rem;
            color: var(--muted-soft); font-size: 0.82rem;
        }
        .widget-empty-icon { font-size: 1.6rem; margin-bottom: 0.4rem; opacity: 0.5; }

        .widget.widget-attention { border-color: rgba(255,193,7,0.2); }
        .widget.widget-attention .widget-title::before {
            background: linear-gradient(180deg, var(--warning), #ff9800);
            box-shadow: 0 0 8px rgba(255,193,7,0.5);
        }

        /* ============================================
           CUSTOM SELECT (role)
        ============================================ */
        .role-select {
            position: relative;
            user-select: none;
            width: 100%;
        }

        .role-select-trigger {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.8rem;
            padding: 0.85rem 1rem;
            background: rgba(255,255,255,0.04);
            border: 1px solid var(--border);
            border-radius: 12px;
            color: var(--text);
            cursor: pointer;
            font-size: 0.9rem;
            transition: all 0.25s;
        }

        .role-select-trigger:hover {
            border-color: rgba(94,234,212,0.5);
        }

        .role-select.open .role-select-trigger {
            border-color: rgba(94,234,212,0.6);
            background: rgba(94,234,212,0.04);
            box-shadow: 0 0 0 3px rgba(94,234,212,0.1);
        }

        .role-select-trigger .role-select-value {
            display: flex;
            align-items: center;
            gap: 0.6rem;
            min-width: 0;
            flex: 1;
        }

        .role-select-trigger .role-select-arrow {
            width: 18px;
            height: 18px;
            flex-shrink: 0;
            color: var(--accent);
            transition: transform 0.25s;
        }

        .role-select.open .role-select-trigger .role-select-arrow {
            transform: rotate(180deg);
        }

        .role-select-options {
            position: absolute;
            top: calc(100% + 6px);
            left: 0;
            right: 0;
            background: linear-gradient(160deg, rgba(10,18,36,0.98), rgba(5,8,16,0.98));
            backdrop-filter: blur(15px);
            -webkit-backdrop-filter: blur(15px);
            border: 1px solid rgba(94,234,212,0.25);
            border-radius: 12px;
            overflow: hidden;
            z-index: 100;
            box-shadow: 0 20px 40px rgba(0,0,0,0.6);
            display: none;
            animation: roleDropdownIn 0.2s ease;
        }

        .role-select.open .role-select-options {
            display: block;
        }

        @keyframes roleDropdownIn {
            from { opacity: 0; transform: translateY(-6px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .role-select-option {
            display: flex;
            align-items: center;
            gap: 0.7rem;
            padding: 0.7rem 1rem;
            color: var(--muted);
            cursor: pointer;
            font-size: 0.88rem;
            transition: all 0.15s;
        }

        .role-select-option:hover {
            background: rgba(94,234,212,0.08);
            color: var(--text);
        }

        .role-select-option.selected {
            background: rgba(94,234,212,0.1);
            color: var(--accent);
            font-weight: 500;
        }

        .role-select-option.selected::after {
            content: '';
            margin-left: auto;
            width: 8px;
            height: 8px;
            border-radius: 50%;
            background: var(--accent);
            box-shadow: 0 0 10px var(--accent);
        }

        .role-chip {
            display: inline-flex;
            align-items: center;
            padding: 0.15rem 0.55rem;
            border-radius: 999px;
            font-size: 0.62rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.4px;
            border: 1px solid;
        }

        .role-chip.role-fondateur {
            background: rgba(255,193,7,0.12);
            color: #ffc107;
            border-color: rgba(255,193,7,0.35);
        }
        .role-chip.role-conseiller {
            background: rgba(124,92,224,0.12);
            color: #a78bfa;
            border-color: rgba(124,92,224,0.35);
        }
        .role-chip.role-participant {
            background: rgba(94,234,212,0.12);
            color: var(--accent);
            border-color: rgba(94,234,212,0.35);
        }
        .role-chip.role-ami {
            background: rgba(122,139,163,0.1);
            color: var(--muted);
            border-color: rgba(122,139,163,0.3);
        }

        /* ============================================
           USER MODAL
        ============================================ */
        .user-modal {
            display: none;
            position: fixed; inset: 0; z-index: 1200;
            background: rgba(0,0,0,0.85);
            -webkit-backdrop-filter: blur(14px);
            backdrop-filter: blur(14px);
            justify-content: center; align-items: center;
            padding: 20px; overflow-y: auto;
        }
        .user-modal.active {
            display: flex;
            animation: userModalFade 0.25s ease forwards;
        }
        @keyframes userModalFade {
            from { opacity: 0; }
            to { opacity: 1; }
        }

        .user-modal-content {
            background: linear-gradient(160deg, rgba(10,18,36,0.98), rgba(5,8,16,0.98));
            backdrop-filter: blur(24px);
            border: 1px solid rgba(94,234,212,0.2);
            border-radius: 26px;
            box-shadow: 0 32px 80px rgba(0,0,0,0.8), 0 0 60px rgba(94,234,212,0.08);
            max-width: 800px; width: 100%;
            max-height: 92vh;
            display: flex; flex-direction: column;
            position: relative;
            overflow: hidden;
        }
        .user-modal.active .user-modal-content {
            animation: userModalIn 0.35s cubic-bezier(0.22, 1, 0.36, 1) forwards;
        }
        @keyframes userModalIn {
            from { opacity: 0; transform: translateY(30px) scale(0.94); }
            to { opacity: 1; transform: translateY(0) scale(1); }
        }
        .user-modal-content::before {
            content: ''; position: absolute; top: 0; left: 0; right: 0; height: 1px;
            background: linear-gradient(90deg, transparent, rgba(94,234,212,0.6), transparent);
            z-index: 1;
        }

        .user-modal-content > .modal-close {
            position: absolute;
            right: 16px; top: 16px;
            width: 40px; height: 40px;
            border-radius: 50%;
            background: rgba(0,0,0,0.4);
            border: 1px solid var(--border);
            color: var(--muted);
            font-size: 1.5rem;
            line-height: 1;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: all 0.25s;
            z-index: 10;
            backdrop-filter: blur(10px);
            -webkit-backdrop-filter: blur(10px);
        }
        .user-modal-content > .modal-close:hover {
            color: #fff;
            background: rgba(255,255,255,0.12);
            transform: rotate(90deg);
            border-color: rgba(94,234,212,0.5);
            box-shadow: 0 0 20px rgba(94,234,212,0.2);
        }

        .user-modal-header {
            padding: 1.6rem 1.8rem 1.4rem;
            border-bottom: 1px solid var(--border);
            background:
                radial-gradient(ellipse 80% 100% at 0% 0%, rgba(94,234,212,0.06), transparent 70%),
                radial-gradient(ellipse 80% 100% at 100% 100%, rgba(124,92,224,0.05), transparent 70%);
            position: relative;
            flex-shrink: 0;
        }

        .user-header-card {
            display: flex; align-items: center; gap: 1.2rem;
        }
        .user-header-avatar {
            width: 78px; height: 78px; border-radius: 50%;
            border: 3px solid var(--accent);
            background: linear-gradient(135deg, rgba(94,234,212,0.2), rgba(59,130,246,0.1));
            display: flex; align-items: center; justify-content: center;
            font-family: 'Playfair Display', serif;
            font-size: 2rem; font-weight: 600; color: var(--accent);
            text-transform: uppercase;
            flex-shrink: 0;
            box-shadow: 0 0 30px rgba(94,234,212,0.25);
            overflow: hidden;
        }
        .user-header-avatar img { width: 100%; height: 100%; object-fit: cover; }
        .user-header-avatar.admin {
            border-color: var(--warning);
            box-shadow: 0 0 30px rgba(255,193,7,0.3);
        }

        .user-header-info { flex: 1; min-width: 0; padding-right: 44px; }
        .user-header-name {
            font-family: 'Playfair Display', serif;
            font-size: 1.55rem; font-weight: 500;
            color: var(--text); line-height: 1.15;
            margin-bottom: 0.55rem;
            word-break: break-word;
        }
        .user-header-badges {
            display: flex; gap: 0.4rem; flex-wrap: wrap;
        }

        .user-modal-tabs {
            display: flex; gap: 0.15rem;
            padding: 0 1rem;
            border-bottom: 1px solid var(--border);
            overflow-x: auto;
            scrollbar-width: none;
            flex-shrink: 0;
            background: rgba(0,0,0,0.2);
        }
        .user-modal-tabs::-webkit-scrollbar { display: none; }

        .modal-tab {
            padding: 0.95rem 1.15rem;
            font-family: inherit;
            font-size: 0.83rem;
            font-weight: 500;
            color: var(--muted);
            background: transparent;
            border: none;
            border-bottom: 2px solid transparent;
            cursor: pointer;
            transition: all 0.2s;
            white-space: nowrap;
        }
        .modal-tab:hover { color: var(--text); }
        .modal-tab.active {
            color: var(--accent);
            border-bottom-color: var(--accent);
            font-weight: 600;
        }
        .modal-tab.danger { color: rgba(255,107,107,0.65); }
        .modal-tab.danger:hover { color: var(--error); }
        .modal-tab.danger.active { color: var(--error); border-bottom-color: var(--error); }

        .user-modal-body {
            flex: 1; overflow-y: auto;
            padding: 1.5rem 1.8rem 1.8rem;
        }
        .user-modal-body::-webkit-scrollbar { width: 6px; }
        .user-modal-body::-webkit-scrollbar-thumb { background: rgba(94,234,212,0.25); border-radius: 3px; }

        .tab-content { display: none; }
        .tab-content.active { display: block; animation: tabFade 0.25s ease; }
        @keyframes tabFade { from { opacity: 0; transform: translateY(6px); } to { opacity: 1; transform: translateY(0); } }

        .section-title {
            font-family: 'Playfair Display', serif;
            font-size: 1rem; font-weight: 500;
            color: var(--text);
            display: flex; align-items: center; gap: 0.6rem;
            margin-bottom: 0.9rem;
            margin-top: 1.4rem;
        }
        .section-title:first-child { margin-top: 0; }
        .section-title::before {
            content: ''; width: 3px; height: 0.9rem;
            background: linear-gradient(180deg, var(--accent), var(--accent-3));
            border-radius: 2px; box-shadow: 0 0 8px rgba(94,234,212,0.5);
        }
        .section-title .section-hint {
            margin-left: auto;
            font-family: 'Inter', sans-serif;
            font-size: 0.68rem;
            font-weight: 500;
            color: var(--muted-soft);
            text-transform: none;
            letter-spacing: 0;
        }

        .info-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 0.7rem;
        }
        .info-cell {
            padding: 0.75rem 0.9rem;
            background: rgba(255,255,255,0.02);
            border: 1px solid var(--border);
            border-radius: 12px;
        }
        .info-cell-label {
            font-size: 0.65rem; color: var(--muted-soft);
            text-transform: uppercase; letter-spacing: 0.7px;
            font-weight: 600; margin-bottom: 0.3rem;
        }
        .info-cell-value {
            font-size: 0.9rem; color: var(--text);
            word-break: break-word;
            line-height: 1.35;
        }
        .info-cell-value.muted { color: var(--muted-soft); font-style: italic; }

        .right-toggle {
            display: flex; align-items: center; gap: 0.9rem;
            padding: 0.85rem 1rem;
            background: rgba(255,255,255,0.02);
            border: 1px solid var(--border);
            border-radius: 12px;
            margin-bottom: 0.45rem;
            transition: all 0.2s;
        }
        .right-toggle:hover { border-color: rgba(94,234,212,0.2); background: rgba(94,234,212,0.03); }
        .right-toggle-icon {
            width: 36px; height: 36px; border-radius: 10px;
            background: rgba(94,234,212,0.08);
            border: 1px solid rgba(94,234,212,0.2);
            display: flex; align-items: center; justify-content: center;
            color: var(--accent); flex-shrink: 0;
        }
        .right-toggle-icon svg { width: 16px; height: 16px; }
        .right-toggle-info { flex: 1; min-width: 0; }
        .right-toggle-label { font-size: 0.88rem; color: var(--text); font-weight: 500; }
        .right-toggle-desc { font-size: 0.71rem; color: var(--muted-soft); margin-top: 0.1rem; }

        .master-toggle {
            display: flex; align-items: center; gap: 1.1rem;
            padding: 1.2rem 1.3rem;
            background: linear-gradient(135deg, rgba(255,193,7,0.07), rgba(255,193,7,0.02));
            border: 1px solid rgba(255,193,7,0.28);
            border-radius: 16px;
            margin-bottom: 0.4rem;
            transition: all 0.25s;
        }
        .master-toggle:hover { border-color: rgba(255,193,7,0.45); }
        .master-toggle-icon {
            width: 46px; height: 46px; border-radius: 12px;
            background: linear-gradient(135deg, rgba(255,193,7,0.15), rgba(255,193,7,0.05));
            border: 1px solid rgba(255,193,7,0.35);
            display: flex; align-items: center; justify-content: center;
            color: var(--warning);
            flex-shrink: 0;
            box-shadow: 0 0 20px rgba(255,193,7,0.15);
        }
        .master-toggle-icon svg { width: 22px; height: 22px; }
        .master-toggle-info { flex: 1; min-width: 0; }
        .master-toggle-label {
            font-family: 'Playfair Display', serif;
            font-size: 1.05rem; color: var(--text);
            font-weight: 500; margin-bottom: 0.15rem;
        }
        .master-toggle-desc { font-size: 0.75rem; color: var(--muted); }

        .toggle-switch {
            position: relative;
            display: inline-block;
            width: 44px;
            height: 24px;
            flex-shrink: 0;
        }
        .toggle-switch input { opacity: 0; width: 0; height: 0; }
        .slider {
            position: absolute; cursor: pointer; inset: 0;
            background: rgba(255,255,255,0.12);
            border: 1px solid var(--border);
            transition: 0.3s; border-radius: 24px;
        }
        .slider:before {
            position: absolute; content: "";
            height: 16px; width: 16px;
            left: 3px; bottom: 3px;
            background: #fff; transition: 0.3s;
            border-radius: 50%;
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
        .toggle-switch.warning input:checked + .slider {
            background: linear-gradient(135deg, var(--warning), #ff9800);
            box-shadow: 0 0 16px rgba(255,193,7,0.5);
        }

        .form-group { margin-bottom: 1rem; }
        .form-group label {
            display: block; color: var(--muted); font-size: 0.7rem;
            font-weight: 600; letter-spacing: 0.6px; text-transform: uppercase;
            margin-bottom: 0.45rem;
        }
        .form-group input[type="text"],
        .form-group input[type="number"],
        .form-group textarea {
            width: 100%; padding: 0.75rem 1rem;
            background: rgba(255,255,255,0.04);
            border: 1px solid var(--border); border-radius: 12px;
            color: var(--text); font-family: 'Inter', sans-serif;
            font-size: 0.88rem; transition: all 0.25s; outline: none;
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

        .discord-user-header {
            display: flex; align-items: center; gap: 0.9rem;
            margin-bottom: 1.1rem; padding-bottom: 1rem;
            border-bottom: 1px solid var(--border);
        }
        .discord-user-avatar {
            width: 56px; height: 56px; border-radius: 50%;
            background: linear-gradient(135deg, rgba(88,101,242,0.2), rgba(59,130,246,0.1));
            border: 2px solid rgba(88,101,242,0.4);
            overflow: hidden; flex-shrink: 0;
        }
        .discord-user-avatar img { width: 100%; height: 100%; object-fit: cover; }
        .discord-user-avatar .default-avatar {
            display: flex; align-items: center; justify-content: center;
            width: 100%; height: 100%;
            font-family: 'Playfair Display', serif;
            font-size: 1.35rem; font-weight: 600;
            color: #818cf8; text-transform: uppercase;
        }
        .discord-user-info { min-width: 0; }
        .discord-user-info h4 {
            margin: 0 0 0.25rem 0; font-size: 1.08rem;
            color: var(--text); font-weight: 600;
            font-family: 'Playfair Display', serif;
            word-break: break-word;
        }
        .discord-user-info small {
            color: var(--muted-soft); font-size: 0.76rem;
        }

        .discord-status-row {
            display: flex; gap: 1rem; flex-wrap: wrap;
            margin-bottom: 1.2rem;
            padding: 0.7rem 0.9rem;
            background: rgba(255,255,255,0.02);
            border: 1px solid var(--border);
            border-radius: 12px;
            font-size: 0.82rem;
            color: var(--muted);
        }
        .discord-status-row > div { display: flex; align-items: center; gap: 0.5rem; }
        .discord-status-row strong { color: var(--text); font-weight: 500; }

        .mod-section {
            margin: 0.9rem 0;
            padding: 1rem 1.1rem;
            background: rgba(255,255,255,0.02);
            border: 1px solid var(--border);
            border-radius: 14px;
        }
        .mod-section h5 {
            color: var(--muted); margin: 0 0 0.7rem 0;
            font-size: 0.72rem; font-weight: 700;
            text-transform: uppercase; letter-spacing: 0.8px;
            display: flex; justify-content: space-between; align-items: center;
        }
        .badge {
            font-size: 0.65rem; padding: 0.2rem 0.65rem;
            border-radius: 999px; font-weight: 700;
            text-transform: uppercase; letter-spacing: 0.4px;
            border: 1px solid;
        }
        .badge.active { background: rgba(255,107,107,0.12); color: var(--error); border-color: rgba(255,107,107,0.35); }
        .badge.inactive { background: rgba(94,234,212,0.1); color: var(--accent); border-color: rgba(94,234,212,0.3); }

        .mod-actions-list {
            max-height: 160px; overflow-y: auto;
            margin-top: 0.4rem;
        }
        .mod-actions-list::-webkit-scrollbar { width: 5px; }
        .mod-actions-list::-webkit-scrollbar-thumb { background: rgba(94,234,212,0.2); border-radius: 3px; }
        .action-item {
            display: flex; justify-content: space-between;
            padding: 0.45rem 0;
            border-bottom: 1px solid rgba(255,255,255,0.03);
            font-size: 0.78rem; color: var(--muted);
            align-items: center; gap: 0.5rem;
        }
        .action-item:last-child { border-bottom: none; }
        .action-item strong { color: var(--text); font-weight: 600; }
        .act-time { color: var(--muted-soft); font-size: 0.68rem; white-space: nowrap; }

        .action-form {
            display: flex; flex-wrap: wrap; gap: 0.4rem;
            align-items: center; margin-top: 0.5rem;
        }
        .action-form input {
            background: rgba(255,255,255,0.04);
            border: 1px solid var(--border);
            border-radius: 8px; padding: 0.55rem 0.75rem;
            color: var(--text); font-size: 0.8rem;
            flex: 1; min-width: 90px;
            outline: none;
            font-family: inherit;
            transition: all 0.2s;
        }
        .action-form input:focus {
            border-color: rgba(94,234,212,0.5);
            background: rgba(94,234,212,0.04);
        }
        .action-form input::placeholder { color: var(--muted-soft); }
        .action-form button {
            background: rgba(255,255,255,0.03);
            border: 1px solid var(--border);
            color: var(--muted); padding: 0.55rem 1rem;
            border-radius: 8px; cursor: pointer;
            transition: all 0.2s;
            font-size: 0.78rem; font-weight: 600;
            white-space: nowrap;
            font-family: inherit;
        }
        .action-form button:hover {
            background: rgba(94,234,212,0.1);
            color: var(--accent);
            border-color: rgba(94,234,212,0.3);
        }
        .action-form button.danger { color: var(--error); border-color: rgba(255,107,107,0.3); }
        .action-form button.danger:hover {
            background: rgba(255,107,107,0.12);
            border-color: rgba(255,107,107,0.5);
            color: #ff8888;
        }

        .passport-card {
            position: relative;
            padding: 1.3rem 1.4rem;
            background: linear-gradient(135deg, rgba(94,234,212,0.08), rgba(59,130,246,0.04));
            border: 1px solid rgba(94,234,212,0.3);
            border-radius: 16px;
            margin-bottom: 1rem;
            overflow: hidden;
        }
        .passport-card::before {
            content: ''; position: absolute; top: 0; left: 0; right: 0; height: 1px;
            background: linear-gradient(90deg, transparent, rgba(94,234,212,0.6), transparent);
        }
        .passport-card-label {
            font-size: 0.68rem; color: var(--accent);
            text-transform: uppercase; letter-spacing: 0.9px;
            font-weight: 700; margin-bottom: 0.4rem;
        }
        .passport-card-number {
            font-family: 'Playfair Display', serif;
            font-size: 1.5rem; color: var(--text);
            font-weight: 600; letter-spacing: 1px;
            margin-bottom: 0.8rem;
            word-break: break-all;
        }
        .passport-card-meta {
            display: flex; gap: 1.5rem; flex-wrap: wrap;
            font-size: 0.78rem; color: var(--muted);
        }
        .passport-card-meta > div strong { color: var(--text); display: block; margin-top: 0.15rem; font-weight: 500; }

        .extra-field-item {
            display: flex;
            gap: 0.5rem;
            align-items: center;
            padding: 0.5rem 0.7rem;
            background: rgba(255,255,255,0.02);
            border: 1px solid var(--border);
            border-radius: 10px;
            margin-bottom: 0.4rem;
        }
        .extra-field-item .field-name {
            font-weight: 600;
            color: var(--accent);
            min-width: 100px;
            font-size: 0.82rem;
        }
        .extra-field-item .field-value {
            color: var(--text);
            flex: 1;
            font-size: 0.85rem;
            word-break: break-word;
        }
        .extra-field-item .btn-remove {
            background: none;
            border: none;
            color: var(--error);
            cursor: pointer;
            font-size: 0.95rem;
            padding: 0.2rem 0.5rem;
            border-radius: 6px;
            transition: background 0.2s;
            font-family: inherit;
        }
        .extra-field-item .btn-remove:hover { background: rgba(255,107,107,0.12); }

        .add-field-form {
            display: flex;
            gap: 0.4rem;
            margin-top: 0.7rem;
            flex-wrap: wrap;
        }
        .add-field-form input {
            background: rgba(255,255,255,0.04);
            border: 1px solid var(--border);
            border-radius: 8px;
            padding: 0.6rem 0.8rem;
            color: var(--text);
            font-size: 0.82rem;
            flex: 1;
            min-width: 100px;
            outline: none;
            font-family: inherit;
            transition: all 0.2s;
        }
        .add-field-form input:focus { border-color: rgba(94,234,212,0.5); background: rgba(94,234,212,0.04); }
        .add-field-form input::placeholder { color: var(--muted-soft); }
        .add-field-form button {
            background: rgba(94,234,212,0.1);
            border: 1px solid rgba(94,234,212,0.3);
            color: var(--accent);
            padding: 0.6rem 1.1rem;
            border-radius: 8px;
            cursor: pointer;
            font-size: 0.78rem;
            font-weight: 600;
            transition: all 0.2s;
            font-family: inherit;
        }
        .add-field-form button:hover { background: rgba(94,234,212,0.2); }

        .danger-card {
            padding: 1.3rem 1.4rem;
            background: linear-gradient(135deg, rgba(255,107,107,0.06), rgba(255,107,107,0.02));
            border: 1px solid rgba(255,107,107,0.3);
            border-radius: 16px;
            margin-bottom: 1rem;
        }
        .danger-card-header {
            display: flex; align-items: center; gap: 0.8rem;
            margin-bottom: 1rem;
        }
        .danger-card-icon {
            width: 44px; height: 44px; border-radius: 12px;
            background: rgba(255,107,107,0.12);
            border: 1px solid rgba(255,107,107,0.3);
            display: flex; align-items: center; justify-content: center;
            color: var(--error); flex-shrink: 0;
        }
        .danger-card-icon svg { width: 22px; height: 22px; }
        .danger-card-title {
            font-family: 'Playfair Display', serif;
            font-size: 1.15rem; color: var(--text);
            font-weight: 500; margin-bottom: 0.15rem;
        }
        .danger-card-desc { color: var(--muted); font-size: 0.82rem; line-height: 1.5; }

        .danger-user-preview {
            display: flex; align-items: center; gap: 0.85rem;
            padding: 0.85rem 1rem;
            background: rgba(0,0,0,0.25);
            border: 1px dashed rgba(255,107,107,0.3);
            border-radius: 12px;
            margin-bottom: 1.1rem;
        }
        .danger-user-preview .user-header-avatar {
            width: 46px; height: 46px; font-size: 1.15rem;
            border-width: 2px;
        }
        .danger-user-preview-info { flex: 1; min-width: 0; }
        .danger-user-preview-name {
            font-family: 'Playfair Display', serif;
            font-size: 1rem; color: var(--text);
            font-weight: 500; margin-bottom: 0.15rem;
        }
        .danger-user-preview-id { font-size: 0.75rem; color: var(--muted-soft); }

        .loading { display: flex; justify-content: center; align-items: center; gap: 0.8rem; padding: 2.5rem 1rem; color: var(--muted-soft); font-size: 0.88rem; }
        .loading::after {
            content: ''; width: 20px; height: 20px;
            border: 2px solid rgba(94,234,212,0.3); border-top-color: var(--accent);
            border-radius: 50%; animation: spin 0.8s linear infinite;
        }
        @keyframes spin { to { transform: rotate(360deg); } }
        .loading-spinner {
            display: inline-block;
            width: 14px; height: 14px;
            border: 2px solid rgba(255,255,255,0.3);
            border-top-color: #fff;
            border-radius: 50%;
            animation: spin 0.8s linear infinite;
            vertical-align: middle;
        }

        .admin-modal {
            display: none; position: fixed; inset: 0; z-index: 1200;
            background: rgba(0,0,0,0.8); backdrop-filter: blur(12px);
            -webkit-backdrop-filter: blur(12px);
            justify-content: center; align-items: flex-start;
            padding: 40px 20px; overflow-y: auto;
        }
        .admin-modal.active { display: flex; animation: modalFadeIn 0.25s ease; }
        @keyframes modalFadeIn { from { opacity: 0; } to { opacity: 1; } }
        .admin-modal-content {
            background: linear-gradient(160deg, rgba(10,18,36,0.98), rgba(5,8,16,0.98));
            backdrop-filter: blur(24px);
            border: 1px solid rgba(94,234,212,0.2);
            border-radius: 24px;
            box-shadow: 0 32px 80px rgba(0,0,0,0.7), 0 0 60px rgba(94,234,212,0.1);
            max-width: 620px; width: 100%;
            margin: auto;
            position: relative; overflow: hidden;
            animation: modalIn 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        }
        @keyframes modalIn {
            from { opacity: 0; transform: translateY(24px) scale(0.96); }
            to { opacity: 1; transform: translateY(0) scale(1); }
        }
        .admin-modal-content::before {
            content: ''; position: absolute; top: 0; left: 0; right: 0; height: 1px;
            background: linear-gradient(90deg, transparent, rgba(94,234,212,0.6), transparent);
        }
        .admin-modal .modal-close {
            position: absolute; right: 16px; top: 16px;
            width: 36px; height: 36px; border-radius: 50%;
            background: var(--glass); border: 1px solid var(--border);
            color: var(--muted); font-size: 1.4rem; line-height: 1;
            cursor: pointer; display: flex; align-items: center; justify-content: center;
            transition: all 0.25s; z-index: 5;
        }
        .admin-modal .modal-close:hover { color: #fff; background: var(--glass-hover); transform: rotate(90deg); }
        .modal-header {
            padding: 1.5rem 1.8rem 1.2rem;
            border-bottom: 1px solid var(--border);
            display: flex; align-items: center; gap: 0.8rem;
        }
        .modal-header::before {
            content: ''; width: 4px; height: 1.4rem;
            background: linear-gradient(180deg, var(--accent), var(--accent-3));
            border-radius: 2px; box-shadow: 0 0 12px rgba(94,234,212,0.6);
        }
        .modal-header h2, .modal-header h3 {
            font-family: 'Playfair Display', serif;
            font-size: 1.35rem; font-weight: 500; color: var(--text);
            margin: 0;
        }
        .modal-body {
            padding: 1.5rem 1.8rem 1.8rem;
            max-height: calc(85vh - 100px); overflow-y: auto;
        }
        .modal-body::-webkit-scrollbar { width: 6px; }
        .modal-body::-webkit-scrollbar-thumb { background: rgba(94,234,212,0.25); border-radius: 3px; }

        .custom-select-user { position: relative; user-select: none; width: 100%; }
        .custom-select-user .select-trigger {
            display: flex; align-items: center; justify-content: space-between;
            padding: 0.75rem 1rem;
            background: rgba(255,255,255,0.04);
            border: 1px solid var(--border);
            border-radius: 12px; color: var(--text);
            cursor: pointer; font-size: 0.88rem;
            transition: all 0.25s;
        }
        .custom-select-user .select-trigger:hover { border-color: rgba(94,234,212,0.5); }
        .custom-select-user.open .select-trigger {
            border-color: rgba(94,234,212,0.6);
            background: rgba(94,234,212,0.04);
            box-shadow: 0 0 0 3px rgba(94,234,212,0.1);
        }
        .custom-select-user .arrow { font-size: 0.65rem; color: var(--accent); transition: transform 0.25s; }
        .custom-select-user.open .arrow { transform: rotate(180deg); }
        .custom-select-user .select-options {
            position: absolute; top: calc(100% + 6px); left: 0; right: 0;
            background: linear-gradient(160deg, rgba(10,18,36,0.98), rgba(5,8,16,0.98));
            backdrop-filter: blur(15px);
            border: 1px solid rgba(94,234,212,0.25);
            border-radius: 12px;
            overflow: hidden;
            display: none;
            z-index: 10001;
            max-height: 200px;
            overflow-y: auto;
            box-shadow: 0 20px 40px rgba(0,0,0,0.6);
        }
        .custom-select-user.open .select-options { display: block; }
        .custom-select-user .select-options::-webkit-scrollbar { width: 5px; }
        .custom-select-user .select-options::-webkit-scrollbar-thumb { background: rgba(94,234,212,0.25); border-radius: 3px; }
        .custom-select-user .select-option {
            padding: 0.65rem 1rem; color: var(--muted);
            cursor: pointer; font-size: 0.86rem;
            transition: all 0.15s;
        }
        .custom-select-user .select-option:hover { background: rgba(94,234,212,0.1); color: var(--accent); }
        .custom-select-user .select-option.selected { background: rgba(94,234,212,0.12); color: var(--accent); font-weight: 500; }

        .notif-modal-overlay {
            display: none; position: fixed; inset: 0; z-index: 1300;
            background: rgba(0,0,0,0.75); backdrop-filter: blur(8px);
            -webkit-backdrop-filter: blur(8px);
            align-items: center; justify-content: center; padding: 20px;
        }
        .notif-modal-overlay.active { display: flex; animation: modalFadeIn 0.25s ease; }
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

        .toast-container {
            position: fixed; bottom: 20px; right: 20px;
            z-index: 999999;
            display: flex; flex-direction: column; gap: 10px;
            max-width: 350px; width: 100%;
        }
        .toast {
            padding: 12px 18px; border-radius: 12px;
            color: #fff; font-size: 0.86rem; font-weight: 500;
            box-shadow: 0 8px 24px rgba(0,0,0,0.4);
            animation: toastIn 0.3s ease, toastOut 0.3s ease 4.5s forwards;
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255,255,255,0.1);
        }
        .toast.success { background: rgba(74,222,128,0.9); color: #041418; }
        .toast.error { background: rgba(255,107,107,0.9); }
        .toast.info { background: rgba(94,234,212,0.9); color: #041418; }
        .toast.warning { background: rgba(255,193,7,0.9); color: #041418; }
        @keyframes toastIn { from { opacity: 0; transform: translateX(50px); } to { opacity: 1; transform: translateX(0); } }
        @keyframes toastOut { to { opacity: 0; transform: translateY(-20px); } }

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
            .user-row {
                grid-template-columns: 46px 1fr;
                gap: 0.9rem;
                padding: 0.9rem 1rem;
            }
            .user-actions { grid-column: 1 / -1; justify-content: flex-end; }
            .user-avatar { width: 46px; height: 46px; font-size: 1.2rem; }
            .user-nick { font-size: 1rem; }
            .search-input { width: 100%; }
            .admin-hero { gap: 1rem; }
            .hero-actions { width: 100%; }
            .hero-actions .search-input { flex: 1; min-width: 0; }

            .user-modal { padding: 10px; align-items: flex-start; padding-top: 20px; }
            .user-modal-content { max-height: 96vh; border-radius: 20px; }
            .user-modal-header { padding: 1.2rem 1.3rem 1rem; }
            .user-header-card { gap: 1rem; }
            .user-header-avatar { width: 62px; height: 62px; font-size: 1.6rem; border-width: 2px; }
            .user-header-name { font-size: 1.25rem; }
            .user-header-info { padding-right: 40px; }
            .user-modal-body { padding: 1.2rem 1.3rem 1.5rem; }
            .info-grid { grid-template-columns: 1fr; }
            .master-toggle { padding: 1rem; gap: 0.9rem; }
            .master-toggle-icon { width: 40px; height: 40px; }
            .discord-status-row { flex-direction: column; gap: 0.5rem; }
            .passport-card { padding: 1.1rem 1.2rem; }
            .passport-card-number { font-size: 1.2rem; }
        }
        @media (max-width: 640px) {
            :root { --topbar-h: 60px; }
            .admin-hero { margin-bottom: 1.2rem; }
            .admin-hero h1 { font-size: 1.6rem; }
            .hero-actions { flex-direction: column; align-items: stretch; }
            .hero-actions .btn,
            .hero-actions .search-input { width: 100%; }
            .stat-card { padding: 0.9rem 1rem; }
            .stat-value { font-size: 1.4rem; }
            .admin-modal { padding: 20px 12px; }
            .admin-modal-content { border-radius: 18px; }
            .modal-header { padding: 1.2rem 1.3rem 1rem; }
            .modal-header h2, .modal-header h3 { font-size: 1.15rem; }
            .modal-body { padding: 1.2rem 1.3rem 1.5rem; }
            .notif-modal { max-width: 100%; height: 80vh; border-radius: 20px; }

            .modal-tab { padding: 0.8rem 0.85rem; font-size: 0.78rem; }
            .user-modal-tabs { padding: 0 0.5rem; }
            .user-modal-content > .modal-close { width: 34px; height: 34px; font-size: 1.3rem; right: 10px; top: 10px; }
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
            <a href="admin_users" class="active">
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
            <a href="admin_settings">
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
        <span class="topbar-current">Пользователи</span>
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
                    <h1><span class="gradient-text">Пользователи</span></h1>
                    <p>Управление участниками, правами и паспортами</p>
                </div>
                <div class="hero-actions">
                    <input type="text" id="searchInput" class="search-input" placeholder="Поиск по нику...">
                    <button class="btn btn-primary" onclick="openNotifyModal()">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                            <line x1="22" y1="2" x2="11" y2="13"/>
                            <polygon points="22 2 15 22 11 13 2 9 22 2"/>
                        </svg>
                        Уведомление
                    </button>
                </div>
            </div>

            <div class="stats-row">
                <div class="stat-card">
                    <div class="stat-label">Всего</div>
                    <div class="stat-value"><?= $totalUsers ?></div>
                </div>
                <div class="stat-card">
                    <div class="stat-label">Админов</div>
                    <div class="stat-value" style="color: var(--warning);"><?= $adminCount ?></div>
                </div>
                <div class="stat-card">
                    <div class="stat-label">С паспортом</div>
                    <div class="stat-value" style="color: var(--success);"><?= $withPassport ?></div>
                </div>
                <div class="stat-card">
                    <div class="stat-label">С Discord</div>
                    <div class="stat-value" style="color: #818cf8;"><?= $withDiscord ?></div>
                </div>
            </div>

            <?php if (empty($users)): ?>
                <div class="widget-empty" style="background: var(--glass); border: 1px dashed var(--border); border-radius: 18px; padding: 3rem 2rem;">
                    <div class="widget-empty-icon">👥</div>
                    <p>Пользователей пока нет</p>
                </div>
            <?php else: ?>
                <div class="users-list" id="userTableBody">
                    <?php foreach ($users as $u):
                        $initial = mb_strtoupper(mb_substr($u['username'] ?: '?', 0, 1));
                        $avatarFile = __DIR__ . '/../avatars/' . ($u['avatar'] ?? '');
                        $hasAvatar = !empty($u['avatar']) && file_exists($avatarFile);
                    ?>
                    <div class="user-row" id="user-row-<?= $u['id'] ?>"
                        data-user-id="<?= $u['id'] ?>"
                        data-username="<?= htmlspecialchars($u['discord_id'] ?? '') ?>"
                        data-username-display="<?= htmlspecialchars($u['username']) ?>"
                        data-role="<?= htmlspecialchars($u['role'] ?? '') ?>"
                        data-is-admin="<?= $u['is_admin'] ? '1' : '0' ?>"
                        data-passport-status="<?= $u['passport_id'] ? 'issued' : 'none' ?>"
                        data-passport-id="<?= $u['passport_id'] ?? '' ?>"
                        data-search="<?= htmlspecialchars(mb_strtolower($u['username'])) ?>">

                        <div class="user-avatar">
                            <?php if ($hasAvatar): ?>
                                <img src="../avatars/<?= htmlspecialchars($u['avatar']) ?>" alt="">
                            <?php else: ?>
                                <?= htmlspecialchars($initial) ?>
                            <?php endif; ?>
                        </div>

                        <div class="user-info">
                            <div class="user-nick">
                                <?= htmlspecialchars($u['username']) ?>
                                <span class="user-id-badge">#<?= $u['id'] ?></span>
                            </div>
                            <div class="user-meta">
                                <span class="user-badge badge-role"><?= htmlspecialchars($u['role']) ?></span>
                                <?php if ($u['is_admin']): ?>
                                    <span class="user-badge badge-admin">⚙ Админ</span>
                                <?php endif; ?>
                                <?php if ($u['passport_id']): ?>
                                    <span class="user-badge badge-passport-yes passport-badge issued">📘 Паспорт выдан</span>
                                <?php else: ?>
                                    <span class="user-badge badge-passport-no passport-badge">Нет паспорта</span>
                                <?php endif; ?>
                                <?php if (!empty($u['discord_id'])): ?>
                                    <span class="user-badge badge-discord">
                                        <svg width="10" height="10" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
                                        <?= htmlspecialchars($u['discord_id']) ?>
                                    </span>
                                <?php endif; ?>
                            </div>
                        </div>

                        <div class="user-actions">
                            <div class="icon-button settings-icon" onclick="openUserSettingsModal(this)" title="Настройки">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                    <circle cx="12" cy="12" r="3"/>
                                    <path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/>
                                </svg>
                            </div>
                            <?php if ($u['id'] != $_SESSION['panel_user']['id']): ?>
                                <button class="icon-button delete-icon delete-user-btn" data-user-id="<?= $u['id'] ?>" onclick="deleteUser(this)" title="Исключить">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                        <polyline points="3 6 5 6 21 6"/>
                                        <path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/>
                                    </svg>
                                </button>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
                <div class="no-results" id="noResults">
                    <div style="font-size: 2rem; margin-bottom: 0.6rem; opacity: 0.5;">🔍</div>
                    <p>Ничего не найдено</p>
                </div>
            <?php endif; ?>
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

                <div class="widget-title">Обзор</div>
                <div class="widget-stats">
                    <div class="widget-stat ws-total">
                        <div class="widget-stat-value"><?= $totalUsers ?></div>
                        <div class="widget-stat-label">Всего</div>
                    </div>
                    <div class="widget-stat ws-admins">
                        <div class="widget-stat-value"><?= $adminCount ?></div>
                        <div class="widget-stat-label">Админов</div>
                    </div>
                    <div class="widget-stat ws-passport">
                        <div class="widget-stat-value"><?= $withPassport ?></div>
                        <div class="widget-stat-label">Паспорта</div>
                    </div>
                    <div class="widget-stat ws-nopassport">
                        <div class="widget-stat-value"><?= $withoutPassport ?></div>
                        <div class="widget-stat-label">Без пасп.</div>
                    </div>
                </div>
            </div>

            <div class="widget">
                <div class="widget-title">Быстрые действия</div>
                <div class="widget-actions">
                    <button type="button" class="widget-action" onclick="openNotifyModal()">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="22" y1="2" x2="11" y2="13"/><polygon points="22 2 15 22 11 13 2 9 22 2"/></svg>
                        Отправить уведомление
                        <svg class="arrow" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 18 15 12 9 6"/></svg>
                    </button>
                    <a href="admin_clan_applications" class="widget-action">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M16 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="8.5" cy="7" r="4"/><line x1="20" y1="8" x2="20" y2="14"/><line x1="23" y1="11" x2="17" y2="11"/></svg>
                        Заявки в клан
                        <svg class="arrow" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 18 15 12 9 6"/></svg>
                    </a>
                    <a href="admin_projects" class="widget-action">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 7v10a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V7"/><path d="M3 7l9-4 9 4"/></svg>
                        Проекты
                        <svg class="arrow" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 18 15 12 9 6"/></svg>
                    </a>
                    <a href="admin_settings" class="widget-action">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg>
                        Настройки
                        <svg class="arrow" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 18 15 12 9 6"/></svg>
                    </a>
                </div>
            </div>

            <?php if (!empty($recentUsers)): ?>
            <div class="widget">
                <div class="widget-title">
                    Недавние
                    <span class="widget-count"><?= min(5, $totalUsers) ?></span>
                </div>
                <div class="widget-list">
                    <?php foreach ($recentUsers as $ru):
                        $init = mb_strtoupper(mb_substr($ru['username'] ?: '?', 0, 1));
                        $ruAvatar = __DIR__ . '/../avatars/' . ($ru['avatar'] ?? '');
                        $ruHasAvatar = !empty($ru['avatar']) && file_exists($ruAvatar);
                    ?>
                        <button type="button" class="widget-item" onclick="openSettingsForUser(<?= $ru['id'] ?>)">
                            <div class="widget-thumb">
                                <?php if ($ruHasAvatar): ?>
                                    <img src="../avatars/<?= htmlspecialchars($ru['avatar']) ?>" alt="">
                                <?php else: ?>
                                    <?= htmlspecialchars($init) ?>
                                <?php endif; ?>
                            </div>
                            <div class="widget-item-info">
                                <div class="widget-item-title"><?= htmlspecialchars($ru['username']) ?></div>
                                <div class="widget-item-meta">
                                    <span class="widget-dot <?= $ru['is_admin'] ? 'admin' : 'user' ?>"></span>
                                    <?= $ru['is_admin'] ? 'Админ' : htmlspecialchars($ru['role']) ?>
                                </div>
                            </div>
                        </button>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>

            <?php if (!empty($noPassportUsers)): ?>
            <div class="widget widget-attention">
                <div class="widget-title">
                    Без паспорта
                    <span class="widget-count"><?= $withoutPassport ?></span>
                </div>
                <div class="widget-list">
                    <?php foreach ($noPassportUsers as $nu):
                        $init = mb_strtoupper(mb_substr($nu['username'] ?: '?', 0, 1));
                    ?>
                        <button type="button" class="widget-item" onclick="openSettingsForUser(<?= $nu['id'] ?>)">
                            <div class="widget-thumb" style="color: var(--warning);"><?= htmlspecialchars($init) ?></div>
                            <div class="widget-item-info">
                                <div class="widget-item-title"><?= htmlspecialchars($nu['username']) ?></div>
                                <div class="widget-item-meta">
                                    <span class="widget-dot danger"></span>
                                    Паспорт не выдан
                                </div>
                            </div>
                        </button>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>
        </aside>
    </div>
</main>

<!-- ============================================
     USER SETTINGS MODAL
============================================ -->
<div class="user-modal" id="userSettingsModal" onclick="closeUserSettingsOnOverlay(event)">
    <div class="user-modal-content">
        <button class="modal-close" onclick="closeUserSettingsModal()" aria-label="Закрыть">&times;</button>

        <div class="user-modal-header">
            <div class="user-header-card">
                <div class="user-header-avatar" id="userHeaderAvatar">?</div>
                <div class="user-header-info">
                    <div class="user-header-name" id="userHeaderName">Настройка пользователя</div>
                    <div class="user-header-badges" id="userHeaderBadges"></div>
                </div>
            </div>
        </div>

        <div class="user-modal-tabs">
            <button class="modal-tab active" data-tab="profile">👤 Профиль</button>
            <button class="modal-tab" data-tab="rights">🔑 Права</button>
            <button class="modal-tab" data-tab="discord">💬 Discord</button>
            <button class="modal-tab" data-tab="passport">📘 Паспорт</button>
            <button class="modal-tab danger" data-tab="danger">⚠️ Опасная зона</button>
        </div>

        <div class="user-modal-body">
            <div class="tab-content active" id="tab-profile">
                <div id="profileContent"><div class="loading">Загрузка...</div></div>
            </div>
            <div class="tab-content" id="tab-rights">
                <div id="rightsContent"><div class="loading">Загрузка...</div></div>
            </div>
            <div class="tab-content" id="tab-discord">
                <div id="discordContent"></div>
            </div>
            <div class="tab-content" id="tab-passport">
                <div id="passportContent"></div>
            </div>
            <div class="tab-content" id="tab-danger">
                <div id="dangerContent"></div>
            </div>
        </div>
    </div>
</div>

<!-- ============================================
     NOTIFY MODAL
============================================ -->
<div class="admin-modal" id="notifyModal" onclick="closeNotifyOnOverlay(event)">
    <div class="admin-modal-content">
        <button class="modal-close" onclick="closeNotifyModal()">&times;</button>
        <div class="modal-header">
            <h2>Отправить уведомление</h2>
        </div>
        <div class="modal-body">
            <form method="post" id="notifyForm">
                <div class="form-group">
                    <label>Пользователь</label>
                    <div class="custom-select-user" id="userSelect">
                        <div class="select-trigger">
                            <span class="selected-text">Выберите пользователя</span>
                            <span class="arrow">▼</span>
                        </div>
                        <div class="select-options">
                            <?php foreach ($userList as $usr): ?>
                                <div class="select-option" data-value="<?= $usr['id'] ?>"><?= htmlspecialchars($usr['username']) ?></div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <input type="hidden" name="target_user_id" id="targetUserId" value="">
                </div>

                <div class="form-group">
                    <label>Заголовок</label>
                    <input type="text" name="notif_title" placeholder="Например: Важное объявление" required>
                </div>

                <div class="form-group">
                    <label>Сообщение</label>
                    <textarea name="notif_message" rows="4" placeholder="Текст уведомления..." required></textarea>
                </div>

                <div style="display:flex; gap:0.7rem; margin-top:1.2rem;">
                    <button type="button" class="btn btn-ghost" style="flex:1;" onclick="closeNotifyModal()">Отмена</button>
                    <button type="submit" name="send_notification" class="btn btn-primary" style="flex:1;">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                            <line x1="22" y1="2" x2="11" y2="13"/>
                            <polygon points="22 2 15 22 11 13 2 9 22 2"/>
                        </svg>
                        Отправить
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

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

<!-- TOASTS -->
<div class="toast-container" id="toastContainer"></div>

<script>
// ===== GLOBALS =====
let currentUserId = null;
let currentUsername = null;
let currentUserData = null;
let currentIsAdmin = false;
let activeModalTab = 'profile';
const isSuperAdmin = <?= json_encode(($_SESSION['panel_user']['admin_rank'] ?? '') === 'Главный администратор') ?>;

// ===== TOASTS =====
function showToast(message, type = 'info', duration = 5000) {
    const container = document.getElementById('toastContainer');
    const toast = document.createElement('div');
    toast.className = `toast ${type}`;
    toast.textContent = message;
    container.appendChild(toast);
    setTimeout(() => toast.remove(), duration);
}

function lockBodyScroll(lock) {
    document.body.style.overflow = lock ? 'hidden' : '';
}

function escapeHtml(text) {
    const map = {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'};
    return text ? String(text).replace(/[&<>"']/g, m => map[m]) : '';
}

// ===== NOTIFY MODAL SELECT =====
const userSelectEl = document.getElementById('userSelect');
if (userSelectEl) {
    const trigger = userSelectEl.querySelector('.select-trigger');
    const options = userSelectEl.querySelectorAll('.select-option');
    const selectedText = userSelectEl.querySelector('.selected-text');
    const hiddenInput = document.getElementById('targetUserId');

    trigger.addEventListener('click', (e) => {
        e.stopPropagation();
        userSelectEl.classList.toggle('open');
    });

    options.forEach(opt => {
        opt.addEventListener('click', () => {
            const value = opt.dataset.value;
            selectedText.textContent = opt.textContent;
            hiddenInput.value = value;
            options.forEach(o => o.classList.remove('selected'));
            opt.classList.add('selected');
            userSelectEl.classList.remove('open');
        });
    });
}

// Закрытие всех кастомных селектов по клику вне
document.addEventListener('click', (e) => {
    if (userSelectEl && !userSelectEl.contains(e.target)) userSelectEl.classList.remove('open');
    const roleSelect = document.getElementById('profileRoleSelect');
    if (roleSelect && !roleSelect.contains(e.target)) roleSelect.classList.remove('open');
});

// ===== NOTIFY MODAL =====
function openNotifyModal() {
    document.getElementById('notifyModal').classList.add('active');
    lockBodyScroll(true);
}
function closeNotifyModal() {
    document.getElementById('notifyModal').classList.remove('active');
    lockBodyScroll(false);
}
function closeNotifyOnOverlay(e) {
    if (e.target === e.currentTarget) closeNotifyModal();
}

// ===== USER MODAL: OPEN =====
function openUserSettingsModal(element) {
    const row = element.closest('.user-row');
    if (!row) return;

    currentUserId = row.dataset.userId;
    currentUsername = row.dataset.username || '';
    currentIsAdmin = row.dataset.isAdmin === '1';

    const headerAvatar = document.getElementById('userHeaderAvatar');
    const headerName = document.getElementById('userHeaderName');
    const headerBadges = document.getElementById('userHeaderBadges');

    const rowAvatar = row.querySelector('.user-avatar');
    const rowImg = rowAvatar ? rowAvatar.querySelector('img') : null;
    if (rowImg) {
        headerAvatar.innerHTML = `<img src="${rowImg.src}" alt="">`;
    } else {
        headerAvatar.textContent = rowAvatar ? rowAvatar.textContent.trim() : '?';
    }
    headerAvatar.classList.toggle('admin', currentIsAdmin);

    headerName.textContent = (row.dataset.usernameDisplay || 'Пользователь') + ' #' + currentUserId;

    const rowMeta = row.querySelector('.user-meta');
    headerBadges.innerHTML = rowMeta ? rowMeta.innerHTML : '';

    document.getElementById('userSettingsModal').classList.add('active');
    lockBodyScroll(true);

    activeModalTab = 'profile';
    switchTab('profile');

    document.getElementById('profileContent').innerHTML = '<div class="loading">Загрузка...</div>';
    document.getElementById('rightsContent').innerHTML = '<div class="loading">Загрузка...</div>';
    document.getElementById('discordContent').innerHTML = '';
    document.getElementById('passportContent').innerHTML = '';
    document.getElementById('dangerContent').innerHTML = '';

    loadUserDataForModal();
    renderDangerTab();
}

function openSettingsForUser(userId) {
    const row = document.getElementById('user-row-' + userId);
    if (row) {
        const btn = row.querySelector('.settings-icon');
        if (btn) openUserSettingsModal(btn);
    }
}

function closeUserSettingsModal() {
    document.getElementById('userSettingsModal').classList.remove('active');
    lockBodyScroll(false);
}
function closeUserSettingsOnOverlay(e) {
    if (e.target === e.currentTarget) closeUserSettingsModal();
}

// ===== TABS =====
document.querySelectorAll('.modal-tab').forEach(tab => {
    tab.addEventListener('click', function() {
        switchTab(this.dataset.tab);
    });
});

function switchTab(tabName) {
    activeModalTab = tabName;
    document.querySelectorAll('.modal-tab').forEach(t => {
        t.classList.toggle('active', t.dataset.tab === tabName);
    });
    document.querySelectorAll('.tab-content').forEach(c => {
        c.classList.toggle('active', c.id === 'tab-' + tabName);
    });

    if (tabName === 'discord') loadDiscordTab();
    else if (tabName === 'passport') loadPassportTab();
}

// ===== LOAD USER DATA =====
async function loadUserDataForModal() {
    if (!currentUserId) return;
    try {
        const resp = await fetch('admin_update_user.php?action=get&user_id=' + currentUserId);
        if (!resp.ok) throw new Error('Network error');
        const data = await resp.json();
        currentUserData = data;

        renderProfileTab(data);
        renderRightsTab(data);
    } catch (e) {
        document.getElementById('profileContent').innerHTML = '<p style="color:#ff6b6b; text-align:center; padding:1.5rem 0;">Ошибка загрузки данных</p>';
        document.getElementById('rightsContent').innerHTML = '<p style="color:#ff6b6b; text-align:center; padding:1.5rem 0;">Ошибка загрузки данных</p>';
        showToast('Ошибка загрузки данных', 'error');
    }
}

// ===== PROFILE TAB =====
function renderProfileTab(userData) {
    const container = document.getElementById('profileContent');

    const role = userData.role || '';
    const discordId = userData.discord_id || '';
    const created = userData.created_at
        ? new Date(userData.created_at).toLocaleDateString('ru-RU', { year: 'numeric', month: 'long', day: 'numeric' })
        : '—';
    const isAdmin = userData.is_admin == 1;

    const roleMeta = {
        'Fondateur':  { label: 'Fondateur',  desc: 'Основатель клана',  cls: 'role-fondateur' },
        'Conseiller': { label: 'Conseiller', desc: 'Советник',          cls: 'role-conseiller' },
        'Participant':{ label: 'Participant',desc: 'Участник',          cls: 'role-participant' },
        'Ami':        { label: 'Ami',        desc: 'Друг клана',        cls: 'role-ami' }
    };

    const roles = Object.keys(roleMeta);
    const currentMeta = roleMeta[role] || { label: role || 'Не выбрана', desc: 'Роль не назначена', cls: '' };

    let optionsHtml = roles.map(r => `
        <div class="role-select-option ${r === role ? 'selected' : ''}" data-value="${r}">
            <span class="role-chip ${roleMeta[r].cls}">${roleMeta[r].label}</span>
            <span style="color:var(--muted-soft); font-size:0.76rem;">${roleMeta[r].desc}</span>
        </div>
    `).join('');

    container.innerHTML = `
        <div class="section-title">Основная информация</div>
        <div class="info-grid">
            <div class="info-cell">
                <div class="info-cell-label">Логин</div>
                <div class="info-cell-value">${escapeHtml(userData.username || '—')}</div>
            </div>
            <div class="info-cell">
                <div class="info-cell-label">ID</div>
                <div class="info-cell-value">#${userData.id}</div>
            </div>
            <div class="info-cell">
                <div class="info-cell-label">Discord ID</div>
                <div class="info-cell-value ${discordId ? '' : 'muted'}">${discordId ? escapeHtml(discordId) : 'Не привязан'}</div>
            </div>
            <div class="info-cell">
                <div class="info-cell-label">Регистрация</div>
                <div class="info-cell-value">${created}</div>
            </div>
        </div>

        <div class="section-title">Роль в клане</div>
        <div class="form-group" style="margin-bottom:0;">
            <label>Текущая роль</label>
            <div class="role-select" id="profileRoleSelect">
                <div class="role-select-trigger">
                    <div class="role-select-value">
                        <span class="role-chip ${currentMeta.cls}" id="roleTriggerChip">${currentMeta.label}</span>
                        <span style="color:var(--muted-soft); font-size:0.78rem;" id="roleTriggerDesc">${currentMeta.desc}</span>
                    </div>
                    <svg class="role-select-arrow" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                        <polyline points="6 9 12 15 18 9"/>
                    </svg>
                </div>
                <div class="role-select-options">
                    ${optionsHtml}
                </div>
            </div>
        </div>

        <div class="section-title">Статус</div>
        <div class="info-grid">
            <div class="info-cell">
                <div class="info-cell-label">Администратор</div>
                <div class="info-cell-value" style="color:${isAdmin ? 'var(--warning)' : 'var(--muted-soft)'};">
                    ${isAdmin ? '⚙ Да' : 'Нет'}
                </div>
            </div>
            <div class="info-cell">
                <div class="info-cell-label">Паспорт</div>
                <div class="info-cell-value" style="color:${userData.passport_id ? 'var(--success)' : 'var(--muted-soft)'};">
                    ${userData.passport_id ? '📘 Выдан' : 'Нет'}
                </div>
            </div>
        </div>
    `;

    initRoleSelect(roleMeta, role);
}

// ===== Кастомный селект роли =====
function initRoleSelect(roleMeta, currentRole) {
    const select = document.getElementById('profileRoleSelect');
    if (!select) return;

    const trigger = select.querySelector('.role-select-trigger');
    const triggerChip = document.getElementById('roleTriggerChip');
    const triggerDesc = document.getElementById('roleTriggerDesc');
    const options = select.querySelectorAll('.role-select-option');

    trigger.addEventListener('click', (e) => {
        e.stopPropagation();
        select.classList.toggle('open');
    });

    options.forEach(opt => {
        opt.addEventListener('click', (e) => {
            e.stopPropagation();
            const value = opt.dataset.value;
            if (value === currentRole) {
                select.classList.remove('open');
                return;
            }
            const meta = roleMeta[value];
            if (!meta) return;

            triggerChip.className = 'role-chip ' + meta.cls;
            triggerChip.textContent = meta.label;
            triggerDesc.textContent = meta.desc;

            options.forEach(o => o.classList.remove('selected'));
            opt.classList.add('selected');

            select.classList.remove('open');
            currentRole = value;

            updateField('role', value);

            const rowBadge = document.querySelector(`#user-row-${currentUserId} .badge-role`);
            if (rowBadge) rowBadge.textContent = value;
        });
    });
}

// ===== RIGHTS TAB =====
function renderRightsTab(userData) {
    const container = document.getElementById('rightsContent');
    const isAdmin = userData.is_admin == 1;
    currentIsAdmin = isAdmin;

    if (!isAdmin) {
        container.innerHTML = `
            <div class="section-title">Статус администратора</div>
            <div class="master-toggle" style="background: rgba(255,255,255,0.02); border-color: var(--border);">
                <div class="master-toggle-icon" style="background: rgba(122,139,163,0.1); border-color: var(--border); color: var(--muted);">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/>
                        <circle cx="12" cy="7" r="4"/>
                    </svg>
                </div>
                <div class="master-toggle-info">
                    <div class="master-toggle-label">Обычный пользователь</div>
                    <div class="master-toggle-desc">У пользователя нет прав администратора</div>
                </div>
                <button class="btn btn-primary" style="padding:0.65rem 1.2rem; font-size:0.82rem;" onclick="makeAdmin()">
                    Назначить
                </button>
            </div>
        `;
        return;
    }

    const groups = [
        {
            title: 'Контент',
            icon: `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 19a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5l2 3h9a2 2 0 0 1 2 2z"/></svg>`,
            perms: [
                {key: 'can_manage_projects', label: 'Проекты', desc: 'Создание и редактирование проектов'},
                {key: 'can_manage_files', label: 'Файлы', desc: 'Управление публичными файлами'},
                {key: 'can_manage_gallery', label: 'Галерея', desc: 'Изображения галереи графства'},
                {key: 'can_manage_housing', label: 'Недвижимость', desc: 'Заявки на дома и постройки'}
            ]
        },
        {
            title: 'Пользователи',
            icon: `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/></svg>`,
            perms: [
                {key: 'can_manage_users', label: 'Пользователи', desc: 'Профили, паспорта и права'},
                {key: 'can_manage_applications', label: 'Заявки в клан', desc: 'Одобрение и отклонение заявок'},
                {key: 'can_manage_user_projects', label: 'Проекты пользователей', desc: 'Модерация проектов'},
                {key: 'can_manage_support', label: 'Поддержка', desc: 'Ответы на обращения'}
            ]
        },
        {
            title: 'Система',
            icon: `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="3"/><path d="M12 1v6m0 10v6M4.2 4.2l4.3 4.3m7 7l4.3 4.3M1 12h6m10 0h6M4.2 19.8l4.3-4.3m7-7l4.3-4.3"/></svg>`,
            perms: [
                {key: 'can_manage_settings', label: 'Настройки', desc: 'Общие настройки панели'},
                {key: 'can_edit_permissions', label: 'Изменение прав', desc: 'Управление правами админов'}
            ]
        }
    ];

    let html = `
        <div class="section-title">Статус администратора</div>
        <div class="master-toggle">
            <div class="master-toggle-icon">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z"/>
                </svg>
            </div>
            <div class="master-toggle-info">
                <div class="master-toggle-label">Администратор</div>
                <div class="master-toggle-desc">Полный доступ к админ-панели</div>
            </div>
            <label class="toggle-switch warning">
                <input type="checkbox" id="isAdminToggle" checked onchange="toggleAdminStatus(this.checked)">
                <span class="slider"></span>
            </label>
        </div>
    `;

    groups.forEach(group => {
        const enabledCount = group.perms.filter(p => userData[p.key] == 1).length;
        html += `<div class="section-title">${group.title} <span class="section-hint">${enabledCount}/${group.perms.length}</span></div>`;
        group.perms.forEach(p => {
            const checked = userData[p.key] == 1 ? 'checked' : '';
            html += `
                <div class="right-toggle">
                    <div class="right-toggle-icon">${group.icon}</div>
                    <div class="right-toggle-info">
                        <div class="right-toggle-label">${p.label}</div>
                        <div class="right-toggle-desc">${p.desc}</div>
                    </div>
                    <label class="toggle-switch">
                        <input type="checkbox" ${checked} onchange="updateField('${p.key}', this.checked ? 1 : 0)">
                        <span class="slider"></span>
                    </label>
                </div>
            `;
        });
    });

    container.innerHTML = html;
}

// ===== RIGHTS ACTIONS =====
async function makeAdmin() {
    if (!confirm('Назначить этого пользователя администратором?')) return;
    try {
        const resp = await fetch('admin_update_user.php', {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({ user_id: currentUserId, field: 'is_admin', value: 1 })
        });
        const data = await resp.json();
        if (data.success) {
            showToast('Пользователь назначен администратором', 'success');
            const row = document.getElementById('user-row-' + currentUserId);
            if (row) {
                row.dataset.isAdmin = '1';
                currentIsAdmin = true;
            }
            loadUserDataForModal();
        } else {
            showToast(data.error || 'Ошибка', 'error');
        }
    } catch (e) {
        showToast('Ошибка сети', 'error');
    }
}

async function toggleAdminStatus(makeAdminFlag) {
    if (!currentUserId) return;
    try {
        const resp = await fetch('admin_update_user.php', {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({ user_id: currentUserId, field: 'is_admin', value: makeAdminFlag ? 1 : 0 })
        });
        const data = await resp.json();
        if (!data.success) {
            showToast(data.error || 'Ошибка', 'error');
            const t = document.getElementById('isAdminToggle');
            if (t) t.checked = !makeAdminFlag;
            return;
        }

        if (!makeAdminFlag) {
            const fieldsToReset = [
                'admin_rank', 'can_manage_users', 'can_manage_projects', 'can_manage_applications',
                'can_manage_files', 'can_manage_gallery', 'can_manage_housing',
                'can_manage_support', 'can_manage_user_projects', 'can_manage_settings',
                'can_edit_permissions'
            ];
            for (const f of fieldsToReset) {
                await fetch('admin_update_user.php', {
                    method: 'POST',
                    headers: {'Content-Type': 'application/json'},
                    body: JSON.stringify({ user_id: currentUserId, field: f, value: f === 'admin_rank' ? '' : 0 })
                });
            }
            const row = document.getElementById('user-row-' + currentUserId);
            if (row) row.dataset.isAdmin = '0';
            currentIsAdmin = false;
            showToast('Администратор снят', 'success');
        } else {
            const row = document.getElementById('user-row-' + currentUserId);
            if (row) row.dataset.isAdmin = '1';
            currentIsAdmin = true;
            showToast('Статус администратора обновлён', 'success');
        }
        loadUserDataForModal();
    } catch (e) {
        showToast('Ошибка сети', 'error');
    }
}

async function updateField(field, value) {
    if (!currentUserId) return;
    try {
        const resp = await fetch('admin_update_user.php', {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({ user_id: currentUserId, field, value })
        });
        const data = await resp.json();
        if (data.success) {
            if (field === 'role') {
                const badge = document.querySelector(`#user-row-${currentUserId} .badge-role`);
                if (badge) badge.textContent = value;
            }
            showToast('Сохранено', 'success');
        } else {
            showToast(data.error || 'Ошибка сохранения', 'error');
        }
    } catch (e) {
        showToast('Ошибка сети', 'error');
    }
}

// ===== DISCORD TAB =====
async function loadDiscordTab() {
    const container = document.getElementById('discordContent');
    if (!currentUsername) {
        container.innerHTML = `
            <div class="section-title">Discord</div>
            <div style="text-align:center; padding:3rem 1.5rem; background: rgba(255,255,255,0.02); border: 1px dashed var(--border); border-radius: 16px;">
                <div style="font-size: 2.5rem; margin-bottom: 0.8rem; opacity: 0.5;">💬</div>
                <h4 style="font-family: 'Playfair Display', serif; font-size: 1.15rem; color: var(--text); margin-bottom: 0.5rem; font-weight: 500;">Discord не привязан</h4>
                <p style="color: var(--muted); font-size: 0.88rem; max-width: 320px; margin: 0 auto;">Пользователь не привязал Discord ID к своему профилю.</p>
            </div>
        `;
        return;
    }
    container.innerHTML = '<div class="loading">Загрузка...</div>';
    try {
        const resp = await fetch('admin_discord_user_info.php?username=' + encodeURIComponent(currentUsername));
        if (!resp.ok) throw new Error('Network error');
        const data = await resp.json();
        renderDiscordInfo(data, container);
    } catch (e) {
        container.innerHTML = '<p style="color:#ff6b6b; text-align:center; padding:1.5rem 0;">Ошибка загрузки данных Discord</p>';
        showToast('Ошибка загрузки Discord', 'error');
    }
}

function renderDiscordInfo(data, container) {
    const avatarHtml = data.avatar_url
        ? `<img src="${data.avatar_url}" alt="">`
        : `<div class="default-avatar">${(data.display_name || '?').charAt(0).toUpperCase()}</div>`;

    const onServer = data.on_server;
    const banActive = data.bans && data.bans.length > 0;
    const muteActive = data.active_mute;
    const warnsCount = data.warnings ? data.warnings.length : 0;

    const warningsList = warnsCount
        ? data.warnings.map(w => `<div class="action-item">
                <span>${escapeHtml(w.reason || 'Без причины')}</span>
                <span class="act-time">${new Date(w.created_at).toLocaleString()}</span>
                <button type="button" class="action-form button danger" onclick="removeWarn('${data.discord_id}', ${w.id})" style="padding:0.15rem 0.5rem; font-size:0.68rem;">✕</button>
            </div>`).join('')
        : '<span style="color:var(--muted-soft); font-size:0.8rem;">Нет предупреждений</span>';

    const actionsHtml = data.actions && data.actions.length
        ? data.actions.slice(0, 10).map(a => `<div class="action-item">
                <span><strong>${escapeHtml(a.action_type)}</strong>${a.reason ? ' · ' + escapeHtml(a.reason) : ''}</span>
                <span class="act-time">${escapeHtml(a.status)} · ${new Date(a.created_at).toLocaleString()}</span>
            </div>`).join('')
        : '<span style="color:var(--muted-soft); font-size:0.8rem;">Нет действий</span>';

    container.innerHTML = `
        <div class="section-title">Профиль Discord</div>
        <div class="discord-user-header">
            <div class="discord-user-avatar">${avatarHtml}</div>
            <div class="discord-user-info">
                <h4>${escapeHtml(data.display_name || 'Неизвестно')}</h4>
                <small>${escapeHtml(data.discord_id)} &nbsp;·&nbsp; ${onServer ? '✅ На сервере' : '❌ Не найден на сервере'}</small>
            </div>
        </div>

        <div class="discord-status-row">
            <div>Бан: ${banActive ? '<span class="badge active">Активен</span>' : '<span class="badge inactive">Нет</span>'}</div>
            <div>Мут: ${muteActive ? '<span class="badge active">Активен</span>' : '<span class="badge inactive">Нет</span>'}</div>
            <div>Варны: <strong>${warnsCount}</strong></div>
        </div>

        <div class="mod-section">
            <h5>Бан</h5>
            <div class="action-form">
                <input type="text" id="banReason" placeholder="Причина бана">
                <button type="button" onclick="discordAction('ban', '${data.discord_id}')" class="danger">Забанить</button>
            </div>
            <div class="action-form" style="margin-top:0.4rem;">
                <button type="button" onclick="discordAction('unban', '${data.discord_id}')" class="danger">Снять бан</button>
            </div>
        </div>

        <div class="mod-section">
            <h5>Мут</h5>
            <div class="action-form">
                <input type="text" id="muteReason" placeholder="Причина">
                <input type="number" id="muteDuration" placeholder="Минут" value="10" min="1" style="max-width:80px;">
                <button type="button" onclick="discordAction('mute', '${data.discord_id}')">Замутить</button>
            </div>
            <div class="action-form" style="margin-top:0.4rem;">
                <button type="button" onclick="discordAction('unmute', '${data.discord_id}')" class="danger">Снять мут</button>
            </div>
        </div>

        <div class="mod-section">
            <h5>Предупреждения <span style="color:var(--accent);">${warnsCount}</span></h5>
            <div class="mod-actions-list">${warningsList}</div>
            <div class="action-form" style="margin-top:0.5rem;">
                <input type="text" id="warnReason" placeholder="Причина">
                <button type="button" onclick="discordAction('warn', '${data.discord_id}')">Выдать</button>
            </div>
        </div>

        <div class="mod-section">
            <h5>История действий</h5>
            <div class="mod-actions-list">${actionsHtml}</div>
        </div>
    `;
}

async function discordAction(action, discordId) {
    const reasonInput = document.getElementById(action === 'ban' ? 'banReason' : action === 'mute' ? 'muteReason' : 'warnReason');
    const reason = reasonInput ? reasonInput.value.trim() : '';
    if ((action === 'ban' || action === 'mute' || action === 'warn') && !reason) {
        showToast('Укажите причину!', 'warning');
        return;
    }
    const duration = action === 'mute' ? parseInt(document.getElementById('muteDuration').value) || 10 : 0;

    const btn = event.target;
    btn.disabled = true;
    const originalText = btn.textContent;
    btn.innerHTML = '<span class="loading-spinner"></span>';

    try {
        const formData = new FormData();
        formData.append('discord_action', action);
        formData.append('discord_id', discordId);
        formData.append('reason', reason);
        if (duration) formData.append('duration', duration);

        const resp = await fetch(window.location.href, { method: 'POST', body: formData });
        const data = await resp.json();
        if (data.success) {
            showToast(`Действие "${action}" выполнено`, 'success');
            loadDiscordTab();
        } else {
            showToast('Ошибка выполнения', 'error');
        }
    } catch (e) {
        showToast('Ошибка сети', 'error');
    } finally {
        btn.disabled = false;
        btn.textContent = originalText;
        if (reasonInput) reasonInput.value = '';
    }
}

async function removeWarn(discordId, warnId) {
    if (!confirm('Удалить предупреждение?')) return;
    try {
        const formData = new FormData();
        formData.append('discord_action', 'remove_warn');
        formData.append('discord_id', discordId);
        formData.append('warn_id', warnId);
        const resp = await fetch(window.location.href, { method: 'POST', body: formData });
        const data = await resp.json();
        if (data.success) {
            showToast('Предупреждение удалено', 'success');
            loadDiscordTab();
        } else {
            showToast('Ошибка', 'error');
        }
    } catch (e) {
        showToast('Ошибка сети', 'error');
    }
}

// ===== PASSPORT TAB =====
async function loadPassportTab() {
    const container = document.getElementById('passportContent');
    if (!currentUserId) {
        container.innerHTML = '<p style="color:#ff6b6b;">Ошибка: нет ID</p>';
        return;
    }
    container.innerHTML = '<div class="loading">Загрузка...</div>';
    try {
        const resp = await fetch('admin_update_passport.php?action=get', {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({ user_id: currentUserId })
        });
        const data = await resp.json();
        if (!data.success) {
            container.innerHTML = '<p style="color:#ff6b6b; text-align:center; padding:1.5rem 0;">Ошибка загрузки паспорта</p>';
            return;
        }
        const passport = data.passport;

        if (!passport) {
            container.innerHTML = `
                <div class="section-title">Паспорт</div>
                <div style="text-align:center; padding:3rem 1.5rem; background: rgba(255,255,255,0.02); border: 1px dashed var(--border); border-radius: 16px;">
                    <div style="font-size: 2.8rem; margin-bottom: 0.8rem; opacity: 0.55;">📘</div>
                    <h4 style="font-family: 'Playfair Display', serif; font-size: 1.2rem; color: var(--text); margin-bottom: 0.5rem; font-weight: 500;">Паспорт не выдан</h4>
                    <p style="color: var(--muted); font-size: 0.88rem; max-width: 340px; margin: 0 auto 1.4rem;">У пользователя ещё нет паспорта Estén.</p>
                    <button class="btn btn-primary" onclick="givePassport()">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" style="width:15px; height:15px;">
                            <line x1="12" y1="5" x2="12" y2="19"/>
                            <line x1="5" y1="12" x2="19" y2="12"/>
                        </svg>
                        Выдать паспорт
                    </button>
                </div>
            `;
            return;
        }

        const extraFields = passport.extra_fields || {};
        let extraHtml = '';
        if (Object.keys(extraFields).length > 0) {
            for (const [key, val] of Object.entries(extraFields)) {
                extraHtml += `
                    <div class="extra-field-item">
                        <span class="field-name">${escapeHtml(key)}</span>
                        <span class="field-value">${escapeHtml(val)}</span>
                        <button type="button" class="btn-remove" onclick="removeExtraField('${escapeHtml(key)}')" title="Удалить">✕</button>
                    </div>
                `;
            }
        }

        container.innerHTML = `
            <div class="section-title">Паспорт гражданина Estén</div>
            <div class="passport-card">
                <div class="passport-card-label">📘 Номер паспорта</div>
                <div class="passport-card-number">${escapeHtml(passport.passport_number || '—')}</div>
                <div class="passport-card-meta">
                    <div>
                        <span style="color: var(--muted-soft); font-size: 0.68rem; text-transform: uppercase; letter-spacing: 0.7px;">Выдан</span>
                        <strong>${passport.issued_date ? new Date(passport.issued_date).toLocaleDateString('ru-RU', { year: 'numeric', month: 'long', day: 'numeric' }) : '—'}</strong>
                    </div>
                    ${passport.issued_by ? `
                        <div>
                            <span style="color: var(--muted-soft); font-size: 0.68rem; text-transform: uppercase; letter-spacing: 0.7px;">Кем выдан</span>
                            <strong>${escapeHtml(passport.issued_by)}</strong>
                        </div>
                    ` : ''}
                </div>
            </div>

            <div class="section-title">Основные поля</div>
            <div class="form-group">
                <label>Номер паспорта</label>
                <input type="text" id="pass_passport_number" value="${escapeHtml(passport.passport_number || '')}">
            </div>
            <div class="info-grid" style="margin-bottom:1rem;">
                <div class="form-group" style="margin-bottom:0;">
                    <label>Дата выдачи</label>
                    <input type="text" id="pass_issued_date" value="${escapeHtml(passport.issued_date || '')}" placeholder="YYYY-MM-DD">
                </div>
                <div class="form-group" style="margin-bottom:0;">
                    <label>Кем выдан</label>
                    <input type="text" id="pass_issued_by" value="${escapeHtml(passport.issued_by || '')}" placeholder="Имя">
                </div>
            </div>

            <div class="section-title">Дополнительные поля ${Object.keys(extraFields).length ? `<span class="section-hint">${Object.keys(extraFields).length}</span>` : ''}</div>
            ${extraHtml}
            <div class="add-field-form">
                <input type="text" id="newFieldName" placeholder="Название поля">
                <input type="text" id="newFieldValue" placeholder="Значение">
                <button type="button" onclick="addExtraField()">➕ Добавить</button>
            </div>

            <div style="display:flex; gap:0.6rem; margin-top:1.4rem; flex-wrap:wrap;">
                <button type="button" class="btn btn-primary" style="flex:1; min-width:140px;" onclick="savePassport()">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" style="width:14px; height:14px;">
                        <path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"/>
                        <polyline points="17 21 17 13 7 13 7 21"/>
                        <polyline points="7 3 7 8 15 8"/>
                    </svg>
                    Сохранить
                </button>
                <button type="button" class="btn btn-danger" style="flex:1; min-width:140px;" onclick="revokePassport()">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" style="width:14px; height:14px;">
                        <polyline points="3 6 5 6 21 6"/>
                        <path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/>
                    </svg>
                    Отозвать
                </button>
            </div>
        `;
    } catch (e) {
        container.innerHTML = '<p style="color:#ff6b6b; text-align:center; padding:1.5rem 0;">Ошибка загрузки паспорта</p>';
    }
}

async function addExtraField() {
    const nameInput = document.getElementById('newFieldName');
    const valueInput = document.getElementById('newFieldValue');
    const name = nameInput.value.trim();
    const value = valueInput.value.trim();
    if (!name || !value) {
        showToast('Введите название и значение', 'warning');
        return;
    }
    const extraFields = await getCurrentExtraFields();
    extraFields[name] = value;
    await saveExtraFields(extraFields);
    nameInput.value = '';
    valueInput.value = '';
    showToast('Поле добавлено', 'success');
    loadPassportTab();
}

async function removeExtraField(key) {
    if (!confirm(`Удалить поле "${key}"?`)) return;
    const extraFields = await getCurrentExtraFields();
    delete extraFields[key];
    await saveExtraFields(extraFields);
    showToast('Поле удалено', 'success');
    loadPassportTab();
}

async function getCurrentExtraFields() {
    const resp = await fetch('admin_update_passport.php?action=get', {
        method: 'POST',
        headers: {'Content-Type': 'application/json'},
        body: JSON.stringify({ user_id: currentUserId })
    });
    const data = await resp.json();
    if (data.success && data.passport) return data.passport.extra_fields || {};
    return {};
}

async function saveExtraFields(extraFields) {
    const resp = await fetch('admin_update_passport.php?action=update', {
        method: 'POST',
        headers: {'Content-Type': 'application/json'},
        body: JSON.stringify({ user_id: currentUserId, extra_fields: extraFields })
    });
    const data = await resp.json();
    if (!data.success) showToast('Ошибка сохранения полей', 'error');
}

async function savePassport() {
    const inputs = document.querySelectorAll('[id^="pass_"]');
    const fields = {};
    for (const inp of inputs) {
        const column = inp.id.replace('pass_', '');
        fields[column] = inp.value.trim();
    }
    const extraFields = await getCurrentExtraFields();
    try {
        const resp = await fetch('admin_update_passport.php?action=update', {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({ user_id: currentUserId, fields: fields, extra_fields: extraFields })
        });
        const data = await resp.json();
        if (data.success) {
            showToast('Паспорт обновлён', 'success');
            loadPassportTab();
        } else {
            showToast(data.error || 'Ошибка', 'error');
        }
    } catch (e) {
        showToast('Ошибка сети', 'error');
    }
}

async function givePassport() {
    try {
        const resp = await fetch(`?passport_action=give&user_id=${currentUserId}`, {
            headers: {'X-Requested-With': 'XMLHttpRequest'}
        });
        const data = await resp.json();
        if (data.success) {
            updatePassportBadge(currentUserId, 'issued');
            showToast('Паспорт выдан', 'success');
            loadPassportTab();
        } else {
            showToast('Ошибка выдачи паспорта', 'error');
        }
    } catch (e) {
        showToast('Ошибка сети', 'error');
    }
}

async function revokePassport() {
    if (!confirm('Отозвать паспорт?')) return;
    try {
        const resp = await fetch(`?passport_action=revoke&user_id=${currentUserId}`, {
            headers: {'X-Requested-With': 'XMLHttpRequest'}
        });
        const data = await resp.json();
        if (data.success) {
            updatePassportBadge(currentUserId, 'none');
            showToast('Паспорт отозван', 'success');
            loadPassportTab();
        } else {
            showToast('Ошибка отзыва паспорта', 'error');
        }
    } catch (e) {
        showToast('Ошибка сети', 'error');
    }
}

function updatePassportBadge(userId, status) {
    const row = document.getElementById('user-row-' + userId);
    if (!row) return;
    const badge = row.querySelector('.passport-badge');
    if (badge) {
        if (status === 'issued') {
            badge.className = 'user-badge badge-passport-yes passport-badge issued';
            badge.textContent = '📘 Паспорт выдан';
        } else {
            badge.className = 'user-badge badge-passport-no passport-badge';
            badge.textContent = 'Нет паспорта';
        }
    }
}

// ===== DANGER TAB =====
function renderDangerTab() {
    const container = document.getElementById('dangerContent');
    if (!currentUserId) return;

    const row = document.getElementById('user-row-' + currentUserId);
    const rowAvatar = row ? row.querySelector('.user-avatar') : null;
    const rowImg = rowAvatar ? rowAvatar.querySelector('img') : null;
    const username = row ? (row.dataset.usernameDisplay || 'Пользователь') : 'Пользователь';
    const isSelf = String(currentUserId) === String(<?= (int)$_SESSION['panel_user']['id'] ?>);

    const avatarHtml = rowImg
        ? `<div class="user-header-avatar" style="border-color: rgba(255,107,107,0.5); box-shadow: 0 0 20px rgba(255,107,107,0.15);"><img src="${rowImg.src}" alt=""></div>`
        : `<div class="user-header-avatar" style="border-color: rgba(255,107,107,0.5); box-shadow: 0 0 20px rgba(255,107,107,0.15);">${rowAvatar ? rowAvatar.textContent.trim() : '?'}</div>`;

    if (isSelf) {
        container.innerHTML = `
            <div class="section-title">Опасная зона</div>
            <div class="danger-card">
                <div class="danger-card-header">
                    <div class="danger-card-icon">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/>
                            <line x1="12" y1="9" x2="12" y2="13"/>
                            <line x1="12" y1="17" x2="12.01" y2="17"/>
                        </svg>
                    </div>
                    <div>
                        <div class="danger-card-title">Действие недоступно</div>
                        <div class="danger-card-desc">Вы не можете удалить свой собственный аккаунт.</div>
                    </div>
                </div>
            </div>
        `;
        return;
    }

    container.innerHTML = `
        <div class="section-title">Опасная зона</div>
        <div class="danger-card">
            <div class="danger-card-header">
                <div class="danger-card-icon">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/>
                        <line x1="12" y1="9" x2="12" y2="13"/>
                        <line x1="12" y1="17" x2="12.01" y2="17"/>
                    </svg>
                </div>
                <div>
                    <div class="danger-card-title">Исключение пользователя</div>
                    <div class="danger-card-desc">Это действие безвозвратно удалит аккаунт пользователя и все связанные с ним данные из панели.</div>
                </div>
            </div>

            <div class="danger-user-preview">
                ${avatarHtml}
                <div class="danger-user-preview-info">
                    <div class="danger-user-preview-name">${escapeHtml(username)}</div>
                    <div class="danger-user-preview-id">ID #${currentUserId}</div>
                </div>
            </div>

            <button type="button" class="btn btn-danger" style="width:100%;" onclick="deleteUserFromModal()">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" style="width:15px; height:15px;">
                    <polyline points="3 6 5 6 21 6"/>
                    <path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/>
                </svg>
                Исключить пользователя
            </button>
        </div>
    `;
}

async function deleteUserFromModal() {
    if (!currentUserId) return;
    if (!confirm('Исключить пользователя? Это действие необратимо.')) return;
    try {
        const resp = await fetch(`?delete=${currentUserId}`, {
            headers: {'X-Requested-With': 'XMLHttpRequest'}
        });
        const data = await resp.json();
        if (data.success) {
            const row = document.getElementById('user-row-' + currentUserId);
            if (row) row.remove();
            closeUserSettingsModal();
            showToast('Пользователь удалён', 'success');
        } else {
            showToast('Ошибка удаления', 'error');
        }
    } catch (e) {
        showToast('Ошибка сети', 'error');
    }
}

// ===== DELETE FROM LIST =====
async function deleteUser(btn) {
    if (!confirm('Исключить пользователя?')) return;
    const userId = btn.dataset.userId;
    btn.disabled = true;
    btn.innerHTML = '<span class="loading-spinner"></span>';
    try {
        const resp = await fetch(`?delete=${userId}`, {
            headers: {'X-Requested-With': 'XMLHttpRequest'}
        });
        const data = await resp.json();
        if (data.success) {
            const row = document.getElementById('user-row-' + userId);
            if (row) row.remove();
            showToast('Пользователь удалён', 'success');
        } else {
            showToast('Ошибка удаления', 'error');
        }
    } catch (e) {
        showToast('Ошибка сети', 'error');
    } finally {
        btn.disabled = false;
        btn.innerHTML = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="3 6 5 6 21 6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/></svg>';
    }
}

// ===== SEARCH =====
document.getElementById('searchInput').addEventListener('input', function() {
    const filter = this.value.toLowerCase().trim();
    const rows = document.querySelectorAll('#userTableBody .user-row');
    let visible = 0;
    rows.forEach(row => {
        const s = (row.dataset.search || '').toLowerCase();
        const match = !filter || s.includes(filter);
        row.style.display = match ? '' : 'none';
        if (match) visible++;
    });
    const noResults = document.getElementById('noResults');
    if (noResults) noResults.classList.toggle('show', filter && visible === 0);
});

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

// ===== NOTIFICATIONS LIST =====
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
    const userSettings = document.getElementById('userSettingsModal');
    const notifyModal = document.getElementById('notifyModal');
    if (notifList && notifList.classList.contains('active')) { closeNotificationsModal(); return; }
    if (userSettings && userSettings.classList.contains('active')) { closeUserSettingsModal(); return; }
    if (notifyModal && notifyModal.classList.contains('active')) { closeNotifyModal(); }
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