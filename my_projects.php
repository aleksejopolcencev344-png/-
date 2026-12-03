<?php
session_start();
if (empty($_SESSION['panel_user'])) { header('Location: login'); exit; }
require_once __DIR__ . '/../includes/db.php';
$user = $_SESSION['panel_user'];

if (!$user['can_create_projects']) {
    die('Доступ запрещён');
}

// ===== Уведомления =====
$notifications = [];
$unreadCount = 0;
$stmt = $pdo->prepare("SELECT id, title, message, created_at, is_read FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 5");
$stmt->execute([$user['id']]);
$notifications = $stmt->fetchAll();
$stmt = $pdo->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0");
$stmt->execute([$user['id']]);
$unreadCount = $stmt->fetchColumn();

$message = '';
$messageType = 'success';
$maxProjects = 3;

$approvedCount = $pdo->prepare("SELECT COUNT(*) FROM user_projects WHERE user_id = ? AND status = 'approved'");
$approvedCount->execute([$user['id']]);
$approvedCount = $approvedCount->fetchColumn();

$publishedCount = $pdo->prepare("SELECT COUNT(*) FROM panel_projects WHERE owner_id = ? AND status IN ('open','in_progress')");
$publishedCount->execute([$user['id']]);
$publishedCount = $publishedCount->fetchColumn();

$currentWorkCount = $approvedCount + $publishedCount;

$image_extensions = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
$extra_allowed_extensions = ['zip', 'rar', '7z', 'schem', 'schematic', 'nbt', 'mcstructure', 'litematic', 'pdf', 'doc', 'docx', 'txt', 'mp3', 'wav'];
$video_allowed_extensions = ['mp4', 'webm', 'ogg']; // ДОБАВЛЕНО

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['create'])) {
    if ($currentWorkCount >= $maxProjects) {
        $message = 'Достигнут лимит активных проектов (максимум 3).';
        $messageType = 'error';
    } else {
        $title = trim($_POST['title'] ?? '');
        $desc = trim($_POST['description'] ?? '');
        $image = $_FILES['image'] ?? null;
        $video = $_FILES['video'] ?? null; // ДОБАВЛЕНО
        $extraFile = $_FILES['extra_file'] ?? null;

        if (!$title || !$image || $image['error'] !== UPLOAD_ERR_OK) {
            $message = 'Заполните название и выберите изображение.';
            $messageType = 'error';
        } else {
            $imageExt = strtolower(pathinfo($image['name'], PATHINFO_EXTENSION));
            if (!in_array($imageExt, $image_extensions)) {
                $message = 'Недопустимый формат изображения. Разрешены: JPG, PNG, GIF, WEBP.';
                $messageType = 'error';
            } else {
                $uploadDir = __DIR__ . '/../uploads/';
                if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);

                $imageFilename = uniqid('userproj_img_') . '.' . $imageExt;
                if (!move_uploaded_file($image['tmp_name'], $uploadDir . $imageFilename)) {
                    $message = 'Ошибка сохранения изображения.';
                    $messageType = 'error';
                } else {
                    // ДОБАВЛЕНА ОБРАБОТКА ВИДЕО
                    $videoFilePath = null;
                    if ($video && $video['error'] === UPLOAD_ERR_OK) {
                        $vidExt = strtolower(pathinfo($video['name'], PATHINFO_EXTENSION));
                        if (in_array($vidExt, $video_allowed_extensions)) {
                            $vidFilename = uniqid('userproj_vid_') . '.' . $vidExt;
                            if (move_uploaded_file($video['tmp_name'], $uploadDir . $vidFilename)) {
                                $videoFilePath = $vidFilename;
                            }
                        } else {
                            $message = 'Недопустимый формат видео. Разрешены: MP4, WEBM, OGG.';
                            $messageType = 'error';
                            @unlink($uploadDir . $imageFilename);
                        }
                    }

                    $extraFilePath = null;
                    $extraOriginalName = null;
                    if (!$message && $extraFile && $extraFile['error'] === UPLOAD_ERR_OK) {
                        $extraExt = strtolower(pathinfo($extraFile['name'], PATHINFO_EXTENSION));
                        if (in_array($extraExt, $extra_allowed_extensions)) {
                            $extraFilename = uniqid('userproj_extra_') . '.' . $extraExt;
                            if (move_uploaded_file($extraFile['tmp_name'], $uploadDir . $extraFilename)) {
                                $extraFilePath = $extraFilename;
                                $extraOriginalName = $extraFile['name'];
                            }
                        } else {
                            $message = 'Недопустимый тип дополнительного файла.';
                            $messageType = 'error';
                            @unlink($uploadDir . $imageFilename);
                            if ($videoFilePath) @unlink($uploadDir . $videoFilePath);
                        }
                    }

                    if (!$message) {
                        // ОБНОВЛЕН INSERT
                        $stmt = $pdo->prepare("INSERT INTO user_projects (user_id, title, description, image_path, original_filename, video_path, extra_file_path, extra_original_filename, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'pending')");
                        $stmt->execute([$user['id'], $title, $desc, $imageFilename, $image['name'], $videoFilePath, $extraFilePath, $extraOriginalName]);
                        $message = 'Проект отправлен на проверку!';
                        $messageType = 'success';
                    }
                }
            }
        }
    }
}

