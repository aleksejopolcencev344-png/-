<?php
session_start();
if (empty($_SESSION['panel_user']) || !$_SESSION['panel_user']['is_admin']) {
    die('Доступ запрещён');
}
require_once __DIR__ . '/../includes/db.php';
$admin = $_SESSION['panel_user'];
$message = '';

// ===== Уведомления =====
$notifications = [];
$unreadCount = 0;
$stmt = $pdo->prepare("SELECT id, title, message, created_at, is_read FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 5");
$stmt->execute([$admin['id']]);
$notifications = $stmt->fetchAll();
$stmt = $pdo->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0");
$stmt->execute([$admin['id']]);
$unreadCount = $stmt->fetchColumn();

$image_extensions = ['jpg','jpeg','png','gif','webp'];
$file_allowed_extensions = ['zip','rar','7z','schem','schematic','nbt','mcstructure','litematic','pdf','doc','docx','txt','mp3','wav'];

// ===== Удаление =====
if (isset($_GET['delete'])) {
    $id = $_GET['delete'];
    $stmt = $pdo->prepare("SELECT file_path, image_path FROM panel_public_files WHERE id = ?");
    $stmt->execute([$id]);
    $f = $stmt->fetch();
    if ($f) {
        @unlink(__DIR__ . '/../uploads/' . $f['file_path']);
        if ($f['image_path']) @unlink(__DIR__ . '/../uploads/' . $f['image_path']);
        $stmt = $pdo->prepare("DELETE FROM panel_public_files WHERE id = ?");
        $stmt->execute([$id]);
    }
    header('Location: admin_public_files');
    exit;
}

// ===== Редактирование =====
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update'])) {
    $id = $_POST['id'] ?? 0;
    $title = trim($_POST['title'] ?? '');
    $desc = trim($_POST['description'] ?? '');
    $file = $_FILES['file'] ?? null;
    $image = $_FILES['image'] ?? null;

    $stmt = $pdo->prepare("SELECT * FROM panel_public_files WHERE id = ?");
    $stmt->execute([$id]);
    $old = $stmt->fetch();
    if (!$old) {
        $message = 'Файл не найден.';
    } else {
        $uploadDir = __DIR__ . '/../uploads/';
        $newFilePath = $old['file_path'];
        $newOriginalName = $old['original_filename'];
        $newImagePath = $old['image_path'];
        $newImageName = $old['image_original_name'];

        if ($file && $file['error'] === UPLOAD_ERR_OK) {
            $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
            if (in_array($ext, $file_allowed_extensions)) {
                $filename = uniqid('pub_') . '.' . $ext;
                if (move_uploaded_file($file['tmp_name'], $uploadDir . $filename)) {
                    @unlink($uploadDir . $old['file_path']);
                    $newFilePath = $filename;
                    $newOriginalName = $file['name'];
                } else {
                    $message = 'Ошибка сохранения файла.';
                }
            } else {
                $message = "Недопустимый тип файла (.{$ext}).";
            }
        }

        if ($image && $image['error'] === UPLOAD_ERR_OK && !$message) {
            $imgExt = strtolower(pathinfo($image['name'], PATHINFO_EXTENSION));
            if (in_array($imgExt, $image_extensions)) {
                $imgFilename = uniqid('pub_img_') . '.' . $imgExt;
                if (move_uploaded_file($image['tmp_name'], $uploadDir . $imgFilename)) {
                    if ($old['image_path']) @unlink($uploadDir . $old['image_path']);
                    $newImagePath = $imgFilename;
                    $newImageName = $image['name'];
                }
            }
        }

        if (!$message) {
            $stmt = $pdo->prepare("UPDATE panel_public_files SET title = ?, description = ?, file_path = ?, original_filename = ?, image_path = ?, image_original_name = ? WHERE id = ?");
            $stmt->execute([$title, $desc, $newFilePath, $newOriginalName, $newImagePath, $newImageName, $id]);
            $message = 'Файл обновлён!';
            header('Location: admin_public_files');
            exit;
        }
    }
}

// ===== Загрузка нового файла =====
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['upload'])) {
    $title = trim($_POST['title'] ?? '');
    $desc = trim($_POST['description'] ?? '');
    $file = $_FILES['file'] ?? null;
    $image = $_FILES['image'] ?? null;

    if (!$title || !$file || $file['error'] !== UPLOAD_ERR_OK) {
        $message = 'Заполните название и выберите файл (обязательно).';
    } else {
        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, $file_allowed_extensions)) {
            $message = "Недопустимый тип файла (.{$ext}). Разрешены: " . implode(', ', $file_allowed_extensions);
        } else {
            $uploadDir = __DIR__ . '/../uploads/';
            if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);

            $fileFilename = uniqid('pub_') . '.' . $ext;
            move_uploaded_file($file['tmp_name'], $uploadDir . $fileFilename);

            $imagePath = null;
            $imageName = null;
            if ($image && $image['error'] === UPLOAD_ERR_OK) {
                $imgExt = strtolower(pathinfo($image['name'], PATHINFO_EXTENSION));
                if (in_array($imgExt, $image_extensions)) {
                    $imgFilename = uniqid('pub_img_') . '.' . $imgExt;
                    if (move_uploaded_file($image['tmp_name'], $uploadDir . $imgFilename)) {
                        $imagePath = $imgFilename;
                        $imageName = $image['name'];
                    }
                }
            }

            $stmt = $pdo->prepare("INSERT INTO panel_public_files (title, description, file_path, original_filename, image_path, image_original_name, uploaded_by) VALUES (?, ?, ?, ?, ?, ?, ?)");
            $stmt->execute([$title, $desc, $fileFilename, $file['name'], $imagePath, $imageName, $admin['id']]);
            $message = 'Файл успешно загружен!';
        }
    }
}

