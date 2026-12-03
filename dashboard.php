<?php
session_start();
if (empty($_SESSION['panel_user'])) { header('Location: login'); exit; }
require_once __DIR__ . '/../includes/db.php';
$user = $_SESSION['panel_user'];

// Проверка видимости вкладки "Недвижимость"
$housingVisible = 0;
$stmt = $pdo->query("SELECT housing_visible FROM panel_settings WHERE id = 1");
if ($stmt) {
    $row = $stmt->fetch();
    $housingVisible = $row['housing_visible'] ?? 0;
}

// Проверка наличия паспорта
$hasPassport = false;
$stmt = $pdo->prepare("SELECT id FROM passports WHERE user_id = ?");
$stmt->execute([$user['id']]);
if ($stmt->fetch()) $hasPassport = true;

// Все проекты + срез для главной
$allProjects = $pdo->query("SELECT * FROM panel_projects ORDER BY created_at DESC")->fetchAll();
$totalProjects = count($allProjects);
$projects = array_slice($allProjects, 0, 6);

// Получаем непрочитанные уведомления
$notifications = [];
$unreadCount = 0;
$stmt = $pdo->prepare("SELECT id, title, message, created_at, is_read FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 5");
$stmt->execute([$user['id']]);
$notifications = $stmt->fetchAll();
$stmt = $pdo->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0");
$stmt->execute([$user['id']]);
$unreadCount = $stmt->fetchColumn();