if (isset($_GET['delete_own_project'])) {
    $projId = $_GET['delete_own_project'];
    $stmt = $pdo->prepare("SELECT * FROM user_projects WHERE id = ? AND user_id = ?");
    $stmt->execute([$projId, $user['id']]);
    $proj = $stmt->fetch();
    if ($proj && $proj['status'] !== 'published') {
        @unlink(__DIR__ . '/../uploads/' . $proj['image_path']);
        if ($proj['extra_file_path']) @unlink(__DIR__ . '/../uploads/' . $proj['extra_file_path']);
        if ($proj['video_path']) @unlink(__DIR__ . '/../uploads/' . $proj['video_path']); // ДОБАВЛЕНО
        $stmt = $pdo->prepare("DELETE FROM user_projects WHERE id = ?");
        $stmt->execute([$projId]);
        header('Location: my_projects');
        exit;
    }
}

if (isset($_GET['delete_published_project'])) {
    $projId = $_GET['delete_published_project'];
    $stmt = $pdo->prepare("SELECT * FROM panel_projects WHERE id = ? AND owner_id = ?");
    $stmt->execute([$projId, $user['id']]);
    $proj = $stmt->fetch();
    if ($proj) {
        @unlink(__DIR__ . '/../uploads/' . $proj['file_path']);
        if ($proj['extra_file_path']) @unlink(__DIR__ . '/../uploads/' . $proj['extra_file_path']);
        if ($proj['video_path']) @unlink(__DIR__ . '/../uploads/' . $proj['video_path']); // ДОБАВЛЕНО
        $stmt = $pdo->prepare("DELETE FROM panel_projects WHERE id = ?");
        $stmt->execute([$projId]);
        $stmt = $pdo->prepare("DELETE FROM panel_applications WHERE project_id = ?");
        $stmt->execute([$projId]);
    }
    header('Location: my_projects');
    exit;
}

$pendingProjects = $pdo->prepare("SELECT * FROM user_projects WHERE user_id = ? AND status != 'published' ORDER BY created_at DESC");
$pendingProjects->execute([$user['id']]);
$pendingProjects = $pendingProjects->fetchAll();

