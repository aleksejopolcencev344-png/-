<?php
session_start();
if (empty($_SESSION['panel_user'])) { header('Location: login'); exit; }
require_once __DIR__ . '/../includes/db.php';
$user = $_SESSION['panel_user'];

$housingVisible = 0;
$stmt = $pdo->query("SELECT housing_visible FROM panel_settings WHERE id = 1");
if ($stmt) {
    $row = $stmt->fetch();
    $housingVisible = $row['housing_visible'] ?? 0;
}

$message = '';
$messageType = 'success';

function getAvatarUrl($userAvatar) {
    $customPath = __DIR__ . '/../avatars/' . ($userAvatar ?? '');
    if ($userAvatar && file_exists($customPath)) {
        return '../avatars/' . htmlspecialchars($userAvatar);
    }
    return 'assets/default-avatar.png';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $newUsername = trim($_POST['username'] ?? '');
    $newPassword = $_POST['password'] ?? '';
    $bio = trim($_POST['bio'] ?? '');
    $discordId = trim($_POST['discord_id'] ?? '');
    $avatar = $_FILES['avatar'] ?? null;

    if ($newUsername && $newUsername !== $user['username']) {
        $stmt = $pdo->prepare("SELECT id FROM panel_users WHERE username = ? AND id != ?");
        $stmt->execute([$newUsername, $user['id']]);
        if ($stmt->fetch()) {
            $message = 'Логин уже занят.';
            $messageType = 'error';
        } else {
            $stmt = $pdo->prepare("UPDATE panel_users SET username = ? WHERE id = ?");
            $stmt->execute([$newUsername, $user['id']]);
            $_SESSION['panel_user']['username'] = $newUsername;
            $message = 'Логин обновлён. ';
        }
    }

    if ($newPassword) {
        $hash = password_hash($newPassword, PASSWORD_BCRYPT);
        $stmt = $pdo->prepare("UPDATE panel_users SET password_hash = ? WHERE id = ?");
        $stmt->execute([$hash, $user['id']]);
        $message .= 'Пароль изменён. ';
    }

    $stmt = $pdo->prepare("UPDATE panel_users SET bio = ? WHERE id = ?");
    $stmt->execute([$bio, $user['id']]);
    $_SESSION['panel_user']['bio'] = $bio;
    if ($bio !== ($user['bio'] ?? '')) {
        $message .= 'Описание обновлено. ';
    }

    if ($discordId !== ($user['discord_id'] ?? '')) {
        $stmt = $pdo->prepare("UPDATE panel_users SET discord_id = ? WHERE id = ?");
        $stmt->execute([$discordId ?: null, $user['id']]);
        $_SESSION['panel_user']['discord_id'] = $discordId ?: null;
        $message .= 'Discord ID обновлён. ';
    }

    if ($avatar && $avatar['error'] === UPLOAD_ERR_OK) {
        $avatarDir = __DIR__ . '/../avatars/';
        if (!is_dir($avatarDir)) mkdir($avatarDir, 0755, true);
        $ext = pathinfo($avatar['name'], PATHINFO_EXTENSION);
        $filename = 'user_' . $user['id'] . '_' . time() . '.' . $ext;
        if (move_uploaded_file($avatar['tmp_name'], $avatarDir . $filename)) {
            $stmt = $pdo->prepare("UPDATE panel_users SET avatar = ? WHERE id = ?");
            $stmt->execute([$filename, $user['id']]);
            $_SESSION['panel_user']['avatar'] = $filename;
            $message .= 'Аватар загружен.';
        } else {
            $message .= 'Ошибка загрузки аватара.';
            $messageType = 'error';
        }
    }

    $user = $_SESSION['panel_user'];
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>Профиль | Esten Panel</title>

    <!-- Favicon -->
    <link rel="icon" type="image/png" sizes="32x32" href="/favicon-32x32.png">
    <link rel="icon" type="image/png" sizes="48x48" href="/favicon-48x48.png">
    <link rel="icon" type="image/png" sizes="96x96" href="/favicon-96x96.png">
    <link rel="apple-touch-icon" sizes="180x180" href="/favicon-180x180.png">
    <link rel="shortcut icon" type="image/x-icon" href="/favicon.ico">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:opsz,wght@14..32,300;14..32,400;14..32,500;14..32,600;14..32,700&family=Playfair+Display:ital,wght@0,500;0,600;1,500;1,600&display=swap" rel="stylesheet">

    <style>
        /* ============================================
           RESET & BASE
        ============================================ */
        *, *::before, *::after {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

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

        /* ============================================
           HEADER
        ============================================ */
        .site-header {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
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
        .logo:hover {
            opacity: 0.9;
            transform: translateY(-1px);
        }
        .logo svg {
            display: block;
            height: 38px;
            width: auto;
            filter: drop-shadow(0 2px 10px rgba(94,234,212,0.25));
            transition: filter 0.3s;
        }
        .logo:hover svg {
            filter: drop-shadow(0 4px 16px rgba(94,234,212,0.5));
        }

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
        .header-nav a:hover {
            color: var(--text);
            background: var(--glass-hover);
        }
        .header-nav a.active {
            color: var(--accent);
            background: rgba(94,234,212,0.1);
            font-weight: 600;
        }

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

        /* ============================================
           MAIN
        ============================================ */
        .profile-wrapper {
            position: relative;
            z-index: 1;
            max-width: 1100px;
            margin: 0 auto;
            padding: 2rem 2rem 6rem;
        }

        /* Hero */
        .profile-hero {
            text-align: center;
            margin-bottom: 2.5rem;
        }

        .profile-hero h1 {
            font-family: 'Playfair Display', serif;
            font-size: clamp(2rem, 4vw, 3rem);
            font-weight: 500;
            line-height: 1.1;
            letter-spacing: -0.02em;
            margin-bottom: 0.5rem;
        }

        .profile-hero h1 .gradient-text {
            background: linear-gradient(120deg, #ffffff 0%, #c8fff0 30%, var(--accent) 55%, var(--accent-3) 80%, var(--accent-2) 100%);
            -webkit-background-clip: text;
            background-clip: text;
            -webkit-text-fill-color: transparent;
            background-size: 200% 200%;
            animation: gradientShift 8s ease infinite;
        }

        .profile-hero p {
            color: var(--muted);
            font-size: 0.95rem;
        }

        @keyframes gradientShift {
            0%, 100% { background-position: 0% 50%; }
            50% { background-position: 100% 50%; }
        }

        /* ============================================
           PROFILE GRID
        ============================================ */
        .profile-grid {
            display: grid;
            grid-template-columns: 340px 1fr;
            gap: 1.5rem;
            align-items: start;
        }

        /* ============================================
           AVATAR CARD (Left)
        ============================================ */
        .avatar-card {
            position: relative;
            background: linear-gradient(160deg, rgba(10,18,36,0.75), rgba(5,8,16,0.75));
            backdrop-filter: blur(24px);
            -webkit-backdrop-filter: blur(24px);
            border: 1px solid rgba(94,234,212,0.15);
            border-radius: 24px;
            padding: 2rem 1.5rem;
            box-shadow:
                0 24px 60px rgba(0,0,0,0.5),
                0 0 60px rgba(94,234,212,0.05),
                inset 0 1px 0 rgba(255,255,255,0.05);
            overflow: hidden;
            position: sticky;
            top: 100px;
        }

        .avatar-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 1px;
            background: linear-gradient(90deg, transparent, rgba(94,234,212,0.5), transparent);
        }

        .avatar-display {
            display: flex;
            flex-direction: column;
            align-items: center;
            text-align: center;
            margin-bottom: 1.5rem;
        }

        .avatar-wrapper {
            position: relative;
            margin-bottom: 1rem;
        }

        .avatar-preview {
            width: 140px;
            height: 140px;
            border-radius: 50%;
            border: 3px solid var(--accent);
            object-fit: cover;
            background: #0a1224;
            box-shadow:
                0 0 0 6px rgba(94,234,212,0.08),
                0 12px 32px rgba(0,0,0,0.5),
                0 0 40px rgba(94,234,212,0.2);
            transition: transform 0.3s;
        }

        .avatar-wrapper::after {
            content: '';
            position: absolute;
            inset: -12px;
            border-radius: 50%;
            border: 1px solid rgba(94,234,212,0.2);
            animation: pulseRing 3s ease-in-out infinite;
            pointer-events: none;
        }

        @keyframes pulseRing {
            0%, 100% { transform: scale(1); opacity: 1; }
            50% { transform: scale(1.05); opacity: 0.5; }
        }

        .avatar-username {
            font-family: 'Playfair Display', serif;
            font-size: 1.4rem;
            font-weight: 500;
            color: var(--text);
            margin-bottom: 0.5rem;
            word-break: break-word;
        }

        .avatar-role {
            display: inline-flex;
            align-items: center;
            gap: 0.4rem;
            padding: 0.3rem 0.9rem;
            border-radius: 999px;
            font-size: 0.75rem;
            font-weight: 600;
            letter-spacing: 0.5px;
            border: 1px solid;
        }

        .role-fondateur { background: rgba(255,193,7,0.1); color: #ffc107; border-color: rgba(255,193,7,0.3); }
        .role-conseiller { background: rgba(124,92,224,0.1); color: #a78bfa; border-color: rgba(124,92,224,0.3); }
        .role-participant { background: rgba(94,234,212,0.1); color: var(--accent); border-color: rgba(94,234,212,0.3); }
        .role-ami { background: rgba(122,139,163,0.1); color: var(--muted); border-color: rgba(122,139,163,0.3); }

        .avatar-upload-btn {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 0.5rem;
            width: 100%;
            padding: 0.75rem 1rem;
            background: var(--glass);
            border: 1px dashed rgba(94,234,212,0.35);
            border-radius: 14px;
            color: var(--accent);
            font-size: 0.85rem;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.25s;
            text-decoration: none;
        }

        .avatar-upload-btn:hover {
            background: rgba(94,234,212,0.08);
            border-color: var(--accent);
            transform: translateY(-2px);
        }

        .avatar-upload-btn svg {
            width: 16px;
            height: 16px;
        }

        .avatar-input-hidden {
            display: none;
        }

        /* Статистика */
        .profile-stats {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 0.6rem;
            margin-top: 1.5rem;
            padding-top: 1.5rem;
            border-top: 1px solid var(--border);
        }

        .profile-stat {
            padding: 0.75rem;
            background: rgba(255,255,255,0.02);
            border: 1px solid var(--border);
            border-radius: 12px;
            text-align: center;
        }

        .profile-stat-label {
            font-size: 0.68rem;
            color: var(--muted-soft);
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 0.3rem;
            font-weight: 500;
        }

        .profile-stat-value {
            font-family: 'Playfair Display', serif;
            font-size: 0.95rem;
            color: var(--accent);
            font-weight: 600;
            word-break: break-word;
        }

        /* ============================================
           FORM CARD (Right)
        ============================================ */
        .form-card {
            background: linear-gradient(160deg, rgba(10,18,36,0.75), rgba(5,8,16,0.75));
            backdrop-filter: blur(24px);
            -webkit-backdrop-filter: blur(24px);
            border: 1px solid rgba(94,234,212,0.15);
            border-radius: 24px;
            padding: 2.5rem;
            box-shadow:
                0 24px 60px rgba(0,0,0,0.5),
                0 0 60px rgba(94,234,212,0.05),
                inset 0 1px 0 rgba(255,255,255,0.05);
            overflow: hidden;
            position: relative;
        }

        .form-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 1px;
            background: linear-gradient(90deg, transparent, rgba(94,234,212,0.5), transparent);
        }

        .form-card-header {
            margin-bottom: 2rem;
            padding-bottom: 1.5rem;
            border-bottom: 1px solid var(--border);
        }

        .form-card-header h2 {
            font-family: 'Playfair Display', serif;
            font-size: 1.6rem;
            font-weight: 500;
            color: var(--text);
            display: flex;
            align-items: center;
            gap: 0.8rem;
            margin-bottom: 0.4rem;
        }

        .form-card-header h2::before {
            content: '';
            width: 4px;
            height: 1.4rem;
            background: linear-gradient(180deg, var(--accent), var(--accent-3));
            border-radius: 2px;
            box-shadow: 0 0 12px rgba(94,234,212,0.6);
        }

        .form-card-header p {
            color: var(--muted);
            font-size: 0.85rem;
        }

        /* Alert */
        .alert {
            display: flex;
            align-items: center;
            gap: 0.6rem;
            padding: 0.85rem 1rem;
            border-radius: 12px;
            font-size: 0.85rem;
            margin-bottom: 1.5rem;
            animation: alertIn 0.4s ease;
        }

        @keyframes alertIn {
            from { opacity: 0; transform: translateY(-8px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .alert svg {
            width: 18px;
            height: 18px;
            flex-shrink: 0;
        }

        .alert-success {
            background: rgba(74,222,128,0.08);
            border: 1px solid rgba(74,222,128,0.25);
            color: var(--success);
        }

        .alert-error {
            background: rgba(255,107,107,0.08);
            border: 1px solid rgba(255,107,107,0.25);
            color: var(--error);
        }

        /* Форма */
        .form-group {
            margin-bottom: 1.3rem;
        }

        .form-group label {
            display: block;
            color: var(--muted);
            font-size: 0.72rem;
            font-weight: 500;
            letter-spacing: 0.6px;
            text-transform: uppercase;
            margin-bottom: 0.5rem;
        }

        .form-group input,
        .form-group textarea {
            width: 100%;
            padding: 0.85rem 1rem;
            background: rgba(255,255,255,0.04);
            border: 1px solid var(--border);
            border-radius: 12px;
            color: var(--text);
            font-family: 'Inter', sans-serif;
            font-size: 0.92rem;
            transition: all 0.25s;
            outline: none;
        }

        .form-group input::placeholder,
        .form-group textarea::placeholder {
            color: var(--muted-soft);
        }

        .form-group input:focus,
        .form-group textarea:focus {
            border-color: rgba(94,234,212,0.6);
            background: rgba(94,234,212,0.04);
            box-shadow: 0 0 0 3px rgba(94,234,212,0.1);
        }

        .form-group textarea {
            resize: vertical;
            min-height: 90px;
            line-height: 1.5;
        }

        .form-group small {
            display: block;
            color: var(--muted-soft);
            font-size: 0.75rem;
            margin-top: 0.4rem;
        }

        /* Индикатор надёжности пароля */
        .password-strength {
            display: flex;
            gap: 4px;
            margin-top: 8px;
            height: 3px;
        }

        .password-strength-bar {
            flex: 1;
            background: rgba(255,255,255,0.06);
            border-radius: 2px;
            transition: background 0.3s;
        }

        .password-strength-bar.weak { background: #ff6b6b; }
        .password-strength-bar.medium { background: #f5b94d; }
        .password-strength-bar.strong { background: var(--accent); }

        /* Кнопка отправки */
        .btn-submit {
            width: 100%;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0.6rem;
            padding: 0.95rem 2rem;
            margin-top: 1rem;
            font-family: 'Inter', sans-serif;
            font-size: 0.92rem;
            font-weight: 600;
            letter-spacing: 0.3px;
            border-radius: 14px;
            cursor: pointer;
            border: 1px solid transparent;
            background: linear-gradient(135deg, var(--accent) 0%, #4ad4be 100%);
            color: #041418;
            box-shadow:
                0 8px 24px rgba(94,234,212,0.35),
                inset 0 1px 0 rgba(255,255,255,0.4);
            transition: all 0.25s cubic-bezier(0.4, 0, 0.2, 1);
            position: relative;
            overflow: hidden;
        }

        .btn-submit::before {
            content: '';
            position: absolute;
            inset: 0;
            background: linear-gradient(135deg, transparent, rgba(255,255,255,0.2), transparent);
            transform: translateX(-100%);
            transition: transform 0.6s;
        }

        .btn-submit:hover {
            transform: translateY(-2px);
            box-shadow:
                0 14px 36px rgba(94,234,212,0.5),
                inset 0 1px 0 rgba(255,255,255,0.5);
            filter: brightness(1.08);
        }

        .btn-submit:hover::before {
            transform: translateX(100%);
        }

        .btn-submit:active {
            transform: translateY(0);
        }

        /* ============================================
           MOBILE NAVIGATION
        ============================================ */
        .mobile-topbar, .mobile-overlay, .mobile-nav-panel {
            display: none;
        }

        /* ============================================
           АДАПТИВНОСТЬ
        ============================================ */
        @media (max-width: 900px) {
            .header-nav a:not(.active):not(.admin-link):not(.logout-nav) {
                display: none;
            }
        }

        @media (max-width: 768px) {
            body { padding-top: 70px; }

            .site-header { padding: 0.7rem 1rem; }
            .header-nav { gap: 0.2rem; }
            .header-nav a { padding: 0.45rem 0.7rem; font-size: 0.78rem; }
            .header-nav a:not(.active):not(.admin-link):not(.logout-nav) {
                display: none;
            }
            .logo svg { height: 32px; }

            .profile-wrapper { padding: 1.5rem 1.2rem 4rem; }

            .profile-hero { margin-bottom: 1.5rem; }
            .profile-hero h1 { font-size: 1.8rem; }

            .profile-grid {
                grid-template-columns: 1fr;
                gap: 1.2rem;
            }

            .avatar-card {
                position: relative;
                top: 0;
                padding: 1.5rem 1.2rem;
            }

            .avatar-preview {
                width: 110px;
                height: 110px;
            }

            .avatar-username { font-size: 1.25rem; }

            .form-card {
                padding: 1.5rem 1.2rem;
            }

            .form-card-header h2 {
                font-size: 1.3rem;
            }
        }

        @media (max-width: 420px) {
            .profile-stats { grid-template-columns: 1fr; }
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
                      font-size="52"
                      font-weight="600"
                      font-style="italic"
                      letter-spacing="1"
                      fill="url(#logoGrad)"
                      filter="url(#glow)">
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
            <a href="dashboard">Главная</a>
            <?php if (!empty($user['can_create_projects'])): ?>
                <a href="my_projects">Мои проекты</a>
            <?php endif; ?>
            <a href="my_orders">Мои заказы</a>
            <a href="public_files">Файлы</a>
            <?php if ($housingVisible): ?>
                <a href="housing">Недвижимость</a>
            <?php endif; ?>
            <a href="profile" class="active">Профиль</a>
            <?php if (!empty($user['is_admin'])): ?>
                <a href="admin_projects" class="admin-link">⚙ Админ-панель</a>
            <?php endif; ?>
            <a href="logout" class="logout-nav">Выход</a>
        </nav>
    </div>
</header>

<!-- ===== MAIN ===== -->
<div class="profile-wrapper">

    <!-- Hero -->
    <div class="profile-hero">
        <h1>
            <span class="gradient-text">Редактирование профиля</span>
        </h1>
        <p>Обновите свои данные и аватар</p>
    </div>

    <div class="profile-grid">

        <!-- ==== AVATAR CARD ==== -->
        <div class="avatar-card">
            <div class="avatar-display">
                <div class="avatar-wrapper">
                    <img src="<?= getAvatarUrl($user['avatar'] ?? null) ?>" class="avatar-preview" alt="Аватар" id="avatarPreview">
                </div>
                <div class="avatar-username"><?= htmlspecialchars($user['username']) ?></div>
                <?php
                $role = $user['role'];
                $roleClass = '';
                if ($role === 'Fondateur') $roleClass = 'role-fondateur';
                elseif ($role === 'Conseiller') $roleClass = 'role-conseiller';
                elseif ($role === 'Participant') $roleClass = 'role-participant';
                elseif ($role === 'Ami') $roleClass = 'role-ami';
                ?>
                <span class="avatar-role <?= $roleClass ?>">
                    <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z"/>
                    </svg>
                    <?= htmlspecialchars($role) ?>
                </span>
            </div>

            <label for="avatarInput" class="avatar-upload-btn">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/>
                    <polyline points="17 8 12 3 7 8"/>
                    <line x1="12" y1="3" x2="12" y2="15"/>
                </svg>
                Загрузить новый аватар
            </label>
            <input type="file" name="avatar" id="avatarInput" class="avatar-input-hidden" accept="image/*" form="profileForm">

            <div class="profile-stats">
                <div class="profile-stat">
                    <div class="profile-stat-label">Discord</div>
                    <div class="profile-stat-value"><?= htmlspecialchars($user['discord_id'] ?: '—') ?></div>
                </div>
                <div class="profile-stat">
                    <div class="profile-stat-label">Роль</div>
                    <div class="profile-stat-value"><?= htmlspecialchars($role) ?></div>
                </div>
            </div>
        </div>

        <!-- ==== FORM CARD ==== -->
        <div class="form-card">
            <div class="form-card-header">
                <h2>Личные данные</h2>
                <p>Изменения вступают в силу сразу после сохранения</p>
            </div>

            <?php if ($message): ?>
                <div class="alert alert-<?= $messageType ?>">
                    <?php if ($messageType === 'error'): ?>
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <circle cx="12" cy="12" r="10"/>
                            <line x1="12" y1="8" x2="12" y2="12"/>
                            <line x1="12" y1="16" x2="12.01" y2="16"/>
                        </svg>
                    <?php else: ?>
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/>
                            <polyline points="22 4 12 14.01 9 11.01"/>
                        </svg>
                    <?php endif; ?>
                    <span><?= htmlspecialchars(trim($message)) ?></span>
                </div>
            <?php endif; ?>

            <form method="post" enctype="multipart/form-data" autocomplete="off" id="profileForm">
                <div class="form-group">
                    <label for="username">Логин</label>
                    <input type="text" name="username" id="username" value="<?= htmlspecialchars($user['username']) ?>" required autocomplete="off">
                </div>

                <div class="form-group">
                    <label for="newPassword">Новый пароль</label>
                    <input type="password" name="password" id="newPassword" placeholder="Оставьте пустым, чтобы не менять" autocomplete="new-password" oninput="checkPasswordStrength(this.value)">
                    <div class="password-strength" id="passwordStrength">
                        <div class="password-strength-bar"></div>
                        <div class="password-strength-bar"></div>
                        <div class="password-strength-bar"></div>
                        <div class="password-strength-bar"></div>
                    </div>
                </div>

                <div class="form-group">
                    <label for="bio">О себе</label>
                    <textarea name="bio" id="bio" rows="3" placeholder="Расскажите о себе..."><?= htmlspecialchars($user['bio'] ?? '') ?></textarea>
                </div>

                <div class="form-group">
                    <label for="discord_id">Discord</label>
                    <input type="text" name="discord_id" id="discord_id" value="<?= htmlspecialchars($user['discord_id'] ?? '') ?>" placeholder="Например: zero_day_human">
                    <small>Оставьте пустым, чтобы отвязать Discord.</small>
                </div>

                <button type="submit" class="btn-submit">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"/>
                        <polyline points="17 21 17 13 7 13 7 21"/>
                        <polyline points="7 3 7 8 15 8"/>
                    </svg>
                    Сохранить изменения
                </button>
            </form>
        </div>
    </div>
</div>

<script>
// ========================================
// Предпросмотр аватара
// ========================================
const avatarInput = document.getElementById('avatarInput');
const avatarPreview = document.getElementById('avatarPreview');

if (avatarInput && avatarPreview) {
    avatarInput.addEventListener('change', function() {
        const file = this.files[0];
        if (file) {
            const reader = new FileReader();
            reader.onload = function(e) {
                avatarPreview.src = e.target.result;
                avatarPreview.style.transform = 'scale(1.05)';
                setTimeout(() => {
                    avatarPreview.style.transform = 'scale(1)';
                }, 200);
            };
            reader.readAsDataURL(file);
        }
    });
}

// ========================================
// Индикатор надёжности пароля
// ========================================
function checkPasswordStrength(password) {
    const bars = document.querySelectorAll('#passwordStrength .password-strength-bar');
    let strength = 0;

    if (password.length >= 8) strength++;
    if (/[a-z]/.test(password) && /[A-Z]/.test(password)) strength++;
    if (/\d/.test(password)) strength++;
    if (/[^a-zA-Z0-9]/.test(password)) strength++;

    bars.forEach((bar, i) => {
        bar.className = 'password-strength-bar';
        if (password.length === 0) return;
        if (i < strength) {
            if (strength <= 2) bar.classList.add('weak');
            else if (strength === 3) bar.classList.add('medium');
            else bar.classList.add('strong');
        }
    });
}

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