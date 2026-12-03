<?php
session_start();
if (empty($_SESSION['panel_user'])) { header('Location: login'); exit; }
require_once __DIR__ . '/../includes/db.php';
$user = $_SESSION['panel_user'];

$projectId = $_GET['id'] ?? 0;
if (!$projectId) die('Проект не указан.');

$stmt = $pdo->prepare("SELECT * FROM panel_projects WHERE id = ?");
$stmt->execute([$projectId]);
$project = $stmt->fetch();
if (!$project) die('Проект не найден.');

if ($project['owner_id'] != $user['id'] && !$user['is_admin']) {
    die('Доступ запрещён');
}

// Обработка действий владельца
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['accept'])) {
    $appId = $_POST['application_id'];
    $stmt = $pdo->prepare("SELECT * FROM panel_applications WHERE id = ?");
    $stmt->execute([$appId]);
    $app = $stmt->fetch();
    if ($app && $app['status'] === 'pending' && $project['status'] === 'open') {
        $uniqueCode = null;
        if ($project['extra_file_path']) {
            $uniqueCode = bin2hex(random_bytes(16));
        }
        $stmt = $pdo->prepare("UPDATE panel_projects SET status = 'in_progress', assigned_user_id = ?, unique_code = ? WHERE id = ?");
        $stmt->execute([$app['user_id'], $uniqueCode, $projectId]);
        $stmt = $pdo->prepare("UPDATE panel_applications SET status = 'accepted' WHERE id = ?");
        $stmt->execute([$appId]);
        $stmt = $pdo->prepare("UPDATE panel_applications SET status = 'rejected' WHERE project_id = ? AND id != ?");
        $stmt->execute([$projectId, $appId]);

        // Уведомление принятому пользователю
        $notifTitle = 'Ваша заявка принята';
        $notifMessage = 'Ваша заявка на проект "' . htmlspecialchars($project['title']) . '" была принята.';
        $stmt = $pdo->prepare("INSERT INTO notifications (user_id, title, message) VALUES (?, ?, ?)");
        $stmt->execute([$app['user_id'], $notifTitle, $notifMessage]);

        // Уведомление владельцу проекта (если он не сам принимает)
        if ($project['owner_id'] != $_SESSION['panel_user']['id']) {
            $ownerNotifTitle = 'На ваш проект назначен исполнитель';
            $ownerNotifMessage = 'Пользователь ' . htmlspecialchars($app['username']) . ' назначен исполнителем проекта "' . htmlspecialchars($project['title']) . '".';
            $stmt = $pdo->prepare("INSERT INTO notifications (user_id, title, message) VALUES (?, ?, ?)");
            $stmt->execute([$project['owner_id'], $ownerNotifTitle, $ownerNotifMessage]);
        }

        header("Location: manage_project?id=$projectId");
        exit;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cancel_accept'])) {
    $appId = $_POST['application_id'];
    $stmt = $pdo->prepare("SELECT * FROM panel_applications WHERE id = ?");
    $stmt->execute([$appId]);
    $app = $stmt->fetch();
    if ($app && $app['status'] === 'accepted' && $project['status'] === 'in_progress') {
        $stmt = $pdo->prepare("UPDATE panel_projects SET status = 'open', assigned_user_id = NULL, unique_code = NULL WHERE id = ?");
        $stmt->execute([$projectId]);
        $stmt = $pdo->prepare("UPDATE panel_applications SET status = 'pending' WHERE id = ?");
        $stmt->execute([$appId]);
        $stmt = $pdo->prepare("UPDATE panel_applications SET status = 'pending' WHERE project_id = ? AND status = 'rejected'");
        $stmt->execute([$projectId]);

        // Уведомление пользователю, чью заявку отменили
        $notifTitle = 'Решение по заявке отменено';
        $notifMessage = 'Решение по вашей заявке на проект "' . htmlspecialchars($project['title']) . '" было отменено. Проект снова открыт.';
        $stmt = $pdo->prepare("INSERT INTO notifications (user_id, title, message) VALUES (?, ?, ?)");
        $stmt->execute([$app['user_id'], $notifTitle, $notifMessage]);

        // Уведомление владельцу проекта
        if ($project['owner_id'] != $_SESSION['panel_user']['id']) {
            $ownerNotifTitle = 'Исполнитель отменён';
            $ownerNotifMessage = 'Исполнитель проекта "' . htmlspecialchars($project['title']) . '" был отменён. Проект снова открыт.';
            $stmt = $pdo->prepare("INSERT INTO notifications (user_id, title, message) VALUES (?, ?, ?)");
            $stmt->execute([$project['owner_id'], $ownerNotifTitle, $ownerNotifMessage]);
        }

        header("Location: manage_project?id=$projectId");
        exit;
    }
}

// Завершить проект
if (isset($_GET['complete'])) {
    $completeId = $_GET['complete'];
    $stmt = $pdo->prepare("UPDATE panel_projects SET status = 'completed' WHERE id = ? AND status = 'in_progress' AND (owner_id = ? OR ?)");
    $isAdmin = $user['is_admin'] ? 1 : 0;
    $stmt->execute([$completeId, $user['id'], $isAdmin]);

    if ($project['owner_id']) {
        $notifTitle = 'Проект завершён';
        $notifMessage = 'Проект "' . htmlspecialchars($project['title']) . '" был завершён.';
        $stmt = $pdo->prepare("INSERT INTO notifications (user_id, title, message) VALUES (?, ?, ?)");
        $stmt->execute([$project['owner_id'], $notifTitle, $notifMessage]);
    }

    if ($project['assigned_user_id']) {
        $notifTitle = 'Проект завершён';
        $notifMessage = 'Проект "' . htmlspecialchars($project['title']) . '", над которым вы работали, был завершён.';
        $stmt = $pdo->prepare("INSERT INTO notifications (user_id, title, message) VALUES (?, ?, ?)");
        $stmt->execute([$project['assigned_user_id'], $notifTitle, $notifMessage]);
    }

    header("Location: manage_project?id=$projectId");
    exit;
}

// Вернуть в работу
if (isset($_GET['reopen'])) {
    $reopenId = $_GET['reopen'];
    $stmt = $pdo->prepare("UPDATE panel_projects SET status = 'in_progress' WHERE id = ? AND status = 'completed' AND (owner_id = ? OR ?)");
    $isAdmin = $user['is_admin'] ? 1 : 0;
    $stmt->execute([$reopenId, $user['id'], $isAdmin]);

    if ($project['owner_id']) {
        $notifTitle = 'Проект возвращён в работу';
        $notifMessage = 'Проект "' . htmlspecialchars($project['title']) . '" был возвращён в работу.';
        $stmt = $pdo->prepare("INSERT INTO notifications (user_id, title, message) VALUES (?, ?, ?)");
        $stmt->execute([$project['owner_id'], $notifTitle, $notifMessage]);
    }

    if ($project['assigned_user_id']) {
        $notifTitle = 'Проект возвращён в работу';
        $notifMessage = 'Проект "' . htmlspecialchars($project['title']) . '", над которым вы работали, был возвращён в работу.';
        $stmt = $pdo->prepare("INSERT INTO notifications (user_id, title, message) VALUES (?, ?, ?)");
        $stmt->execute([$project['assigned_user_id'], $notifTitle, $notifMessage]);
    }

    header("Location: manage_project?id=$projectId");
    exit;
}

$apps = $pdo->prepare("SELECT a.*, u.username FROM panel_applications a JOIN panel_users u ON a.user_id = u.id WHERE a.project_id = ? ORDER BY a.created_at ASC");
$apps->execute([$projectId]);
$applications = $apps->fetchAll();
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>Управление заявками | Esten Panel</title>

    <link rel="icon" type="image/png" sizes="32x32" href="/favicon-32x32.png">
    <link rel="icon" type="image/png" sizes="48x48" href="/favicon-48x48.png">
    <link rel="icon" type="image/png" sizes="96x96" href="/favicon-96x96.png">
    <link rel="apple-touch-icon" sizes="180x180" href="/favicon-180x180.png">
    <link rel="shortcut icon" type="image/x-icon" href="/favicon.ico">

    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600&family=Playfair+Display:wght@500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/panel.css">
    <style>
        .project-image { width: 100%; max-height: 300px; object-fit: contain; border-radius: 12px; margin-bottom: 1rem; }
        .nav {
            display: flex; align-items: center; justify-content: space-between;
            background: rgba(8, 18, 36, 0.85); backdrop-filter: blur(25px);
            border: 1px solid rgba(255, 255, 255, 0.1); border-radius: 40px;
            padding: 0.5rem 1.5rem; margin: 1rem auto 1.5rem auto;
            width: fit-content; max-width: calc(100% - 2rem);
            box-shadow: 0 10px 20px rgba(0,0,0,0.4);
        }
        .nav-links { display: flex; gap: 0.4rem; overflow-x: auto; white-space: nowrap; flex-wrap: nowrap; scrollbar-width: none; }
        .nav-links::-webkit-scrollbar { display: none; }
        .nav-links a { flex-shrink: 0; color: #b0c0d0; text-decoration: none; padding: 0.5rem 1.2rem; border-radius: 30px; font-size: 0.85rem; font-weight: 500; transition: all 0.2s; border: 1px solid transparent; }
        .nav-links a:hover { color: #5eead4; background: rgba(94,234,212,0.1); border-color: rgba(94,234,212,0.2); }
        .nav-links a.active { background: rgba(94,234,212,0.15); color: #5eead4; font-weight: 600; border-color: rgba(94,234,212,0.3); }
        .logout-btn { display: inline-flex; align-items: center; gap: 8px; background: rgba(255, 77, 77, 0.15); border: 1px solid rgba(255, 77, 77, 0.3); color: #ff6b6b; padding: 0.5rem 1.2rem; border-radius: 30px; font-size: 0.85rem; font-weight: 500; text-decoration: none; transition: all 0.3s; flex-shrink: 0; margin-left: 1rem; }
        .logout-btn:hover { background: rgba(255, 77, 77, 0.25); color: #fff; }
        .logout-btn svg { stroke: #ff6b6b; transition: stroke 0.3s; }
        .logout-btn:hover svg { stroke: #fff; }
        
        /* Стили для видео-превью */
        .video-preview-wrap {
            max-width: 800px; margin: 0 auto 2rem; 
            border-radius: 16px; overflow: hidden; 
            border: 1px solid rgba(94,234,212,0.3); 
            box-shadow: 0 10px 30px rgba(0,0,0,0.5), 0 0 20px rgba(94,234,212,0.1);
        }
        .video-preview-wrap video { width: 100%; display: block; }
    </style>
</head>
<body>
<canvas id="molecularCanvas"></canvas>

<div class="nav">
    <div class="nav-links">
        <a href="dashboard">Главная</a>
        <?php if ($user['can_create_projects']): ?>
            <a href="my_projects">Мои проекты</a>
        <?php endif; ?>
        <a href="my_orders">Мои заказы</a>
        <a href="public_files">Файлы</a>
        <?php if ($user['is_admin']): ?>
            <a href="admin_projects" style="border-color:#ffc107; color:#ffc107;">Админ‑панель</a>
        <?php endif; ?>
        <a href="manage_project?id=<?= $projectId ?>" class="active">Управление заявками</a>
    </div>
    <a href="logout" class="logout-btn" title="Выйти">
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
            <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"></path>
            <polyline points="16 17 21 12 16 7"></polyline>
            <line x1="21" y1="12" x2="9" y2="12"></line>
        </svg>
        <span>Выход</span>
    </a>
</div>

<div class="content">
    <!-- ВСТРОЕННЫЙ ПЛЕЕР ДЛЯ АДМИНА/ВЛАДЕЛЬЦА -->
    <?php if (!empty($project['video_path'])): ?>
        <div class="video-preview-wrap">
            <video src="/uploads/<?= htmlspecialchars($project['video_path']) ?>" controls preload="metadata"></video>
        </div>
    <?php endif; ?>

    <h2 style="font-family: 'Playfair Display', serif; color: #fff; font-size: 2rem;">Заявки: <?= htmlspecialchars($project['title']) ?></h2>
    <p style="color:#7b89a1; margin-bottom: 1.5rem;">Статус проекта: <strong><?= $project['status'] ?></strong></p>

    <?php if (empty($applications)): ?>
        <div class="glass-card" style="text-align: center; color: #7b89a1;">Заявок пока нет.</div>
    <?php else: ?>
        <?php foreach ($applications as $a): ?>
            <div class="glass-card">
                <p><strong style="color:#5eead4;"><?= htmlspecialchars($a['username']) ?></strong> (Discord: <?= htmlspecialchars($a['contact_discord']) ?>)</p>
                <p style="color:#ccd6f6;"><?= nl2br(htmlspecialchars($a['message'])) ?></p>
                <span class="status-badge status-<?= $a['status'] ?>"><?= $a['status'] ?></span>
                <?php if ($a['status'] === 'pending' && $project['status'] === 'open'): ?>
                    <form method="post" style="margin-top:1rem;">
                        <input type="hidden" name="application_id" value="<?= $a['id'] ?>">
                        <button type="submit" name="accept" class="cta-button primary">Принять заявку</button>
                    </form>
                <?php elseif ($a['status'] === 'accepted' && $project['status'] === 'in_progress'): ?>
                    <form method="post" style="margin-top:1rem;">
                        <input type="hidden" name="application_id" value="<?= $a['id'] ?>">
                        <button type="submit" name="cancel_accept" class="cta-button danger" onclick="return confirm('Отменить решение? Проект снова станет открытым.')">Отменить решение</button>
                    </form>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>
<script src="assets/panel.js"></script>
</body>
</html>