$publishedProjects = $pdo->prepare("SELECT * FROM panel_projects WHERE owner_id = ? ORDER BY created_at DESC");
$publishedProjects->execute([$user['id']]);
$publishedProjects = $publishedProjects->fetchAll();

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
    <title>Мои проекты | Esten Panel</title>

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
        .projects-wrapper {
            position: relative;
            z-index: 1;
            max-width: 1200px;
            margin: 0 auto;
            padding: 2rem 2rem 6rem;
        }

        .projects-hero {
            display: flex;
            align-items: flex-end;
            justify-content: space-between;
            gap: 1.5rem;
            flex-wrap: wrap;
            margin-bottom: 2.5rem;
        }

        .projects-hero h1 {
            font-family: 'Playfair Display', serif;
            font-size: clamp(2rem, 4vw, 3rem);
            font-weight: 500;
            line-height: 1.1;
            letter-spacing: -0.02em;
            margin-bottom: 0.5rem;
        }

        .projects-hero h1 .gradient-text {
            background: linear-gradient(120deg, #ffffff 0%, #c8fff0 30%, var(--accent) 55%, var(--accent-3) 80%, var(--accent-2) 100%);
            -webkit-background-clip: text;
            background-clip: text;
            -webkit-text-fill-color: transparent;
            background-size: 200% 200%;
            animation: gradientShift 8s ease infinite;
        }

        .projects-hero p { color: var(--muted); font-size: 0.95rem; }

        @keyframes gradientShift {
            0%, 100% { background-position: 0% 50%; }
            50% { background-position: 100% 50%; }
        }

        .projects-counter {
            display: inline-flex;
            align-items: center;
            gap: 0.8rem;
            padding: 0.8rem 1.4rem;
            background: var(--glass);
            border: 1px solid var(--border);
            border-radius: 14px;
            backdrop-filter: blur(10px);
        }
        .projects-counter-label {
            color: var(--muted-soft);
            font-size: 0.72rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            font-weight: 500;
        }
        .projects-counter-value {
            font-family: 'Playfair Display', serif;
            font-size: 1.4rem;
            font-weight: 600;
            color: var(--accent);
            line-height: 1;
        }
        .projects-counter-value .max { color: var(--muted-soft); font-size: 1rem; }

        .alert {
            display: flex;
            align-items: center;
            gap: 0.6rem;
            padding: 0.85rem 1rem;
            border-radius: 12px;
            font-size: 0.88rem;
            margin-bottom: 1.5rem;
            animation: alertIn 0.4s ease;
        }
        @keyframes alertIn {
            from { opacity: 0; transform: translateY(-8px); }
            to { opacity: 1; transform: translateY(0); }
        }
        .alert svg { width: 18px; height: 18px; flex-shrink: 0; }
        .alert-success { background: rgba(74,222,128,0.08); border: 1px solid rgba(74,222,128,0.25); color: var(--success); }
        .alert-error { background: rgba(255,107,107,0.08); border: 1px solid rgba(255,107,107,0.25); color: var(--error); }

        .section-title {
            display: flex;
            align-items: center;
            gap: 0.8rem;
            font-family: 'Playfair Display', serif;
            font-size: clamp(1.4rem, 2.5vw, 1.8rem);
            font-weight: 500;
            color: var(--text);
            margin: 2.5rem 0 1.5rem;
        }
        .section-title::before {
            content: '';
            width: 4px;
            height: 1.5rem;
            background: linear-gradient(180deg, var(--accent), var(--accent-3));
            border-radius: 2px;
            box-shadow: 0 0 12px rgba(94,234,212,0.6);
        }
        .section-title .count-badge {
            font-family: 'Inter', sans-serif;
            font-size: 0.75rem;
            font-weight: 600;
            color: var(--accent);
            background: rgba(94,234,212,0.1);
            border: 1px solid rgba(94,234,212,0.3);
            padding: 0.2rem 0.7rem;
            border-radius: 999px;
            letter-spacing: 0.3px;
            margin-left: 0.3rem;
        }

        .create-form-card {
            position: relative;
            background: linear-gradient(160deg, rgba(10,18,36,0.75), rgba(5,8,16,0.75));
            backdrop-filter: blur(24px);
            -webkit-backdrop-filter: blur(24px);
            border: 1px solid rgba(94,234,212,0.15);
            border-radius: 24px;
            padding: 2rem;
            box-shadow: 0 24px 60px rgba(0,0,0,0.5), 0 0 60px rgba(94,234,212,0.05), inset 0 1px 0 rgba(255,255,255,0.05);
            margin-bottom: 2rem;
            overflow: hidden;
        }
        .create-form-card::before {
            content: '';
            position: absolute;
            top: 0; left: 0; right: 0;
            height: 1px;
            background: linear-gradient(90deg, transparent, rgba(94,234,212,0.5), transparent);
        }
        .create-form-header {
            display: flex;
            align-items: center;
            gap: 0.8rem;
            margin-bottom: 1.8rem;
            padding-bottom: 1.2rem;
            border-bottom: 1px solid var(--border);
        }
        .create-form-icon {
            width: 44px;
            height: 44px;
            border-radius: 12px;
            background: linear-gradient(135deg, rgba(94,234,212,0.15), rgba(59,130,246,0.1));
            border: 1px solid rgba(94,234,212,0.3);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.3rem;
            flex-shrink: 0;
        }
        .create-form-header h2 {
            font-family: 'Playfair Display', serif;
            font-size: 1.3rem;
            font-weight: 500;
            color: var(--text);
            margin-bottom: 0.15rem;
        }
        .create-form-header p { color: var(--muted); font-size: 0.82rem; }

        .form-group { margin-bottom: 1.1rem; }
        .form-group label {
            display: block;
            color: var(--muted);
            font-size: 0.72rem;
            font-weight: 500;
            letter-spacing: 0.6px;
            text-transform: uppercase;
            margin-bottom: 0.45rem;
        }
        .form-group input[type="text"],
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
        .form-group textarea::placeholder { color: var(--muted-soft); }
        .form-group input:focus,
        .form-group textarea:focus {
            border-color: rgba(94,234,212,0.6);
            background: rgba(94,234,212,0.04);
            box-shadow: 0 0 0 3px rgba(94,234,212,0.1);
        }
        .form-group textarea { resize: vertical; min-height: 90px; line-height: 1.5; }

        .custom-file { display: flex; align-items: center; gap: 0.8rem; flex-wrap: wrap; }
        .custom-file input[type="file"] { display: none; }
        .file-button {
            display: inline-flex; align-items: center; gap: 0.5rem;
            padding: 0.7rem 1.3rem;
            background: rgba(94,234,212,0.08);
            border: 1px solid rgba(94,234,212,0.3);
            border-radius: 12px; color: var(--accent);
            font-size: 0.85rem; font-weight: 500;
            cursor: pointer; transition: all 0.25s;
            white-space: nowrap;
        }
        .file-button:hover {
            background: rgba(94,234,212,0.15);
            border-color: rgba(94,234,212,0.6);
            transform: translateY(-1px);
        }
        .file-name {
            color: var(--muted-soft);
            font-size: 0.85rem;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
            flex: 1;
            min-width: 100px;
        }

        .btn-submit {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0.6rem;
            padding: 0.9rem 2rem;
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
            box-shadow: 0 8px 24px rgba(94,234,212,0.35), inset 0 1px 0 rgba(255,255,255,0.4);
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
            box-shadow: 0 14px 36px rgba(94,234,212,0.5), inset 0 1px 0 rgba(255,255,255,0.5);
            filter: brightness(1.08);
        }
        .btn-submit:hover::before { transform: translateX(100%); }
        .btn-submit svg { width: 16px; height: 16px; }

        .limit-notice {
            display: flex;
            align-items: center;
            gap: 1rem;
            padding: 1.2rem 1.5rem;
            background: rgba(255,193,7,0.06);
            border: 1px solid rgba(255,193,7,0.25);
            border-radius: 16px;
            margin-bottom: 2rem;
        }
        .limit-notice-icon { font-size: 1.5rem; flex-shrink: 0; }
        .limit-notice-text { color: var(--muted); font-size: 0.9rem; line-height: 1.5; }
        .limit-notice-text strong { color: var(--warning); font-weight: 600; }

        .projects-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(340px, 1fr));
            gap: 1.5rem;
        }

        .project-card {
            position: relative;
            background: var(--glass);
            backdrop-filter: blur(20px);
            border: 1px solid var(--border);
            border-radius: 22px;
            overflow: hidden;
            transition: all 0.35s cubic-bezier(0.4, 0, 0.2, 1);
            box-shadow: 0 12px 30px rgba(0,0,0,0.3);
            display: flex;
            flex-direction: column;
        }
        .project-card:hover {
            transform: translateY(-6px);
            border-color: var(--border-hover);
            box-shadow: 0 24px 50px rgba(0,0,0,0.5), 0 0 0 1px rgba(94,234,212,0.15), 0 0 40px rgba(94,234,212,0.08);
        }

        .project-image-wrapper {
            position: relative;
            width: 100%;
            padding-top: 55%;
            overflow: hidden;
            background: rgba(0,0,0,0.3);
        }
        .project-image-wrapper img {
            position: absolute;
            top: 0; left: 0;
            width: 100%;
            height: 100%;
            object-fit: cover;
            transition: transform 0.6s cubic-bezier(0.4, 0, 0.2, 1);
        }
        .project-card:hover .project-image-wrapper img { transform: scale(1.05); }
        .project-image-overlay {
            position: absolute;
            inset: 0;
            background: linear-gradient(to top, rgba(5,8,16,0.85) 0%, transparent 60%);
            pointer-events: none;
        }

        .project-status-badge {
            position: absolute;
            top: 12px; right: 12px;
            padding: 0.35rem 0.85rem;
            border-radius: 999px;
            font-size: 0.7rem;
            font-weight: 600;
            letter-spacing: 0.3px;
            backdrop-filter: blur(10px);
            border: 1px solid;
            z-index: 2;
        }
        .status-pending { background: rgba(255,193,7,0.15); color: var(--warning); border-color: rgba(255,193,7,0.4); }
        .status-approved { background: rgba(94,234,212,0.15); color: var(--accent); border-color: rgba(94,234,212,0.4); }
        .status-rejected { background: rgba(255,107,107,0.15); color: var(--error); border-color: rgba(255,107,107,0.4); }
        .status-published { background: rgba(74,222,128,0.15); color: var(--success); border-color: rgba(74,222,128,0.4); }
        .status-open { background: rgba(59,130,246,0.15); color: #60a5fa; border-color: rgba(59,130,246,0.4); }
        .status-in_progress { background: rgba(94,234,212,0.15); color: var(--accent); border-color: rgba(94,234,212,0.4); }
        .status-completed { background: rgba(74,222,128,0.15); color: var(--success); border-color: rgba(74,222,128,0.4); }

        .project-body {
            padding: 1.4rem;
            display: flex;
            flex-direction: column;
            flex: 1;
        }
        .project-title {
            font-family: 'Playfair Display', serif;
            font-size: 1.2rem;
            font-weight: 500;
            color: var(--accent);
            margin-bottom: 0.6rem;
            line-height: 1.3;
        }
        .project-description {
            color: var(--muted);
            font-size: 0.86rem;
            line-height: 1.6;
            margin-bottom: 1rem;
            flex: 1;
            display: -webkit-box;
            -webkit-line-clamp: 3;
            -webkit-box-orient: vertical;
            overflow: hidden;
        }
        .project-date {
            color: var(--muted-soft);
            font-size: 0.75rem;
            margin-bottom: 1rem;
        }
        .project-actions {
            display: flex;
            gap: 0.5rem;
            flex-wrap: wrap;
            margin-top: auto;
            padding-top: 1rem;
            border-top: 1px solid var(--border);
        }

        .icon-button {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 36px;
            height: 36px;
            border-radius: 10px;
            background: var(--glass);
            border: 1px solid var(--border);
            color: var(--muted);
            transition: all 0.25s;
            text-decoration: none;
            cursor: pointer;
        }
        .icon-button:hover {
            background: var(--glass-hover);
            border-color: rgba(94,234,212,0.4);
            transform: translateY(-2px);
        }
        .icon-button svg { width: 16px; height: 16px; }
        .edit-icon:hover { color: var(--accent); border-color: rgba(94,234,212,0.5); }
        .delete-icon:hover { color: var(--error); border-color: rgba(255,107,107,0.5); background: rgba(255,107,107,0.08); }
        .download-icon:hover { color: var(--accent); }
        .applications-icon:hover { color: var(--warning); border-color: rgba(255,193,7,0.5); }
        .complete-icon:hover { color: var(--success); border-color: rgba(74,222,128,0.5); }
        .reopen-icon:hover { color: var(--warning); border-color: rgba(255,193,7,0.5); }

        .empty-state {
            text-align: center;
            padding: 3.5rem 2rem;
            background: var(--glass);
            border: 1px dashed var(--border);
            border-radius: 22px;
            backdrop-filter: blur(20px);
        }
        .empty-icon { font-size: 2.5rem; margin-bottom: 0.8rem; opacity: 0.6; }
        .empty-title {
            font-family: 'Playfair Display', serif;
            font-size: 1.2rem;
            color: var(--text);
            margin-bottom: 0.4rem;
        }
        .empty-text { color: var(--muted); font-size: 0.88rem; line-height: 1.6; }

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

            .projects-wrapper { padding: 1.5rem 1.2rem 4rem; }
            .projects-hero { margin-bottom: 1.5rem; }
            .projects-hero h1 { font-size: 1.8rem; }

            .create-form-card { padding: 1.5rem 1.2rem; }
            .create-form-header h2 { font-size: 1.15rem; }
            .file-button { padding: 0.6rem 1rem; font-size: 0.8rem; }

            .projects-grid { grid-template-columns: 1fr; gap: 1rem; }
            .project-body { padding: 1.2rem; }
            .project-title { font-size: 1.1rem; }

            .section-title { font-size: 1.4rem; margin: 2rem 0 1.2rem; }
            .section-title::before { height: 1.3rem; }
        }
        @media (max-width: 420px) {
            .custom-file { flex-direction: column; align-items: stretch; }
            .file-name { text-align: center; }
        }

        /* --- НОВЫЕ СТИЛИ ДЛЯ ВИДЕОПЛЕЕРА --- */
        .custom-video-container { position: relative; width: 100%; border-radius: 0; overflow: hidden; background: #000; border-bottom: 1px solid var(--border); aspect-ratio: 16 / 9; cursor: pointer; }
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
            <a href="my_projects" class="active">Мои проекты</a>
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
<div class="projects-wrapper">
    <div class="projects-hero">
        <div>
            <h1><span class="gradient-text">Мои проекты</span></h1>
            <p>Предлагайте свои идеи и следите за статусом</p>
        </div>
        <div class="projects-counter">
            <span class="projects-counter-label">Активных</span>
            <span class="projects-counter-value"><?= $currentWorkCount ?><span class="max">/<?= $maxProjects ?></span></span>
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

    <?php if ($currentWorkCount < $maxProjects): ?>
        <div class="create-form-card">
            <div class="create-form-header">
                <div class="create-form-icon">💡</div>
                <div>
                    <h2>Предложить новый проект</h2>
                    <p>Отправьте идею на рассмотрение администрации</p>
                </div>
            </div>

            <form method="post" enctype="multipart/form-data">
                <input type="hidden" name="create" value="1">
                <div class="form-group">
                    <label for="title">Название проекта</label>
                    <input type="text" name="title" id="title" placeholder="Например: Собор Святого Михаила" required>
                </div>
                <div class="form-group">
                    <label for="description">Описание</label>
                    <textarea name="description" id="description" rows="4" placeholder="Опишите идею, стиль, местоположение..."></textarea>
                </div>
                <div class="form-group">
                    <label>Изображение (обязательно)</label>
                    <div class="custom-file">
                        <input type="file" name="image" id="projectImage" accept="image/*" required>
                        <label for="projectImage" class="file-button">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" style="width: 16px; height: 16px;">
                                <rect x="3" y="3" width="18" height="18" rx="2" ry="2"/>
                                <circle cx="8.5" cy="8.5" r="1.5"/>
                                <polyline points="21 15 16 10 5 21"/>
                            </svg>
                            Выбрать изображение
                        </label>
                        <span class="file-name" id="imageFileName">Файл не выбран</span>
                    </div>
                </div>
                
                <!-- НОВОЕ ПОЛЕ ДЛЯ ВИДЕО -->
                <div class="form-group">
                    <label>Видео-презентация (необязательно, MP4/WEBM)</label>
                    <div class="custom-file">
                        <input type="file" name="video" id="projectVideo" accept="video/mp4, video/webm, video/ogg">
                        <label for="projectVideo" class="file-button">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" style="width: 16px; height: 16px;">
                                <polygon points="23 7 16 12 23 17 23 7"/>
                                <rect x="1" y="5" width="15" height="14" rx="2" ry="2"/>
                            </svg>
                            Выбрать видео
                        </label>
                        <span class="file-name" id="videoFileName">Файл не выбран</span>
                    </div>
                </div>

                <div class="form-group">
                    <label>Дополнительный файл (необязательно)</label>
                    <div class="custom-file">
                        <input type="file" name="extra_file" id="extraFileInput">
                        <label for="extraFileInput" class="file-button">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" style="width: 16px; height: 16px;">
                                <path d="M21.44 11.05l-9.19 9.19a6 6 0 0 1-8.49-8.49l9.19-9.19a4 4 0 0 1 5.66 5.66l-9.2 9.19a2 2 0 0 1-2.83-2.83l8.49-8.48"/>
                            </svg>
                            Прикрепить файл
                        </label>
                        <span class="file-name" id="extraFileName">Файл не выбран</span>
                    </div>
                </div>
                <button type="submit" class="btn-submit">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                        <line x1="22" y1="2" x2="11" y2="13"/>
                        <polygon points="22 2 15 22 11 13 2 9 22 2"/>
                    </svg>
                    Отправить на проверку
                </button>
            </form>
        </div>
    <?php else: ?>
        <div class="limit-notice">
            <div class="limit-notice-icon">⚠️</div>
            <div class="limit-notice-text">
                <strong>Достигнут лимит активных проектов.</strong><br>
                Вы можете вести не более <?= $maxProjects ?> проектов одновременно. Завершите или удалите существующие, чтобы предложить новый.
            </div>
        </div>
    <?php endif; ?>

    <h2 class="section-title">
        Опубликованные
        <span class="count-badge"><?= count($publishedProjects) ?></span>
    </h2>

    <?php if (empty($publishedProjects)): ?>
        <div class="empty-state">
            <div class="empty-icon">📭</div>
            <div class="empty-title">Пока нет опубликованных проектов</div>
            <p class="empty-text">Ваши одобренные проекты появятся здесь.</p>
        </div>
    <?php else: ?>
        <div class="projects-grid">
            <?php foreach ($publishedProjects as $proj): ?>
                <div class="project-card">
                    <?php if (!empty($proj['video_path'])): ?>
                        <!-- ПЛЕЕР -->
                        <div class="custom-video-container paused">
                            <video src="/uploads/<?= htmlspecialchars($proj['video_path']) ?>" preload="metadata"></video>
                            <div class="custom-video-overlay">
                                <button class="big-play-btn" type="button"><svg viewBox="0 0 24 24"><path d="M8 5v14l11-7z"/></svg></button>
                            </div>
                            <div class="video-controls">
                                <div class="video-progress-bar"><div class="video-progress-fill"></div></div>
                                <div class="video-time">0:00 / 0:00</div>
                            </div>
                        </div>
                    <?php elseif ($proj['file_path']): ?>
                        <div class="project-image-wrapper">
                            <img src="/uploads/<?= htmlspecialchars($proj['file_path']) ?>" alt="<?= htmlspecialchars($proj['title']) ?>">
                            <div class="project-image-overlay"></div>
                            <?php
                            $statusMap = [
                                'open' => ['Открыт', 'status-open'],
                                'in_progress' => ['⚙ В работе', 'status-in_progress'],
                                'completed' => ['✓ Завершён', 'status-completed'],
                            ];
                            $statusInfo = $statusMap[$proj['status']] ?? ['Открыт', 'status-open'];
                            ?>
                            <span class="project-status-badge <?= $statusInfo[1] ?>"><?= $statusInfo[0] ?></span>
                        </div>
                    <?php endif; ?>
                    <div class="project-body">
                        <h3 class="project-title"><?= htmlspecialchars($proj['title']) ?></h3>
                        <p class="project-description"><?= nl2br(htmlspecialchars($proj['description'])) ?></p>
                        <p class="project-date">📅 <?= date('d.m.y H:i', strtotime($proj['created_at'])) ?></p>

                        <div class="project-actions">
                            <a href="edit_my_project?id=<?= $proj['id'] ?>" class="icon-button edit-icon" title="Редактировать">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M12 20h9"></path><path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z"></path>
                                </svg>
                            </a>
                            <?php if ($proj['extra_file_path'] && $proj['unique_code']): ?>
                                <a href="download?code=<?= $proj['unique_code'] ?>" class="icon-button download-icon" title="Скачать доп. файл">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                        <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                                        <polyline points="7 10 12 15 17 10"></polyline>
                                        <line x1="12" y1="15" x2="12" y2="3"></line>
                                    </svg>
                                </a>
                            <?php endif; ?>
                            <?php if ($proj['status'] === 'in_progress'): ?>
                                <a href="manage_project?id=<?= $proj['id'] ?>&complete=<?= $proj['id'] ?>" class="icon-button complete-icon" title="Завершить проект" onclick="return confirm('Завершить проект?')">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                        <polyline points="20 6 9 17 4 12"></polyline>
                                    </svg>
                                </a>
                            <?php elseif ($proj['status'] === 'completed'): ?>
                                <a href="manage_project?id=<?= $proj['id'] ?>&reopen=<?= $proj['id'] ?>" class="icon-button reopen-icon" title="Вернуть в работу">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                        <path d="M1 4v6h6"></path><path d="M3.51 15a9 9 0 1 0 2.13-9.36L1 10"></path>
                                    </svg>
                                </a>
                            <?php endif; ?>
                            <a href="manage_project?id=<?= $proj['id'] ?>" class="icon-button applications-icon" title="Управление заявками">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"></path>
                                    <polyline points="22,6 12,13 2,6"></polyline>
                                </svg>
                            </a>
                            <a href="?delete_published_project=<?= $proj['id'] ?>" class="icon-button delete-icon" title="Удалить" onclick="return confirm('Удалить проект?')">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                    <polyline points="3 6 5 6 21 6"></polyline><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path>
                                </svg>
                            </a>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <h2 class="section-title">
        На рассмотрении
        <span class="count-badge"><?= count($pendingProjects) ?></span>
    </h2>

    <?php if (empty($pendingProjects)): ?>
        <div class="empty-state">
            <div class="empty-icon">🔍</div>
            <div class="empty-title">Нет проектов на рассмотрении</div>
            <p class="empty-text">Отправьте проект, чтобы он появился здесь.</p>
        </div>
    <?php else: ?>
        <div class="projects-grid">
            <?php foreach ($pendingProjects as $proj): ?>
                <div class="project-card">
                    <?php if (!empty($proj['video_path'])): ?>
                        <!-- ПЛЕЕР -->
                        <div class="custom-video-container paused">
                            <video src="/uploads/<?= htmlspecialchars($proj['video_path']) ?>" preload="metadata"></video>
                            <div class="custom-video-overlay">
                                <button class="big-play-btn" type="button"><svg viewBox="0 0 24 24"><path d="M8 5v14l11-7z"/></svg></button>
                            </div>
                            <div class="video-controls">
                                <div class="video-progress-bar"><div class="video-progress-fill"></div></div>
                                <div class="video-time">0:00 / 0:00</div>
                            </div>
                        </div>
                    <?php elseif ($proj['image_path']): ?>
                        <div class="project-image-wrapper">
                            <img src="/uploads/<?= htmlspecialchars($proj['image_path']) ?>" alt="<?= htmlspecialchars($proj['title']) ?>">
                            <div class="project-image-overlay"></div>
                            <?php
                            $statusMap = [
                                'pending' => ['⏳ На рассмотрении', 'status-pending'],
                                'approved' => ['✓ Одобрен', 'status-approved'],
                                'rejected' => ['✕ Отклонён', 'status-rejected'],
                            ];
                            $statusInfo = $statusMap[$proj['status']] ?? ['На рассмотрении', 'status-pending'];
                            ?>
                            <span class="project-status-badge <?= $statusInfo[1] ?>"><?= $statusInfo[0] ?></span>
                        </div>
                    <?php endif; ?>
                    <div class="project-body">
                        <h3 class="project-title"><?= htmlspecialchars($proj['title']) ?></h3>
                        <p class="project-description"><?= nl2br(htmlspecialchars($proj['description'])) ?></p>
                        <p class="project-date">📅 <?= date('d.m.y H:i', strtotime($proj['created_at'])) ?></p>

                        <?php if ($proj['status'] == 'pending'): ?>
                            <div class="project-actions">
                                <a href="?delete_own_project=<?= $proj['id'] ?>" class="icon-button delete-icon" title="Удалить" onclick="return confirm('Удалить проект?')">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                        <polyline points="3 6 5 6 21 6"></polyline><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path>
                                    </svg>
                                </a>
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
// === ПРЕДПРОСМОТР ФАЙЛОВ ===
document.getElementById('projectImage')?.addEventListener('change', function() {
    document.getElementById('imageFileName').textContent = this.files[0]?.name || 'Файл не выбран';
});
document.getElementById('projectVideo')?.addEventListener('change', function() {
    document.getElementById('videoFileName').textContent = this.files[0]?.name || 'Файл не выбран';
});
document.getElementById('extraFileInput')?.addEventListener('change', function() {
    document.getElementById('extraFileName').textContent = this.files[0]?.name || 'Файл не выбран';
});

// === УВЕДОМЛЕНИЯ ===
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

// === КАСТОМНЫЙ ВИДЕОПЛЕЕР ===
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

// === МОЛЕКУЛЯРНЫЙ ФОН ===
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