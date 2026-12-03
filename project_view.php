<?php
session_start();
if (empty($_SESSION['panel_user'])) { header('Location: login'); exit; }
require_once __DIR__ . '/../includes/db.php';
$user = $_SESSION['panel_user'];
$projectId = $_GET['id'] ?? 0;

$stmt = $pdo->prepare("SELECT * FROM panel_projects WHERE id = ?");
$stmt->execute([$projectId]);
$project = $stmt->fetch();
if (!$project) die('Проект не найден.');

$message = '';
$messageType = 'success';
if ($project['status'] === 'open' && !$project['applications_closed'] && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $text = trim($_POST['message'] ?? '');
    $discord = trim($_POST['contact_discord'] ?? '');
    if ($text && $discord) {
        $stmt = $pdo->prepare("INSERT INTO panel_applications (project_id, user_id, message, contact_discord) VALUES (?, ?, ?, ?)");
        $stmt->execute([$projectId, $user['id'], $text, $discord]);
        $message = 'Заявка успешно отправлена!';
        $messageType = 'success';
    } else {
        $message = 'Заполните все поля';
        $messageType = 'error';
    }
}

function isVideo($filename) {
    $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
    return in_array($ext, ['mp4','webm','mov']);
}

$housingVisible = 0;
$stmt = $pdo->query("SELECT housing_visible FROM panel_settings WHERE id = 1");
if ($stmt) { $row = $stmt->fetch(); $housingVisible = $row['housing_visible'] ?? 0; }
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title><?= htmlspecialchars($project['title']) ?> | Esten Panel</title>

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
        .project-wrapper {
            position: relative;
            z-index: 1;
            max-width: 1100px;
            margin: 0 auto;
            padding: 2rem 2rem 6rem;
        }

        /* Hero */
        .project-hero {
            margin-bottom: 2rem;
        }

        .back-link {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.55rem 1.1rem;
            margin-bottom: 1.5rem;
            background: var(--glass);
            border: 1px solid var(--border);
            border-radius: 12px;
            color: var(--muted);
            text-decoration: none;
            font-size: 0.85rem;
            font-weight: 500;
            backdrop-filter: blur(10px);
            transition: all 0.25s;
        }
        .back-link:hover {
            background: var(--glass-hover);
            border-color: rgba(94,234,212,0.35);
            color: var(--accent);
            transform: translateX(-3px);
        }
        .back-link svg {
            width: 16px;
            height: 16px;
        }

        .project-hero h1 {
            font-family: 'Playfair Display', serif;
            font-size: clamp(1.8rem, 4vw, 2.8rem);
            font-weight: 500;
            line-height: 1.1;
            letter-spacing: -0.02em;
            color: var(--text);
            margin-bottom: 0.8rem;
            word-break: break-word;
        }

        .project-meta {
            display: flex;
            align-items: center;
            gap: 0.8rem;
            flex-wrap: wrap;
        }

        .project-status-badge {
            display: inline-flex;
            align-items: center;
            gap: 0.4rem;
            padding: 0.4rem 1rem;
            border-radius: 999px;
            font-size: 0.75rem;
            font-weight: 600;
            letter-spacing: 0.3px;
            border: 1px solid;
        }

        .status-in_progress {
            background: rgba(94,234,212,0.12);
            color: var(--accent);
            border-color: rgba(94,234,212,0.4);
        }
        .status-completed {
            background: rgba(74,222,128,0.12);
            color: var(--success);
            border-color: rgba(74,222,128,0.4);
        }
        .status-open {
            background: rgba(59,130,246,0.12);
            color: #60a5fa;
            border-color: rgba(59,130,246,0.4);
        }
        .status-closed {
            background: rgba(122,139,163,0.12);
            color: var(--muted);
            border-color: rgba(122,139,163,0.35);
        }

        .status-dot {
            width: 7px;
            height: 7px;
            border-radius: 50%;
            background: currentColor;
            box-shadow: 0 0 8px currentColor;
            animation: statusPulse 2s ease-in-out infinite;
        }

        @keyframes statusPulse {
            0%, 100% { opacity: 1; transform: scale(1); }
            50% { opacity: 0.5; transform: scale(0.85); }
        }

        .project-date {
            display: inline-flex;
            align-items: center;
            gap: 0.4rem;
            color: var(--muted-soft);
            font-size: 0.82rem;
        }
        .project-date svg {
            width: 14px;
            height: 14px;
        }

        /* ============================================
           MEDIA CARD
        ============================================ */
        .media-card {
            position: relative;
            background: linear-gradient(160deg, rgba(10,18,36,0.75), rgba(5,8,16,0.75));
            backdrop-filter: blur(24px);
            -webkit-backdrop-filter: blur(24px);
            border: 1px solid rgba(94,234,212,0.15);
            border-radius: 24px;
            overflow: hidden;
            margin-bottom: 1.5rem;
            box-shadow:
                0 24px 60px rgba(0,0,0,0.5),
                0 0 60px rgba(94,234,212,0.05);
        }

        .media-card::before {
            content: '';
            position: absolute;
            top: 0; left: 0; right: 0;
            height: 1px;
            background: linear-gradient(90deg, transparent, rgba(94,234,212,0.5), transparent);
            z-index: 2;
        }

        .media-container {
            position: relative;
            width: 100%;
            background: rgba(0,0,0,0.4);
            display: flex;
            align-items: center;
            justify-content: center;
            overflow: hidden;
        }

        .project-video {
            width: 100%;
            max-height: 70vh;
            display: block;
            background: #000;
        }

        .project-image {
            width: 100%;
            max-height: 70vh;
            object-fit: contain;
            display: block;
        }

        .no-media {
            padding: 4rem 2rem;
            text-align: center;
            color: var(--muted-soft);
        }
        .no-media-icon {
            font-size: 3rem;
            margin-bottom: 0.8rem;
            opacity: 0.5;
        }

        /* ============================================
           DESCRIPTION CARD
        ============================================ */
        .description-card {
            position: relative;
            background: linear-gradient(160deg, rgba(10,18,36,0.75), rgba(5,8,16,0.75));
            backdrop-filter: blur(24px);
            -webkit-backdrop-filter: blur(24px);
            border: 1px solid rgba(94,234,212,0.15);
            border-radius: 24px;
            padding: 2rem 2.5rem;
            margin-bottom: 1.5rem;
            box-shadow:
                0 24px 60px rgba(0,0,0,0.5),
                0 0 60px rgba(94,234,212,0.05);
        }

        .description-card::before {
            content: '';
            position: absolute;
            top: 0; left: 0; right: 0;
            height: 1px;
            background: linear-gradient(90deg, transparent, rgba(94,234,212,0.5), transparent);
        }

        .description-header {
            display: flex;
            align-items: center;
            gap: 0.8rem;
            margin-bottom: 1.2rem;
            padding-bottom: 1rem;
            border-bottom: 1px solid var(--border);
        }

        .description-header::before {
            content: '';
            width: 4px;
            height: 1.3rem;
            background: linear-gradient(180deg, var(--accent), var(--accent-3));
            border-radius: 2px;
            box-shadow: 0 0 12px rgba(94,234,212,0.6);
        }

        .description-header h2 {
            font-family: 'Playfair Display', serif;
            font-size: 1.3rem;
            font-weight: 500;
            color: var(--text);
            margin: 0;
        }

        .description-text {
            color: var(--muted);
            font-size: 0.95rem;
            line-height: 1.8;
            white-space: pre-wrap;
        }

        /* ============================================
           APPLY CARD
        ============================================ */
        .apply-card {
            position: relative;
            background: linear-gradient(160deg, rgba(10,18,36,0.85), rgba(5,8,16,0.85));
            backdrop-filter: blur(24px);
            -webkit-backdrop-filter: blur(24px);
            border: 1px solid rgba(94,234,212,0.25);
            border-radius: 24px;
            padding: 2rem 2.5rem;
            box-shadow:
                0 24px 60px rgba(0,0,0,0.6),
                0 0 80px rgba(94,234,212,0.08);
            overflow: hidden;
        }

        .apply-card::before {
            content: '';
            position: absolute;
            top: 0; left: 0; right: 0;
            height: 1px;
            background: linear-gradient(90deg, transparent, rgba(94,234,212,0.7), transparent);
        }

        .apply-header {
            display: flex;
            align-items: center;
            gap: 1rem;
            margin-bottom: 1.8rem;
            padding-bottom: 1.2rem;
            border-bottom: 1px solid var(--border);
        }

        .apply-icon {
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

        .apply-header-text h3 {
            font-family: 'Playfair Display', serif;
            font-size: 1.3rem;
            font-weight: 500;
            color: var(--text);
            margin-bottom: 0.2rem;
        }

        .apply-header-text p {
            color: var(--muted);
            font-size: 0.85rem;
        }

        /* Форма */
        .form-group {
            margin-bottom: 1.2rem;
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
            padding: 0.9rem 1.1rem;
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
            min-height: 110px;
            line-height: 1.6;
        }

        .btn-submit {
            width: 100%;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0.6rem;
            padding: 1rem 2rem;
            margin-top: 0.5rem;
            font-family: 'Inter', sans-serif;
            font-size: 0.92rem;
            font-weight: 600;
            letter-spacing: 0.3px;
            border-radius: 14px;
            cursor: pointer;
            border: none;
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
            background: linear-gradient(135deg, transparent, rgba(255,255,255,0.25), transparent);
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

        .btn-submit svg {
            width: 16px;
            height: 16px;
        }

        /* Alert */
        .alert {
            display: flex;
            align-items: center;
            gap: 0.6rem;
            padding: 0.85rem 1rem;
            border-radius: 12px;
            font-size: 0.88rem;
            margin-bottom: 1.3rem;
            animation: alertIn 0.4s ease;
        }

        @keyframes alertIn {
            from { opacity: 0; transform: translateY(-8px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .alert svg { width: 18px; height: 18px; flex-shrink: 0; }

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

        /* ============================================
           CLOSED NOTICE
        ============================================ */
        .closed-notice {
            position: relative;
            display: flex;
            align-items: center;
            gap: 1.2rem;
            padding: 1.5rem 2rem;
            background: rgba(255,255,255,0.02);
            border: 1px dashed var(--border);
            border-radius: 20px;
            backdrop-filter: blur(20px);
        }

        .closed-icon {
            width: 52px;
            height: 52px;
            border-radius: 14px;
            background: rgba(255,255,255,0.04);
            border: 1px solid var(--border);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.4rem;
            flex-shrink: 0;
        }

        .closed-text h4 {
            font-family: 'Playfair Display', serif;
            font-size: 1.1rem;
            font-weight: 500;
            margin-bottom: 0.2rem;
        }

        .closed-text p {
            color: var(--muted);
            font-size: 0.85rem;
            line-height: 1.5;
        }

        .closed-notice.warning .closed-text h4 { color: var(--warning); }
        .closed-notice.success .closed-text h4 { color: var(--success); }
        .closed-notice.default .closed-text h4 { color: var(--muted); }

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

            .project-wrapper { padding: 1.5rem 1.2rem 4rem; }

            .project-hero h1 { font-size: 1.5rem; }

            .media-card, .description-card, .apply-card { border-radius: 20px; }

            .description-card, .apply-card { padding: 1.5rem 1.3rem; }
            .description-header h2 { font-size: 1.1rem; }
            .apply-header { flex-direction: column; text-align: center; gap: 0.8rem; }
            .apply-header-text h3 { font-size: 1.15rem; }

            .closed-notice { flex-direction: column; text-align: center; padding: 1.5rem 1.2rem; }

            .project-video, .project-image { max-height: 50vh; }
        }

        @media (max-width: 420px) {
            .form-group input, .form-group textarea { padding: 0.75rem 0.9rem; }
            .btn-submit { padding: 0.85rem 1.5rem; font-size: 0.85rem; }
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
            <?php if (!empty($user['is_admin'])): ?>
                <a href="admin_projects" class="admin-link">⚙ Админ-панель</a>
            <?php endif; ?>
            <a href="logout" class="logout-nav">Выход</a>
        </nav>
    </div>
</header>

<!-- ===== MAIN ===== -->
<div class="project-wrapper">

    <!-- Кнопка назад -->
    <a href="dashboard" class="back-link">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
            <line x1="19" y1="12" x2="5" y2="12"/>
            <polyline points="12 19 5 12 12 5"/>
        </svg>
        Назад к проектам
    </a>

    <!-- Hero -->
    <div class="project-hero">
        <h1><?= htmlspecialchars($project['title']) ?></h1>
        <div class="project-meta">
            <?php if ($project['status'] === 'in_progress'): ?>
                <span class="project-status-badge status-in_progress">
                    <span class="status-dot"></span>
                    ⚙ В работе
                </span>
            <?php elseif ($project['status'] === 'completed'): ?>
                <span class="project-status-badge status-completed">
                    <span class="status-dot"></span>
                    ✓ Завершён
                </span>
            <?php elseif ($project['applications_closed']): ?>
                <span class="project-status-badge status-closed">
                    <span class="status-dot"></span>
                    Приём закрыт
                </span>
            <?php else: ?>
                <span class="project-status-badge status-open">
                    <span class="status-dot"></span>
                    Открыт для заявок
                </span>
            <?php endif; ?>

            <?php if (!empty($project['created_at'])): ?>
                <span class="project-date">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <rect x="3" y="4" width="18" height="18" rx="2" ry="2"/>
                        <line x1="16" y1="2" x2="16" y2="6"/>
                        <line x1="8" y1="2" x2="8" y2="6"/>
                        <line x1="3" y1="10" x2="21" y2="10"/>
                    </svg>
                    <?= date('d.m.Y H:i', strtotime($project['created_at'])) ?>
                </span>
            <?php endif; ?>
        </div>
    </div>

    <!-- Медиа -->
    <div class="media-card">
        <div class="media-container">
            <?php if (isVideo($project['file_path'])): ?>
                <video class="project-video" controls autoplay>
                    <source src="/uploads/<?= $project['file_path'] ?>" type="video/<?= pathinfo($project['file_path'], PATHINFO_EXTENSION) ?>">
                </video>
            <?php elseif ($project['file_path']): ?>
                <img src="/uploads/<?= $project['file_path'] ?>" alt="<?= htmlspecialchars($project['title']) ?>" class="project-image">
            <?php else: ?>
                <div class="no-media">
                    <div class="no-media-icon">🖼️</div>
                    <p>Изображение отсутствует</p>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Описание -->
    <div class="description-card">
        <div class="description-header">
            <h2>Описание проекта</h2>
        </div>
        <div class="description-text"><?= nl2br(htmlspecialchars($project['description'])) ?></div>
    </div>

    <!-- Форма заявки / уведомление -->
    <?php if ($project['status'] === 'open' && !$project['applications_closed']): ?>
        <div class="apply-card">
            <div class="apply-header">
                <div class="apply-icon">📝</div>
                <div class="apply-header-text">
                    <h3>Отправить заявку</h3>
                    <p>Расскажите о своём опыте и укажите Discord для связи</p>
                </div>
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
                    <span><?= htmlspecialchars($message) ?></span>
                </div>
            <?php endif; ?>

            <form method="post">
                <div class="form-group">
                    <label for="message">Ваше предложение / опыт</label>
                    <textarea name="message" id="message" rows="5" placeholder="Расскажите, что вы можете предложить для этого проекта..." required></textarea>
                </div>
                <div class="form-group">
                    <label for="contact_discord">Ваш Discord</label>
                    <input type="text" name="contact_discord" id="contact_discord" placeholder="Например: zero_day_human" required value="<?= htmlspecialchars($user['discord_id'] ?? '') ?>">
                </div>
                <button type="submit" class="btn-submit">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                        <line x1="22" y1="2" x2="11" y2="13"/>
                        <polygon points="22 2 15 22 11 13 2 9 22 2"/>
                    </svg>
                    Отправить заявку
                </button>
            </form>
        </div>
    <?php else: ?>
        <div class="closed-notice <?php
            if ($project['status'] === 'in_progress') echo 'warning';
            elseif ($project['status'] === 'completed') echo 'success';
            else echo 'default';
        ?>">
            <div class="closed-icon">
                <?php if ($project['status'] === 'in_progress'): ?>⚙️
                <?php elseif ($project['status'] === 'completed'): ?>✅
                <?php else: ?>🔒
                <?php endif; ?>
            </div>
            <div class="closed-text">
                <?php if ($project['status'] === 'in_progress'): ?>
                    <h4>Проект уже выполняется</h4>
                    <p>Этот проект был назначен другому участнику клана. Заявки больше не принимаются.</p>
                <?php elseif ($project['status'] === 'completed'): ?>
                    <h4>Проект завершён</h4>
                    <p>Работа над этим проектом успешно завершена. Спасибо всем, кто принимал участие!</p>
                <?php else: ?>
                    <h4>Приём заявок закрыт</h4>
                    <p>Администрация приостановила приём заявок на этот проект.</p>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>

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