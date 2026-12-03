<?php
session_start();
if (empty($_SESSION['panel_user'])) { header('Location: login'); exit; }
require_once __DIR__ . '/../includes/db.php';
$user = $_SESSION['panel_user'];

// ===== Уведомления =====
$notifications = [];
$unreadCount = 0;
$stmt = $pdo->prepare("SELECT id, title, message, created_at, is_read FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 5");
$stmt->execute([$user['id']]);
$notifications = $stmt->fetchAll();
$stmt = $pdo->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0");
$stmt->execute([$user['id']]);
$unreadCount = $stmt->fetchColumn();

$housingVisible = 0;
$stmt = $pdo->query("SELECT housing_visible FROM panel_settings WHERE id = 1");
if ($stmt) {
    $row = $stmt->fetch();
    $housingVisible = $row['housing_visible'] ?? 0;
}

$orders = $pdo->prepare("SELECT * FROM panel_projects WHERE assigned_user_id = ? AND status = 'in_progress' ORDER BY created_at DESC");
$orders->execute([$user['id']]);
$orders = $orders->fetchAll();
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>Мои заказы | Esten Panel</title>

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
            --bg: #050810;
            --text: #e8f0fa;
            --muted: #7a8ba3;
            --muted-soft: #5a6a80;
            --accent: #5eead4;
            --accent-2: #7c5ce0;
            --accent-3: #3b82f6;
            --border: rgba(255,255,255,0.08);
            --border-hover: rgba(94,234,212,0.35);
            --glass: rgba(255,255,255,0.025);
            --glass-hover: rgba(255,255,255,0.05);
            --error: #ff6b6b;
            --warning: #ffc107;
            --success: #4ade80;
        }

        html { scroll-behavior: smooth; }

        body {
            font-family: 'Inter', sans-serif;
            background: var(--bg);
            color: var(--text);
            min-height: 100vh;
            overflow-x: hidden;
            line-height: 1.5;
            -webkit-font-smoothing: antialiased;
            padding-top: 80px;
        }

        body::before {
            content: '';
            position: fixed;
            inset: 0;
            background:
                radial-gradient(ellipse 80% 50% at 50% -10%, rgba(94,234,212,0.12), transparent 60%),
                radial-gradient(ellipse 60% 40% at 80% 100%, rgba(124,92,224,0.10), transparent 60%),
                radial-gradient(ellipse 60% 40% at 10% 90%, rgba(59,130,246,0.08), transparent 60%);
            pointer-events: none;
            z-index: 0;
        }

        body::after {
            content: '';
            position: fixed;
            inset: 0;
            background-image:
                linear-gradient(rgba(255,255,255,0.02) 1px, transparent 1px),
                linear-gradient(90deg, rgba(255,255,255,0.02) 1px, transparent 1px);
            background-size: 60px 60px;
            mask-image: radial-gradient(ellipse 100% 80% at 50% 0%, black 30%, transparent 80%);
            -webkit-mask-image: radial-gradient(ellipse 100% 80% at 50% 0%, black 30%, transparent 80%);
            pointer-events: none;
            z-index: 0;
        }

        #molecularCanvas {
            position: fixed;
            inset: 0;
            z-index: 0;
            pointer-events: none;
            opacity: 0.35;
        }

        /* HEADER */
        .site-header {
            position: fixed;
            top: 0; left: 0; right: 0;
            z-index: 100;
            padding: 0.9rem 2rem;
            background: rgba(5,8,16,0.72);
            backdrop-filter: blur(24px);
            -webkit-backdrop-filter: blur(24px);
            border-bottom: 1px solid var(--border);
        }

        .header-inner {
            max-width: 1400px;
            margin: 0 auto;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 2rem;
        }

        .logo {
            display: flex;
            align-items: center;
            text-decoration: none;
            transition: opacity 0.25s, transform 0.25s;
            flex-shrink: 0;
        }
        .logo:hover { opacity: 0.9; transform: translateY(-1px); }
        .logo svg {
            display: block;
            height: 38px;
            width: auto;
            filter: drop-shadow(0 2px 10px rgba(94,234,212,0.25));
            transition: filter 0.3s;
        }
        .logo:hover svg { filter: drop-shadow(0 4px 16px rgba(94,234,212,0.5)); }

        .header-nav {
            display: flex;
            align-items: center;
            gap: 0.4rem;
            flex-wrap: wrap;
        }

        .header-nav a {
            color: var(--muted);
            text-decoration: none;
            font-size: 0.85rem;
            font-weight: 500;
            padding: 0.55rem 1rem;
            border-radius: 10px;
            transition: all 0.2s;
            white-space: nowrap;
        }
        .header-nav a:hover { color: var(--text); background: var(--glass-hover); }
        .header-nav a.active { color: var(--accent); background: rgba(94,234,212,0.1); font-weight: 600; }

        .header-nav a.admin-link {
            color: var(--warning);
            border: 1px solid rgba(255,193,7,0.3);
            background: rgba(255,193,7,0.06);
        }
        .header-nav a.admin-link:hover {
            background: rgba(255,193,7,0.14);
            border-color: rgba(255,193,7,0.6);
            color: var(--warning);
        }

        .header-nav a.logout-nav {
            color: var(--error);
            border: 1px solid rgba(255,107,107,0.25);
            background: rgba(255,107,107,0.05);
            margin-left: 0.5rem;
        }
        .header-nav a.logout-nav:hover {
            background: rgba(255,107,107,0.15);
            border-color: rgba(255,107,107,0.5);
            color: #fff;
        }

        /* HEADER BELL */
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
        .orders-wrapper {
            position: relative;
            z-index: 1;
            max-width: 1200px;
            margin: 0 auto;
            padding: 2rem 2rem 6rem;
        }

        .orders-hero {
            display: flex;
            align-items: flex-end;
            justify-content: space-between;
            gap: 1.5rem;
            flex-wrap: wrap;
            margin-bottom: 2.5rem;
        }

        .orders-hero h1 {
            font-family: 'Playfair Display', serif;
            font-size: clamp(2rem, 4vw, 3rem);
            font-weight: 500;
            line-height: 1.1;
            letter-spacing: -0.02em;
            margin-bottom: 0.5rem;
        }

        .orders-hero h1 .gradient-text {
            background: linear-gradient(120deg, #ffffff 0%, #c8fff0 30%, var(--accent) 55%, var(--accent-3) 80%, var(--accent-2) 100%);
            -webkit-background-clip: text;
            background-clip: text;
            -webkit-text-fill-color: transparent;
            background-size: 200% 200%;
            animation: gradientShift 8s ease infinite;
        }

        .orders-hero p { color: var(--muted); font-size: 0.95rem; }

        @keyframes gradientShift {
            0%, 100% { background-position: 0% 50%; }
            50% { background-position: 100% 50%; }
        }

        .orders-counter {
            display: inline-flex;
            align-items: center;
            gap: 0.8rem;
            padding: 0.8rem 1.4rem;
            background: var(--glass);
            border: 1px solid var(--border);
            border-radius: 14px;
            backdrop-filter: blur(10px);
        }
        .orders-counter-label {
            color: var(--muted-soft);
            font-size: 0.72rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            font-weight: 500;
        }
        .orders-counter-value {
            font-family: 'Playfair Display', serif;
            font-size: 1.4rem;
            font-weight: 600;
            color: var(--accent);
            line-height: 1;
        }

        .orders-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(360px, 1fr));
            gap: 1.5rem;
        }

        .order-card {
            position: relative;
            background: linear-gradient(160deg, rgba(10,18,36,0.75), rgba(5,8,16,0.75));
            backdrop-filter: blur(24px);
            -webkit-backdrop-filter: blur(24px);
            border: 1px solid rgba(94,234,212,0.15);
            border-radius: 24px;
            overflow: hidden;
            transition: all 0.35s cubic-bezier(0.4, 0, 0.2, 1);
            box-shadow: 0 24px 60px rgba(0,0,0,0.5), 0 0 60px rgba(94,234,212,0.05);
            display: flex;
            flex-direction: column;
        }
        .order-card::before {
            content: '';
            position: absolute;
            top: 0; left: 0; right: 0;
            height: 1px;
            background: linear-gradient(90deg, transparent, rgba(94,234,212,0.5), transparent);
            z-index: 2;
        }
        .order-card:hover {
            transform: translateY(-6px);
            border-color: var(--border-hover);
            box-shadow: 0 28px 70px rgba(0,0,0,0.6), 0 0 0 1px rgba(94,234,212,0.2), 0 0 50px rgba(94,234,212,0.12);
        }

        .order-header {
            display: flex;
            align-items: center;
            gap: 1rem;
            padding: 1.5rem 1.5rem 1rem;
        }

        .order-icon {
            width: 52px;
            height: 52px;
            border-radius: 14px;
            background: linear-gradient(135deg, rgba(94,234,212,0.15), rgba(59,130,246,0.1));
            border: 1px solid rgba(94,234,212,0.3);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.5rem;
            flex-shrink: 0;
            box-shadow: 0 0 20px rgba(94,234,212,0.15);
        }

        .order-header-info { flex: 1; min-width: 0; }

        .order-title {
            font-family: 'Playfair Display', serif;
            font-size: 1.25rem;
            font-weight: 500;
            color: var(--text);
            line-height: 1.25;
            word-break: break-word;
            margin-bottom: 0.3rem;
        }

        .order-status {
            display: inline-flex;
            align-items: center;
            gap: 0.35rem;
            padding: 0.2rem 0.7rem;
            border-radius: 999px;
            font-size: 0.68rem;
            font-weight: 600;
            letter-spacing: 0.5px;
            text-transform: uppercase;
            background: rgba(94,234,212,0.12);
            color: var(--accent);
            border: 1px solid rgba(94,234,212,0.35);
        }
        .order-status::before {
            content: '';
            width: 6px;
            height: 6px;
            border-radius: 50%;
            background: var(--accent);
            box-shadow: 0 0 8px var(--accent);
            animation: statusPulse 2s ease-in-out infinite;
        }
        @keyframes statusPulse {
            0%, 100% { opacity: 1; transform: scale(1); }
            50% { opacity: 0.5; transform: scale(0.8); }
        }

        .order-body {
            padding: 0 1.5rem 1.5rem;
            flex: 1;
            display: flex;
            flex-direction: column;
        }

        .order-description {
            color: var(--muted);
            font-size: 0.88rem;
            line-height: 1.65;
            margin-bottom: 1.2rem;
            flex: 1;
            display: -webkit-box;
            -webkit-line-clamp: 5;
            -webkit-box-orient: vertical;
            overflow: hidden;
        }

        .order-date {
            display: inline-flex;
            align-items: center;
            gap: 0.4rem;
            color: var(--muted-soft);
            font-size: 0.75rem;
            margin-bottom: 1.2rem;
        }
        .order-date svg { width: 14px; height: 14px; }

        .order-download-btn {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 0.6rem;
            width: 100%;
            padding: 0.9rem 1.5rem;
            background: linear-gradient(135deg, var(--accent) 0%, #4ad4be 100%);
            color: #041418;
            border: none;
            border-radius: 14px;
            font-family: 'Inter', sans-serif;
            font-size: 0.88rem;
            font-weight: 600;
            letter-spacing: 0.3px;
            text-decoration: none;
            cursor: pointer;
            transition: all 0.25s cubic-bezier(0.4, 0, 0.2, 1);
            box-shadow: 0 8px 24px rgba(94,234,212,0.35), inset 0 1px 0 rgba(255,255,255,0.4);
            position: relative;
            overflow: hidden;
        }
        .order-download-btn::before {
            content: '';
            position: absolute;
            inset: 0;
            background: linear-gradient(135deg, transparent, rgba(255,255,255,0.25), transparent);
            transform: translateX(-100%);
            transition: transform 0.6s;
        }
        .order-download-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 14px 36px rgba(94,234,212,0.5), inset 0 1px 0 rgba(255,255,255,0.5);
            filter: brightness(1.08);
        }
        .order-download-btn:hover::before { transform: translateX(100%); }
        .order-download-btn svg { width: 16px; height: 16px; }

        .order-no-file {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 0.5rem;
            width: 100%;
            padding: 0.85rem 1.5rem;
            background: rgba(255,255,255,0.03);
            border: 1px dashed rgba(255,255,255,0.12);
            border-radius: 14px;
            color: var(--muted-soft);
            font-size: 0.82rem;
            font-weight: 500;
        }
        .order-no-file svg { width: 16px; height: 16px; }

        .empty-state {
            text-align: center;
            padding: 5rem 2rem;
            background: var(--glass);
            border: 1px dashed var(--border);
            border-radius: 24px;
            backdrop-filter: blur(20px);
            max-width: 560px;
            margin: 2rem auto;
        }
        .empty-icon-wrapper {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 90px;
            height: 90px;
            border-radius: 50%;
            background: linear-gradient(135deg, rgba(94,234,212,0.1), rgba(59,130,246,0.05));
            border: 1px solid rgba(94,234,212,0.2);
            font-size: 2.5rem;
            margin-bottom: 1.5rem;
            box-shadow: 0 0 40px rgba(94,234,212,0.1);
            animation: emptyFloat 3s ease-in-out infinite;
        }
        @keyframes emptyFloat {
            0%, 100% { transform: translateY(0); }
            50% { transform: translateY(-8px); }
        }
        .empty-title {
            font-family: 'Playfair Display', serif;
            font-size: 1.5rem;
            font-weight: 500;
            color: var(--text);
            margin-bottom: 0.6rem;
        }
        .empty-text {
            color: var(--muted);
            font-size: 0.92rem;
            line-height: 1.6;
            margin-bottom: 1.8rem;
            max-width: 400px;
            margin-left: auto;
            margin-right: auto;
        }
        .empty-cta {
            display: inline-flex;
            align-items: center;
            gap: 0.6rem;
            padding: 0.85rem 1.8rem;
            background: var(--glass);
            color: var(--text);
            border: 1px solid var(--border);
            border-radius: 14px;
            text-decoration: none;
            font-size: 0.88rem;
            font-weight: 500;
            backdrop-filter: blur(10px);
            transition: all 0.25s cubic-bezier(0.4, 0, 0.2, 1);
        }
        .empty-cta:hover {
            background: var(--glass-hover);
            border-color: rgba(94,234,212,0.35);
            color: var(--accent);
            transform: translateY(-2px);
        }
        .empty-cta svg { width: 16px; height: 16px; }

        /* NOTIFICATIONS MODAL */
        .notif-modal-overlay {
            display: none; position: fixed; inset: 0; z-index: 1100;
            background: rgba(0,0,0,0.75); backdrop-filter: blur(8px); -webkit-backdrop-filter: blur(8px);
            align-items: center; justify-content: center; padding: 20px;
        }
        .notif-modal-overlay.active { display: flex; animation: fadeIn 0.25s ease; }
        @keyframes fadeIn { from { opacity: 0; } to { opacity: 1; } }
        .notif-modal {
            background: linear-gradient(160deg, rgba(10,18,36,0.98), rgba(5,8,16,0.98));
            backdrop-filter: blur(24px); border: 1px solid rgba(94,234,212,0.2);
            border-radius: 24px; box-shadow: 0 32px 80px rgba(0,0,0,0.7), 0 0 40px rgba(94,234,212,0.08);
            max-width: 420px; width: 100%; height: 70vh; max-height: 620px;
            display: flex; flex-direction: column; overflow: hidden;
            animation: modalIn 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        }
        @keyframes modalIn {
            from { opacity: 0; transform: translateY(24px) scale(0.96); }
            to { opacity: 1; transform: translateY(0) scale(1); }
        }
        .notif-modal-header {
            padding: 1.2rem 1.5rem; border-bottom: 1px solid var(--border);
            display: flex; justify-content: space-between; align-items: center; flex-shrink: 0;
        }
        .notif-modal-header h3 {
            font-family: 'Playfair Display', serif; font-size: 1.25rem; font-weight: 500;
            color: var(--accent); display: flex; align-items: center; gap: 0.6rem; margin: 0;
        }
        .notif-modal-header h3::before {
            content: ''; width: 3px; height: 1rem;
            background: linear-gradient(180deg, var(--accent), var(--accent-3));
            border-radius: 2px; box-shadow: 0 0 10px rgba(94,234,212,0.6);
        }
        .notif-modal-header button {
            background: var(--glass); border: 1px solid var(--border); color: var(--muted);
            width: 32px; height: 32px; border-radius: 50%; font-size: 1.3rem; line-height: 1;
            cursor: pointer; display: flex; align-items: center; justify-content: center; transition: all 0.2s;
        }
        .notif-modal-header button:hover { color: #fff; background: var(--glass-hover); }
        .notif-modal-body {
            flex: 1; overflow-y: auto; padding: 1rem;
            display: flex; flex-direction: column; gap: 0.6rem;
        }
        .notif-modal-body::-webkit-scrollbar { width: 6px; }
        .notif-modal-body::-webkit-scrollbar-track { background: transparent; }
        .notif-modal-body::-webkit-scrollbar-thumb { background: rgba(94,234,212,0.25); border-radius: 3px; }
        .notif-modal-body::-webkit-scrollbar-thumb:hover { background: rgba(94,234,212,0.45); }
        .notif-item {
            background: var(--glass); border: 1px solid var(--border);
            border-radius: 14px; padding: 0.9rem 1rem; cursor: pointer;
            transition: all 0.2s; position: relative;
        }
        .notif-item.read { opacity: 0.55; }
        .notif-item:hover { background: rgba(94,234,212,0.05); border-color: rgba(94,234,212,0.25); transform: translateX(3px); }
        .notif-item::before {
            content: ''; position: absolute; left: 0; top: 12px; bottom: 12px; width: 3px;
            background: var(--accent); border-radius: 0 2px 2px 0; opacity: 0; transition: opacity 0.2s;
        }
        .notif-item:not(.read)::before { opacity: 1; }
        .notif-title { color: var(--accent); font-weight: 600; font-size: 0.88rem; margin-bottom: 0.3rem; padding-left: 0.5rem; }
        .notif-message { color: var(--muted); font-size: 0.82rem; line-height: 1.5; margin-bottom: 0.4rem; padding-left: 0.5rem; }
        .notif-date { color: var(--muted-soft); font-size: 0.72rem; text-align: right; }
        .notif-empty { text-align: center; padding: 3rem 1rem; color: var(--muted-soft); }
        .notif-empty-icon { font-size: 2.5rem; margin-bottom: 0.8rem; opacity: 0.5; }

        /* MOBILE */
        .mobile-topbar, .mobile-overlay, .mobile-nav-panel { display: none; }

        @media (max-width: 900px) {
            .header-nav a:not(.active):not(.admin-link):not(.logout-nav) { display: none; }
        }
        @media (max-width: 768px) {
            body { padding-top: 70px; }
            .site-header { padding: 0.7rem 1rem; }
            .header-nav { gap: 0.2rem; }
            .header-nav a { padding: 0.45rem 0.7rem; font-size: 0.78rem; }
            .header-nav a:not(.active):not(.admin-link):not(.logout-nav) { display: none; }
            .logo svg { height: 32px; }

            .header-bell { width: 36px; height: 36px; border-radius: 10px; }
            .header-bell svg { width: 18px; height: 18px; }
            .header-bell .badge { width: 18px; height: 18px; font-size: 0.65rem; }
            .notif-modal { max-width: 100%; height: 80vh; border-radius: 20px; }

            .orders-wrapper { padding: 1.5rem 1.2rem 4rem; }
            .orders-hero { margin-bottom: 1.5rem; }
            .orders-hero h1 { font-size: 1.8rem; }
            .orders-grid { grid-template-columns: 1fr; gap: 1rem; }
            .order-header { padding: 1.2rem 1.2rem 0.8rem; }
            .order-icon { width: 46px; height: 46px; font-size: 1.3rem; }
            .order-title { font-size: 1.1rem; }
            .order-body { padding: 0 1.2rem 1.2rem; }
            .empty-state { padding: 3.5rem 1.5rem; }
            .empty-icon-wrapper { width: 76px; height: 76px; font-size: 2rem; }
            .empty-title { font-size: 1.25rem; }
        }
        @media (max-width: 420px) {
            .orders-counter { padding: 0.6rem 1rem; }
            .orders-counter-value { font-size: 1.2rem; }
        }

        /* --- НОВЫЕ СТИЛИ ДЛЯ ВИДЕОПЛЕЕРА --- */
        .custom-video-container { position: relative; width: 100%; border-radius: 16px; overflow: hidden; background: #000; border: 1px solid var(--border); box-shadow: 0 10px 30px rgba(0,0,0,0.5); margin-bottom: 1.2rem; aspect-ratio: 16 / 9; cursor: pointer; }
        .custom-video-container video { width: 100%; height: 100%; object-fit: contain; display: block; }
        .custom-video-overlay { position: absolute; inset: 0; background: rgba(5,8,16,0.3); display: flex; align-items: center; justify-content: center; transition: opacity 0.3s; pointer-events: none; }
        .custom-video-overlay.hidden { opacity: 0; }
        .big-play-btn { width: 60px; height: 60px; border-radius: 50%; background: rgba(94,234,212,0.9); border: none; display: flex; align-items: center; justify-content: center; box-shadow: 0 0 30px rgba(94,234,212,0.5); transition: transform 0.2s; pointer-events: auto; cursor: pointer; }
        .custom-video-container:hover .big-play-btn { transform: scale(1.1); }
        .big-play-btn svg { width: 26px; height: 26px; fill: #041418; margin-left: 4px; }
        .video-controls { position: absolute; bottom: 0; left: 0; right: 0; background: linear-gradient(to top, rgba(5,8,16,0.95), transparent); padding: 20px 15px 10px; display: flex; align-items: center; gap: 10px; opacity: 0; transition: opacity 0.3s; pointer-events: auto; }
        .custom-video-container:hover .video-controls, .custom-video-container.paused .video-controls { opacity: 1; }
        .video-progress-bar { flex: 1; height: 5px; background: rgba(255,255,255,0.2); border-radius: 3px; cursor: pointer; position: relative; }
        .video-progress-fill { height: 100%; background: var(--accent); border-radius: 3px; width: 0%; box-shadow: 0 0 10px var(--accent); }
        .video-time { color: #fff; font-size: 0.7rem; font-family: monospace; }
    </style>
</head>
<body>
<canvas id="molecularCanvas"></canvas>

<!-- ===== HEADER ===== -->
<header class="site-header">
    <div class="header-inner">
        <a href="/" class="logo" aria-label="Estén">
            <svg viewBox="0 0 400 110" xmlns="http://www.w3.org/2000/svg" role="img" aria-label="Estén">
                <defs>
                    <linearGradient id="logoGrad" x1="0%" y1="0%" x2="100%" y2="100%">
                        <stop offset="0%" stop-color="#ffffff"/>
                        <stop offset="45%" stop-color="#a8ffee"/>
                        <stop offset="75%" stop-color="#5eead4"/>
                        <stop offset="100%" stop-color="#3b82f6"/>
                    </linearGradient>
                    <linearGradient id="lineGrad" x1="0%" y1="0%" x2="100%" y2="0%">
                        <stop offset="0%" stop-color="#5eead4" stop-opacity="0"/>
                        <stop offset="50%" stop-color="#5eead4" stop-opacity="0.9"/>
                        <stop offset="100%" stop-color="#3b82f6" stop-opacity="0"/>
                    </linearGradient>
                    <linearGradient id="sideGrad" x1="0%" y1="0%" x2="100%" y2="0%">
                        <stop offset="0%" stop-color="#5eead4" stop-opacity="0"/>
                        <stop offset="100%" stop-color="#5eead4" stop-opacity="0.6"/>
                    </linearGradient>
                    <filter id="glow" x="-50%" y="-50%" width="200%" height="200%">
                        <feGaussianBlur stdDeviation="2.5" result="blur"/>
                        <feMerge><feMergeNode in="blur"/><feMergeNode in="SourceGraphic"/></feMerge>
                    </filter>
                </defs>
                <circle cx="55" cy="30" r="2" fill="#5eead4" opacity="0.7">
                    <animate attributeName="opacity" values="0.3;1;0.3" dur="3s" repeatCount="indefinite"/>
                </circle>
                <circle cx="345" cy="30" r="2" fill="#5eead4" opacity="0.7">
                    <animate attributeName="opacity" values="1;0.3;1" dur="3s" repeatCount="indefinite"/>
                </circle>
                <line x1="20" y1="55" x2="70" y2="55" stroke="url(#sideGrad)" stroke-width="1" />
                <line x1="330" y1="55" x2="380" y2="55" stroke="url(#sideGrad)" stroke-width="1" transform="scale(-1,1) translate(-400,0)" />
                <text x="200" y="68" text-anchor="middle"
                      font-family="'Playfair Display', Georgia, serif"
                      font-size="52" font-weight="600" font-style="italic" letter-spacing="1"
                      fill="url(#logoGrad)" filter="url(#glow)">Estén</text>
                <rect x="80" y="82" width="240" height="1.5" rx="0.75" fill="url(#lineGrad)"/>
                <circle cx="200" cy="94" r="2.5" fill="#5eead4" filter="url(#glow)">
                    <animate attributeName="r" values="2;3.5;2" dur="2.5s" repeatCount="indefinite"/>
                    <animate attributeName="opacity" values="0.6;1;0.6" dur="2.5s" repeatCount="indefinite"/>
                </circle>
            </svg>
        </a>

        <nav class="header-nav">
            <a href="dashboard">Главная</a>
            <?php if (!empty($user['can_create_projects'])): ?>
                <a href="my_projects">Мои проекты</a>
            <?php endif; ?>
            <a href="my_orders" class="active">Мои заказы</a>
            <a href="public_files">Файлы</a>
            <?php if ($housingVisible): ?>
                <a href="housing">Недвижимость</a>
            <?php endif; ?>
            <?php if (!empty($user['is_admin'])): ?>
                <a href="admin_projects" class="admin-link">⚙ Админ-панель</a>
            <?php endif; ?>

            <div class="header-bell" onclick="openNotificationsModal()" title="Уведомления">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"></path>
                    <path d="M13.73 21a2 2 0 0 1-3.46 0"></path>
                </svg>
                <?php if ($unreadCount > 0): ?>
                    <span class="badge"><?= $unreadCount ?></span>
                <?php endif; ?>
            </div>

            <a href="logout" class="logout-nav">Выход</a>
        </nav>
    </div>
</header>

<!-- ===== MAIN ===== -->
<div class="orders-wrapper">
    <div class="orders-hero">
        <div>
            <h1><span class="gradient-text">Мои заказы</span></h1>
            <p>Активные проекты, назначенные вам администрацией</p>
        </div>
        <?php if (!empty($orders)): ?>
            <div class="orders-counter">
                <span class="orders-counter-label">Активных</span>
                <span class="orders-counter-value"><?= count($orders) ?></span>
            </div>
        <?php endif; ?>
    </div>

    <?php if (empty($orders)): ?>
        <div class="empty-state">
            <div class="empty-icon-wrapper">🏗️</div>
            <div class="empty-title">Заказов пока нет</div>
            <p class="empty-text">
                Когда администрация назначит вам проект, он появится здесь с материалами и описанием.
            </p>
            <a href="dashboard" class="empty-cta">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                    <line x1="19" y1="12" x2="5" y2="12"/>
                    <polyline points="12 19 5 12 12 5"/>
                </svg>
                Вернуться в панель
            </a>
        </div>
    <?php else: ?>
        <div class="orders-grid">
            <?php foreach ($orders as $order): ?>
                <div class="order-card">
                    <!-- ДОБАВЛЕН БЛОК ВИДЕО (если есть видео) -->
                    <?php if (!empty($order['video_path'])): ?>
                        <div style="padding: 1.2rem 1.2rem 0;">
                            <div class="custom-video-container paused">
                                <video src="/uploads/<?= htmlspecialchars($order['video_path']) ?>" preload="metadata"></video>
                                <div class="custom-video-overlay">
                                    <button class="big-play-btn" type="button"><svg viewBox="0 0 24 24"><path d="M8 5v14l11-7z"/></svg></button>
                                </div>
                                <div class="video-controls">
                                    <div class="video-progress-bar"><div class="video-progress-fill"></div></div>
                                    <div class="video-time">0:00 / 0:00</div>
                                </div>
                            </div>
                        </div>
                    <?php endif; ?>

                    <div class="order-header">
                        <div class="order-icon">🏗️</div>
                        <div class="order-header-info">
                            <h3 class="order-title"><?= htmlspecialchars($order['title']) ?></h3>
                            <span class="order-status">В работе</span>
                        </div>
                    </div>

                    <div class="order-body">
                        <p class="order-description"><?= nl2br(htmlspecialchars($order['description'])) ?></p>

                        <?php if (!empty($order['created_at'])): ?>
                            <div class="order-date">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                    <rect x="3" y="4" width="18" height="18" rx="2" ry="2"/>
                                    <line x1="16" y1="2" x2="16" y2="6"/>
                                    <line x1="8" y1="2" x2="8" y2="6"/>
                                    <line x1="3" y1="10" x2="21" y2="10"/>
                                </svg>
                                <?= date('d.m.Y H:i', strtotime($order['created_at'])) ?>
                            </div>
                        <?php endif; ?>

                        <?php if ($order['extra_file_path'] && $order['unique_code']): ?>
                            <a href="download?code=<?= $order['unique_code'] ?>" class="order-download-btn">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/>
                                    <polyline points="7 10 12 15 17 10"/>
                                    <line x1="12" y1="15" x2="12" y2="3"/>
                                </svg>
                                Скачать материалы
                            </a>
                        <?php else: ?>
                            <div class="order-no-file">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                    <circle cx="12" cy="12" r="10"/>
                                    <line x1="12" y1="8" x2="12" y2="12"/>
                                    <line x1="12" y1="16" x2="12.01" y2="16"/>
                                </svg>
                                Файлы ещё не прикреплены
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<!-- ===== NOTIFICATIONS MODAL ===== -->
<div class="notif-modal-overlay" id="notifModalOverlay">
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
document.getElementById('notifModalOverlay').addEventListener('click', function(e) {
    if (e.target === this) closeNotificationsModal();
});

function markNotificationRead(notifId) {
    const notifItem = document.querySelector(`.notif-item[onclick*="${notifId}"]`);
    if (!notifItem || notifItem.classList.contains('read')) return;
    fetch('mark_notification_read.php?id=' + notifId).then(() => {
        document.querySelectorAll('.header-bell .badge').forEach(badge => {
            let count = parseInt(badge.textContent) - 1;
            if (count > 0) badge.textContent = count;
            else badge.style.display = 'none';
        });
        notifItem.classList.add('read');
    });
}

function updateNotifications() {
    fetch('ajax_notifications.php').then(r => r.json()).then(data => {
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

document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
        const notifModal = document.getElementById('notifModalOverlay');
        if (notifModal && notifModal.classList.contains('active')) closeNotificationsModal();
    }
});

// ========================================
// КАСТОМНЫЙ ВИДЕОПЛЕЕР (ДОБАВЛЕНО)
// ========================================
document.querySelectorAll('.custom-video-container').forEach(container => {
    const video = container.querySelector('video');
    const overlay = container.querySelector('.custom-video-overlay');
    const fill = container.querySelector('.video-progress-fill');
    const timeDisplay = container.querySelector('.video-time');
    const playBtn = container.querySelector('.big-play-btn');

    const togglePlay = (e) => {
        if(e.target.closest('.video-controls') && !e.target.closest('.video-progress-bar')) return;
        if (video.paused) { video.play(); overlay.classList.add('hidden'); container.classList.remove('paused'); }
        else { video.pause(); overlay.classList.remove('hidden'); container.classList.add('paused'); }
    };
    container.addEventListener('click', togglePlay);
    playBtn.addEventListener('click', togglePlay);

    video.addEventListener('timeupdate', () => {
        if (!video.duration) return;
        fill.style.width = (video.currentTime / video.duration) * 100 + '%';
        const curM = Math.floor(video.currentTime / 60), curS = Math.floor(video.currentTime % 60);
        const durM = Math.floor(video.duration / 60), durS = Math.floor(video.duration % 60);
        timeDisplay.textContent = `${curM}:${curS.toString().padStart(2, '0')} / ${durM}:${durS.toString().padStart(2, '0')}`;
    });

    video.addEventListener('ended', () => { overlay.classList.remove('hidden'); container.classList.add('paused'); });

    container.querySelector('.video-progress-bar').addEventListener('click', (e) => {
        e.stopPropagation();
        const rect = e.currentTarget.getBoundingClientRect();
        video.currentTime = ((e.clientX - rect.left) / rect.width) * video.duration;
    });
});

// ========================================
// Молекулярный фон
// ========================================
const canvas = document.getElementById('molecularCanvas');
const ctx = canvas.getContext('2d');
let width, height, particles = [];
const PARTICLE_COUNT = 60, CONNECTION_DIST = 130;

function resizeCanvas() {
    width = window.innerWidth;
    height = window.innerHeight;
    canvas.width = width;
    canvas.height = height;
    initParticles();
}
window.addEventListener('resize', resizeCanvas);
resizeCanvas();

function initParticles() {
    particles = [];
    for (let i = 0; i < PARTICLE_COUNT; i++) {
        particles.push({
            x: Math.random() * width,
            y: Math.random() * height,
            vx: (Math.random() - 0.5) * 0.3,
            vy: (Math.random() - 0.5) * 0.3,
            radius: Math.random() * 2 + 1
        });
    }
}

function animate() {
    ctx.clearRect(0, 0, width, height);
    for (let p of particles) {
        p.x += p.vx;
        p.y += p.vy;
        if (p.x < 0) p.x = width;
        if (p.x > width) p.x = 0;
        if (p.y < 0) p.y = height;
        if (p.y > height) p.y = 0;
    }
    for (let i = 0; i < particles.length; i++) {
        for (let j = i + 1; j < particles.length; j++) {
            const a = particles[i], b = particles[j];
            const dx = a.x - b.x, dy = a.y - b.y;
            const dist = Math.sqrt(dx * dx + dy * dy);
            if (dist < CONNECTION_DIST) {
                const opacity = 1 - dist / CONNECTION_DIST;
                ctx.beginPath();
                ctx.moveTo(a.x, a.y);
                ctx.lineTo(b.x, b.y);
                ctx.strokeStyle = `rgba(94, 234, 212, ${opacity * 0.25})`;
                ctx.lineWidth = 0.8;
                ctx.stroke();
            }
        }
    }
    for (let p of particles) {
        ctx.beginPath();
        ctx.arc(p.x, p.y, p.radius, 0, Math.PI * 2);
        ctx.fillStyle = 'rgba(94, 234, 212, 0.7)';
        ctx.fill();
    }
    requestAnimationFrame(animate);
}
animate();
</script>
<script src="assets/support-widget.js"></script>
</body>
</html>