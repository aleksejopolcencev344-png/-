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

$message = '';
$messageType = 'success';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $type = $_POST['type'] ?? '';
    $desc = trim($_POST['description'] ?? '');
    $discord = trim($_POST['discord'] ?? '');
    $image = $_FILES['image'] ?? null;

    if (!in_array($type, ['build','settle']) || empty($desc) || empty($discord)) {
        $message = 'Заполните все поля, включая Discord.';
        $messageType = 'error';
    } else {
        $imagePath = null;
        $imageName = null;
        if ($image && $image['error'] === UPLOAD_ERR_OK) {
            $uploadDir = __DIR__ . '/../uploads/';
            if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);
            $ext = strtolower(pathinfo($image['name'], PATHINFO_EXTENSION));
            if (in_array($ext, ['jpg','jpeg','png','gif','webp'])) {
                $filename = uniqid('housing_') . '.' . $ext;
                if (move_uploaded_file($image['tmp_name'], $uploadDir . $filename)) {
                    $imagePath = $filename;
                    $imageName = $image['name'];
                }
            }
        }

        $stmt = $pdo->prepare("INSERT INTO housing_requests (user_id, type, description, contact_discord, image_path, image_original_name) VALUES (?, ?, ?, ?, ?, ?)");
        $stmt->execute([$user['id'], $type, $desc, $discord, $imagePath, $imageName]);
        $message = 'Заявка успешно отправлена! Если администратор одобрит её, он свяжется с вами в Discord.';
        $messageType = 'success';
    }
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
    <title>Недвижимость в Estén | Esten Panel</title>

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
        .housing-wrapper { position: relative; z-index: 1; max-width: 900px; margin: 0 auto; padding: 2rem 2rem 6rem; }

        .housing-hero { text-align: center; margin-bottom: 2.5rem; }
        .housing-hero h1 {
            font-family: 'Playfair Display', serif; font-size: clamp(2rem, 4vw, 3rem);
            font-weight: 500; line-height: 1.1; letter-spacing: -0.02em; margin-bottom: 0.5rem;
        }
        .housing-hero h1 .gradient-text {
            background: linear-gradient(120deg, #ffffff 0%, #c8fff0 30%, var(--accent) 55%, var(--accent-3) 80%, var(--accent-2) 100%);
            -webkit-background-clip: text; background-clip: text; -webkit-text-fill-color: transparent;
            background-size: 200% 200%; animation: gradientShift 8s ease infinite;
        }
        .housing-hero p { color: var(--muted); font-size: 0.95rem; }
        @keyframes gradientShift { 0%, 100% { background-position: 0% 50%; } 50% { background-position: 100% 50%; } }

        .info-card {
            position: relative;
            display: flex; align-items: flex-start; gap: 1.2rem;
            padding: 1.5rem 1.8rem; margin-bottom: 2rem;
            background: linear-gradient(160deg, rgba(10,18,36,0.75), rgba(5,8,16,0.75));
            backdrop-filter: blur(20px); -webkit-backdrop-filter: blur(20px);
            border: 1px solid rgba(94,234,212,0.2);
            border-radius: 20px;
            box-shadow: 0 20px 50px rgba(0,0,0,0.4);
            overflow: hidden;
        }
        .info-card::before {
            content: ''; position: absolute; top: 0; left: 0; bottom: 0; width: 4px;
            background: linear-gradient(180deg, var(--accent), var(--accent-3));
            border-radius: 0 2px 2px 0;
            box-shadow: 0 0 20px rgba(94,234,212,0.6);
        }
        .info-card .info-icon {
            width: 52px; height: 52px; flex-shrink: 0;
            border-radius: 14px;
            background: linear-gradient(135deg, rgba(94,234,212,0.15), rgba(59,130,246,0.1));
            border: 1px solid rgba(94,234,212,0.3);
            display: flex; align-items: center; justify-content: center;
            font-size: 1.5rem;
            box-shadow: 0 0 20px rgba(94,234,212,0.15);
        }
        .info-card .info-text { color: var(--muted); font-size: 0.92rem; line-height: 1.65; }
        .info-card .info-text strong { color: var(--text); font-weight: 600; }
        .agreement-link {
            color: var(--accent); text-decoration: none;
            border-bottom: 1px dashed rgba(94,234,212,0.5);
            cursor: pointer; font-weight: 500;
            transition: all 0.2s;
        }
        .agreement-link:hover { color: #a8ffee; border-bottom-color: var(--accent); border-bottom-style: solid; }

        .form-card {
            position: relative;
            background: linear-gradient(160deg, rgba(10,18,36,0.75), rgba(5,8,16,0.75));
            backdrop-filter: blur(24px); -webkit-backdrop-filter: blur(24px);
            border: 1px solid rgba(94,234,212,0.15);
            border-radius: 28px; padding: 2.5rem;
            box-shadow: 0 24px 60px rgba(0,0,0,0.5), 0 0 60px rgba(94,234,212,0.05), inset 0 1px 0 rgba(255,255,255,0.05);
            overflow: hidden;
        }
        .form-card::before {
            content: ''; position: absolute; top: 0; left: 0; right: 0; height: 1px;
            background: linear-gradient(90deg, transparent, rgba(94,234,212,0.5), transparent);
        }
        .form-header {
            display: flex; align-items: center; gap: 1rem;
            margin-bottom: 2rem; padding-bottom: 1.5rem;
            border-bottom: 1px solid var(--border);
        }
        .form-header-icon {
            width: 52px; height: 52px; flex-shrink: 0;
            border-radius: 14px;
            background: linear-gradient(135deg, rgba(94,234,212,0.15), rgba(59,130,246,0.1));
            border: 1px solid rgba(94,234,212,0.3);
            display: flex; align-items: center; justify-content: center;
            font-size: 1.5rem;
            box-shadow: 0 0 20px rgba(94,234,212,0.15);
        }
        .form-header h2 {
            font-family: 'Playfair Display', serif; font-size: 1.4rem;
            font-weight: 500; color: var(--text); margin-bottom: 0.15rem;
        }
        .form-header p { color: var(--muted); font-size: 0.85rem; }

        .alert {
            display: flex; align-items: center; gap: 0.6rem;
            padding: 0.85rem 1rem; border-radius: 12px;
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

        .form-group { margin-bottom: 1.3rem; }
        .form-group label {
            display: block; color: var(--muted); font-size: 0.72rem;
            font-weight: 500; letter-spacing: 0.6px; text-transform: uppercase;
            margin-bottom: 0.5rem;
        }
        .form-group input[type="text"],
        .form-group textarea {
            width: 100%; padding: 0.9rem 1.1rem;
            background: rgba(255,255,255,0.04);
            border: 1px solid var(--border); border-radius: 12px;
            color: var(--text); font-family: 'Inter', sans-serif;
            font-size: 0.92rem; transition: all 0.25s; outline: none;
        }
        .form-group input::placeholder,
        .form-group textarea::placeholder { color: var(--muted-soft); }
        .form-group input:focus,
        .form-group textarea:focus {
            border-color: rgba(94,234,212,0.6);
            background: rgba(94,234,212,0.04);
            box-shadow: 0 0 0 3px rgba(94,234,212,0.1);
        }
        .form-group textarea { resize: vertical; min-height: 110px; line-height: 1.6; }

        .custom-select { position: relative; user-select: none; width: 100%; }
        .custom-select-trigger {
            display: flex; align-items: center; justify-content: space-between;
            padding: 0.9rem 1.1rem;
            background: rgba(255,255,255,0.04);
            border: 1px solid var(--border); border-radius: 12px;
            color: var(--text); cursor: pointer; font-size: 0.92rem;
            font-family: 'Inter', sans-serif; transition: all 0.25s;
        }
        .custom-select-trigger:hover { border-color: rgba(94,234,212,0.5); }
        .custom-select.open .custom-select-trigger {
            border-color: rgba(94,234,212,0.6);
            background: rgba(94,234,212,0.04);
            box-shadow: 0 0 0 3px rgba(94,234,212,0.1);
        }
        .custom-select-trigger .arrow { font-size: 0.7rem; color: var(--accent); transition: transform 0.25s; }
        .custom-select.open .custom-select-trigger .arrow { transform: rotate(180deg); }
        .custom-options {
            position: absolute; top: calc(100% + 6px); left: 0; right: 0;
            background: linear-gradient(160deg, rgba(10,18,36,0.98), rgba(5,8,16,0.98));
            backdrop-filter: blur(15px);
            border: 1px solid rgba(94,234,212,0.25); border-radius: 14px;
            overflow: hidden; z-index: 10;
            box-shadow: 0 20px 40px rgba(0,0,0,0.6);
            display: none;
            animation: dropdownIn 0.2s ease;
        }
        @keyframes dropdownIn {
            from { opacity: 0; transform: translateY(-6px); }
            to { opacity: 1; transform: translateY(0); }
        }
        .custom-select.open .custom-options { display: block; }
        .custom-option {
            padding: 0.75rem 1rem; color: var(--muted);
            cursor: pointer; transition: all 0.2s; font-size: 0.9rem;
        }
        .custom-option:hover { background: rgba(94,234,212,0.1); color: var(--accent); }
        .custom-option.selected { background: rgba(94,234,212,0.12); color: var(--accent); font-weight: 500; }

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
        .file-button svg { width: 16px; height: 16px; }
        .file-name {
            color: var(--muted-soft); font-size: 0.85rem;
            overflow: hidden; text-overflow: ellipsis; white-space: nowrap;
            flex: 1; min-width: 100px;
        }

        .btn-submit {
            width: 100%;
            display: inline-flex; align-items: center; justify-content: center;
            gap: 0.6rem;
            padding: 1rem 2rem;
            margin-top: 0.5rem;
            font-family: 'Inter', sans-serif;
            font-size: 0.92rem; font-weight: 600; letter-spacing: 0.3px;
            border-radius: 14px; cursor: pointer; border: none;
            background: linear-gradient(135deg, var(--accent) 0%, #4ad4be 100%);
            color: #041418;
            box-shadow: 0 8px 24px rgba(94,234,212,0.35), inset 0 1px 0 rgba(255,255,255,0.4);
            transition: all 0.25s cubic-bezier(0.4, 0, 0.2, 1);
            position: relative; overflow: hidden;
        }
        .btn-submit::before {
            content: ''; position: absolute; inset: 0;
            background: linear-gradient(135deg, transparent, rgba(255,255,255,0.25), transparent);
            transform: translateX(-100%); transition: transform 0.6s;
        }
        .btn-submit:hover {
            transform: translateY(-2px);
            box-shadow: 0 14px 36px rgba(94,234,212,0.5), inset 0 1px 0 rgba(255,255,255,0.5);
            filter: brightness(1.08);
        }
        .btn-submit:hover::before { transform: translateX(100%); }
        .btn-submit svg { width: 16px; height: 16px; }

        /* MODAL AGREEMENT */
        .modal-overlay {
            position: fixed; inset: 0;
            background: rgba(0,0,0,0.85);
            backdrop-filter: blur(12px); -webkit-backdrop-filter: blur(12px);
            z-index: 1000; display: flex;
            align-items: center; justify-content: center;
            padding: 2rem;
            opacity: 0; visibility: hidden;
            transition: opacity 0.25s ease, visibility 0.25s ease;
        }
        .modal-overlay.active { opacity: 1; visibility: visible; }
        .modal {
            background: linear-gradient(160deg, rgba(10,18,36,0.98), rgba(5,8,16,0.98));
            backdrop-filter: blur(20px);
            border: 1px solid rgba(94,234,212,0.3);
            border-radius: 28px;
            box-shadow: 0 32px 80px rgba(0,0,0,0.7), 0 0 60px rgba(94,234,212,0.1);
            max-width: 620px; width: 100%;
            max-height: 85vh; display: flex; flex-direction: column;
            transform: translateY(20px) scale(0.96);
            transition: transform 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            position: relative; overflow: hidden;
        }
        .modal::before {
            content: ''; position: absolute; top: 0; left: 0; right: 0; height: 1px;
            background: linear-gradient(90deg, transparent, rgba(94,234,212,0.6), transparent);
        }
        .modal-overlay.active .modal { transform: translateY(0) scale(1); }
        .modal-header {
            padding: 1.5rem 2rem 1.2rem;
            border-bottom: 1px solid var(--border);
            display: flex; align-items: center; gap: 0.8rem;
            flex-shrink: 0;
        }
        .modal-header::before {
            content: ''; width: 4px; height: 1.4rem;
            background: linear-gradient(180deg, var(--accent), var(--accent-3));
            border-radius: 2px; box-shadow: 0 0 12px rgba(94,234,212,0.6);
        }
        .modal-header h2 {
            font-family: 'Playfair Display', serif;
            color: var(--text); margin: 0; font-size: 1.4rem; font-weight: 500;
        }
        .modal-body {
            padding: 1.5rem 2rem 2rem;
            overflow-y: auto; flex: 1;
            font-size: 0.9rem; line-height: 1.75;
            color: var(--muted);
        }
        .modal-body::-webkit-scrollbar { width: 6px; }
        .modal-body::-webkit-scrollbar-track { background: transparent; }
        .modal-body::-webkit-scrollbar-thumb { background: rgba(94,234,212,0.25); border-radius: 3px; }
        .modal-body::-webkit-scrollbar-thumb:hover { background: rgba(94,234,212,0.45); }
        .modal-body p { margin-bottom: 1rem; }
        .modal-body strong { color: var(--text); font-weight: 600; }
        .modal-body ol { padding-left: 1.5rem; margin: 1rem 0 1.2rem; }
        .modal-body ol li { margin-bottom: 0.7rem; padding-left: 0.3rem; }
        .modal-body ol li::marker { color: var(--accent); font-weight: 600; }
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

            .housing-wrapper { padding: 1.5rem 1.2rem 4rem; }
            .housing-hero { margin-bottom: 1.5rem; }
            .housing-hero h1 { font-size: 1.8rem; }

            .info-card { flex-direction: column; gap: 0.8rem; padding: 1.2rem 1.3rem; }
            .info-card .info-icon { width: 44px; height: 44px; font-size: 1.3rem; }

            .form-card { padding: 1.5rem 1.3rem; border-radius: 22px; }
            .form-header { flex-direction: column; text-align: center; gap: 0.8rem; }
            .form-header h2 { font-size: 1.2rem; }

            .custom-file { flex-direction: column; align-items: stretch; }
            .file-name { text-align: center; }

            .modal { border-radius: 22px; }
            .modal-header { padding: 1.2rem 1.4rem 1rem; }
            .modal-header h2 { font-size: 1.2rem; }
            .modal-body { padding: 1.2rem 1.4rem 1.5rem; font-size: 0.85rem; }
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
            <a href="public_files">Файлы</a>
            <a href="housing" class="active">Недвижимость</a>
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
<div class="housing-wrapper">

    <div class="housing-hero">
        <h1><span class="gradient-text">Недвижимость в Estén</span></h1>
        <p>Постройте свой дом или заселитесь в существующий</p>
    </div>

    <div class="info-card">
        <div class="info-icon">📋</div>
        <div class="info-text">
            <strong>Подайте заявку</strong> на строительство нового дома или заселение в существующий.<br>
            Отправляя форму, вы автоматически соглашаетесь с
            <span class="agreement-link" id="openAgreementModal">договором о проживании</span>.
            Администрация рассмотрит заявку и свяжется с вами в Discord.
        </div>
    </div>

    <div class="form-card">
        <div class="form-header">
            <div class="form-header-icon">🏡</div>
            <div>
                <h2>Заявка на недвижимость</h2>
                <p>Заполните форму — мы свяжемся с вами</p>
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

        <form method="post" enctype="multipart/form-data">
            <div class="form-group">
                <label>Тип заявки</label>
                <div class="custom-select" id="typeSelect">
                    <div class="custom-select-trigger">
                        <span class="selected-text">-- Выберите тип --</span>
                        <span class="arrow">▼</span>
                    </div>
                    <div class="custom-options">
                        <div class="custom-option" data-value="">-- Выберите тип --</div>
                        <div class="custom-option" data-value="build">🏗️ Постройка нового дома</div>
                        <div class="custom-option" data-value="settle">🏠 Заселение в существующий дом</div>
                    </div>
                </div>
                <input type="hidden" name="type" id="typeInput" value="">
            </div>

            <div class="form-group">
                <label for="description">Описание</label>
                <textarea name="description" id="description" rows="5" placeholder="Опишите ваши пожелания, размеры, стиль, причину заселения..." required></textarea>
            </div>

            <div class="form-group">
                <label for="discord">Ваш Discord</label>
                <input type="text" name="discord" id="discord" placeholder="Например: zero_day_human" required value="<?= htmlspecialchars($user['discord_id'] ?? '') ?>">
            </div>

            <div class="form-group">
                <label>Изображение (необязательно)</label>
                <div class="custom-file">
                    <input type="file" name="image" id="imageInput" accept="image/*">
                    <label for="imageInput" class="file-button">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                            <rect x="3" y="3" width="18" height="18" rx="2" ry="2"/>
                            <circle cx="8.5" cy="8.5" r="1.5"/>
                            <polyline points="21 15 16 10 5 21"/>
                        </svg>
                        Выбрать изображение
                    </label>
                    <span class="file-name" id="imageFileName">Файл не выбран</span>
                </div>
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

</div>

<!-- ===== MODAL: AGREEMENT ===== -->
<div class="modal-overlay" id="agreementModal">
    <div class="modal">
        <button class="modal-close" id="closeAgreementModal">&times;</button>
        <div class="modal-header">
            <h2>Договор о проживании</h2>
        </div>
        <div class="modal-body">
            <p>Договор заверяет факт разрешения на проживание Игрока на выделенной ему в пользовании участке земли Вольного графства Эстен.</p>
            <p><strong>Игрок, подписавший настоящий договор обязуется:</strong></p>
            <ol>
                <li>Соблюдать все указанные в настоящем договоре правила, а так же правила сервера в целом. В том числе: не заниматься гриферством/убийством игроков на территории или вблизи территории Вольного графства Эстен; не использовать общекланновое имущество в целях навредить другим игрокам и т.д. (подробнее — в правилах сервера)</li>
                <li>Не вносить изменений в постройки/ландшафт без личного разрешения <strong>Mikhaell</strong> или без выданного отдельного разрешения на строительство на расстоянии в минимум 700 блоков от актуальных границ приватов Вольного графства Эстен.</li>
                <li>Гарантировать безопасность от себя или своих построек всем членам, входящим в Esten или союзных кланов.</li>
            </ol>
            <p>В случае нарушения пунктов настоящего договора, влечёт санкцию в виде отозвания права на проживание, реализуемое действующим главой Эстен. В следствии имущество, находящееся на территории Вольного графства Эстен, в течении 10 рабочих дней, если не поступило запроса о возврате, будут обращены в пользу Эстена.</p>
            <p>Запрос о возврате имущества принимаются действующему главе Эстен на момент отозвания права на проживание.</p>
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
document.addEventListener('DOMContentLoaded', function() {
    // ========================================
    // Custom Select
    // ========================================
    const select = document.getElementById('typeSelect');
    const trigger = select.querySelector('.custom-select-trigger');
    const selectedText = select.querySelector('.selected-text');
    const options = select.querySelectorAll('.custom-option');
    const hiddenInput = document.getElementById('typeInput');

    trigger.addEventListener('click', function(e) {
        e.stopPropagation();
        select.classList.toggle('open');
    });

    options.forEach(option => {
        option.addEventListener('click', function() {
            const value = this.dataset.value;
            selectedText.textContent = this.textContent;
            hiddenInput.value = value;
            options.forEach(opt => opt.classList.remove('selected'));
            this.classList.add('selected');
            select.classList.remove('open');
        });
    });

    document.addEventListener('click', function(e) {
        if (!select.contains(e.target)) select.classList.remove('open');
    });

    // ========================================
    // Отображение имени файла
    // ========================================
    const imageInput = document.getElementById('imageInput');
    const imageFileName = document.getElementById('imageFileName');
    if (imageInput && imageFileName) {
        imageInput.addEventListener('change', function() {
            imageFileName.textContent = this.files[0] ? this.files[0].name : 'Файл не выбран';
        });
    }

    // ========================================
    // Модальное окно с договором
    // ========================================
    const modalOverlay = document.getElementById('agreementModal');
    const openLink = document.getElementById('openAgreementModal');
    const closeBtn = document.getElementById('closeAgreementModal');

    openLink.addEventListener('click', () => {
        modalOverlay.classList.add('active');
        document.body.style.overflow = 'hidden';
    });

    function closeModal() {
        modalOverlay.classList.remove('active');
        document.body.style.overflow = '';
    }

    closeBtn.addEventListener('click', closeModal);
    modalOverlay.addEventListener('click', (e) => {
        if (e.target === modalOverlay) closeModal();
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

// Escape: приоритет — notif, потом agreement
document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
        const notifModal = document.getElementById('notifModalOverlay');
        const agreementModal = document.getElementById('agreementModal');
        if (notifModal && notifModal.classList.contains('active')) {
            closeNotificationsModal();
        } else if (agreementModal && agreementModal.classList.contains('active')) {
            agreementModal.classList.remove('active');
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