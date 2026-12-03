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

$files = $pdo->query("SELECT * FROM panel_public_files ORDER BY created_at DESC")->fetchAll();

function isImageByPath($path) {
    $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
    return in_array($ext, ['jpg','jpeg','png','gif','webp']);
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>Общие файлы | Esten Panel</title>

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
        .files-wrapper {
            position: relative;
            z-index: 1;
            max-width: 1200px;
            margin: 0 auto;
            padding: 2rem 2rem 6rem;
        }

        .files-hero {
            display: flex;
            align-items: flex-end;
            justify-content: space-between;
            gap: 1.5rem;
            flex-wrap: wrap;
            margin-bottom: 2.5rem;
        }

        .files-hero h1 {
            font-family: 'Playfair Display', serif;
            font-size: clamp(2rem, 4vw, 3rem);
            font-weight: 500;
            line-height: 1.1;
            letter-spacing: -0.02em;
            margin-bottom: 0.5rem;
        }

        .files-hero h1 .gradient-text {
            background: linear-gradient(120deg, #ffffff 0%, #c8fff0 30%, var(--accent) 55%, var(--accent-3) 80%, var(--accent-2) 100%);
            -webkit-background-clip: text;
            background-clip: text;
            -webkit-text-fill-color: transparent;
            background-size: 200% 200%;
            animation: gradientShift 8s ease infinite;
        }

        .files-hero p { color: var(--muted); font-size: 0.95rem; }

        @keyframes gradientShift {
            0%, 100% { background-position: 0% 50%; }
            50% { background-position: 100% 50%; }
        }

        .files-counter {
            display: inline-flex;
            align-items: center;
            gap: 0.8rem;
            padding: 0.8rem 1.4rem;
            background: var(--glass);
            border: 1px solid var(--border);
            border-radius: 14px;
            backdrop-filter: blur(10px);
        }
        .files-counter-label {
            color: var(--muted-soft);
            font-size: 0.72rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            font-weight: 500;
        }
        .files-counter-value {
            font-family: 'Playfair Display', serif;
            font-size: 1.4rem;
            font-weight: 600;
            color: var(--accent);
            line-height: 1;
        }

        /* FILES GRID */
        .files-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(340px, 1fr));
            gap: 1.5rem;
        }

        .file-card {
            position: relative;
            background: var(--glass);
            backdrop-filter: blur(20px);
            border: 1px solid var(--border);
            border-radius: 22px;
            overflow: hidden;
            transition: all 0.35s cubic-bezier(0.4, 0, 0.2, 1);
            box-shadow: 0 12px 30px rgba(0,0,0,0.3);
            cursor: pointer;
            display: flex;
            flex-direction: column;
        }
        .file-card:hover {
            transform: translateY(-6px);
            border-color: var(--border-hover);
            box-shadow: 0 24px 50px rgba(0,0,0,0.5), 0 0 0 1px rgba(94,234,212,0.15), 0 0 40px rgba(94,234,212,0.08);
        }

        .file-preview-wrapper {
            position: relative;
            width: 100%;
            padding-top: 55%;
            overflow: hidden;
            background: rgba(0,0,0,0.3);
        }
        .file-preview-wrapper img {
            position: absolute;
            top: 0; left: 0;
            width: 100%;
            height: 100%;
            object-fit: cover;
            transition: transform 0.6s cubic-bezier(0.4, 0, 0.2, 1);
        }
        .file-card:hover .file-preview-wrapper img { transform: scale(1.05); }
        .file-preview-overlay {
            position: absolute;
            inset: 0;
            background: linear-gradient(to top, rgba(5,8,16,0.75) 0%, transparent 60%);
            pointer-events: none;
        }

        .file-extension-placeholder {
            position: absolute;
            inset: 0;
            display: flex;
            align-items: center;
            justify-content: center;
            background: linear-gradient(135deg, rgba(10,18,36,0.9), rgba(5,8,16,0.9));
            font-family: 'Playfair Display', serif;
            font-size: 2.5rem;
            font-weight: 700;
            letter-spacing: 3px;
            color: var(--accent);
            text-shadow: 0 0 30px rgba(94,234,212,0.4);
        }
        .file-extension-placeholder::before {
            content: '';
            position: absolute;
            inset: 20px;
            border: 2px dashed rgba(94,234,212,0.2);
            border-radius: 12px;
            pointer-events: none;
        }

        .file-type-badge {
            position: absolute;
            top: 12px; right: 12px;
            padding: 0.35rem 0.8rem;
            border-radius: 999px;
            font-size: 0.68rem;
            font-weight: 700;
            letter-spacing: 0.8px;
            text-transform: uppercase;
            background: rgba(94,234,212,0.15);
            color: var(--accent);
            border: 1px solid rgba(94,234,212,0.4);
            backdrop-filter: blur(10px);
            z-index: 2;
        }

        .file-body {
            padding: 1.4rem;
            display: flex;
            flex-direction: column;
            flex: 1;
        }

        .file-title {
            font-family: 'Playfair Display', serif;
            font-size: 1.15rem;
            font-weight: 500;
            color: var(--accent);
            margin-bottom: 0.5rem;
            line-height: 1.3;
            word-break: break-word;
        }

        .file-description {
            color: var(--muted);
            font-size: 0.85rem;
            line-height: 1.55;
            margin-bottom: 0.8rem;
            flex: 1;
            display: -webkit-box;
            -webkit-line-clamp: 3;
            -webkit-box-orient: vertical;
            overflow: hidden;
        }

        .file-original-name {
            display: flex;
            align-items: center;
            gap: 0.4rem;
            color: var(--muted-soft);
            font-size: 0.75rem;
            padding-top: 0.8rem;
            border-top: 1px solid var(--border);
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }
        .file-original-name svg {
            width: 14px;
            height: 14px;
            flex-shrink: 0;
            stroke: var(--muted-soft);
        }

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
            max-width: 400px;
            margin: 0 auto;
        }

        /* POST MODAL */
        .post-modal {
            display: none;
            position: fixed;
            inset: 0;
            z-index: 1000;
            background: rgba(0,0,0,0.85);
            backdrop-filter: blur(12px);
            -webkit-backdrop-filter: blur(12px);
            justify-content: center;
            align-items: flex-start;
            padding: 60px 20px 40px;
            overflow-y: auto;
        }
        .post-modal.active { display: flex; animation: fadeIn 0.25s ease; }
        @keyframes fadeIn { from { opacity: 0; } to { opacity: 1; } }

        .post-card {
            background: linear-gradient(160deg, rgba(10,18,36,0.98), rgba(5,8,16,0.98));
            border: 1px solid rgba(94,234,212,0.2);
            border-radius: 24px;
            box-shadow: 0 32px 80px rgba(0,0,0,0.7), 0 0 0 1px rgba(255,255,255,0.03) inset;
            max-width: 620px;
            width: 100%;
            margin: auto;
            position: relative;
            overflow: hidden;
            animation: modalIn 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        }
        @keyframes modalIn {
            from { opacity: 0; transform: translateY(24px) scale(0.96); }
            to { opacity: 1; transform: translateY(0) scale(1); }
        }
        .post-card img.post-image {
            width: 100%;
            max-height: 400px;
            object-fit: cover;
            display: block;
            background: rgba(0,0,0,0.4);
            border-bottom: 1px solid rgba(255,255,255,0.06);
        }
        .post-body { padding: 1.8rem 2rem 2rem; color: var(--text); }
        .post-body h3 {
            font-family: 'Playfair Display', serif;
            font-size: 1.5rem;
            font-weight: 500;
            color: var(--accent);
            margin: 0 0 0.8rem;
            line-height: 1.25;
            word-break: break-word;
        }
        .post-body p {
            color: var(--muted);
            font-size: 0.92rem;
            line-height: 1.6;
            margin: 0 0 1.2rem;
        }
        .post-date {
            display: inline-flex;
            align-items: center;
            gap: 0.4rem;
            font-size: 0.75rem;
            color: var(--muted-soft);
            padding: 0.35rem 0.85rem;
            background: var(--glass);
            border: 1px solid var(--border);
            border-radius: 999px;
            margin-bottom: 1.5rem;
        }
        .post-date svg { width: 14px; height: 14px; }

        .post-download {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0.6rem;
            width: 100%;
            padding: 0.95rem 2rem;
            background: linear-gradient(135deg, var(--accent) 0%, #4ad4be 100%);
            color: #041418;
            font-family: 'Inter', sans-serif;
            font-size: 0.92rem;
            font-weight: 600;
            letter-spacing: 0.3px;
            text-decoration: none;
            border-radius: 14px;
            border: none;
            cursor: pointer;
            box-shadow: 0 8px 24px rgba(94,234,212,0.35), inset 0 1px 0 rgba(255,255,255,0.4);
            transition: all 0.25s cubic-bezier(0.4, 0, 0.2, 1);
            position: relative;
            overflow: hidden;
        }
        .post-download::before {
            content: '';
            position: absolute;
            inset: 0;
            background: linear-gradient(135deg, transparent, rgba(255,255,255,0.25), transparent);
            transform: translateX(-100%);
            transition: transform 0.6s;
        }
        .post-download:hover {
            transform: translateY(-2px);
            box-shadow: 0 14px 36px rgba(94,234,212,0.5), inset 0 1px 0 rgba(255,255,255,0.5);
            filter: brightness(1.08);
        }
        .post-download:hover::before { transform: translateX(100%); }
        .post-download svg { width: 16px; height: 16px; }

        .post-close {
            position: absolute;
            right: 16px;
            top: 16px;
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: rgba(0,0,0,0.6);
            backdrop-filter: blur(10px);
            color: #fff;
            font-size: 1.5rem;
            border: 1px solid rgba(255,255,255,0.15);
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: all 0.25s;
            z-index: 5;
            line-height: 1;
        }
        .post-close:hover {
            background: rgba(255,255,255,0.15);
            transform: scale(1.08) rotate(90deg);
            border-color: var(--accent);
            color: var(--accent);
        }

        /* NOTIFICATIONS MODAL */
        .notif-modal-overlay {
            display: none; position: fixed; inset: 0; z-index: 1100;
            background: rgba(0,0,0,0.75); backdrop-filter: blur(8px); -webkit-backdrop-filter: blur(8px);
            align-items: center; justify-content: center; padding: 20px;
        }
        .notif-modal-overlay.active { display: flex; animation: fadeIn 0.25s ease; }
        .notif-modal {
            background: linear-gradient(160deg, rgba(10,18,36,0.98), rgba(5,8,16,0.98));
            backdrop-filter: blur(24px); border: 1px solid rgba(94,234,212,0.2);
            border-radius: 24px; box-shadow: 0 32px 80px rgba(0,0,0,0.7), 0 0 40px rgba(94,234,212,0.08);
            max-width: 420px; width: 100%; height: 70vh; max-height: 620px;
            display: flex; flex-direction: column; overflow: hidden;
            animation: modalIn 0.3s cubic-bezier(0.4, 0, 0.2, 1);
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

            .files-wrapper { padding: 1.5rem 1.2rem 4rem; }
            .files-hero { margin-bottom: 1.5rem; }
            .files-hero h1 { font-size: 1.8rem; }
            .files-grid { grid-template-columns: 1fr; gap: 1rem; }
            .file-body { padding: 1.2rem; }
            .file-title { font-size: 1.05rem; }
            .empty-state { padding: 3.5rem 1.5rem; }
            .empty-icon-wrapper { width: 76px; height: 76px; font-size: 2rem; }
            .empty-title { font-size: 1.25rem; }
            .post-modal { padding: 40px 12px 30px; }
            .post-card { border-radius: 18px; }
            .post-body { padding: 1.4rem 1.2rem 1.6rem; }
            .post-body h3 { font-size: 1.25rem; }
        }
        @media (max-width: 420px) {
            .files-counter { padding: 0.6rem 1rem; }
            .files-counter-value { font-size: 1.2rem; }
        }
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
            <a href="my_orders">Мои заказы</a>
            <a href="public_files" class="active">Файлы</a>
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
<div class="files-wrapper">
    <div class="files-hero">
        <div>
            <h1><span class="gradient-text">Общедоступные файлы</span></h1>
            <p>Ресурсы, схемы и материалы от администрации клана</p>
        </div>
        <?php if (!empty($files)): ?>
            <div class="files-counter">
                <span class="files-counter-label">Всего</span>
                <span class="files-counter-value"><?= count($files) ?></span>
            </div>
        <?php endif; ?>
    </div>

    <?php if (empty($files)): ?>
        <div class="empty-state">
            <div class="empty-icon-wrapper">📁</div>
            <div class="empty-title">Файлов пока нет</div>
            <p class="empty-text">Как только администрация загрузит материалы, они появятся здесь.</p>
        </div>
    <?php else: ?>
        <div class="files-grid">
            <?php foreach ($files as $f):
                $ext = strtolower(pathinfo($f['file_path'], PATHINFO_EXTENSION));
                $hasImage = $f['image_path'] || isImageByPath($f['file_path']);
                $imageSrc = $f['image_path'] ? '/uploads/' . $f['image_path'] : ($hasImage ? '/uploads/' . $f['file_path'] : '');
            ?>
                <div class="file-card" onclick='openFileModal(<?= json_encode($f, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'>
                    <div class="file-preview-wrapper">
                        <?php if ($hasImage): ?>
                            <img src="<?= htmlspecialchars($imageSrc) ?>" alt="<?= htmlspecialchars($f['title']) ?>">
                        <?php else: ?>
                            <div class="file-extension-placeholder"><?= strtoupper($ext) ?></div>
                        <?php endif; ?>
                        <div class="file-preview-overlay"></div>
                        <span class="file-type-badge"><?= strtoupper($ext) ?></span>
                    </div>

                    <div class="file-body">
                        <h3 class="file-title"><?= htmlspecialchars($f['title']) ?></h3>
                        <?php if (!empty($f['description'])): ?>
                            <p class="file-description"><?= htmlspecialchars($f['description']) ?></p>
                        <?php endif; ?>
                        <div class="file-original-name">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M21.44 11.05l-9.19 9.19a6 6 0 0 1-8.49-8.49l9.19-9.19a4 4 0 0 1 5.66 5.66l-9.2 9.19a2 2 0 0 1-2.83-2.83l8.49-8.48"/>
                            </svg>
                            <?= htmlspecialchars($f['original_filename']) ?>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<!-- ===== MODAL: FILE ===== -->
<div id="postModal" class="post-modal" onclick="closePostModal(event)">
    <div class="post-card" onclick="event.stopPropagation()">
        <button class="post-close" onclick="closePostModal()">&times;</button>
        <img id="postImage" src="" alt="" class="post-image" style="display:none;">
        <div class="post-body">
            <h3 id="postTitle"></h3>
            <p id="postDesc"></p>
            <div class="post-date" id="postDate">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <rect x="3" y="4" width="18" height="18" rx="2" ry="2"/>
                    <line x1="16" y1="2" x2="16" y2="6"/>
                    <line x1="8" y1="2" x2="8" y2="6"/>
                    <line x1="3" y1="10" x2="21" y2="10"/>
                </svg>
                <span></span>
            </div>
            <a href="#" id="postDownload" class="post-download">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/>
                    <polyline points="7 10 12 15 17 10"/>
                    <line x1="12" y1="15" x2="12" y2="3"/>
                </svg>
                Скачать файл
            </a>
        </div>
    </div>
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
// Открытие/закрытие модалки файла
// ========================================
function openFileModal(file) {
    const modal = document.getElementById('postModal');
    const img = document.getElementById('postImage');
    const title = document.getElementById('postTitle');
    const desc = document.getElementById('postDesc');
    const dateEl = document.getElementById('postDate');
    const downloadLink = document.getElementById('postDownload');

    title.textContent = file.title || 'Без названия';
    desc.textContent = file.description || 'Описание отсутствует';
    dateEl.querySelector('span').textContent = 'Загружено: ' + new Date(file.created_at).toLocaleDateString('ru-RU', {
        year: 'numeric', month: 'long', day: 'numeric'
    });

    downloadLink.href = 'download_public.php?file=' + encodeURIComponent(file.file_path) + '&original=' + encodeURIComponent(file.original_filename);
    downloadLink.removeAttribute('download');

    if (file.image_path) {
        img.src = '/uploads/' + file.image_path;
        img.style.display = 'block';
    } else if (/\.(jpg|jpeg|png|gif|webp)$/i.test(file.file_path)) {
        img.src = '/uploads/' + file.file_path;
        img.style.display = 'block';
    } else {
        img.style.display = 'none';
    }

    modal.classList.add('active');
    document.body.style.overflow = 'hidden';
}

function closePostModal(event) {
    if (event && event.target !== document.getElementById('postModal')) return;
    document.getElementById('postModal').classList.remove('active');
    document.body.style.overflow = '';
}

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

// Escape: приоритет — notif, потом file
document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
        const notifModal = document.getElementById('notifModalOverlay');
        const fileModal = document.getElementById('postModal');
        if (notifModal && notifModal.classList.contains('active')) {
            closeNotificationsModal();
        } else if (fileModal && fileModal.classList.contains('active')) {
            fileModal.classList.remove('active');
            document.body.style.overflow = '';
        }
    }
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