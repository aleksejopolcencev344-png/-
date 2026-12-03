<?php
session_start();
if (empty($_SESSION['panel_user'])) { header('Location: login'); exit; }
require_once __DIR__ . '/../includes/db.php';
$currentUser = $_SESSION['panel_user'];

// Если админ хочет посмотреть чужой паспорт
$displayUserId = $currentUser['id'];
if ($currentUser['is_admin'] && isset($_GET['view_as_user'])) {
    $displayUserId = (int)$_GET['view_as_user'];
}

// Получаем паспорт
$stmt = $pdo->prepare("SELECT p.*, u.username, u.avatar, u.role, u.discord_id, u.minecraft_nick, u.bio, u.created_at 
                       FROM passports p 
                       JOIN panel_users u ON p.user_id = u.id 
                       WHERE p.user_id = ?");
$stmt->execute([$displayUserId]);
$passport = $stmt->fetch();

if (!$passport) {
    die('
    <!DOCTYPE html>
    <html lang="ru">
    <head>
        <meta charset="UTF-8">
        <title>Паспорт не найден | Estén</title>
        <style>
            body {
                background: #050810;
                color: #e8f0fa;
                font-family: "Inter", sans-serif;
                display: flex;
                align-items: center;
                justify-content: center;
                min-height: 100vh;
                margin: 0;
                text-align: center;
            }
            .msg {
                max-width: 400px;
                padding: 2.5rem;
                background: rgba(255,255,255,0.03);
                border: 1px solid rgba(255,255,255,0.08);
                border-radius: 24px;
            }
            .msg h2 { color: #5eead4; font-family: "Playfair Display", serif; margin-bottom: 0.5rem; }
            .msg a { color: #5eead4; text-decoration: none; border-bottom: 1px solid rgba(94,234,212,0.3); }
        </style>
    </head>
    <body>
        <div class="msg">
            <h2>📭 Паспорт не найден</h2>
            <p style="color: #7a8ba3; line-height: 1.6;">У этого пользователя пока нет паспорта.</p>
            <p><a href="dashboard">← Вернуться в панель</a></p>
        </div>
    </body>
    </html>');
}

// Дополнительные поля
$extraFields = $pdo->prepare("SELECT * FROM passport_extra_fields WHERE passport_id = ?");
$extraFields->execute([$passport['id']]);
$extraFields = $extraFields->fetchAll();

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
    <title>Паспорт резидента | Estén</title>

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
        .passport-wrapper {
            position: relative;
            z-index: 1;
            max-width: 1200px;
            margin: 0 auto;
            padding: 2rem 2rem 6rem;
        }

        /* Hero */
        .passport-hero {
            text-align: center;
            margin-bottom: 2.5rem;
        }

        .passport-hero h1 {
            font-family: 'Playfair Display', serif;
            font-size: clamp(2rem, 4vw, 3rem);
            font-weight: 500;
            line-height: 1.1;
            letter-spacing: -0.02em;
            margin-bottom: 0.5rem;
        }

        .passport-hero h1 .gradient-text {
            background: linear-gradient(120deg, #ffffff 0%, #c8fff0 30%, var(--accent) 55%, var(--accent-3) 80%, var(--accent-2) 100%);
            -webkit-background-clip: text;
            background-clip: text;
            -webkit-text-fill-color: transparent;
            background-size: 200% 200%;
            animation: gradientShift 8s ease infinite;
        }

        .passport-hero p {
            color: var(--muted);
            font-size: 0.95rem;
        }

        @keyframes gradientShift {
            0%, 100% { background-position: 0% 50%; }
            50% { background-position: 100% 50%; }
        }

        /* ============================================
           PASSPORT CARD
        ============================================ */
        .passport-card {
            position: relative;
            max-width: 620px;
            margin: 0 auto;
            background: linear-gradient(160deg, rgba(10,18,36,0.9), rgba(5,8,16,0.9));
            backdrop-filter: blur(24px);
            -webkit-backdrop-filter: blur(24px);
            border: 1px solid rgba(94,234,212,0.25);
            border-radius: 28px;
            padding: 0;
            box-shadow:
                0 32px 80px rgba(0,0,0,0.7),
                0 0 60px rgba(94,234,212,0.1);
            overflow: hidden;
            animation: passportIn 0.6s cubic-bezier(0.4, 0, 0.2, 1);
        }

        @keyframes passportIn {
            from { opacity: 0; transform: translateY(24px) scale(0.97); }
            to { opacity: 1; transform: translateY(0) scale(1); }
        }

        /* Верхняя декоративная полоса */
        .passport-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
            background: linear-gradient(90deg,
                transparent,
                var(--accent) 20%,
                var(--accent-3) 50%,
                var(--accent) 80%,
                transparent);
            z-index: 5;
        }

        /* Декоративный фон с водяными знаками */
        .passport-bg-decoration {
            position: absolute;
            inset: 0;
            pointer-events: none;
            overflow: hidden;
            z-index: 0;
        }

        .passport-bg-decoration::before {
            content: '⚜';
            position: absolute;
            top: -20px;
            right: -20px;
            font-size: 14rem;
            color: rgba(94,234,212,0.03);
            line-height: 1;
            font-family: 'Playfair Display', serif;
        }

        .passport-bg-decoration::after {
            content: 'ESTÉN';
            position: absolute;
            bottom: 40px;
            left: -30px;
            font-family: 'Playfair Display', serif;
            font-size: 8rem;
            font-weight: 700;
            color: rgba(94,234,212,0.02);
            letter-spacing: 0.1em;
            transform: rotate(-12deg);
            white-space: nowrap;
            line-height: 1;
        }

        /* Верхний заголовок паспорта */
        .passport-header-top {
            position: relative;
            z-index: 2;
            padding: 2rem 2.5rem 1.5rem;
            text-align: center;
            border-bottom: 1px solid rgba(255,255,255,0.06);
            background: linear-gradient(180deg, rgba(94,234,212,0.06), transparent);
        }

        .passport-emblem {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 52px;
            height: 52px;
            border-radius: 50%;
            background: linear-gradient(135deg, rgba(94,234,212,0.2), rgba(59,130,246,0.15));
            border: 1px solid rgba(94,234,212,0.4);
            font-size: 1.5rem;
            margin-bottom: 0.8rem;
            box-shadow: 0 0 20px rgba(94,234,212,0.25);
        }

        .passport-title {
            font-family: 'Playfair Display', serif;
            font-size: 1.5rem;
            font-weight: 600;
            letter-spacing: 3px;
            text-transform: uppercase;
            background: linear-gradient(120deg, #ffffff, var(--accent));
            -webkit-background-clip: text;
            background-clip: text;
            -webkit-text-fill-color: transparent;
            margin-bottom: 0.3rem;
        }

        .passport-subtitle {
            font-size: 0.75rem;
            color: var(--muted);
            letter-spacing: 2px;
            text-transform: uppercase;
            font-weight: 500;
        }

        /* Блок с аватаром и именем */
        .passport-identity {
            position: relative;
            z-index: 2;
            display: flex;
            align-items: center;
            gap: 1.5rem;
            padding: 2rem 2.5rem;
            border-bottom: 1px solid rgba(255,255,255,0.06);
        }

        .passport-avatar-wrapper {
            position: relative;
            flex-shrink: 0;
        }

        .passport-avatar {
            width: 100px;
            height: 100px;
            border-radius: 50%;
            border: 3px solid var(--accent);
            object-fit: cover;
            background: #0a1224;
            box-shadow:
                0 0 0 5px rgba(94,234,212,0.08),
                0 8px 24px rgba(0,0,0,0.5),
                0 0 30px rgba(94,234,212,0.2);
        }

        .passport-avatar-wrapper::after {
            content: '';
            position: absolute;
            inset: -10px;
            border-radius: 50%;
            border: 1px solid rgba(94,234,212,0.2);
            animation: pulseRing 3s ease-in-out infinite;
            pointer-events: none;
        }

        @keyframes pulseRing {
            0%, 100% { transform: scale(1); opacity: 1; }
            50% { transform: scale(1.06); opacity: 0.5; }
        }

        .passport-name-block {
            flex: 1;
            min-width: 0;
        }

        .passport-name-label {
            font-size: 0.7rem;
            color: var(--muted-soft);
            letter-spacing: 2px;
            text-transform: uppercase;
            margin-bottom: 0.3rem;
        }

        .passport-name {
            font-family: 'Playfair Display', serif;
            font-size: 1.6rem;
            font-weight: 500;
            color: var(--text);
            line-height: 1.15;
            word-break: break-word;
            margin-bottom: 0.5rem;
        }

        .passport-role-badge {
            display: inline-flex;
            align-items: center;
            gap: 0.4rem;
            padding: 0.3rem 0.9rem;
            border-radius: 999px;
            font-size: 0.75rem;
            font-weight: 600;
            letter-spacing: 0.5px;
            border: 1px solid;
            background: rgba(94,234,212,0.1);
            color: var(--accent);
            border-color: rgba(94,234,212,0.3);
        }
        .passport-role-badge.role-fondateur { background: rgba(255,193,7,0.1); color: #ffc107; border-color: rgba(255,193,7,0.3); }
        .passport-role-badge.role-conseiller { background: rgba(124,92,224,0.1); color: #a78bfa; border-color: rgba(124,92,224,0.3); }
        .passport-role-badge.role-participant { background: rgba(94,234,212,0.1); color: var(--accent); border-color: rgba(94,234,212,0.3); }
        .passport-role-badge.role-ami { background: rgba(122,139,163,0.1); color: var(--muted); border-color: rgba(122,139,163,0.3); }

        /* Поля паспорта */
        .passport-fields {
            position: relative;
            z-index: 2;
            padding: 1rem 2.5rem;
        }

        .passport-field {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 1rem;
            padding: 0.9rem 0;
            border-bottom: 1px dashed rgba(255,255,255,0.06);
        }

        .passport-field:last-child {
            border-bottom: none;
        }

        .passport-field .label {
            color: var(--muted-soft);
            font-size: 0.72rem;
            letter-spacing: 1.5px;
            text-transform: uppercase;
            font-weight: 500;
            flex-shrink: 0;
        }

        .passport-field .value {
            color: var(--text);
            font-weight: 500;
            font-size: 0.92rem;
            text-align: right;
            word-break: break-word;
        }

        .passport-field.highlight .value {
            color: var(--accent);
            font-family: 'Courier New', monospace;
            font-weight: 600;
            letter-spacing: 1px;
        }

        /* Нижний блок подписи */
        .passport-footer {
            position: relative;
            z-index: 2;
            padding: 1.5rem 2.5rem 2rem;
            border-top: 1px solid rgba(255,255,255,0.06);
            background: linear-gradient(0deg, rgba(94,234,212,0.04), transparent);
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 1rem;
        }

        .passport-footer-text {
            color: var(--muted-soft);
            font-size: 0.72rem;
            line-height: 1.5;
            max-width: 60%;
        }

        .passport-signature {
            font-family: 'Playfair Display', serif;
            font-style: italic;
            font-size: 1.05rem;
            color: var(--accent);
            text-align: right;
            flex-shrink: 0;
            text-shadow: 0 0 20px rgba(94,234,212,0.3);
        }

        .passport-seal {
            position: absolute;
            bottom: 20px;
            right: 25px;
            width: 70px;
            height: 70px;
            border-radius: 50%;
            border: 2px dashed rgba(94,234,212,0.25);
            display: flex;
            align-items: center;
            justify-content: center;
            font-family: 'Playfair Display', serif;
            font-size: 0.65rem;
            color: rgba(94,234,212,0.4);
            text-align: center;
            line-height: 1.2;
            letter-spacing: 1px;
            transform: rotate(-15deg);
            pointer-events: none;
        }

        /* Кнопка назад */
        .back-btn-wrap {
            text-align: center;
            margin-top: 2.5rem;
        }

        .back-btn {
            display: inline-flex;
            align-items: center;
            gap: 0.6rem;
            padding: 0.85rem 2rem;
            background: var(--glass);
            color: var(--text);
            border: 1px solid var(--border);
            border-radius: 14px;
            text-decoration: none;
            font-size: 0.9rem;
            font-weight: 500;
            backdrop-filter: blur(10px);
            transition: all 0.25s cubic-bezier(0.4, 0, 0.2, 1);
        }
        .back-btn:hover {
            background: var(--glass-hover);
            border-color: rgba(94,234,212,0.35);
            color: var(--accent);
            transform: translateY(-2px);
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

            .passport-wrapper { padding: 1.5rem 1rem 4rem; }

            .passport-hero { margin-bottom: 1.5rem; }
            .passport-hero h1 { font-size: 1.8rem; }

            .passport-header-top {
                padding: 1.5rem 1.5rem 1.2rem;
            }
            .passport-emblem {
                width: 44px;
                height: 44px;
                font-size: 1.3rem;
            }
            .passport-title { font-size: 1.15rem; letter-spacing: 2px; }
            .passport-subtitle { font-size: 0.68rem; letter-spacing: 1.5px; }

            .passport-identity {
                flex-direction: column;
                text-align: center;
                padding: 1.5rem 1.5rem;
                gap: 1rem;
            }
            .passport-avatar { width: 86px; height: 86px; }
            .passport-name { font-size: 1.35rem; text-align: center; }
            .passport-name-label { text-align: center; }
            .passport-role-badge { font-size: 0.7rem; }

            .passport-fields {
                padding: 0.5rem 1.5rem;
            }
            .passport-field {
                flex-direction: column;
                align-items: flex-start;
                gap: 0.25rem;
                padding: 0.75rem 0;
            }
            .passport-field .value {
                text-align: left;
                font-size: 0.88rem;
            }
            .passport-field .label { font-size: 0.68rem; }

            .passport-footer {
                flex-direction: column;
                text-align: center;
                padding: 1.2rem 1.5rem 1.5rem;
                gap: 0.8rem;
            }
            .passport-footer-text { max-width: 100%; }
            .passport-signature { text-align: center; font-size: 0.95rem; }

            .passport-seal {
                width: 56px;
                height: 56px;
                font-size: 0.55rem;
                bottom: 15px;
                right: 15px;
            }

            .back-btn { padding: 0.75rem 1.5rem; font-size: 0.85rem; }
        }

        @media (max-width: 420px) {
            .passport-title { font-size: 1rem; letter-spacing: 1.5px; }
            .passport-name { font-size: 1.2rem; }
            .passport-seal { display: none; }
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
            <?php if (!$currentUser['is_admin'] || $displayUserId == $currentUser['id']): ?>
                <a href="profile">Профиль</a>
                <a href="my_orders">Мои заказы</a>
                <a href="public_files">Файлы</a>
            <?php endif; ?>
            <a href="passport" class="active">Паспорт</a>
            <?php if ($currentUser['is_admin']): ?>
                <a href="admin_projects" class="admin-link">⚙ Админ-панель</a>
            <?php endif; ?>
            <a href="logout" class="logout-nav">Выход</a>
        </nav>
    </div>
</header>

<!-- ===== MAIN ===== -->
<div class="passport-wrapper">

    <!-- Hero -->
    <div class="passport-hero">
        <h1>
            <span class="gradient-text">Паспорт резидента</span>
        </h1>
        <p>Официальный документ графства Estén</p>
    </div>

    <!-- Паспорт -->
    <div class="passport-card">
        <div class="passport-bg-decoration"></div>

        <!-- Верхний заголовок -->
        <div class="passport-header-top">
            <div class="passport-emblem">⚜</div>
            <div class="passport-title">Паспорт резидента</div>
            <div class="passport-subtitle">Comté libre — Estén</div>
        </div>

        <!-- Блок личности -->
        <div class="passport-identity">
            <div class="passport-avatar-wrapper">
                <img src="<?= getAvatarUrl($passport['avatar']) ?>" class="passport-avatar" alt="Аватар">
            </div>
            <div class="passport-name-block">
                <div class="passport-name-label">Имя резидента</div>
                <div class="passport-name"><?= htmlspecialchars($passport['minecraft_nick'] ?: $passport['username']) ?></div>
                <?php
                $role = $passport['role'];
                $roleClass = '';
                if ($role === 'Fondateur') $roleClass = 'role-fondateur';
                elseif ($role === 'Conseiller') $roleClass = 'role-conseiller';
                elseif ($role === 'Participant') $roleClass = 'role-participant';
                elseif ($role === 'Ami') $roleClass = 'role-ami';
                ?>
                <span class="passport-role-badge <?= $roleClass ?>">
                    <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z"/>
                    </svg>
                    <?= htmlspecialchars($role) ?>
                </span>
            </div>
        </div>

        <!-- Поля паспорта -->
        <div class="passport-fields">
            <div class="passport-field highlight">
                <span class="label">Номер паспорта</span>
                <span class="value"><?= htmlspecialchars($passport['passport_number']) ?></span>
            </div>
            <div class="passport-field">
                <span class="label">Discord ID</span>
                <span class="value"><?= htmlspecialchars($passport['discord_id'] ?: '—') ?></span>
            </div>
            <div class="passport-field">
                <span class="label">Дата выдачи</span>
                <span class="value"><?= date('d.m.Y', strtotime($passport['issued_date'])) ?></span>
            </div>
            <div class="passport-field">
                <span class="label">Кем выдан</span>
                <span class="value"><?= htmlspecialchars($passport['issued_by']) ?></span>
            </div>

            <?php foreach ($extraFields as $ef): ?>
                <div class="passport-field">
                    <span class="label"><?= htmlspecialchars($ef['field_name']) ?></span>
                    <span class="value"><?= htmlspecialchars($ef['field_value']) ?></span>
                </div>
            <?php endforeach; ?>
        </div>

        <!-- Подвал подписи -->
        <div class="passport-footer">
            <div class="passport-footer-text">
                Настоящий паспорт подтверждает статус резидента<br>
                графства Estén и действует на всей территории.
            </div>
            <div class="passport-signature">
                ⚜ Estén ⚜
            </div>
            <div class="passport-seal">
                OFFICIEL<br>ESTÉN<br>★
            </div>
        </div>
    </div>

    <!-- Кнопка назад -->
    <div class="back-btn-wrap">
        <a href="dashboard" class="back-btn">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                <line x1="19" y1="12" x2="5" y2="12"/>
                <polyline points="12 19 5 12 12 5"/>
            </svg>
            Вернуться в панель
        </a>
    </div>
</div>

<script>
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