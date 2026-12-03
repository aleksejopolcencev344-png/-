<?php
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
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>Поддержка | Esten Admin</title>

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

        /* ============================================
           TICKETS LIST
        ============================================ */
        .tickets-list { display: flex; flex-direction: column; gap: 0.8rem; }

        .ticket-card {
            display: grid;
            grid-template-columns: 52px 1fr auto;
            gap: 1rem;
            align-items: center;
            padding: 1rem 1.2rem;
            background: var(--glass);
            border: 1px solid var(--border);
            border-radius: 18px;
            backdrop-filter: blur(20px);
            transition: all 0.25s cubic-bezier(0.4, 0, 0.2, 1);
            position: relative;
        }
        .ticket-card::before {
            content: ''; position: absolute; left: 0; top: 15%; bottom: 15%;
            width: 3px; background: linear-gradient(180deg, var(--accent), var(--accent-3));
            border-radius: 0 3px 3px 0;
            opacity: 0; transition: opacity 0.25s;
            box-shadow: 0 0 12px rgba(94,234,212,0.6);
        }
        .ticket-card:hover {
            transform: translateX(4px);
            border-color: var(--border-hover);
            box-shadow: 0 12px 30px rgba(0,0,0,0.4), 0 0 0 1px rgba(94,234,212,0.15);
        }
        .ticket-card:hover::before { opacity: 1; }
        .ticket-card.closed { opacity: 0.6; }
        .ticket-card.closed::before {
            background: linear-gradient(180deg, var(--muted), var(--muted-soft));
            box-shadow: none;
        }

        .ticket-icon {
            width: 52px; height: 52px; border-radius: 14px;
            background: linear-gradient(135deg, rgba(94,234,212,0.15), rgba(59,130,246,0.1));
            border: 1px solid rgba(94,234,212,0.3);
            display: flex; align-items: center; justify-content: center;
            color: var(--accent);
            flex-shrink: 0;
            box-shadow: 0 0 20px rgba(94,234,212,0.1);
        }
        .ticket-icon svg { width: 22px; height: 22px; }
        .ticket-card.closed .ticket-icon {
            background: rgba(122,139,163,0.08);
            border-color: rgba(122,139,163,0.25);
            color: var(--muted-soft);
            box-shadow: none;
        }

        .ticket-info { min-width: 0; }
        .ticket-subject {
            font-family: 'Playfair Display', serif;
            font-size: 1.08rem; font-weight: 500;
            color: var(--text); line-height: 1.25;
            word-break: break-word;
            margin-bottom: 0.35rem;
            display: flex; align-items: center; gap: 0.5rem;
            flex-wrap: wrap;
        }
        .ticket-card.closed .ticket-subject { color: var(--muted); }
        .ticket-meta {
            display: flex; align-items: center; gap: 0.8rem;
            flex-wrap: wrap;
            font-size: 0.74rem;
            color: var(--muted-soft);
        }
        .ticket-meta-item {
            display: inline-flex; align-items: center; gap: 0.3rem;
        }
        .ticket-meta-item svg { width: 12px; height: 12px; }
        .ticket-meta-item strong { color: var(--muted); font-weight: 500; }

        .ticket-actions { display: flex; gap: 0.5rem; align-items: center; flex-shrink: 0; }

        .status-badge {
            display: inline-flex; align-items: center; gap: 0.3rem;
            padding: 0.25rem 0.7rem; border-radius: 999px;
            font-size: 0.66rem; font-weight: 700;
            letter-spacing: 0.4px; text-transform: uppercase;
            border: 1px solid;
        }
        .status-badge.open, .status-badge.status-open {
            background: rgba(59,130,246,0.12); color: #60a5fa;
            border-color: rgba(59,130,246,0.35);
        }
        .status-badge.in_progress, .status-badge.status-in_progress {
            background: rgba(94,234,212,0.12); color: var(--accent);
            border-color: rgba(94,234,212,0.35);
        }
        .status-badge.closed, .status-badge.status-closed {
            background: rgba(122,139,163,0.1); color: var(--muted);
            border-color: rgba(122,139,163,0.3);
        }

        .icon-button {
            display: inline-flex; align-items: center; justify-content: center;
            width: 38px; height: 38px; border-radius: 10px;
            background: var(--glass); border: 1px solid var(--border);
            color: var(--muted); transition: all 0.25s;
            cursor: pointer;
        }
        .icon-button:hover {
            background: var(--glass-hover);
            border-color: rgba(94,234,212,0.4);
            transform: translateY(-2px);
        }
        .icon-button svg { width: 16px; height: 16px; }
        .open-icon:hover { color: var(--accent); border-color: rgba(94,234,212,0.5); }
        .close-icon:hover { color: var(--error); border-color: rgba(255,107,107,0.5); background: rgba(255,107,107,0.08); }

        /* Loading */
        .loading {
            display: flex; justify-content: center; align-items: center; gap: 0.8rem;
            padding: 3rem 2rem;
            color: var(--muted-soft); font-size: 0.88rem;
        }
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
        .ws-open .widget-stat-value { color: #60a5fa; }
        .ws-progress .widget-stat-value { color: var(--accent); }
        .ws-closed .widget-stat-value { color: var(--muted-soft); }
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
            width: 42px; height: 42px; border-radius: 10px;
            background: linear-gradient(135deg, rgba(94,234,212,0.12), rgba(59,130,246,0.08));
            border: 1px solid rgba(94,234,212,0.25);
            overflow: hidden; flex-shrink: 0;
            display: flex; align-items: center; justify-content: center;
            color: var(--accent);
        }
        .widget-thumb svg { width: 18px; height: 18px; }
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
        .widget-dot.open { background: #60a5fa; box-shadow: 0 0 6px rgba(96,165,250,0.6); }
        .widget-dot.progress { background: var(--accent); box-shadow: 0 0 6px rgba(94,234,212,0.6); }
        .widget-dot.closed { background: var(--muted-soft); }

        .widget-empty {
            text-align: center; padding: 1.5rem 0.5rem;
            color: var(--muted-soft); font-size: 0.82rem;
        }
        .widget-empty-icon { font-size: 1.6rem; margin-bottom: 0.4rem; opacity: 0.5; }

        /* ============================================
           TICKET MODAL (chat)
        ============================================ */
        .ticket-modal-overlay {
            display: none; position: fixed; inset: 0; z-index: 1300;
            background: rgba(0,0,0,0.85);
            backdrop-filter: blur(14px); -webkit-backdrop-filter: blur(14px);
            align-items: center; justify-content: center;
            padding: 20px;
        }
        .ticket-modal-overlay.active { display: flex; animation: modalFadeIn 0.25s ease; }
        @keyframes modalFadeIn { from { opacity: 0; } to { opacity: 1; } }
        @keyframes modalIn {
            from { opacity: 0; transform: translateY(20px) scale(0.96); }
            to { opacity: 1; transform: translateY(0) scale(1); }
        }

        .ticket-modal {
            background: linear-gradient(160deg, rgba(10,18,36,0.98), rgba(5,8,16,0.98));
            backdrop-filter: blur(24px);
            border: 1px solid rgba(94,234,212,0.2);
            border-radius: 26px;
            box-shadow: 0 32px 80px rgba(0,0,0,0.8), 0 0 60px rgba(94,234,212,0.08);
            max-width: 720px; width: 100%;
            max-height: 90vh;
            display: flex; flex-direction: column;
            position: relative;
            overflow: hidden;
            animation: modalIn 0.3s cubic-bezier(0.22, 1, 0.36, 1);
        }
        .ticket-modal::before {
            content: ''; position: absolute; top: 0; left: 0; right: 0; height: 1px;
            background: linear-gradient(90deg, transparent, rgba(94,234,212,0.6), transparent);
            z-index: 1;
        }

        .ticket-modal-header {
            padding: 1.3rem 1.8rem;
            border-bottom: 1px solid var(--border);
            display: flex; justify-content: space-between; align-items: center;
            gap: 1rem;
            flex-shrink: 0;
            background: rgba(0,0,0,0.2);
        }
        .ticket-modal-header-info {
            display: flex; align-items: center; gap: 0.8rem;
            min-width: 0;
        }
        .ticket-modal-icon {
            width: 40px; height: 40px; border-radius: 10px;
            background: linear-gradient(135deg, rgba(94,234,212,0.15), rgba(59,130,246,0.1));
            border: 1px solid rgba(94,234,212,0.3);
            display: flex; align-items: center; justify-content: center;
            color: var(--accent);
            flex-shrink: 0;
        }
        .ticket-modal-icon svg { width: 20px; height: 20px; }
        .ticket-modal-title {
            font-family: 'Playfair Display', serif;
            font-size: 1.1rem; font-weight: 500;
            color: var(--text);
            line-height: 1.2;
            word-break: break-word;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .ticket-modal-sub {
            font-size: 0.72rem;
            color: var(--muted-soft);
            margin-top: 0.1rem;
        }
        .ticket-modal-header > button {
            background: rgba(0,0,0,0.4);
            border: 1px solid var(--border);
            color: var(--muted);
            width: 36px; height: 36px;
            border-radius: 50%;
            font-size: 1.4rem; line-height: 1;
            cursor: pointer;
            display: flex; align-items: center; justify-content: center;
            transition: all 0.25s;
            flex-shrink: 0;
        }
        .ticket-modal-header > button:hover {
            color: #fff;
            background: rgba(255,255,255,0.12);
            transform: rotate(90deg);
            border-color: rgba(94,234,212,0.5);
        }

        .ticket-modal-body {
            flex: 1; overflow-y: auto;
            padding: 1.3rem 1.5rem;
            display: flex; flex-direction: column; gap: 1rem;
        }
        .ticket-modal-body::-webkit-scrollbar { width: 6px; }
        .ticket-modal-body::-webkit-scrollbar-track { background: transparent; }
        .ticket-modal-body::-webkit-scrollbar-thumb { background: rgba(94,234,212,0.25); border-radius: 3px; }
        .ticket-modal-body::-webkit-scrollbar-thumb:hover { background: rgba(94,234,212,0.45); }

        /* Chat messages */
        .msg-wrapper {
            display: flex; gap: 0.6rem; align-items: flex-end;
            max-width: 100%;
        }
        .msg-wrapper.admin { flex-direction: row-reverse; }

        .msg-avatar {
            width: 36px; height: 36px; border-radius: 50%; flex-shrink: 0;
            display: flex; align-items: center; justify-content: center;
            font-family: 'Playfair Display', serif;
            font-size: 0.95rem; font-weight: 600;
            background: linear-gradient(135deg, rgba(94,234,212,0.2), rgba(59,130,246,0.1));
            border: 1px solid rgba(94,234,212,0.3);
            color: var(--accent);
            text-transform: uppercase;
            overflow: hidden;
        }
        .msg-wrapper.admin .msg-avatar {
            background: linear-gradient(135deg, rgba(255,193,7,0.15), rgba(255,152,0,0.08));
            border-color: rgba(255,193,7,0.35);
            color: var(--warning);
        }
        .msg-avatar img { width: 100%; height: 100%; object-fit: cover; }

        .msg-content {
            max-width: 75%;
            display: flex; flex-direction: column; gap: 3px;
        }
        .msg-wrapper.admin .msg-content { align-items: flex-end; }

        .msg-sender {
            font-size: 0.7rem;
            color: var(--muted-soft);
            padding: 0 0.4rem;
            font-weight: 500;
        }
        .msg-bubble {
            padding: 0.7rem 1rem;
            border-radius: 16px;
            font-size: 0.88rem;
            line-height: 1.5;
            word-wrap: break-word;
            word-break: break-word;
        }
        .msg-wrapper.user .msg-bubble {
            background: rgba(94,234,212,0.12);
            color: var(--text);
            border: 1px solid rgba(94,234,212,0.15);
            border-bottom-left-radius: 4px;
        }
        .msg-wrapper.admin .msg-bubble {
            background: rgba(255,193,7,0.1);
            color: var(--text);
            border: 1px solid rgba(255,193,7,0.2);
            border-bottom-right-radius: 4px;
        }

        .ticket-modal-footer {
            padding: 1rem 1.5rem 1.3rem;
            border-top: 1px solid var(--border);
            flex-shrink: 0;
            background: rgba(0,0,0,0.15);
        }
        .ticket-modal-footer textarea {
            width: 100%;
            background: rgba(255,255,255,0.04);
            border: 1px solid var(--border);
            border-radius: 12px;
            padding: 0.8rem 1rem;
            color: var(--text);
            font-family: 'Inter', sans-serif;
            font-size: 0.88rem;
            resize: none;
            margin-bottom: 0.7rem;
            min-height: 74px;
            outline: none;
            transition: all 0.25s;
        }
        .ticket-modal-footer textarea:focus {
            border-color: rgba(94,234,212,0.5);
            background: rgba(94,234,212,0.03);
            box-shadow: 0 0 0 3px rgba(94,234,212,0.08);
        }
        .ticket-modal-footer textarea::placeholder { color: var(--muted-soft); }
        .ticket-modal-footer textarea::-webkit-scrollbar { width: 6px; }
        .ticket-modal-footer textarea::-webkit-scrollbar-thumb { background: rgba(94,234,212,0.25); border-radius: 3px; }
        .ticket-modal-footer .btn {
            width: 100%;
        }
        .ticket-closed-notice {
            text-align: center;
            padding: 0.8rem;
            color: var(--muted-soft);
            font-size: 0.85rem;
            display: flex; align-items: center; justify-content: center;
            gap: 0.5rem;
        }
        .ticket-closed-notice svg { width: 16px; height: 16px; }

        /* Notifications modal */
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

        /* Toasts */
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

            .ticket-card {
                grid-template-columns: 46px 1fr;
                gap: 0.9rem;
                padding: 0.9rem 1rem;
            }
            .ticket-actions {
                grid-column: 1 / -1;
                justify-content: flex-end;
            }
            .ticket-icon { width: 46px; height: 46px; }
            .ticket-icon svg { width: 20px; height: 20px; }
            .ticket-subject { font-size: 1rem; }

            .ticket-modal { max-height: 95vh; border-radius: 20px; }
            .ticket-modal-header { padding: 1.1rem 1.2rem; }
            .ticket-modal-icon { width: 36px; height: 36px; }
            .ticket-modal-title { font-size: 1rem; }
            .ticket-modal-body { padding: 1rem 1.1rem; }
            .msg-content { max-width: 82%; }
            .msg-bubble { font-size: 0.85rem; padding: 0.6rem 0.9rem; }
            .ticket-modal-footer { padding: 0.9rem 1.1rem 1.1rem; }
        }
        @media (max-width: 640px) {
            :root { --topbar-h: 60px; }
            .admin-hero { margin-bottom: 1.2rem; }
            .admin-hero h1 { font-size: 1.6rem; }
            .stat-card { padding: 0.9rem 1rem; }
            .stat-value { font-size: 1.4rem; }
            .notif-modal { max-width: 100%; height: 80vh; border-radius: 20px; }
            .ticket-modal-overlay { padding: 10px; }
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
            <a href="admin_support" class="active">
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
        <span class="topbar-current">Поддержка</span>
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
                    <h1><span class="gradient-text">Обращения в поддержку</span></h1>
                    <p>Отвечайте на вопросы и помогайте участникам клана</p>
                </div>
                <div class="hero-actions">
                    <button class="btn btn-ghost" onclick="loadTickets()">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <polyline points="23 4 23 10 17 10"/>
                            <path d="M20.49 15a9 9 0 1 1-2.12-9.36L23 10"/>
                        </svg>
                        Обновить
                    </button>
                </div>
            </div>

            <!-- Stats -->
            <div class="stats-row" id="supportStats">
                <div class="stat-card">
                    <div class="stat-label">Открытых</div>
                    <div class="stat-value" style="color: #60a5fa;" id="statOpen">—</div>
                </div>
                <div class="stat-card">
                    <div class="stat-label">В работе</div>
                    <div class="stat-value" style="color: var(--accent);" id="statProgress">—</div>
                </div>
                <div class="stat-card">
                    <div class="stat-label">Закрытых</div>
                    <div class="stat-value" style="color: var(--muted-soft);" id="statClosed">—</div>
                </div>
                <div class="stat-card">
                    <div class="stat-label">Всего</div>
                    <div class="stat-value" id="statTotal">—</div>
                </div>
            </div>

            <!-- Tickets -->
            <div class="tickets-list" id="ticket-list">
                <div class="loading">Загрузка обращений...</div>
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

                <div class="widget-title">Обзор поддержки</div>
                <div class="widget-stats">
                    <div class="widget-stat ws-open">
                        <div class="widget-stat-value" id="wStatOpen">—</div>
                        <div class="widget-stat-label">Открыто</div>
                    </div>
                    <div class="widget-stat ws-progress">
                        <div class="widget-stat-value" id="wStatProgress">—</div>
                        <div class="widget-stat-label">В работе</div>
                    </div>
                    <div class="widget-stat ws-closed">
                        <div class="widget-stat-value" id="wStatClosed">—</div>
                        <div class="widget-stat-label">Закрыто</div>
                    </div>
                    <div class="widget-stat ws-total">
                        <div class="widget-stat-value" id="wStatTotal">—</div>
                        <div class="widget-stat-label">Всего</div>
                    </div>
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

            <div class="widget" id="widgetActiveTickets" style="display:none;">
                <div class="widget-title">
                    Активные
                    <span class="widget-count" id="widgetActiveCount">0</span>
                </div>
                <div class="widget-list" id="widgetActiveList"></div>
            </div>

        </aside>

    </div>
</main>

<!-- ============================================
     TICKET MODAL
============================================ -->
<div class="ticket-modal-overlay" id="ticketModalOverlay">
    <div class="ticket-modal">
        <div class="ticket-modal-header">
            <div class="ticket-modal-header-info">
                <div class="ticket-modal-icon">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>
                    </svg>
                </div>
                <div>
                    <div class="ticket-modal-title" id="ticketModalTitle">Тикет</div>
                    <div class="ticket-modal-sub" id="ticketModalSub"></div>
                </div>
            </div>
            <button id="closeTicketModal" aria-label="Закрыть">&times;</button>
        </div>
        <div class="ticket-modal-body" id="ticketModalBody"></div>
        <div class="ticket-modal-footer" id="ticketModalFooter"></div>
    </div>
</div>

<!-- ============================================
     NOTIFICATIONS MODAL
============================================ -->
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
function lockBodyScroll(lock) {
    document.body.style.overflow = lock ? 'hidden' : '';
}

function escapeHtml(text) {
    const map = {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'};
    return text ? String(text).replace(/[&<>"']/g, m => map[m]) : '';
}

function showToast(message, type = 'info', duration = 5000) {
    const container = document.getElementById('toastContainer');
    const toast = document.createElement('div');
    toast.className = `toast ${type}`;
    toast.textContent = message;
    container.appendChild(toast);
    setTimeout(() => toast.remove(), duration);
}

// ========== MOBILE SIDEBAR ==========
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

// ========== TICKETS ==========
let currentModalTicketId = null;
let allTickets = [];

const statusLabel = {
    'open': 'Открыт',
    'in_progress': 'В работе',
    'closed': 'Закрыт'
};

const statusClass = {
    'open': 'status-open',
    'in_progress': 'status-in_progress',
    'closed': 'status-closed'
};

async function loadTickets() {
    try {
        const resp = await fetch('support_handler.php?action=get_tickets');
        const tickets = await resp.json();
        allTickets = tickets || [];
        renderTickets();
        renderStats();
        renderActiveWidget();
    } catch (e) {
        document.getElementById('ticket-list').innerHTML = `
            <div class="empty-state" style="border-color: rgba(255,107,107,0.3);">
                <div class="empty-icon-wrapper" style="border-color: rgba(255,107,107,0.2);">⚠️</div>
                <div class="empty-title">Ошибка загрузки</div>
                <p class="empty-text">Не удалось загрузить список обращений</p>
            </div>`;
    }
}

function renderTickets() {
    const container = document.getElementById('ticket-list');
    if (!allTickets.length) {
        container.innerHTML = `
            <div class="empty-state">
                <div class="empty-icon-wrapper">✨</div>
                <div class="empty-title">Обращений пока нет</div>
                <p class="empty-text">Все вопросы решены. Новые обращения появятся здесь автоматически.</p>
            </div>`;
        return;
    }

    // Сортировка: открытые сверху, потом по дате
    const sorted = [...allTickets].sort((a, b) => {
        const priority = { 'open': 0, 'in_progress': 1, 'closed': 2 };
        const pa = priority[a.status] ?? 3;
        const pb = priority[b.status] ?? 3;
        if (pa !== pb) return pa - pb;
        return new Date(b.updated_at) - new Date(a.updated_at);
    });

    container.innerHTML = sorted.map(t => {
        const isClosed = t.status === 'closed';
        const statusText = statusLabel[t.status] || t.status;
        const statusCls = statusClass[t.status] || 'status-open';
        const updatedDate = t.updated_at ? new Date(t.updated_at).toLocaleString('ru-RU', {
            day: '2-digit', month: '2-digit', year: '2-digit',
            hour: '2-digit', minute: '2-digit'
        }) : '—';

        return `
            <div class="ticket-card ${isClosed ? 'closed' : ''}">
                <div class="ticket-icon">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>
                    </svg>
                </div>
                <div class="ticket-info">
                    <div class="ticket-subject">
                        ${escapeHtml(t.subject)}
                        <span class="status-badge ${statusCls}">${statusText}</span>
                    </div>
                    <div class="ticket-meta">
                        <span class="ticket-meta-item">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                            <strong>${escapeHtml(t.username || 'Неизвестно')}</strong>
                        </span>
                        <span class="ticket-meta-item">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                            ${updatedDate}
                        </span>
                    </div>
                </div>
                <div class="ticket-actions">
                    <button class="icon-button open-icon" onclick="openTicket(${t.id})" title="Открыть">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/>
                            <circle cx="12" cy="12" r="3"/>
                        </svg>
                    </button>
                    ${!isClosed ? `
                        <button class="icon-button close-icon" onclick="closeTicket(${t.id})" title="Закрыть">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <polyline points="20 6 9 17 4 12"/>
                            </svg>
                        </button>
                    ` : ''}
                </div>
            </div>
        `;
    }).join('');
}

function renderStats() {
    const counts = { open: 0, in_progress: 0, closed: 0 };
    allTickets.forEach(t => {
        if (counts[t.status] !== undefined) counts[t.status]++;
    });
    const total = allTickets.length;

    document.getElementById('statOpen').textContent = counts.open;
    document.getElementById('statProgress').textContent = counts.in_progress;
    document.getElementById('statClosed').textContent = counts.closed;
    document.getElementById('statTotal').textContent = total;

    document.getElementById('wStatOpen').textContent = counts.open;
    document.getElementById('wStatProgress').textContent = counts.in_progress;
    document.getElementById('wStatClosed').textContent = counts.closed;
    document.getElementById('wStatTotal').textContent = total;
}

function renderActiveWidget() {
    const active = allTickets.filter(t => t.status !== 'closed').slice(0, 5);
    const widget = document.getElementById('widgetActiveTickets');
    const list = document.getElementById('widgetActiveList');
    const count = document.getElementById('widgetActiveCount');

    if (!active.length) {
        widget.style.display = 'none';
        return;
    }

    widget.style.display = 'block';
    count.textContent = allTickets.filter(t => t.status !== 'closed').length;

    list.innerHTML = active.map(t => {
        const dotCls = t.status === 'open' ? 'open' : 'progress';
        return `
            <button type="button" class="widget-item" onclick="openTicket(${t.id})">
                <div class="widget-thumb">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 2 1 2 2z"/>
                    </svg>
                </div>
                <div class="widget-item-info">
                    <div class="widget-item-title">${escapeHtml(t.subject)}</div>
                    <div class="widget-item-meta">
                        <span class="widget-dot ${dotCls}"></span>
                        ${escapeHtml(t.username || '')}
                    </div>
                </div>
            </button>
        `;
    }).join('');
}

async function openTicket(ticketId) {
    currentModalTicketId = ticketId;
    document.getElementById('ticketModalOverlay').classList.add('active');
    lockBodyScroll(true);
    await loadTicketMessages(ticketId);
}

function getAvatarHTML(avatar, username) {
    if (avatar) return `<div class="msg-avatar"><img src="../avatars/${avatar}" alt=""></div>`;
    const letter = (username || 'U')[0].toUpperCase();
    return `<div class="msg-avatar">${letter}</div>`;
}

async function loadTicketMessages(ticketId) {
    const body = document.getElementById('ticketModalBody');
    body.innerHTML = '<div class="loading">Загрузка сообщений...</div>';

    try {
        const resp = await fetch(`support_handler.php?action=get_messages&ticket_id=${ticketId}`);
        const data = await resp.json();

        document.getElementById('ticketModalTitle').textContent = data.ticket.subject || `Тикет #${ticketId}`;
        document.getElementById('ticketModalSub').textContent = `${statusLabel[data.ticket.status] || data.ticket.status} · Тикет #${ticketId}`;

        if (!data.messages || !data.messages.length) {
            body.innerHTML = `
                <div class="empty-state" style="padding: 2rem 1rem; margin: 0;">
                    <div class="empty-icon-wrapper" style="width: 60px; height: 60px; font-size: 1.8rem;">💬</div>
                    <div class="empty-title" style="font-size: 1.1rem;">Пока нет сообщений</div>
                </div>`;
        } else {
            body.innerHTML = data.messages.map(m => {
                const isAdmin = m.is_admin == 1;
                const wrapperClass = isAdmin ? 'admin' : 'user';
                const senderName = isAdmin ? (m.support_role || 'Поддержка') : (m.username || 'Пользователь');
                const avatar = isAdmin
                    ? `<div class="msg-avatar">A</div>`
                    : getAvatarHTML(m.avatar, m.username);
                return `
                    <div class="msg-wrapper ${wrapperClass}">
                        ${avatar}
                        <div class="msg-content">
                            <span class="msg-sender">${escapeHtml(senderName)}</span>
                            <div class="msg-bubble">${escapeHtml(m.message).replace(/\n/g, '<br>')}</div>
                        </div>
                    </div>`;
            }).join('');

            // Скролл вниз
            setTimeout(() => { body.scrollTop = body.scrollHeight; }, 50);
        }

        const footer = document.getElementById('ticketModalFooter');
        if (data.ticket.status !== 'closed') {
            footer.innerHTML = `
                <textarea id="adminReplyText" placeholder="Введите ответ... (Enter — отправить)"></textarea>
                <button class="btn btn-primary" onclick="sendAdminReply(${ticketId})">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                        <line x1="22" y1="2" x2="11" y2="13"/>
                        <polygon points="22 2 15 22 11 13 2 9 22 2"/>
                    </svg>
                    Отправить
                </button>
            `;
            setTimeout(() => {
                const ta = document.getElementById('adminReplyText');
                if (ta) {
                    ta.addEventListener('keydown', (e) => {
                        if (e.key === 'Enter' && !e.shiftKey) {
                            e.preventDefault();
                            sendAdminReply(ticketId);
                        }
                    });
                    ta.focus();
                }
            }, 50);
        } else {
            footer.innerHTML = `
                <div class="ticket-closed-notice">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <rect x="3" y="11" width="18" height="11" rx="2" ry="2"/>
                        <path d="M7 11V7a5 5 0 0 1 10 0v4"/>
                    </svg>
                    Тикет закрыт
                </div>`;
        }
    } catch (e) {
        body.innerHTML = '<p style="color:#ff6b6b; text-align:center; padding:1.5rem 0;">Ошибка загрузки сообщений</p>';
    }
}

async function sendAdminReply(ticketId) {
    const textarea = document.getElementById('adminReplyText');
    if (!textarea) return;
    const message = textarea.value.trim();
    if (!message) {
        showToast('Введите сообщение', 'warning');
        return;
    }

    textarea.disabled = true;
    try {
        await fetch('support_handler.php', {
            method: 'POST',
            headers: {'Content-Type': 'application/x-www-form-urlencoded'},
            body: new URLSearchParams({
                action: 'admin_reply',
                ticket_id: ticketId,
                message: message
            })
        });
        textarea.value = '';
        await loadTicketMessages(ticketId);
        loadTickets();
    } catch (e) {
        showToast('Ошибка отправки', 'error');
    } finally {
        textarea.disabled = false;
        textarea.focus();
    }
}

async function closeTicket(ticketId) {
    if (!confirm('Закрыть тикет?')) return;
    try {
        await fetch('support_handler.php', {
            method: 'POST',
            headers: {'Content-Type': 'application/x-www-form-urlencoded'},
            body: new URLSearchParams({ action: 'close_ticket', ticket_id: ticketId })
        });
        if (currentModalTicketId === ticketId) {
            closeTicketModal();
        }
        showToast('Тикет закрыт', 'success');
        loadTickets();
    } catch (e) {
        showToast('Ошибка закрытия', 'error');
    }
}

function closeTicketModal() {
    document.getElementById('ticketModalOverlay').classList.remove('active');
    lockBodyScroll(false);
    currentModalTicketId = null;
}

document.getElementById('closeTicketModal').addEventListener('click', closeTicketModal);
document.getElementById('ticketModalOverlay').addEventListener('click', (e) => {
    if (e.target === document.getElementById('ticketModalOverlay')) closeTicketModal();
});

// ========== NOTIFICATIONS ==========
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

// ========== ESCAPE ==========
document.addEventListener('keydown', e => {
    if (e.key !== 'Escape') return;
    const notifList = document.getElementById('notifModalOverlay');
    const ticketModal = document.getElementById('ticketModalOverlay');
    if (notifList && notifList.classList.contains('active')) { closeNotificationsModal(); return; }
    if (ticketModal && ticketModal.classList.contains('active')) { closeTicketModal(); }
});

// ========== INIT ==========
loadTickets();
setInterval(loadTickets, 30000);

// ========== МОЛЕКУЛЯРНЫЙ ФОН ==========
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