function getAvatarUrl($userAvatar) {
    $customPath = __DIR__ . '/../avatars/' . ($userAvatar ?? '');
    if ($userAvatar && file_exists($customPath)) {
        return '../avatars/' . htmlspecialchars($userAvatar);
    }
    return 'assets/default-avatar.png';
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>Панель управления | Esten</title>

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
        }

        html { scroll-behavior: smooth; }

        body {
            font-family: 'Inter', sans-serif; background: var(--bg); color: var(--text);
            min-height: 100vh; overflow-x: hidden; line-height: 1.5;
            -webkit-font-smoothing: antialiased; padding-top: 80px;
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

        #molecularCanvas { position: fixed; inset: 0; z-index: 0; pointer-events: none; opacity: 0.35; }

        /* HEADER */
        .site-header {
            position: fixed; top: 0; left: 0; right: 0; z-index: 100;
            padding: 0.9rem 2rem; background: rgba(5,8,16,0.72);
            backdrop-filter: blur(24px); -webkit-backdrop-filter: blur(24px);
            border-bottom: 1px solid var(--border);
        }
        .header-inner {
            max-width: 1400px; margin: 0 auto;
            display: flex; align-items: center; justify-content: space-between; gap: 2rem;
        }
        .logo { display: flex; align-items: center; text-decoration: none; transition: opacity 0.25s, transform 0.25s; flex-shrink: 0; }
        .logo:hover { opacity: 0.9; transform: translateY(-1px); }
        .logo svg { display: block; height: 38px; width: auto; filter: drop-shadow(0 2px 10px rgba(94,234,212,0.25)); transition: filter 0.3s; }
        .logo:hover svg { filter: drop-shadow(0 4px 16px rgba(94,234,212,0.5)); }

        .header-nav { display: flex; align-items: center; gap: 0.4rem; flex-wrap: wrap; }
        .header-nav a {
            color: var(--muted); text-decoration: none; font-size: 0.85rem; font-weight: 500;
            padding: 0.55rem 1rem; border-radius: 10px; transition: all 0.2s; white-space: nowrap;
        }
        .header-nav a:hover { color: var(--text); background: var(--glass-hover); }
        .header-nav a.active { color: var(--accent); background: rgba(94,234,212,0.1); font-weight: 600; }
        .header-nav a.admin-link { color: var(--warning); border: 1px solid rgba(255,193,7,0.3); background: rgba(255,193,7,0.06); }
        .header-nav a.admin-link:hover { background: rgba(255,193,7,0.14); border-color: rgba(255,193,7,0.6); color: var(--warning); }
        .header-nav a.logout-nav { color: var(--error); border: 1px solid rgba(255,107,107,0.25); background: rgba(255,107,107,0.05); margin-left: 0.5rem; }
        .header-nav a.logout-nav:hover { background: rgba(255,107,107,0.15); border-color: rgba(255,107,107,0.5); color: #fff; }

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
        .dashboard-wrapper { position: relative; z-index: 1; max-width: 1200px; margin: 0 auto; padding: 2rem 2rem 6rem; }

        .dashboard-hero { margin-bottom: 2.5rem; }
        .dashboard-hero h1 {
            font-family: 'Playfair Display', serif; font-size: clamp(2rem, 4vw, 3rem);
            font-weight: 500; line-height: 1.1; letter-spacing: -0.02em; margin-bottom: 0.5rem;
        }
        .dashboard-hero h1 .gradient-text {
            background: linear-gradient(120deg, #ffffff 0%, #c8fff0 30%, var(--accent) 55%, var(--accent-3) 80%, var(--accent-2) 100%);
            -webkit-background-clip: text; background-clip: text; -webkit-text-fill-color: transparent;
            background-size: 200% 200%; animation: gradientShift 8s ease infinite;
        }
        .dashboard-hero p { color: var(--muted); font-size: 0.95rem; letter-spacing: 0.3px; }
        @keyframes gradientShift { 0%, 100% { background-position: 0% 50%; } 50% { background-position: 100% 50%; } }

        /* PROFILE CARD */
        .profile-card {
            position: relative;
            background: linear-gradient(160deg, rgba(10,18,36,0.75), rgba(5,8,16,0.75));
            backdrop-filter: blur(24px); -webkit-backdrop-filter: blur(24px);
            border: 1px solid rgba(94,234,212,0.15); border-radius: 28px; padding: 2.5rem;
            margin-bottom: 2.5rem;
            box-shadow: 0 24px 60px rgba(0,0,0,0.5), 0 0 60px rgba(94,234,212,0.05), inset 0 1px 0 rgba(255,255,255,0.05);
            overflow: hidden;
        }
        .profile-card::before {
            content: ''; position: absolute; top: 0; left: 0; right: 0; height: 1px;
            background: linear-gradient(90deg, transparent, rgba(94,234,212,0.5), transparent);
        }
        .profile-header { display: flex; align-items: center; gap: 1.8rem; margin-bottom: 1.5rem; }
        .profile-avatar-wrapper { position: relative; flex-shrink: 0; }
        .profile-avatar {
            width: 110px; height: 110px; border-radius: 50%; border: 3px solid var(--accent);
            object-fit: cover; background: #0a1224;
            box-shadow: 0 0 0 4px rgba(94,234,212,0.1), 0 8px 24px rgba(0,0,0,0.4), 0 0 40px rgba(94,234,212,0.2);
        }
        .profile-avatar-wrapper::after {
            content: ''; position: absolute; inset: -8px; border-radius: 50%;
            border: 1px solid rgba(94,234,212,0.2); animation: pulseRing 3s ease-in-out infinite; pointer-events: none;
        }
        @keyframes pulseRing { 0%, 100% { transform: scale(1); opacity: 1; } 50% { transform: scale(1.05); opacity: 0.6; } }

        .profile-info { flex: 1; min-width: 0; }
        .profile-username {
            font-family: 'Playfair Display', serif; font-size: clamp(1.6rem, 3vw, 2.2rem);
            font-weight: 500; color: var(--text); margin-bottom: 0.5rem; line-height: 1.15; word-break: break-word;
        }
        .profile-role-row { display: flex; align-items: center; gap: 0.6rem; flex-wrap: wrap; }
        .profile-role-label { color: var(--muted-soft); font-size: 0.8rem; letter-spacing: 0.5px; text-transform: uppercase; }
        .role-badge {
            display: inline-flex; align-items: center; gap: 0.4rem;
            padding: 0.3rem 0.9rem; border-radius: 999px; font-size: 0.8rem; font-weight: 600;
            letter-spacing: 0.3px; border: 1px solid;
        }
        .role-fondateur { background: rgba(255,193,7,0.1); color: #ffc107; border-color: rgba(255,193,7,0.3); }
        .role-conseiller { background: rgba(124,92,224,0.1); color: #a78bfa; border-color: rgba(124,92,224,0.3); }
        .role-participant { background: rgba(94,234,212,0.1); color: var(--accent); border-color: rgba(94,234,212,0.3); }
        .role-ami { background: rgba(122,139,163,0.1); color: var(--muted); border-color: rgba(122,139,163,0.3); }

        .profile-bio {
            padding: 1.2rem 1.5rem; background: rgba(255,255,255,0.02);
            border: 1px solid var(--border); border-radius: 16px;
            color: var(--muted); font-style: italic; font-size: 0.92rem; line-height: 1.6;
            margin-bottom: 1.5rem; position: relative;
        }
        .profile-bio::before {
            content: '"'; position: absolute; left: 0.5rem; top: -0.3rem;
            font-family: 'Playfair Display', serif; font-size: 3rem;
            color: rgba(94,234,212,0.15); line-height: 1;
        }

        .profile-actions { display: flex; gap: 0.8rem; flex-wrap: wrap; }

        .btn {
            display: inline-flex; align-items: center; justify-content: center; gap: 0.5rem;
            padding: 0.8rem 1.6rem; font-family: 'Inter', sans-serif;
            font-size: 0.88rem; font-weight: 600; letter-spacing: 0.3px;
            border-radius: 12px; cursor: pointer; text-decoration: none;
            transition: all 0.25s cubic-bezier(0.4, 0, 0.2, 1);
            border: 1px solid transparent; white-space: nowrap;
        }
        .btn-primary {
            background: linear-gradient(135deg, var(--accent) 0%, #4ad4be 100%); color: #041418;
            box-shadow: 0 6px 20px rgba(94,234,212,0.3), inset 0 1px 0 rgba(255,255,255,0.4);
        }
        .btn-primary:hover { transform: translateY(-2px); box-shadow: 0 12px 32px rgba(94,234,212,0.45), inset 0 1px 0 rgba(255,255,255,0.5); filter: brightness(1.08); }
        .btn-ghost { background: var(--glass); color: var(--text); border: 1px solid var(--border); backdrop-filter: blur(10px); }
        .btn-ghost:hover { background: var(--glass-hover); border-color: rgba(94,234,212,0.35); color: var(--accent); transform: translateY(-2px); }

        /* SECTION TITLE */
        .section-title {
            display: flex; align-items: center; gap: 0.8rem;
            font-family: 'Playfair Display', serif; font-size: clamp(1.5rem, 3vw, 2rem);
            font-weight: 500; color: var(--text); margin-bottom: 1.8rem;
        }
        .section-title::before {
            content: ''; width: 4px; height: 1.6rem;
            background: linear-gradient(180deg, var(--accent), var(--accent-3));
            border-radius: 2px; box-shadow: 0 0 12px rgba(94,234,212,0.6);
        }

        .count-badge {
            font-family: 'Inter', sans-serif; font-size: 0.75rem; font-weight: 600;
            color: var(--accent); background: rgba(94,234,212,0.1);
            border: 1px solid rgba(94,234,212,0.3);
            padding: 0.2rem 0.7rem; border-radius: 999px;
            letter-spacing: 0.3px; margin-left: 0.3rem;
        }

        /* PROJECTS */
        .projects-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(340px, 1fr)); gap: 1.5rem; }

        .project-card {
            position: relative; background: var(--glass); backdrop-filter: blur(20px);
            border: 1px solid var(--border); border-radius: 22px; overflow: hidden;
            transition: all 0.35s cubic-bezier(0.4, 0, 0.2, 1);
            box-shadow: 0 12px 30px rgba(0,0,0,0.3); display: flex; flex-direction: column;
        }
        .project-card:hover {
            transform: translateY(-6px); border-color: var(--border-hover);
            box-shadow: 0 24px 50px rgba(0,0,0,0.5), 0 0 0 1px rgba(94,234,212,0.15), 0 0 40px rgba(94,234,212,0.08);
        }
        .project-card-link { display: block; text-decoration: none; color: inherit; cursor: pointer; }

        .project-image-wrapper { position: relative; width: 100%; padding-top: 55%; overflow: hidden; background: rgba(0,0,0,0.3); }
        .project-image-wrapper img {
            position: absolute; top: 0; left: 0; width: 100%; height: 100%;
            object-fit: cover; transition: transform 0.6s cubic-bezier(0.4, 0, 0.2, 1);
        }
        .project-card:hover .project-image-wrapper img { transform: scale(1.05); }
        .project-image-overlay {
            position: absolute; inset: 0;
            background: linear-gradient(to top, rgba(5,8,16,0.75) 0%, transparent 60%);
            pointer-events: none;
        }

        .project-status-badge {
            position: absolute; top: 12px; right: 12px;
            padding: 0.35rem 0.85rem; border-radius: 999px;
            font-size: 0.72rem; font-weight: 600; letter-spacing: 0.3px;
            backdrop-filter: blur(10px); border: 1px solid; z-index: 2;
        }
        .status-in_progress { background: rgba(94,234,212,0.15); color: var(--accent); border-color: rgba(94,234,212,0.4); }
        .status-completed { background: rgba(74,222,128,0.15); color: var(--success); border-color: rgba(74,222,128,0.4); }
        .status-open { background: rgba(59,130,246,0.15); color: #60a5fa; border-color: rgba(59,130,246,0.4); }
        .status-closed { background: rgba(122,139,163,0.15); color: var(--muted); border-color: rgba(122,139,163,0.35); }

        .project-new-badge {
            position: absolute; top: 12px; left: 12px;
            padding: 0.35rem 0.85rem; border-radius: 999px;
            font-size: 0.68rem; font-weight: 700; letter-spacing: 1px; text-transform: uppercase;
            background: linear-gradient(135deg, #ff6b6b 0%, #ff4d4d 100%); color: #fff;
            box-shadow: 0 4px 16px rgba(255,77,77,0.5), 0 0 20px rgba(255,77,77,0.3);
            z-index: 3; display: inline-flex; align-items: center; gap: 0.3rem;
            animation: newBadgePulse 2s ease-in-out infinite;
        }
        .project-new-badge::before {
            content: ''; width: 6px; height: 6px; border-radius: 50%;
            background: #fff; box-shadow: 0 0 8px #fff;
            animation: newBadgeDot 1.5s ease-in-out infinite;
        }
        @keyframes newBadgePulse {
            0%, 100% { box-shadow: 0 4px 16px rgba(255,77,77,0.5), 0 0 20px rgba(255,77,77,0.3); }
            50% { box-shadow: 0 4px 20px rgba(255,77,77,0.8), 0 0 30px rgba(255,77,77,0.5); }
        }
        @keyframes newBadgeDot { 0%, 100% { opacity: 1; transform: scale(1); } 50% { opacity: 0.5; transform: scale(0.7); } }

        .project-body { padding: 1.5rem; display: flex; flex-direction: column; flex: 1; }

        .project-title-link { display: block; text-decoration: none; color: inherit; transition: color 0.2s; }
        .project-title {
            font-family: 'Playfair Display', serif; font-size: 1.25rem; font-weight: 500;
            color: var(--accent); margin-bottom: 0.7rem; line-height: 1.3; transition: all 0.2s;
        }
        .project-title-link:hover .project-title { color: #a8ffee; text-shadow: 0 0 20px rgba(94,234,212,0.4); }

        .project-description {
            color: var(--muted); font-size: 0.88rem; line-height: 1.6; margin-bottom: 1.2rem; flex: 1;
            display: -webkit-box; -webkit-line-clamp: 4; -webkit-box-orient: vertical; overflow: hidden;
        }

        .project-actions { display: flex; gap: 0.6rem; flex-wrap: wrap; margin-top: 0.3rem; }
        .project-actions .btn { flex: 1; min-width: 120px; justify-content: center; }
        .btn-sm { padding: 0.55rem 1.2rem; font-size: 0.8rem; border-radius: 10px; }

        /* Кнопка "Показать все" */
        .show-all-wrapper { text-align: center; margin-top: 2.5rem; }
        .show-all-btn {
            display: inline-flex; align-items: center; justify-content: center; gap: 0.7rem;
            padding: 1rem 2.2rem;
            background: var(--glass); color: var(--text);
            border: 1px solid var(--border); border-radius: 14px;
            font-family: 'Inter', sans-serif; font-size: 0.92rem; font-weight: 600;
            letter-spacing: 0.3px; text-decoration: none;
            backdrop-filter: blur(10px);
            transition: all 0.25s cubic-bezier(0.4, 0, 0.2, 1);
        }
        .show-all-btn:hover {
            background: var(--glass-hover);
            border-color: rgba(94,234,212,0.5);
            color: var(--accent);
            transform: translateY(-3px);
            box-shadow: 0 12px 32px rgba(94,234,212,0.15);
        }
        .show-all-btn svg { width: 18px; height: 18px; transition: transform 0.25s; }
        .show-all-btn:hover svg { transform: translateX(3px); }

        /* EMPTY */
        .empty-state {
            text-align: center; padding: 4rem 2rem;
            background: var(--glass); border: 1px dashed var(--border);
            border-radius: 24px; backdrop-filter: blur(20px); max-width: 500px; margin: 0 auto;
        }
        .empty-icon { font-size: 3rem; margin-bottom: 1rem; opacity: 0.6; }
        .empty-title { font-family: 'Playfair Display', serif; font-size: 1.3rem; color: var(--text); margin-bottom: 0.5rem; }
        .empty-text { color: var(--muted); font-size: 0.9rem; line-height: 1.6; }

        /* WELCOME MODAL */
        .welcome-modal {
            display: none; position: fixed; inset: 0; z-index: 1000;
            background: rgba(0,0,0,0.85); backdrop-filter: blur(12px);
            -webkit-backdrop-filter: blur(12px);
            justify-content: center; align-items: center; padding: 2rem; overflow-y: auto;
        }
        .welcome-modal.active { display: flex; animation: fadeIn 0.3s ease; }
        @keyframes fadeIn { from { opacity: 0; } to { opacity: 1; } }
        .welcome-card {
            background: linear-gradient(160deg, rgba(10,18,36,0.98), rgba(5,8,16,0.98));
            border: 1px solid rgba(94,234,212,0.3); border-radius: 28px;
            box-shadow: 0 32px 80px rgba(0,0,0,0.7), 0 0 60px rgba(94,234,212,0.15);
            max-width: 520px; width: 100%; padding: 2.5rem 2rem; position: relative;
            animation: modalIn 0.4s cubic-bezier(0.4, 0, 0.2, 1);
            text-align: center; color: var(--text);
        }
        @keyframes modalIn { from { opacity: 0; transform: translateY(24px) scale(0.96); } to { opacity: 1; transform: translateY(0) scale(1); } }
        .welcome-icon { font-size: 3rem; margin-bottom: 1rem; filter: drop-shadow(0 0 20px rgba(94,234,212,0.5)); }
        .welcome-card h2 {
            font-family: 'Playfair Display', serif; font-size: 1.7rem; font-weight: 500;
            background: linear-gradient(120deg, #ffffff 0%, #c8fff0 40%, var(--accent) 100%);
            -webkit-background-clip: text; background-clip: text; -webkit-text-fill-color: transparent;
            margin-bottom: 0.8rem; line-height: 1.2;
        }
        .welcome-card p { color: var(--muted); font-size: 0.92rem; line-height: 1.6; margin-bottom: 1.2rem; }
        .welcome-card strong { color: var(--accent); }
        .welcome-features { text-align: left; color: var(--muted); margin: 1.2rem 0 1.5rem; font-size: 0.88rem; line-height: 1.9; list-style: none; }
        .welcome-features li { position: relative; padding-left: 1.6rem; }
        .welcome-features li::before { content: '◆'; position: absolute; left: 0; color: var(--accent); font-size: 0.7rem; top: 0.35rem; }
        .welcome-close {
            position: absolute; right: 16px; top: 16px; width: 36px; height: 36px;
            border-radius: 50%; background: var(--glass); border: 1px solid var(--border);
            color: var(--muted); font-size: 1.4rem; line-height: 1; cursor: pointer;
            display: flex; align-items: center; justify-content: center; transition: all 0.25s;
        }
        .welcome-close:hover { color: #fff; background: var(--glass-hover); transform: rotate(90deg); }

        .custom-checkbox { display: flex; align-items: center; justify-content: center; gap: 10px; margin-top: 1rem; }
        .custom-checkbox input[type="checkbox"] { position: absolute; opacity: 0; width: 0; height: 0; }
        .custom-checkbox label {
            position: relative; padding-left: 32px; cursor: pointer;
            color: var(--muted); font-size: 0.85rem; user-select: none;
        }
        .custom-checkbox label::before {
            content: ""; position: absolute; left: 0; top: 50%; transform: translateY(-50%);
            width: 20px; height: 20px; border: 2px solid rgba(94, 234, 212, 0.4);
            border-radius: 6px; background: rgba(255, 255, 255, 0.03); transition: all 0.2s;
        }
        .custom-checkbox input:checked + label::before { background: rgba(94, 234, 212, 0.15); border-color: var(--accent); }
        .custom-checkbox input:checked + label::after {
            content: ""; position: absolute; left: 6px; top: 50%; margin-top: -6px;
            width: 6px; height: 11px; border: solid var(--accent);
            border-width: 0 2px 2px 0; transform: rotate(45deg);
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
            .dashboard-wrapper { padding: 1.5rem 1.2rem 4rem; }
            .dashboard-hero { margin-bottom: 1.5rem; }
            .dashboard-hero h1 { font-size: 1.8rem; }
            .profile-card { padding: 1.5rem 1.2rem; border-radius: 22px; }
            .profile-header { flex-direction: column; align-items: flex-start; gap: 1rem; text-align: left; }
            .profile-avatar { width: 82px; height: 82px; border-width: 2px; }
            .profile-username { font-size: 1.5rem; }
            .profile-actions .btn { flex: 1; min-width: 130px; justify-content: center; padding: 0.7rem 1rem; font-size: 0.82rem; }
            .projects-grid { grid-template-columns: 1fr; gap: 1rem; }
            .project-body { padding: 1.2rem; }
            .project-title { font-size: 1.15rem; }
            .section-title { font-size: 1.5rem; margin-bottom: 1.2rem; }
            .section-title::before { height: 1.3rem; }
            .welcome-card { padding: 2rem 1.4rem; border-radius: 24px; }
            .welcome-card h2 { font-size: 1.4rem; }
            .notif-modal { max-width: 100%; height: 80vh; border-radius: 20px; }
            .show-all-btn { padding: 0.85rem 1.5rem; font-size: 0.85rem; }
        }
        @media (max-width: 420px) {
            .profile-actions .btn { flex: 1 1 100%; }
            .project-actions .btn { flex: 1 1 100%; min-width: auto; }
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
                        <feMerge>
                            <feMergeNode in="blur"/>
                            <feMergeNode in="SourceGraphic"/>
                        </feMerge>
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
                <text x="200" y="68"
                      text-anchor="middle"
                      font-family="'Playfair Display', Georgia, serif"
                      font-size="52" font-weight="600" font-style="italic" letter-spacing="1"
                      fill="url(#logoGrad)" filter="url(#glow)">
                    Estén
                </text>
                <rect x="80" y="82" width="240" height="1.5" rx="0.75" fill="url(#lineGrad)"/>
                <circle cx="200" cy="94" r="2.5" fill="#5eead4" filter="url(#glow)">
                    <animate attributeName="r" values="2;3.5;2" dur="2.5s" repeatCount="indefinite"/>
                    <animate attributeName="opacity" values="0.6;1;0.6" dur="2.5s" repeatCount="indefinite"/>
                </circle>
            </svg>
        </a>

        <nav class="header-nav">
            <a href="dashboard" class="active">Главная</a>
            <?php if (!empty($user['can_create_projects'])): ?>
                <a href="my_projects">Мои проекты</a>
            <?php endif; ?>
            <a href="my_orders">Мои заказы</a>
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
<div class="dashboard-wrapper">

    <div class="dashboard-hero">
        <h1><span class="gradient-text">Панель управления</span></h1>
        <p>Добро пожаловать, <?= htmlspecialchars($user['username']) ?>. Здесь всё, что нужно для жизни в Estén.</p>
    </div>

    <div class="profile-card">
        <div class="profile-header">
            <div class="profile-avatar-wrapper">
                <img src="<?= getAvatarUrl($user['avatar'] ?? null) ?>" class="profile-avatar" alt="Аватар">
            </div>
            <div class="profile-info">
                <h2 class="profile-username"><?= htmlspecialchars($user['username']) ?></h2>
                <div class="profile-role-row">
                    <span class="profile-role-label">Роль:</span>
                    <?php
                    $role = $user['role'];
                    $roleClass = '';
                    if ($role === 'Fondateur') $roleClass = 'role-fondateur';
                    elseif ($role === 'Conseiller') $roleClass = 'role-conseiller';
                    elseif ($role === 'Participant') $roleClass = 'role-participant';
                    elseif ($role === 'Ami') $roleClass = 'role-ami';
                    ?>
                    <span class="role-badge <?= $roleClass ?>"><?= htmlspecialchars($role) ?></span>
                </div>
            </div>
        </div>

        <?php if (!empty($user['bio'])): ?>
            <div class="profile-bio"><?= nl2br(htmlspecialchars($user['bio'])) ?></div>
        <?php endif; ?>

        <div class="profile-actions">
            <a href="profile" class="btn btn-primary">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M12 20h9"/>
                    <path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z"/>
                </svg>
                Редактировать профиль
            </a>
            <?php if ($hasPassport): ?>
                <a href="passport" class="btn btn-ghost">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                        <rect x="3" y="4" width="18" height="16" rx="2"/>
                        <circle cx="9" cy="10" r="2"/>
                        <path d="M15 8h2"/><path d="M15 12h2"/><path d="M7 16h10"/>
                    </svg>
                    Мой паспорт
                </a>
            <?php endif; ?>
        </div>
    </div>

    <!-- Проекты -->
    <h2 class="section-title">
        Актуальные проекты
        <?php if ($totalProjects > 0): ?>
            <span class="count-badge"><?= $totalProjects ?></span>
        <?php endif; ?>
    </h2>

    <?php if (empty($projects)): ?>
        <div class="empty-state">
            <div class="empty-icon">📭</div>
            <div class="empty-title">Проектов пока нет</div>
            <p class="empty-text">Как только администрация опубликует новые проекты, они появятся здесь.</p>
        </div>
    <?php else: ?>
        <div class="projects-grid">
            <?php foreach ($projects as $p):
                $projectDate = strtotime($p['created_at']);
                $daysSinceCreated = (time() - $projectDate) / 86400;
                $isNew = $daysSinceCreated < 4;
            ?>
                <div class="project-card">
                    <a href="project_view?id=<?= $p['id'] ?>" class="project-card-link">
                        <div class="project-image-wrapper">
                            <?php if ($p['file_path']): ?>
                                <img src="/uploads/<?= htmlspecialchars($p['file_path']) ?>" alt="<?= htmlspecialchars($p['title']) ?>">
                            <?php endif; ?>
                            <div class="project-image-overlay"></div>

                            <?php if ($isNew): ?>
                                <span class="project-new-badge">Новое</span>
                            <?php endif; ?>

                            <?php if ($p['status'] === 'in_progress'): ?>
                                <span class="project-status-badge status-in_progress">⚙ В работе</span>
                            <?php elseif ($p['status'] === 'completed'): ?>
                                <span class="project-status-badge status-completed">✓ Завершён</span>
                            <?php elseif ($p['applications_closed']): ?>
                                <span class="project-status-badge status-closed">Приём закрыт</span>
                            <?php else: ?>
                                <span class="project-status-badge status-open">Открыт</span>
                            <?php endif; ?>
                        </div>
                    </a>

                    <div class="project-body">
                        <a href="project_view?id=<?= $p['id'] ?>" class="project-title-link">
                            <h3 class="project-title"><?= htmlspecialchars($p['title']) ?></h3>
                        </a>
                        <p class="project-description"><?= nl2br(htmlspecialchars($p['description'])) ?></p>

                        <div class="project-actions">
                            <a href="project_view?id=<?= $p['id'] ?>" class="btn btn-ghost btn-sm">
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/>
                                    <circle cx="12" cy="12" r="3"/>
                                </svg>
                                Просмотреть
                            </a>
                            <?php if ($p['status'] === 'open' && !$p['applications_closed']): ?>
                                <a href="project_view?id=<?= $p['id'] ?>" class="btn btn-primary btn-sm">
                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                                        <line x1="22" y1="2" x2="11" y2="13"/>
                                        <polygon points="22 2 15 22 11 13 2 9 22 2"/>
                                    </svg>
                                    Подать заявку
                                </a>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

        <?php if ($totalProjects > 6): ?>
            <div class="show-all-wrapper">
                <a href="all_projects" class="show-all-btn">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/>
                        <circle cx="12" cy="12" r="3"/>
                    </svg>
                    Показать все проекты (<?= $totalProjects ?>)
                </a>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</div>

<!-- ===== WELCOME MODAL ===== -->
<div id="welcomeModal" class="welcome-modal">
    <div class="welcome-card">
        <button class="welcome-close" onclick="closeWelcomeModal()">&times;</button>
        <div class="welcome-icon">🔐</div>
        <h2>Добро пожаловать в Esten Panel!</h2>
        <p>Мы рады, что вы стали частью нашего сообщества.<br>Здесь собраны все инструменты для комфортной жизни в графстве <strong>Estén</strong>:</p>
        <ul class="welcome-features">
            <li>Подача заявок на вступление в клан</li>
            <li>Проекты и заказы от администрации</li>
            <li>Общедоступные файлы и галерея</li>
            <li>Личный профиль с аватаром и описанием</li>
            <li>Недвижимость и строительство</li>
        </ul>
        <p style="color: var(--muted-soft); font-size: 0.82rem;">Спасибо, что вы с нами. Вместе мы строим великие города.</p>
        <div class="custom-checkbox">
            <input type="checkbox" id="dontShowAgain">
            <label for="dontShowAgain">Больше не показывать</label>
        </div>
        <button class="btn btn-primary" style="margin-top: 1.5rem; width: 100%; justify-content: center;" onclick="closeWelcomeModal()">Понятно</button>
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
// Приветственное окно
(function() {
    const modal = document.getElementById('welcomeModal');
    if (!modal) return;
    const urlParams = new URLSearchParams(window.location.search);
    if (urlParams.has('reset_welcome')) {
        localStorage.removeItem('esten_welcome_hidden');
        sessionStorage.removeItem('welcome_shown');
    }
    if (localStorage.getItem('esten_welcome_hidden') === '1') return;
    if (sessionStorage.getItem('welcome_shown') === '1') return;
    modal.classList.add('active');
    sessionStorage.setItem('welcome_shown', '1');
})();

function closeWelcomeModal() {
    const modal = document.getElementById('welcomeModal');
    const dontShowAgain = document.getElementById('dontShowAgain');
    if (modal) {
        modal.classList.remove('active');
        if (dontShowAgain && dontShowAgain.checked) localStorage.setItem('esten_welcome_hidden', '1');
    }
}

// Уведомления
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

// Escape
document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
        const notifModal = document.getElementById('notifModalOverlay');
        const welcomeModal = document.getElementById('welcomeModal');
        if (notifModal.classList.contains('active')) closeNotificationsModal();
        if (welcomeModal.classList.contains('active')) closeWelcomeModal();
    }
});

// Молекулярный фон
const canvas = document.getElementById('molecularCanvas');
const ctx = canvas.getContext('2d');
let width, height, particles = [];
const PARTICLE_COUNT = 60, CONNECTION_DIST = 130;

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