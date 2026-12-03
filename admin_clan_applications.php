<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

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

// Обработка действий
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $id = $_POST['id'] ?? 0;
    $action = $_POST['action'];
    $role = $_POST['role'] ?? '';
    $adminMessage = trim($_POST['admin_message'] ?? '');

    if ($action === 'accept') {
        // 1. Обновляем статус заявки ВСЕГДА, независимо от наличия panel_user
        $stmt = $pdo->prepare("UPDATE applications SET status = 'accepted', admin_message = ? WHERE id = ?");
        $stmt->execute([$adminMessage, $id]);

        // 2. Отдельно ищем пользователя панели для уведомления
        $stmt = $pdo->prepare("
            SELECT pu.id
            FROM panel_users pu
            JOIN applications a ON pu.discord_id = a.discord_id
            WHERE a.id = ?
              AND a.discord_id IS NOT NULL
              AND a.discord_id <> ''
            LIMIT 1
        ");
        $stmt->execute([$id]);
        $userId = $stmt->fetchColumn();

        if ($userId) {
            $title = 'Заявка в клан принята';
            $notifMessage = 'Ваша заявка на вступление в клан Esten одобрена.'
                . ($adminMessage ? ' Сообщение от администратора: ' . $adminMessage : '');
            $stmt = $pdo->prepare("INSERT INTO notifications (user_id, title, message) VALUES (?, ?, ?)");
            $stmt->execute([$userId, $title, $notifMessage]);
        }
    } elseif ($action === 'reject') {
        // 1. Обновляем статус заявки ВСЕГДА
        $stmt = $pdo->prepare("UPDATE applications SET status = 'rejected', admin_message = ? WHERE id = ?");
        $stmt->execute([$adminMessage, $id]);

        // 2. Ищем пользователя панели для уведомления
        $stmt = $pdo->prepare("
            SELECT pu.id
            FROM panel_users pu
            JOIN applications a ON pu.discord_id = a.discord_id
            WHERE a.id = ?
              AND a.discord_id IS NOT NULL
              AND a.discord_id <> ''
            LIMIT 1
        ");
        $stmt->execute([$id]);
        $userId = $stmt->fetchColumn();

        if ($userId) {
            $title = 'Заявка в клан отклонена';
            $notifMessage = 'Ваша заявка на вступление в клан Esten отклонена.'
                . ($adminMessage ? ' Причина: ' . $adminMessage : '');
            $stmt = $pdo->prepare("INSERT INTO notifications (user_id, title, message) VALUES (?, ?, ?)");
            $stmt->execute([$userId, $title, $notifMessage]);
        }
    } elseif ($action === 'expel') {
        $stmt = $pdo->prepare("SELECT * FROM applications WHERE id = ?");
        $stmt->execute([$id]);
        $app = $stmt->fetch();
        if ($app) {
            $stmt = $pdo->prepare("DELETE FROM panel_users WHERE discord_id = ?");
            $stmt->execute([$app['discord_id'] ?? '']);
            $stmt = $pdo->prepare("UPDATE applications SET status = 'expelled' WHERE id = ?");
            $stmt->execute([$id]);
        }
    } elseif ($action === 'setrole' && in_array($role, ['Participant','Conseiller','Ami'])) {
        $stmt = $pdo->prepare("UPDATE applications SET role = ? WHERE id = ?");
        $stmt->execute([$role, $id]);
        $stmt = $pdo->prepare("SELECT * FROM applications WHERE id = ?");
        $stmt->execute([$id]);
        $app = $stmt->fetch();
        if ($app && $app['discord_id']) {
            $stmt = $pdo->prepare("UPDATE panel_users SET role = ? WHERE discord_id = ?");
            $stmt->execute([$role, $app['discord_id']]);
        }
    }
    header('Location: admin_clan_applications');
    exit;
}

$apps = $pdo->query("SELECT id, minecraft_nick, discord_id, role, created_at, status, age, experience, motivation, admin_message FROM applications WHERE status = 'pending' ORDER BY created_at DESC")->fetchAll();
$pendingCount = count($apps);

// ===== Статистика по статусам =====
$stats = [];
$stmt = $pdo->query("SELECT status, COUNT(*) as cnt FROM applications GROUP BY status");
foreach ($stmt->fetchAll() as $row) {
    $stats[$row['status']] = (int)$row['cnt'];
}
$acceptedCount = $stats['accepted'] ?? 0;
$rejectedCount = $stats['rejected'] ?? 0;
$expelledCount = $stats['expelled'] ?? 0;
$totalApps = array_sum($stats);

// Заявки старше 3 дней (требуют внимания)
$attentionApps = $pdo->query("SELECT id, minecraft_nick, created_at FROM applications WHERE status = 'pending' AND created_at < DATE_SUB(NOW(), INTERVAL 3 DAY) ORDER BY created_at ASC LIMIT 4")->fetchAll();

// Последние 5 pending для виджета
$recentApps = array_slice($apps, 0, 5);
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>Заявки в клан | Esten Admin</title>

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

        /* ============================================
           OVERLAY
        ============================================ */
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

        /* ============================================
           HERO
        ============================================ */
        .admin-hero {
            display: flex; align-items: flex-end; justify-content: space-between;
            gap: 1.5rem; flex-wrap: wrap; margin-bottom: 2rem;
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

        .hero-actions { display: flex; gap: 0.6rem; flex-wrap: wrap; }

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
        .btn-danger:hover { background: rgba(255,107,107,0.2); transform: translateY(-2px); }
        .btn svg { width: 16px; height: 16px; }

        /* Stats row */
        .stats-row {
            display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
            gap: 0.9rem; margin-bottom: 2rem;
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

        /* ============================================
           APPLICATIONS LIST
        ============================================ */
        .apps-list {
            display: flex; flex-direction: column; gap: 1rem;
        }

        .app-row {
            display: grid;
            grid-template-columns: 60px 1fr auto;
            gap: 1.2rem;
            align-items: center;
            padding: 1.1rem 1.3rem;
            background: var(--glass);
            border: 1px solid var(--border);
            border-radius: 18px;
            backdrop-filter: blur(20px);
            transition: all 0.25s cubic-bezier(0.4, 0, 0.2, 1);
            position: relative;
            overflow: hidden;
        }
        .app-row::before {
            content: ''; position: absolute; left: 0; top: 15%; bottom: 15%;
            width: 3px; background: linear-gradient(180deg, var(--accent), var(--accent-3));
            border-radius: 0 3px 3px 0;
            opacity: 0;
            transition: opacity 0.25s;
            box-shadow: 0 0 12px rgba(94,234,212,0.6);
        }
        .app-row:hover {
            transform: translateX(4px);
            border-color: var(--border-hover);
            box-shadow: 0 12px 30px rgba(0,0,0,0.4), 0 0 0 1px rgba(94,234,212,0.15);
        }
        .app-row:hover::before { opacity: 1; }

        .app-avatar {
            width: 52px; height: 52px; border-radius: 14px;
            background: linear-gradient(135deg, rgba(94,234,212,0.15), rgba(59,130,246,0.1));
            border: 1px solid rgba(94,234,212,0.3);
            display: flex; align-items: center; justify-content: center;
            font-family: 'Playfair Display', serif;
            font-size: 1.4rem; font-weight: 600; color: var(--accent);
            text-transform: uppercase;
            flex-shrink: 0;
        }

        .app-info { min-width: 0; }
        .app-nick {
            font-family: 'Playfair Display', serif;
            font-size: 1.15rem; font-weight: 500;
            color: var(--text); line-height: 1.25;
            word-break: break-word;
            margin-bottom: 0.35rem;
        }
        .app-meta {
            display: flex; align-items: center; gap: 1rem;
            flex-wrap: wrap; font-size: 0.76rem;
            color: var(--muted-soft);
        }
        .app-meta-item {
            display: inline-flex; align-items: center; gap: 0.35rem;
        }
        .app-meta-item svg { width: 12px; height: 12px; }
        .app-meta-item strong { color: var(--muted); font-weight: 500; }

        .app-role-badge {
            display: inline-flex; align-items: center; gap: 0.3rem;
            padding: 0.2rem 0.6rem; border-radius: 999px;
            font-size: 0.66rem; font-weight: 700;
            letter-spacing: 0.5px; text-transform: uppercase;
            background: rgba(124,92,224,0.12);
            color: #a78bfa;
            border: 1px solid rgba(124,92,224,0.3);
        }

        .app-actions { display: flex; gap: 0.5rem; flex-shrink: 0; }

        .btn-review {
            display: inline-flex; align-items: center; gap: 0.5rem;
            padding: 0.65rem 1.3rem;
            background: linear-gradient(135deg, var(--accent) 0%, #4ad4be 100%);
            color: #041418;
            border: none; border-radius: 12px;
            font-family: 'Inter', sans-serif;
            font-size: 0.82rem; font-weight: 600;
            letter-spacing: 0.3px; cursor: pointer;
            transition: all 0.25s cubic-bezier(0.4, 0, 0.2, 1);
            box-shadow: 0 6px 20px rgba(94,234,212,0.25), inset 0 1px 0 rgba(255,255,255,0.4);
            white-space: nowrap;
        }
        .btn-review:hover {
            transform: translateY(-2px);
            box-shadow: 0 12px 30px rgba(94,234,212,0.4);
            filter: brightness(1.08);
        }
        .btn-review svg { width: 14px; height: 14px; }

        /* Empty state */
        .empty-state {
            text-align: center; padding: 5rem 2rem;
            background: var(--glass); border: 1px dashed var(--border);
            border-radius: 24px; backdrop-filter: blur(20px);
            max-width: 560px; margin: 2rem auto;
        }
        .empty-icon-wrapper {
            display: inline-flex; align-items: center; justify-content: center;
            width: 90px; height: 90px; border-radius: 50%;
            background: linear-gradient(135deg, rgba(94,234,212,0.1), rgba(59,130,246,0.05));
            border: 1px solid rgba(94,234,212,0.2); font-size: 2.5rem;
            margin-bottom: 1.5rem; box-shadow: 0 0 40px rgba(94,234,212,0.1);
            animation: emptyFloat 3s ease-in-out infinite;
        }
        @keyframes emptyFloat {
            0%, 100% { transform: translateY(0); }
            50% { transform: translateY(-8px); }
        }
        .empty-title {
            font-family: 'Playfair Display', serif; font-size: 1.4rem;
            font-weight: 500; color: var(--text); margin-bottom: 0.6rem;
        }
        .empty-text { color: var(--muted); font-size: 0.9rem; line-height: 1.6; max-width: 380px; margin: 0 auto; }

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
        .ws-pending .widget-stat-value { color: var(--warning); }
        .ws-accepted .widget-stat-value { color: var(--success); }
        .ws-rejected .widget-stat-value { color: var(--error); }
        .ws-total .widget-stat-value { color: var(--accent); }

        .widget-actions { display: flex; flex-direction: column; gap: 0.35rem; }
        .widget-action {
            display: flex; align-items: center; gap: 0.7rem;
            padding: 0.65rem 0.8rem; border-radius: 10px;
            color: var(--muted); text-decoration: none;
            font-size: 0.83rem; font-weight: 500;
            background: rgba(255,255,255,0.02);
            border: 1px solid transparent;
            transition: all 0.2s;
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
            width: 42px; height: 42px; border-radius: 9px;
            background: rgba(0,0,0,0.4);
            overflow: hidden; flex-shrink: 0;
            border: 1px solid var(--border);
            display: flex; align-items: center; justify-content: center;
            color: var(--accent); font-family: 'Playfair Display', serif;
            font-size: 1.1rem; font-weight: 600;
            text-transform: uppercase;
        }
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
        .widget-dot.pending { background: var(--warning); box-shadow: 0 0 6px rgba(255,193,7,0.6); }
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
           REVIEW MODAL
        ============================================ */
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
            max-width: 600px; width: 100%;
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
        .modal-header h2 {
            font-family: 'Playfair Display', serif;
            font-size: 1.35rem; font-weight: 500; color: var(--text);
        }
        .modal-close {
            position: absolute; right: 16px; top: 16px;
            width: 36px; height: 36px; border-radius: 50%;
            background: var(--glass); border: 1px solid var(--border);
            color: var(--muted); font-size: 1.4rem; line-height: 1;
            cursor: pointer; display: flex;
            align-items: center; justify-content: center;
            transition: all 0.25s; z-index: 5;
        }
        .modal-close:hover { color: #fff; background: var(--glass-hover); transform: rotate(90deg); }

        .modal-body {
            padding: 1.5rem 1.8rem 1.8rem;
            max-height: calc(85vh - 100px); overflow-y: auto;
        }
        .modal-body::-webkit-scrollbar { width: 6px; }
        .modal-body::-webkit-scrollbar-thumb { background: rgba(94,234,212,0.25); border-radius: 3px; }

        /* Detail rows */
        .detail-row { margin-bottom: 1rem; }
        .detail-label {
            font-size: 0.68rem; text-transform: uppercase;
            letter-spacing: 0.8px; color: var(--muted-soft);
            font-weight: 600; margin-bottom: 0.35rem;
        }
        .detail-value {
            font-size: 0.92rem; color: var(--text);
            line-height: 1.55;
            padding: 0.7rem 0.9rem;
            background: rgba(255,255,255,0.02);
            border: 1px solid var(--border);
            border-radius: 10px;
            word-break: break-word;
        }
        .detail-value.empty { color: var(--muted-soft); font-style: italic; }

        .detail-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 0.8rem;
            margin-bottom: 1rem;
        }

        /* Action blocks */
        .action-section {
            margin-top: 1.5rem;
            padding-top: 1.5rem;
            border-top: 1px solid var(--border);
        }
        .action-section-title {
            font-family: 'Playfair Display', serif;
            font-size: 1rem; font-weight: 500;
            color: var(--text); margin-bottom: 0.8rem;
            display: flex; align-items: center; gap: 0.5rem;
        }
        .action-section-title::before {
            content: ''; width: 3px; height: 0.8rem;
            background: linear-gradient(180deg, var(--accent), var(--accent-3));
            border-radius: 2px;
        }

        .form-group { margin-bottom: 0.9rem; }
        .form-group label {
            display: block; color: var(--muted); font-size: 0.7rem;
            font-weight: 500; letter-spacing: 0.6px; text-transform: uppercase;
            margin-bottom: 0.4rem;
        }
        .form-group textarea,
        .form-group input[type="text"] {
            width: 100%; padding: 0.75rem 0.9rem;
            background: rgba(255,255,255,0.04);
            border: 1px solid var(--border); border-radius: 10px;
            color: var(--text); font-family: 'Inter', sans-serif;
            font-size: 0.88rem; transition: all 0.25s; outline: none;
            resize: vertical;
        }
        .form-group textarea:focus,
        .form-group input:focus {
            border-color: rgba(94,234,212,0.6);
            background: rgba(94,234,212,0.04);
            box-shadow: 0 0 0 3px rgba(94,234,212,0.1);
        }
        .form-group textarea::placeholder { color: var(--muted-soft); }

        .form-actions {
            display: flex; gap: 0.6rem; flex-wrap: wrap;
            margin-top: 0.8rem;
        }
        .form-actions .btn { flex: 1; min-width: 120px; }

        /* Custom select */
        .custom-select { position: relative; user-select: none; width: 100%; }
        .custom-select-trigger {
            display: flex; align-items: center; justify-content: space-between;
            padding: 0.75rem 0.9rem;
            background: rgba(255,255,255,0.04);
            border: 1px solid var(--border);
            border-radius: 10px; color: var(--text);
            cursor: pointer; font-size: 0.88rem;
            transition: all 0.25s;
        }
        .custom-select-trigger:hover { border-color: rgba(94,234,212,0.5); }
        .custom-select.open .custom-select-trigger {
            border-color: rgba(94,234,212,0.6);
            background: rgba(94,234,212,0.04);
            box-shadow: 0 0 0 3px rgba(94,234,212,0.1);
        }
        .custom-select-trigger .arrow { font-size: 0.7rem; color: var(--accent); transition: transform 0.25s; }
        .custom-select.open .custom-select-trigger .arrow { transform: rotate(180deg); }

        .select-options {
            position: fixed; z-index: 10001;
            background: linear-gradient(160deg, rgba(10,18,36,0.98), rgba(5,8,16,0.98));
            backdrop-filter: blur(15px);
            border: 1px solid rgba(94,234,212,0.25);
            border-radius: 12px;
            overflow: hidden;
            opacity: 0; visibility: hidden;
            transform: translateY(5px);
            transition: opacity 0.2s ease, transform 0.2s ease, visibility 0.2s;
            box-shadow: 0 10px 30px rgba(0,0,0,0.6);
            max-height: 220px; overflow-y: auto;
        }
        .custom-select.open .select-options { opacity: 1; visibility: visible; transform: translateY(0); }
        .select-option {
            padding: 0.65rem 0.9rem; color: var(--muted);
            cursor: pointer; transition: all 0.2s; font-size: 0.86rem;
        }
        .select-option:hover { background: rgba(94,234,212,0.1); color: var(--accent); }
        .select-option.selected { background: rgba(94,234,212,0.12); color: var(--accent); font-weight: 500; }

        /* NOTIF MODAL */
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

        /* ============================================
           RESPONSIVE
        ============================================ */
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
            .app-row {
                grid-template-columns: 48px 1fr;
                gap: 1rem;
            }
            .app-actions { grid-column: 1 / -1; }
            .app-actions .btn-review { width: 100%; justify-content: center; }
            .detail-grid { grid-template-columns: 1fr; }
        }

        @media (max-width: 640px) {
            :root { --topbar-h: 60px; }
            .admin-hero { margin-bottom: 1.5rem; }
            .admin-hero h1 { font-size: 1.6rem; }
            .hero-actions { width: 100%; }
            .hero-actions .btn { flex: 1; justify-content: center; }
            .stat-card { padding: 0.9rem 1rem; }
            .stat-value { font-size: 1.5rem; }
            .admin-modal { padding: 20px 12px; }
            .admin-modal-content { border-radius: 18px; }
            .modal-header { padding: 1.2rem 1.3rem 1rem; }
            .modal-header h2 { font-size: 1.15rem; }
            .modal-body { padding: 1.2rem 1.3rem 1.5rem; }
            .form-actions .btn { flex: 1 1 100%; }
            .notif-modal { max-width: 100%; height: 80vh; border-radius: 20px; }
        }

        @media (max-width: 420px) {
            .app-avatar { width: 44px; height: 44px; font-size: 1.2rem; }
            .app-nick { font-size: 1rem; }
        }
    </style>
</head>
<body>
<canvas id="molecularCanvas"></canvas>

<!-- ============================================
     SIDEBAR
============================================ -->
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
            <a href="admin_clan_applications" class="active">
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

<!-- ============================================
     TOPBAR
============================================ -->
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
        <span class="topbar-current">Заявки в клан</span>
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

<!-- ============================================
     MAIN
============================================ -->
<main class="admin-main">
    <div class="admin-layout">

        <!-- ========== ЦЕНТР ========== -->
        <div class="admin-content">

            <div class="admin-hero">
                <div>
                    <h1><span class="gradient-text">Заявки в клан</span></h1>
                    <p>Рассматривайте заявки на вступление в Estén</p>
                </div>
                <div class="hero-actions">
                    <a href="admin_users" class="btn btn-ghost">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/>
                            <circle cx="9" cy="7" r="4"/>
                        </svg>
                        Участники
                    </a>
                </div>
            </div>

            <!-- Stats -->
            <div class="stats-row">
                <div class="stat-card">
                    <div class="stat-label">Ожидает</div>
                    <div class="stat-value" style="color: var(--warning);"><?= $pendingCount ?></div>
                </div>
                <div class="stat-card">
                    <div class="stat-label">Принято</div>
                    <div class="stat-value" style="color: var(--success);"><?= $acceptedCount ?></div>
                </div>
                <div class="stat-card">
                    <div class="stat-label">Отклонено</div>
                    <div class="stat-value" style="color: var(--error);"><?= $rejectedCount ?></div>
                </div>
                <div class="stat-card">
                    <div class="stat-label">Исключено</div>
                    <div class="stat-value" style="color: var(--muted-soft);"><?= $expelledCount ?></div>
                </div>
            </div>

            <!-- Applications -->
            <?php if (empty($apps)): ?>
                <div class="empty-state">
                    <div class="empty-icon-wrapper">✨</div>
                    <div class="empty-title">Очередь пуста</div>
                    <p class="empty-text">Все заявки рассмотрены. Новые появятся здесь, как только пользователи их подадут.</p>
                </div>
            <?php else: ?>
                <div class="apps-list">
                    <?php foreach ($apps as $app):
                        $initial = mb_strtoupper(mb_substr($app['minecraft_nick'] ?: '?', 0, 1));
                        $created = strtotime($app['created_at']);
                        $daysAgo = (time() - $created) / 86400;
                        $isOld = $daysAgo > 3;
                    ?>
                        <div class="app-row">
                            <div class="app-avatar"><?= htmlspecialchars($initial) ?></div>

                            <div class="app-info">
                                <div class="app-nick"><?= htmlspecialchars($app['minecraft_nick']) ?></div>
                                <div class="app-meta">
                                    <span class="app-meta-item">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
                                        <?= date('d.m.y H:i', $created) ?>
                                    </span>
                                    <?php if (!empty($app['discord_id'])): ?>
                                        <span class="app-meta-item">
                                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
                                            <strong><?= htmlspecialchars($app['discord_id']) ?></strong>
                                        </span>
                                    <?php endif; ?>
                                    <?php if (!empty($app['age'])): ?>
                                        <span class="app-meta-item">
                                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                                            <?= htmlspecialchars($app['age']) ?> лет
                                        </span>
                                    <?php endif; ?>
                                    <?php if (!empty($app['role'])): ?>
                                        <span class="app-role-badge"><?= htmlspecialchars($app['role']) ?></span>
                                    <?php endif; ?>
                                    <?php if ($isOld): ?>
                                        <span class="app-role-badge" style="background: rgba(255,193,7,0.12); color: var(--warning); border-color: rgba(255,193,7,0.3);">
                                            ⏰ Заявка висит
                                        </span>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <div class="app-actions">
                                <button class="btn-review review-trigger" data-app='<?= htmlspecialchars(json_encode($app), ENT_QUOTES, 'UTF-8') ?>'>
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                                        <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/>
                                        <circle cx="12" cy="12" r="3"/>
                                    </svg>
                                    Рассмотреть
                                </button>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

        </div>

        <!-- ========== ПРАВАЯ ПАНЕЛЬ С ВИДЖЕТАМИ ========== -->
        <aside class="admin-widgets">

            <!-- Виджет 1: Профиль админа -->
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

                <div class="widget-title">Обзор заявок</div>
                <div class="widget-stats">
                    <div class="widget-stat ws-pending">
                        <div class="widget-stat-value"><?= $pendingCount ?></div>
                        <div class="widget-stat-label">Ожидает</div>
                    </div>
                    <div class="widget-stat ws-accepted">
                        <div class="widget-stat-value"><?= $acceptedCount ?></div>
                        <div class="widget-stat-label">Принято</div>
                    </div>
                    <div class="widget-stat ws-rejected">
                        <div class="widget-stat-value"><?= $rejectedCount ?></div>
                        <div class="widget-stat-label">Отклонено</div>
                    </div>
                    <div class="widget-stat ws-total">
                        <div class="widget-stat-value"><?= $totalApps ?></div>
                        <div class="widget-stat-label">Всего</div>
                    </div>
                </div>
            </div>

            <!-- Виджет 2: Быстрые действия -->
            <div class="widget">
                <div class="widget-title">Быстрые действия</div>
                <div class="widget-actions">
                    <a href="admin_users" class="widget-action">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
                        Все участники
                        <svg class="arrow" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 18 15 12 9 6"/></svg>
                    </a>
                    <a href="admin_projects" class="widget-action">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 7v10a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V7"/><path d="M3 7l9-4 9 4"/></svg>
                        Проекты
                        <svg class="arrow" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 18 15 12 9 6"/></svg>
                    </a>
                    <a href="admin_user_projects" class="widget-action">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>
                        Проекты юзеров
                        <svg class="arrow" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 18 15 12 9 6"/></svg>
                    </a>
                    <a href="admin_settings" class="widget-action">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg>
                        Настройки
                        <svg class="arrow" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 18 15 12 9 6"/></svg>
                    </a>
                </div>
            </div>

            <!-- Виджет 3: Последние заявки -->
            <div class="widget">
                <div class="widget-title">
                    Последние заявки
                    <?php if ($pendingCount > 0): ?>
                        <span class="widget-count"><?= $pendingCount ?></span>
                    <?php endif; ?>
                </div>

                <?php if (empty($recentApps)): ?>
                    <div class="widget-empty">
                        <div class="widget-empty-icon">✨</div>
                        <p>Очередь пуста</p>
                    </div>
                <?php else: ?>
                    <div class="widget-list">
                        <?php foreach ($recentApps as $ra):
                            $init = mb_strtoupper(mb_substr($ra['minecraft_nick'] ?: '?', 0, 1));
                        ?>
                            <button type="button" class="widget-item review-trigger" data-app='<?= htmlspecialchars(json_encode($ra), ENT_QUOTES, 'UTF-8') ?>'>
                                <div class="widget-thumb"><?= htmlspecialchars($init) ?></div>
                                <div class="widget-item-info">
                                    <div class="widget-item-title"><?= htmlspecialchars($ra['minecraft_nick']) ?></div>
                                    <div class="widget-item-meta">
                                        <span class="widget-dot pending"></span>
                                        <?= date('d.m.y H:i', strtotime($ra['created_at'])) ?>
                                    </div>
                                </div>
                            </button>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Виджет 4: Требует внимания -->
            <?php if (!empty($attentionApps)): ?>
                <div class="widget widget-attention">
                    <div class="widget-title">
                        Требует внимания
                        <span class="widget-count"><?= count($attentionApps) ?></span>
                    </div>
                    <div class="widget-list">
                        <?php foreach ($attentionApps as $aa):
                            $init = mb_strtoupper(mb_substr($aa['minecraft_nick'] ?: '?', 0, 1));
                            $days = round((time() - strtotime($aa['created_at'])) / 86400);
                        ?>
                            <div class="widget-item" style="cursor: default;">
                                <div class="widget-thumb" style="color: var(--warning);"><?= htmlspecialchars($init) ?></div>
                                <div class="widget-item-info">
                                    <div class="widget-item-title"><?= htmlspecialchars($aa['minecraft_nick']) ?></div>
                                    <div class="widget-item-meta">
                                        <span class="widget-dot danger"></span>
                                        Висит <?= $days ?> дн.
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>

        </aside>

    </div>
</main>

<!-- ============================================
     MODAL: REVIEW APPLICATION
============================================ -->
<div id="reviewModalCustom" class="admin-modal" onclick="closeReviewModalOnOverlay(event)">
    <div class="admin-modal-content">
        <button class="modal-close" onclick="closeReviewModal()">&times;</button>
        <div class="modal-header">
            <h2>Заявка</h2>
        </div>
        <div class="modal-body" id="reviewModalBody">
            Загрузка...
        </div>
    </div>
</div>

<!-- ============================================
     MODAL: NOTIFICATIONS
============================================ -->
<div class="notif-modal-overlay" id="notifModalOverlay" onclick="closeNotifOnOverlay(event)">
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
// ========================================
// Мобильный сайдбар
// ========================================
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

// ========================================
// Модалка "Рассмотреть заявку"
// ========================================
function renderApp(app) {
    const isPending = app.status === 'pending';
    let html = '';

    html += `<div class="detail-grid">
        <div class="detail-row" style="margin-bottom:0;">
            <div class="detail-label">Никнейм</div>
            <div class="detail-value">${escapeHtml(app.minecraft_nick || '—')}</div>
        </div>
        <div class="detail-row" style="margin-bottom:0;">
            <div class="detail-label">Discord ID</div>
            <div class="detail-value ${app.discord_id ? '' : 'empty'}">${escapeHtml(app.discord_id || 'Не указан')}</div>
        </div>
    </div>`;

    html += `<div class="detail-grid">
        <div class="detail-row" style="margin-bottom:0;">
            <div class="detail-label">Возраст</div>
            <div class="detail-value ${app.age ? '' : 'empty'}">${escapeHtml(app.age || 'Не указан')}</div>
        </div>
        <div class="detail-row" style="margin-bottom:0;">
            <div class="detail-label">Желаемая роль</div>
            <div class="detail-value ${app.role ? '' : 'empty'}">${escapeHtml(app.role || 'Не выбрана')}</div>
        </div>
    </div>`;

    html += `<div class="detail-row">
        <div class="detail-label">Опыт</div>
        <div class="detail-value ${app.experience ? '' : 'empty'}">${escapeHtml(app.experience || 'Не указан')}</div>
    </div>`;

    html += `<div class="detail-row">
        <div class="detail-label">Мотивация</div>
        <div class="detail-value ${app.motivation ? '' : 'empty'}">${escapeHtml(app.motivation || 'Не заполнено')}</div>
    </div>`;

    if (isPending) {
        html += `
            <div class="action-section">
                <div class="action-section-title">Принять заявку</div>
                <form method="post">
                    <input type="hidden" name="id" value="${app.id}">
                    <input type="hidden" name="action" value="accept">
                    <div class="form-group">
                        <label>Сообщение пользователю (необязательно)</label>
                        <textarea name="admin_message" rows="2" placeholder="Например: Добро пожаловать в Estén!"></textarea>
                    </div>
                    <div class="form-actions">
                        <button type="submit" class="btn btn-primary">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                                <polyline points="20 6 9 17 4 12"/>
                            </svg>
                            Принять заявку
                        </button>
                    </div>
                </form>
            </div>

            <div class="action-section">
                <div class="action-section-title">Отклонить заявку</div>
                <form method="post" id="rejectForm">
                    <input type="hidden" name="id" value="${app.id}">
                    <input type="hidden" name="action" value="reject">
                    <div class="form-group">
                        <label>Причина</label>
                        <div class="custom-select custom-select-reason">
                            <div class="custom-select-trigger">
                                <span class="selected-text">Выберите причину...</span>
                                <span class="arrow">▼</span>
                            </div>
                            <div class="select-options">
                                <div class="select-option" data-value="Недостаточно опыта">Недостаточно опыта</div>
                                <div class="select-option" data-value="Несоответствие стилю клана">Несоответствие стилю клана</div>
                                <div class="select-option" data-value="Нарушал правила сервера">Нарушал правила сервера</div>
                                <div class="select-option" data-value="Нет регистрации в Esten Panel">Нет регистрации в Esten Panel</div>
                                <div class="select-option" data-value="__custom__">Написать свою...</div>
                            </div>
                        </div>
                    </div>
                    <div class="form-group" id="customReasonWrap" style="display:none;">
                        <label>Своя причина</label>
                        <textarea id="customReason" rows="2" placeholder="Опишите причину" oninput="document.getElementById('rejectReason').value = this.value;"></textarea>
                    </div>
                    <input type="hidden" name="admin_message" id="rejectReason" value="">
                    <div class="form-actions">
                        <button type="submit" class="btn btn-danger" onclick="return confirm('Отклонить заявку?')">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                                <line x1="18" y1="6" x2="6" y2="18"/>
                                <line x1="6" y1="6" x2="18" y2="18"/>
                            </svg>
                            Отклонить заявку
                        </button>
                    </div>
                </form>
            </div>
        `;
    } else {
        html += `<div class="action-section">
            <div class="detail-row">
                <div class="detail-label">Статус</div>
                <div class="detail-value">${escapeHtml(app.status || '—')}</div>
            </div>
            ${app.admin_message ? `<div class="detail-row">
                <div class="detail-label">Сообщение администратора</div>
                <div class="detail-value">${escapeHtml(app.admin_message)}</div>
            </div>` : ''}
        </div>`;
    }

    return html;
}

function escapeHtml(text) {
    if (text === null || text === undefined) return '';
    return String(text)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
}

function initReasonSelect() {
    const reasonSelect = document.querySelector('.custom-select-reason');
    if (!reasonSelect) return;
    const trigger = reasonSelect.querySelector('.custom-select-trigger');
    const optionsContainer = reasonSelect.querySelector('.select-options');
    const options = reasonSelect.querySelectorAll('.select-option');
    const selectedText = reasonSelect.querySelector('.selected-text');
    const hiddenInput = document.getElementById('rejectReason');
    const customWrap = document.getElementById('customReasonWrap');

    trigger.addEventListener('click', (e) => {
        e.stopPropagation();
        const rect = trigger.getBoundingClientRect();
        optionsContainer.style.top = (rect.bottom + 6) + 'px';
        optionsContainer.style.left = rect.left + 'px';
        optionsContainer.style.width = rect.width + 'px';
        reasonSelect.classList.toggle('open');
    });

    options.forEach(option => {
        option.addEventListener('click', () => {
            const value = option.dataset.value;
            selectedText.textContent = option.textContent;
            options.forEach(opt => opt.classList.remove('selected'));
            option.classList.add('selected');
            reasonSelect.classList.remove('open');

            if (value === '__custom__') {
                customWrap.style.display = 'block';
                hiddenInput.value = '';
            } else {
                customWrap.style.display = 'none';
                hiddenInput.value = value;
            }
        });
    });
}

document.querySelectorAll('.review-trigger').forEach(btn => {
    btn.addEventListener('click', function() {
        const app = JSON.parse(this.dataset.app);
        const modal = document.getElementById('reviewModalCustom');
        const body = document.getElementById('reviewModalBody');

        body.innerHTML = renderApp(app);
        modal.classList.add('active');
        document.body.style.overflow = 'hidden';

        initReasonSelect();
    });
});

function closeReviewModal() {
    document.getElementById('reviewModalCustom').classList.remove('active');
    document.body.style.overflow = '';
}
function closeReviewModalOnOverlay(e) {
    if (e.target === e.currentTarget) closeReviewModal();
}

// Закрыть dropdown при клике вне
document.addEventListener('click', (e) => {
    document.querySelectorAll('.custom-select-reason').forEach(sel => {
        if (!sel.contains(e.target)) sel.classList.remove('open');
    });
});

// ========================================
// Уведомления
// ========================================
function openNotificationsModal() {
    document.getElementById('notifModalOverlay').classList.add('active');
    document.body.style.overflow = 'hidden';
}
function closeNotificationsModal() {
    document.getElementById('notifModalOverlay').classList.remove('active');
    document.body.style.overflow = '';
}
function closeNotifOnOverlay(e) {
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

// Escape
document.addEventListener('keydown', e => {
    if (e.key !== 'Escape') return;
    const notif = document.getElementById('notifModalOverlay');
    const review = document.getElementById('reviewModalCustom');
    if (notif && notif.classList.contains('active')) { closeNotificationsModal(); return; }
    if (review && review.classList.contains('active')) { closeReviewModal(); }
});

// ========================================
// Молекулярный фон
// ========================================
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