$files = $pdo->query("SELECT f.*, u.username, u.avatar FROM panel_public_files f LEFT JOIN panel_users u ON f.uploaded_by = u.id ORDER BY f.created_at DESC")->fetchAll();
$totalFiles = count($files);

$editFile = null;
if (isset($_GET['edit'])) {
    $editId = $_GET['edit'];
    $stmt = $pdo->prepare("SELECT * FROM panel_public_files WHERE id = ?");
    $stmt->execute([$editId]);
    $editFile = $stmt->fetch();
}

function isImageByPath($path) {
    $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
    return in_array($ext, ['jpg','jpeg','png','gif','webp']);
}

// Статистика по типам файлов
$extStats = [];
foreach ($files as $f) {
    $e = strtoupper(pathinfo($f['file_path'], PATHINFO_EXTENSION));
    if (!isset($extStats[$e])) $extStats[$e] = 0;
    $extStats[$e]++;
}
arsort($extStats);
$topExts = array_slice($extStats, 0, 5, true);

// Последние 5 для виджета
$recentFiles = array_slice($files, 0, 5);

// Топ загрузивших
$uploaderStats = [];
foreach ($files as $f) {
    $u = $f['username'] ?? '—';
    if (!isset($uploaderStats[$u])) $uploaderStats[$u] = 0;
    $uploaderStats[$u]++;
}
arsort($uploaderStats);
$topUploaders = array_slice($uploaderStats, 0, 4, true);
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>Общедоступные файлы | Esten Admin</title>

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

        /* SIDEBAR */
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

        /* TOPBAR */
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

        /* MAIN */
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
        .btn-danger:hover { background: rgba(255,107,107,0.2); transform: translateY(-2px); border-color: var(--error); }
        .btn svg { width: 16px; height: 16px; }

        /* Alert */
        .alert {
            display: flex; align-items: center; gap: 0.6rem;
            padding: 0.9rem 1.1rem; border-radius: 12px;
            font-size: 0.88rem; margin-bottom: 1.5rem;
            animation: alertIn 0.4s ease;
        }
        @keyframes alertIn {
            from { opacity: 0; transform: translateY(-8px); }
            to { opacity: 1; transform: translateY(0); }
        }
        .alert svg { width: 18px; height: 18px; flex-shrink: 0; }
        .alert-success { background: rgba(74,222,128,0.08); border: 1px solid rgba(74,222,128,0.25); color: var(--success); }
        .alert-error { background: rgba(255,107,107,0.08); border: 1px solid rgba(255,107,107,0.25); color: var(--error); }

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

        /* FILES LIST */
        .files-list {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(340px, 1fr));
            gap: 1.3rem;
        }

        .file-card {
            position: relative;
            background: var(--glass); backdrop-filter: blur(20px);
            border: 1px solid var(--border);
            border-radius: 18px;
            overflow: hidden;
            transition: all 0.35s cubic-bezier(0.4, 0, 0.2, 1);
            box-shadow: 0 12px 30px rgba(0,0,0,0.3);
            display: flex; flex-direction: column;
            cursor: pointer;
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
            background: rgba(0,0,0,0.4);
        }
        .file-preview-wrapper img {
            position: absolute; top: 0; left: 0;
            width: 100%; height: 100%;
            object-fit: cover;
            transition: transform 0.6s cubic-bezier(0.4, 0, 0.2, 1);
        }
        .file-card:hover .file-preview-wrapper img { transform: scale(1.05); }
        .file-preview-overlay {
            position: absolute; inset: 0;
            background: linear-gradient(to top, rgba(5,8,16,0.75) 0%, transparent 60%);
            pointer-events: none;
        }

        /* Placeholder для не-изображений */
        .file-extension-placeholder {
            position: absolute; inset: 0;
            display: flex; align-items: center; justify-content: center;
            background: linear-gradient(135deg, rgba(10,18,36,0.95), rgba(5,8,16,0.95));
            font-family: 'Playfair Display', serif;
            font-size: 2.4rem; font-weight: 700;
            letter-spacing: 3px;
            color: var(--accent);
            text-shadow: 0 0 30px rgba(94,234,212,0.4);
        }
        .file-extension-placeholder::before {
            content: ''; position: absolute;
            inset: 20px;
            border: 2px dashed rgba(94,234,212,0.2);
            border-radius: 12px;
            pointer-events: none;
        }

        .file-type-badge {
            position: absolute; top: 12px; right: 12px;
            padding: 0.35rem 0.8rem;
            border-radius: 999px;
            font-size: 0.68rem; font-weight: 700;
            letter-spacing: 0.8px; text-transform: uppercase;
            background: rgba(94,234,212,0.15);
            color: var(--accent);
            border: 1px solid rgba(94,234,212,0.4);
            backdrop-filter: blur(10px);
            z-index: 2;
        }

        /* Item actions */
        .item-actions {
            position: absolute; top: 12px; left: 12px;
            display: flex; gap: 0.4rem;
            opacity: 0; transition: opacity 0.25s;
            z-index: 3;
        }
        .file-card:hover .item-actions { opacity: 1; }

        .icon-button {
            display: inline-flex; align-items: center; justify-content: center;
            width: 36px; height: 36px; border-radius: 10px;
            background: rgba(0,0,0,0.6);
            border: 1px solid rgba(255,255,255,0.15);
            color: #fff;
            cursor: pointer;
            transition: all 0.25s;
            backdrop-filter: blur(10px);
            -webkit-backdrop-filter: blur(10px);
            text-decoration: none;
        }
        .icon-button:hover { background: rgba(255,255,255,0.15); transform: translateY(-2px); }
        .icon-button svg { width: 15px; height: 15px; }
        .edit-icon:hover { color: var(--accent); border-color: rgba(94,234,212,0.5); }
        .delete-icon:hover { color: var(--error); border-color: rgba(255,107,107,0.5); background: rgba(255,107,107,0.2); }

        .file-body {
            padding: 1.2rem 1.3rem 1.3rem;
            display: flex; flex-direction: column; flex: 1;
        }
        .file-title {
            font-family: 'Playfair Display', serif;
            font-size: 1.15rem; font-weight: 500;
            color: var(--text);
            line-height: 1.3;
            margin-bottom: 0.5rem;
            word-break: break-word;
        }
        .file-description {
            color: var(--muted); font-size: 0.85rem;
            line-height: 1.55;
            margin-bottom: 0.9rem;
            flex: 1;
            display: -webkit-box;
            -webkit-line-clamp: 2;
            -webkit-box-orient: vertical;
            overflow: hidden;
        }
        .file-original-name {
            display: flex; align-items: center; gap: 0.4rem;
            color: var(--muted-soft); font-size: 0.74rem;
            padding-top: 0.7rem;
            border-top: 1px solid var(--border);
            margin-bottom: 0.7rem;
            overflow: hidden;
        }
        .file-original-name svg { width: 13px; height: 13px; flex-shrink: 0; }
        .file-original-name span {
            overflow: hidden; text-overflow: ellipsis; white-space: nowrap;
        }

        .file-meta {
            display: flex; align-items: center; justify-content: space-between;
            gap: 0.5rem; flex-wrap: wrap;
            font-size: 0.72rem;
            color: var(--muted-soft);
        }
        .file-meta-item {
            display: inline-flex; align-items: center; gap: 0.3rem;
        }
        .file-meta-item svg { width: 12px; height: 12px; }
        .file-uploader {
            display: inline-flex; align-items: center; gap: 0.35rem;
            color: var(--muted);
        }
        .file-uploader-avatar {
            width: 18px; height: 18px; border-radius: 50%;
            background: linear-gradient(135deg, rgba(94,234,212,0.2), rgba(59,130,246,0.1));
            border: 1px solid rgba(94,234,212,0.3);
            display: flex; align-items: center; justify-content: center;
            font-family: 'Playfair Display', serif;
            font-size: 0.6rem; font-weight: 600; color: var(--accent);
            text-transform: uppercase;
            overflow: hidden;
            flex-shrink: 0;
        }
        .file-uploader-avatar img { width: 100%; height: 100%; object-fit: cover; }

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
        .empty-text { color: var(--muted); font-size: 0.9rem; line-height: 1.6; max-width: 380px; margin: 0 auto 1.4rem; }

        /* WIDGETS */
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
            color: var(--accent);
        }
        .widget-stat-label {
            font-size: 0.62rem; color: var(--muted-soft);
            text-transform: uppercase; letter-spacing: 0.6px;
            font-weight: 600;
        }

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

        /* Extension chips */
        .ext-list { display: flex; flex-direction: column; gap: 0.4rem; }
        .ext-item {
            display: flex; align-items: center; gap: 0.6rem;
            padding: 0.5rem 0.7rem;
            border-radius: 10px;
            background: rgba(255,255,255,0.02);
            border: 1px solid var(--border);
            transition: all 0.2s;
        }
        .ext-item:hover { border-color: rgba(94,234,212,0.2); }
        .ext-badge {
            padding: 0.15rem 0.55rem;
            border-radius: 8px;
            font-size: 0.68rem;
            font-weight: 700;
            letter-spacing: 0.6px;
            text-transform: uppercase;
            background: rgba(94,234,212,0.12);
            color: var(--accent);
            border: 1px solid rgba(94,234,212,0.3);
            flex-shrink: 0;
        }
        .ext-name {
            flex: 1; font-size: 0.82rem; color: var(--muted);
        }
        .ext-count {
            font-family: 'Playfair Display', serif;
            font-size: 0.95rem; font-weight: 600;
            color: var(--accent);
        }

        /* Top uploaders */
        .authors-list {
            display: flex; flex-direction: column; gap: 0.5rem;
        }
        .author-row {
            display: flex; align-items: center; gap: 0.6rem;
            padding: 0.5rem 0.6rem;
            border-radius: 10px;
            background: rgba(255,255,255,0.02);
            border: 1px solid var(--border);
            transition: all 0.2s;
        }
        .author-row:hover { border-color: rgba(94,234,212,0.2); }
        .author-avatar {
            width: 32px; height: 32px; border-radius: 50%;
            background: linear-gradient(135deg, rgba(94,234,212,0.2), rgba(59,130,246,0.1));
            border: 1px solid rgba(94,234,212,0.3);
            display: flex; align-items: center; justify-content: center;
            font-family: 'Playfair Display', serif;
            font-size: 0.75rem; font-weight: 600;
            color: var(--accent);
            text-transform: uppercase;
            flex-shrink: 0;
        }
        .author-name {
            font-size: 0.82rem; color: var(--text);
            font-weight: 500;
            flex: 1; min-width: 0;
            overflow: hidden; text-overflow: ellipsis; white-space: nowrap;
        }
        .author-count {
            font-family: 'Playfair Display', serif;
            font-size: 0.95rem; font-weight: 600;
            color: var(--accent);
        }

        /* ============================================
           MODAL (create/edit)
        ============================================ */
        .admin-modal {
            display: none; position: fixed; inset: 0; z-index: 1200;
            background: rgba(0,0,0,0.85);
            backdrop-filter: blur(14px); -webkit-backdrop-filter: blur(14px);
            justify-content: center; align-items: flex-start;
            padding: 40px 20px; overflow-y: auto;
        }
        .admin-modal.active { display: flex; animation: modalFadeIn 0.25s ease; }
        @keyframes modalFadeIn { from { opacity: 0; } to { opacity: 1; } }
        @keyframes modalIn {
            from { opacity: 0; transform: translateY(24px) scale(0.96); }
            to { opacity: 1; transform: translateY(0) scale(1); }
        }

        .admin-modal-content {
            background: linear-gradient(160deg, rgba(10,18,36,0.98), rgba(5,8,16,0.98));
            backdrop-filter: blur(24px);
            border: 1px solid rgba(94,234,212,0.2);
            border-radius: 24px;
            box-shadow: 0 32px 80px rgba(0,0,0,0.8), 0 0 60px rgba(94,234,212,0.08);
            max-width: 620px; width: 100%;
            margin: auto;
            position: relative;
            overflow: hidden;
            animation: modalIn 0.3s cubic-bezier(0.22, 1, 0.36, 1);
        }
        .admin-modal-content::before {
            content: ''; position: absolute; top: 0; left: 0; right: 0; height: 1px;
            background: linear-gradient(90deg, transparent, rgba(94,234,212,0.6), transparent);
            z-index: 1;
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
            margin: 0;
        }

        .modal-body {
            padding: 1.5rem 1.8rem 1.8rem;
            max-height: calc(85vh - 100px); overflow-y: auto;
        }
        .modal-body::-webkit-scrollbar { width: 6px; }
        .modal-body::-webkit-scrollbar-thumb { background: rgba(94,234,212,0.25); border-radius: 3px; }

        .form-group { margin-bottom: 1.1rem; }
        .form-group label {
            display: block; color: var(--muted); font-size: 0.7rem;
            font-weight: 600; letter-spacing: 0.6px; text-transform: uppercase;
            margin-bottom: 0.45rem;
        }
        .form-group input[type="text"],
        .form-group textarea {
            width: 100%; padding: 0.8rem 1rem;
            background: rgba(255,255,255,0.04);
            border: 1px solid var(--border); border-radius: 12px;
            color: var(--text); font-family: 'Inter', sans-serif;
            font-size: 0.9rem; transition: all 0.25s; outline: none;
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
        .form-group textarea { min-height: 90px; line-height: 1.55; }

        .custom-file { display: flex; align-items: center; gap: 0.7rem; flex-wrap: wrap; }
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
        .file-button svg { width: 16px; height: 16px; }
        .file-name {
            color: var(--muted-soft); font-size: 0.82rem;
            overflow: hidden; text-overflow: ellipsis; white-space: nowrap;
            flex: 1; min-width: 100px;
        }

        .upload-preview {
            margin-top: 0.8rem;
            border-radius: 12px;
            overflow: hidden;
            border: 1px solid var(--border);
            background: rgba(0,0,0,0.3);
            display: none;
        }
        .upload-preview img {
            display: block;
            width: 100%;
            max-height: 220px;
            object-fit: contain;
        }
        .upload-preview.active { display: block; animation: modalIn 0.25s ease; }

        .form-actions {
            display: flex; gap: 0.7rem; flex-wrap: wrap;
            margin-top: 1.4rem;
        }
        .form-actions .btn { flex: 1; min-width: 140px; }

        /* ============================================
           PREVIEW MODAL (openFileModal)
        ============================================ */
        .preview-modal {
            display: none; position: fixed; inset: 0; z-index: 1250;
            background: rgba(0,0,0,0.88);
            backdrop-filter: blur(14px); -webkit-backdrop-filter: blur(14px);
            justify-content: center; align-items: flex-start;
            padding: 40px 20px; overflow-y: auto;
        }
        .preview-modal.active { display: flex; animation: modalFadeIn 0.25s ease; }

        .preview-card {
            background: linear-gradient(160deg, rgba(10,18,36,0.98), rgba(5,8,16,0.98));
            backdrop-filter: blur(24px);
            border: 1px solid rgba(94,234,212,0.2);
            border-radius: 24px;
            box-shadow: 0 32px 80px rgba(0,0,0,0.8), 0 0 60px rgba(94,234,212,0.08);
            max-width: 620px; width: 100%;
            margin: auto;
            position: relative;
            overflow: hidden;
            animation: modalIn 0.3s cubic-bezier(0.22, 1, 0.36, 1);
        }
        .preview-card::before {
            content: ''; position: absolute; top: 0; left: 0; right: 0; height: 1px;
            background: linear-gradient(90deg, transparent, rgba(94,234,212,0.6), transparent);
            z-index: 1;
        }
        .preview-image {
            width: 100%;
            max-height: 400px;
            object-fit: contain;
            display: block;
            background: rgba(0,0,0,0.4);
            border-bottom: 1px solid var(--border);
        }
        .preview-body {
            padding: 1.5rem 1.8rem 1.8rem;
        }
        .preview-body h3 {
            font-family: 'Playfair Display', serif;
            font-size: 1.4rem; font-weight: 500;
            color: var(--accent);
            margin-bottom: 0.7rem;
            line-height: 1.25;
            word-break: break-word;
        }
        .preview-body p {
            color: var(--muted);
            font-size: 0.9rem; line-height: 1.6;
            margin-bottom: 0.9rem;
        }
        .preview-date {
            display: inline-flex; align-items: center; gap: 0.4rem;
            font-size: 0.72rem;
            color: var(--muted-soft);
            padding: 0.3rem 0.8rem;
            background: var(--glass);
            border: 1px solid var(--border);
            border-radius: 999px;
            margin-bottom: 1.2rem;
        }
        .preview-date svg { width: 13px; height: 13px; }
        .preview-download {
            display: flex; align-items: center; justify-content: center; gap: 0.6rem;
            width: 100%;
            padding: 0.9rem 2rem;
            background: linear-gradient(135deg, var(--accent) 0%, #4ad4be 100%);
            color: #041418;
            font-family: 'Inter', sans-serif;
            font-size: 0.9rem; font-weight: 600; letter-spacing: 0.3px;
            text-decoration: none;
            border-radius: 12px;
            box-shadow: 0 6px 20px rgba(94,234,212,0.3), inset 0 1px 0 rgba(255,255,255,0.4);
            transition: all 0.25s;
        }
        .preview-download:hover {
            transform: translateY(-2px);
            box-shadow: 0 12px 32px rgba(94,234,212,0.45);
            filter: brightness(1.08);
        }
        .preview-download svg { width: 16px; height: 16px; }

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
            .files-list { grid-template-columns: 1fr; gap: 1rem; }
        }
        @media (max-width: 640px) {
            :root { --topbar-h: 60px; }
            .admin-hero { margin-bottom: 1.2rem; }
            .admin-hero h1 { font-size: 1.6rem; }
            .hero-actions { width: 100%; }
            .hero-actions .btn { flex: 1; justify-content: center; }
            .stat-card { padding: 0.9rem 1rem; }
            .stat-value { font-size: 1.4rem; }
            .file-body { padding: 1rem 1.1rem 1.1rem; }
            .file-title { font-size: 1.05rem; }
            .admin-modal { padding: 20px 12px; }
            .admin-modal-content { border-radius: 18px; }
            .modal-header { padding: 1.2rem 1.3rem 1rem; }
            .modal-header h2 { font-size: 1.15rem; }
            .modal-body { padding: 1.2rem 1.3rem 1.5rem; }
            .form-actions .btn { flex: 1 1 100%; }
            .notif-modal { max-width: 100%; height: 80vh; border-radius: 20px; }
        }
        @media (max-width: 420px) {
            .custom-file { flex-direction: column; align-items: stretch; }
            .file-name { text-align: center; }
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
            <a href="admin_support">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
                Поддержка
            </a>
        </div>

        <div class="nav-group">
            <div class="nav-group-title">Контент</div>
            <a href="admin_public_files" class="active">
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
        <span class="topbar-current">Общедоступные файлы</span>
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
                    <h1><span class="gradient-text">Общедоступные файлы</span></h1>
                    <p>Загружайте и управляйте материалами для участников</p>
                </div>
                <div class="hero-actions">
                    <button class="btn btn-primary" onclick="openCreateModal()">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                            <line x1="12" y1="5" x2="12" y2="19"/>
                            <line x1="5" y1="12" x2="19" y2="12"/>
                        </svg>
                        Загрузить файл
                    </button>
                </div>
            </div>

            <?php if ($message): ?>
                <div class="alert alert-<?= strpos($message, 'успешно') !== false || strpos($message, 'обновлён') !== false ? 'success' : 'error' ?>">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <circle cx="12" cy="12" r="10"/>
                        <line x1="12" y1="8" x2="12" y2="12"/>
                        <line x1="12" y1="16" x2="12.01" y2="16"/>
                    </svg>
                    <span><?= htmlspecialchars($message) ?></span>
                </div>
            <?php endif; ?>

            <!-- Stats -->
            <div class="stats-row">
                <div class="stat-card">
                    <div class="stat-label">Всего файлов</div>
                    <div class="stat-value"><?= $totalFiles ?></div>
                </div>
                <div class="stat-card">
                    <div class="stat-label">Типов</div>
                    <div class="stat-value"><?= count($extStats) ?></div>
                </div>
                <div class="stat-card">
                    <div class="stat-label">Загрузивших</div>
                    <div class="stat-value"><?= count($uploaderStats) ?></div>
                </div>
            </div>

            <!-- Files -->
            <?php if (empty($files)): ?>
                <div class="empty-state">
                    <div class="empty-icon-wrapper">📁</div>
                    <div class="empty-title">Файлов пока нет</div>
                    <p class="empty-text">Загрузите первый файл — он появится здесь и станет доступен всем участникам клана.</p>
                    <button class="btn btn-primary" onclick="openCreateModal()">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                            <line x1="12" y1="5" x2="12" y2="19"/>
                            <line x1="5" y1="12" x2="19" y2="12"/>
                        </svg>
                        Загрузить первый файл
                    </button>
                </div>
            <?php else: ?>
                <div class="files-list">
                    <?php foreach ($files as $f):
                        $ext = strtoupper(pathinfo($f['file_path'], PATHINFO_EXTENSION));
                        $hasImage = $f['image_path'] || isImageByPath($f['file_path']);
                        $imageSrc = $f['image_path'] ? '/uploads/' . $f['image_path'] : ($hasImage ? '/uploads/' . $f['file_path'] : '');
                        $initial = mb_strtoupper(mb_substr($f['username'] ?: '?', 0, 1));
                        $avatarFile = __DIR__ . '/../avatars/' . ($f['avatar'] ?? '');
                        $hasAvatar = !empty($f['avatar']) && file_exists($avatarFile);
                    ?>
                        <div class="file-card" onclick='openFileModal(<?= json_encode($f, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'>
                            <div class="file-preview-wrapper">
                                <?php if ($hasImage): ?>
                                    <img src="<?= htmlspecialchars($imageSrc) ?>" alt="<?= htmlspecialchars($f['title']) ?>">
                                <?php else: ?>
                                    <div class="file-extension-placeholder"><?= $ext ?></div>
                                <?php endif; ?>
                                <div class="file-preview-overlay"></div>
                                <span class="file-type-badge"><?= $ext ?></span>

                                <div class="item-actions" onclick="event.stopPropagation();">
                                    <a href="?edit=<?= $f['id'] ?>" class="icon-button edit-icon" title="Редактировать">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                            <path d="M12 20h9"></path>
                                            <path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z"></path>
                                        </svg>
                                    </a>
                                    <a href="?delete=<?= $f['id'] ?>" class="icon-button delete-icon" title="Удалить" onclick="return confirm('Удалить файл?')">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                            <polyline points="3 6 5 6 21 6"></polyline>
                                            <path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path>
                                        </svg>
                                    </a>
                                </div>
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
                                    <span><?= htmlspecialchars($f['original_filename']) ?></span>
                                </div>

                                <div class="file-meta">
                                    <span class="file-uploader">
                                        <span class="file-uploader-avatar">
                                            <?php if ($hasAvatar): ?>
                                                <img src="../avatars/<?= htmlspecialchars($f['avatar']) ?>" alt="">
                                            <?php else: ?>
                                                <?= htmlspecialchars($initial) ?>
                                            <?php endif; ?>
                                        </span>
                                        <?= htmlspecialchars($f['username'] ?? '—') ?>
                                    </span>
                                    <span class="file-meta-item">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                            <circle cx="12" cy="12" r="10"/>
                                            <polyline points="12 6 12 12 16 14"/>
                                        </svg>
                                        <?= date('d.m.y', strtotime($f['created_at'])) ?>
                                    </span>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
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

                <div class="widget-title">Обзор файлов</div>
                <div class="widget-stats">
                    <div class="widget-stat">
                        <div class="widget-stat-value"><?= $totalFiles ?></div>
                        <div class="widget-stat-label">Всего</div>
                    </div>
                    <div class="widget-stat">
                        <div class="widget-stat-value"><?= count($extStats) ?></div>
                        <div class="widget-stat-label">Типов</div>
                    </div>
                </div>
            </div>

            <div class="widget">
                <div class="widget-title">Быстрые действия</div>
                <div class="widget-actions">
                    <button type="button" class="widget-action" onclick="openCreateModal()">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
                        Загрузить файл
                        <svg class="arrow" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 18 15 12 9 6"/></svg>
                    </button>
                    <a href="admin_gallery" class="widget-action">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="2" ry="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/></svg>
                        Галерея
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

            <?php if (!empty($topExts)): ?>
            <div class="widget">
                <div class="widget-title">Популярные форматы</div>
                <div class="ext-list">
                    <?php foreach ($topExts as $ext => $count): ?>
                        <div class="ext-item">
                            <span class="ext-badge"><?= htmlspecialchars($ext) ?></span>
                            <span class="ext-name"><?= $count ?> файл<?= $count == 1 ? '' : ($count < 5 ? 'а' : 'ов') ?></span>
                            <span class="ext-count"><?= $count ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>

            <?php if (!empty($topUploaders)): ?>
            <div class="widget">
                <div class="widget-title">Топ загрузивших</div>
                <div class="authors-list">
                    <?php foreach ($topUploaders as $name => $count):
                        $initial = mb_strtoupper(mb_substr($name, 0, 1));
                    ?>
                        <div class="author-row">
                            <div class="author-avatar"><?= htmlspecialchars($initial) ?></div>
                            <span class="author-name"><?= htmlspecialchars($name) ?></span>
                            <span class="author-count"><?= $count ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>

        </aside>

    </div>
</main>

<!-- ============================================
     MODAL: CREATE
============================================ -->
<div class="admin-modal" id="createModal" onclick="closeModalOnOverlay(event, 'createModal')">
    <div class="admin-modal-content">
        <button class="modal-close" onclick="closeModal('createModal')">&times;</button>
        <div class="modal-header">
            <h2>Загрузить файл</h2>
        </div>
        <div class="modal-body">
            <form method="post" enctype="multipart/form-data">
                <input type="hidden" name="upload" value="1">

                <div class="form-group">
                    <label for="create_title">Название</label>
                    <input type="text" name="title" id="create_title" placeholder="Например: Схема ратуши" required>
                </div>

                <div class="form-group">
                    <label for="create_desc">Описание</label>
                    <textarea name="description" id="create_desc" rows="3" placeholder="Что это за файл?"></textarea>
                </div>

                <div class="form-group">
                    <label>Обложка (необязательно)</label>
                    <div class="custom-file">
                        <input type="file" name="image" id="createImageInput" accept="image/*">
                        <label for="createImageInput" class="file-button">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                                <rect x="3" y="3" width="18" height="18" rx="2" ry="2"/>
                                <circle cx="8.5" cy="8.5" r="1.5"/>
                                <polyline points="21 15 16 10 5 21"/>
                            </svg>
                            Выбрать обложку
                        </label>
                        <span class="file-name" id="createImageFileName">Файл не выбран</span>
                    </div>
                    <div class="upload-preview" id="createImagePreview">
                        <img src="" alt="">
                    </div>
                </div>

                <div class="form-group">
                    <label>Файл (обязательно)</label>
                    <div class="custom-file">
                        <input type="file" name="file" id="createFileInput" required>
                        <label for="createFileInput" class="file-button">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M21.44 11.05l-9.19 9.19a6 6 0 0 1-8.49-8.49l9.19-9.19a4 4 0 0 1 5.66 5.66l-9.2 9.19a2 2 0 0 1-2.83-2.83l8.49-8.48"/>
                            </svg>
                            Выбрать файл
                        </label>
                        <span class="file-name" id="createFileFileName">Файл не выбран</span>
                    </div>
                </div>

                <div class="form-actions">
                    <button type="button" class="btn btn-ghost" onclick="closeModal('createModal')">Отмена</button>
                    <button type="submit" class="btn btn-primary">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                            <polyline points="20 6 9 17 4 12"/>
                        </svg>
                        Загрузить
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- ============================================
     MODAL: EDIT
============================================ -->
<?php if ($editFile): ?>
<div class="admin-modal active" id="editModal" onclick="closeModalOnOverlay(event, 'editModal')">
    <div class="admin-modal-content">
        <button class="modal-close" onclick="closeModal('editModal')">&times;</button>
        <div class="modal-header">
            <h2>Редактировать файл</h2>
        </div>
        <div class="modal-body">
            <form method="post" enctype="multipart/form-data">
                <input type="hidden" name="update" value="1">
                <input type="hidden" name="id" value="<?= $editFile['id'] ?>">

                <div class="form-group">
                    <label for="edit_title">Название</label>
                    <input type="text" name="title" id="edit_title" value="<?= htmlspecialchars($editFile['title']) ?>" required>
                </div>

                <div class="form-group">
                    <label for="edit_desc">Описание</label>
                    <textarea name="description" id="edit_desc" rows="3"><?= htmlspecialchars($editFile['description']) ?></textarea>
                </div>

                <div class="form-group">
                    <label>Обложка (оставьте пустым, чтобы не менять)</label>
                    <div class="custom-file">
                        <input type="file" name="image" id="editImageInput" accept="image/*">
                        <label for="editImageInput" class="file-button">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                                <rect x="3" y="3" width="18" height="18" rx="2" ry="2"/>
                                <circle cx="8.5" cy="8.5" r="1.5"/>
                                <polyline points="21 15 16 10 5 21"/>
                            </svg>
                            Заменить обложку
                        </label>
                        <span class="file-name" id="editImageFileName">Текущая: <?= htmlspecialchars($editFile['image_original_name'] ?? 'отсутствует') ?></span>
                    </div>
                </div>

                <div class="form-group">
                    <label>Файл (оставьте пустым, чтобы не менять)</label>
                    <div class="custom-file">
                        <input type="file" name="file" id="editFileInput">
                        <label for="editFileInput" class="file-button">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M21.44 11.05l-9.19 9.19a6 6 0 0 1-8.49-8.49l9.19-9.19a4 4 0 0 1 5.66 5.66l-9.2 9.19a2 2 0 0 1-2.83-2.83l8.49-8.48"/>
                            </svg>
                            Заменить файл
                        </label>
                        <span class="file-name" id="editFileFileName">Текущий: <?= htmlspecialchars($editFile['original_filename']) ?></span>
                    </div>
                </div>

                <div class="form-actions">
                    <a href="admin_public_files" class="btn btn-ghost">Отмена</a>
                    <button type="submit" class="btn btn-primary">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                            <polyline points="20 6 9 17 4 12"/>
                        </svg>
                        Сохранить изменения
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- ============================================
     PREVIEW MODAL
============================================ -->
<div class="preview-modal" id="previewModal" onclick="closePreviewModal(event)">
    <div class="preview-card" onclick="event.stopPropagation()">
        <button class="modal-close" onclick="closePreviewModal()">&times;</button>
        <img id="previewImage" src="" alt="" class="preview-image" style="display:none;">
        <div class="preview-body">
            <h3 id="previewTitle"></h3>
            <p id="previewDesc"></p>
            <div class="preview-date" id="previewDate">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <rect x="3" y="4" width="18" height="18" rx="2" ry="2"/>
                    <line x1="16" y1="2" x2="16" y2="6"/>
                    <line x1="8" y1="2" x2="8" y2="6"/>
                    <line x1="3" y1="10" x2="21" y2="10"/>
                </svg>
                <span></span>
            </div>
            <a href="#" id="previewDownload" class="preview-download">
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

<script>
function lockBodyScroll(lock) {
    document.body.style.overflow = lock ? 'hidden' : '';
}

// ===== MODALS =====
function openCreateModal() {
    document.getElementById('createModal').classList.add('active');
    lockBodyScroll(true);
}
function closeModal(id) {
    document.getElementById(id).classList.remove('active');
    lockBodyScroll(false);
}
function closeModalOnOverlay(event, id) {
    if (event.target === event.currentTarget) closeModal(id);
}

// ===== FILE PREVIEW (для обложки) =====
function setupFilePreview(inputId, fileNameId, previewId) {
    const input = document.getElementById(inputId);
    const fileName = document.getElementById(fileNameId);
    const preview = previewId ? document.getElementById(previewId) : null;
    if (!input) return;

    input.addEventListener('change', function() {
        if (this.files[0]) {
            if (fileName) fileName.textContent = this.files[0].name;
            if (preview) {
                const reader = new FileReader();
                reader.onload = e => {
                    preview.querySelector('img').src = e.target.result;
                    preview.classList.add('active');
                };
                reader.readAsDataURL(this.files[0]);
            }
        }
    });
}
function setupFileName(inputId, spanId) {
    const input = document.getElementById(inputId);
    const span = document.getElementById(spanId);
    if (input && span) {
        input.addEventListener('change', function() {
            if (this.files[0]) span.textContent = this.files[0].name;
        });
    }
}
setupFilePreview('createImageInput', 'createImageFileName', 'createImagePreview');
setupFileName('createFileInput', 'createFileFileName');
setupFileName('editImageInput', 'editImageFileName');
setupFileName('editFileInput', 'editFileFileName');

// ===== PREVIEW MODAL =====
function openFileModal(file) {
    const modal = document.getElementById('previewModal');
    const img = document.getElementById('previewImage');
    const title = document.getElementById('previewTitle');
    const desc = document.getElementById('previewDesc');
    const date = document.getElementById('previewDate');
    const downloadLink = document.getElementById('previewDownload');

    title.textContent = file.title || 'Без названия';
    desc.textContent = file.description || 'Описание отсутствует';
    date.querySelector('span').textContent = 'Загружено: ' + new Date(file.created_at).toLocaleDateString('ru-RU', {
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
    lockBodyScroll(true);
}
function closePreviewModal(event) {
    if (event && event.target !== document.getElementById('previewModal')) return;
    document.getElementById('previewModal').classList.remove('active');
    lockBodyScroll(false);
}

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

// ===== NOTIFICATIONS =====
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
    const preview = document.getElementById('previewModal');
    const notifList = document.getElementById('notifModalOverlay');
    const create = document.getElementById('createModal');
    const edit = document.getElementById('editModal');
    if (preview && preview.classList.contains('active')) { closePreviewModal(); return; }
    if (notifList && notifList.classList.contains('active')) { closeNotificationsModal(); return; }
    if (edit && edit.classList.contains('active')) { closeModal('editModal'); return; }
    if (create && create.classList.contains('active')) { closeModal('createModal'); }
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