<?php
session_start();
if (empty($_SESSION['panel_user']) || !$_SESSION['panel_user']['is_admin']) {
    die('Доступ запрещён');
}
require_once __DIR__ . '/../includes/db.php';

// Отмена ивента
if (isset($_GET['cancel'])) {
    $id = (int)$_GET['cancel'];
    $stmt = $pdo->prepare("UPDATE events SET status = 'cancelled' WHERE id = ?");
    $stmt->execute([$id]);
    header('Location: admin_events');
    exit;
}

// Создание ивента
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['create_event'])) {
    $title = trim($_POST['title']);
    $description = trim($_POST['description']);
    $date = $_POST['date'];
    $time = $_POST['time'];
    $created_by = $_SESSION['panel_user']['id'];

    if ($title && $date && $time) {
        $stmt = $pdo->prepare("INSERT INTO events (title, description, event_date, event_time, created_by) VALUES (?, ?, ?, ?, ?)");
        $stmt->execute([$title, $description, $date, $time, $created_by]);
        $message = 'Ивент создан!';
    } else {
        $message = 'Заполните все обязательные поля.';
    }
}

$events = $pdo->query("SELECT e.*, u.username as creator_name 
                       FROM events e 
                       LEFT JOIN panel_users u ON e.created_by = u.id 
                       ORDER BY e.event_date ASC, e.event_time ASC")->fetchAll();

// Количество участников для каждого ивента
foreach ($events as &$ev) {
    $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM event_participants WHERE event_id = ?");
    $stmt->execute([$ev['id']]);
    $ev['participants_count'] = $stmt->fetchColumn();
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>Управление ивентами | Esten Panel</title>
    <link rel="icon" type="image/png" sizes="32x32" href="/favicon-32x32.png">
    <link rel="icon" type="image/png" sizes="48x48" href="/favicon-48x48.png">
    <link rel="icon" type="image/png" sizes="96x96" href="/favicon-96x96.png">
    <link rel="apple-touch-icon" sizes="180x180" href="/favicon-180x180.png">
    <link rel="shortcut icon" type="image/x-icon" href="/favicon.ico">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600&family=Playfair+Display:wght@500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/panel.css">
    <style>
        .event-card { background: rgba(255,255,255,0.02); border-radius: 12px; padding: 1rem; margin-bottom: 1rem; border: 1px solid rgba(255,255,255,0.05); }
        .event-card h4 { color: #5eead4; margin-bottom: 0.5rem; }
        .event-card .meta { color: #94a3b8; font-size: 0.85rem; }
        .event-card .badge { display: inline-block; padding: 0.2rem 0.6rem; border-radius: 12px; font-size: 0.7rem; font-weight: 500; text-transform: uppercase; }
        .badge.upcoming { background: #2ecc7130; color: #5eead4; }
        .badge.ongoing { background: #f39c1230; color: #f5b342; }
        .badge.completed { background: #64748b30; color: #94a3b8; }
        .badge.cancelled { background: #e74c3c30; color: #ff6b6b; }
        .btn-danger { background: rgba(255,77,77,0.15); border: 1px solid rgba(255,77,77,0.3); color: #ff6b6b; padding: 0.2rem 0.8rem; border-radius: 6px; text-decoration: none; transition: background 0.2s; }
        .btn-danger:hover { background: rgba(255,77,77,0.25); }
        .btn-sm { font-size: 0.75rem; padding: 0.2rem 0.6rem; border-radius: 4px; background: rgba(255,255,255,0.04); color: #b0c0d0; border: 1px solid rgba(255,255,255,0.05); text-decoration: none; }
        .btn-sm:hover { background: rgba(255,255,255,0.08); }
    </style>
</head>
<body>
<canvas id="molecularCanvas"></canvas>

<!-- Навигация (копия из других админок) -->
<div class="nav" style="display: flex; align-items: center; justify-content: space-between; background: rgba(8, 18, 36, 0.85); backdrop-filter: blur(25px); border: 1px solid rgba(255, 255, 255, 0.1); border-radius: 40px; padding: 0.5rem 1.5rem; margin: 1rem auto 1.5rem auto; width: fit-content; max-width: calc(100% - 2rem); box-shadow: 0 10px 20px rgba(0,0,0,0.4);">
    <div class="nav-links" style="display: flex; gap: 0.4rem; overflow-x: auto; white-space: nowrap; flex-wrap: nowrap;">
        <a href="dashboard">Главная</a>
        <a href="admin_projects">Проекты</a>
        <a href="admin_clan_applications">Заявки</a>
        <a href="admin_users">Пользователи</a>
        <a href="admin_public_files">Файлы</a>
        <a href="admin_gallery">Галерея</a>
        <a href="admin_housing">Недвижимость</a>
        <a href="admin_support">Поддержка</a>
        <a href="admin_user_projects">Проекты пользователей</a>
        <a href="admin_bot_settings">Настройки бота</a>
        <a href="admin_settings" class="active">Настройки</a>
    </div>
    <a href="logout" class="logout-btn" title="Выйти">
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"></path><polyline points="16 17 21 12 16 7"></polyline><line x1="21" y1="12" x2="9" y2="12"></line></svg>
        <span>Выход</span>
    </a>
</div>

<div class="content">
    <h2 style="font-family: 'Playfair Display', serif; color: #fff; font-size: 2rem; margin-bottom: 1rem;">Управление ивентами</h2>
    <?php if (isset($message)): ?><p style="color:#5eead4; margin-bottom:1rem;"><?= htmlspecialchars($message) ?></p><?php endif; ?>

    <!-- Форма создания -->
    <div class="glass-card" style="margin-bottom: 2rem;">
        <h3 style="color:#5eead4; font-family: 'Playfair Display', serif; margin-bottom: 1rem;">Создать новый ивент</h3>
        <form method="post">
            <input type="hidden" name="create_event" value="1">
            <div class="form-group">
                <label>Название</label>
                <input type="text" name="title" required>
            </div>
            <div class="form-group">
                <label>Описание</label>
                <textarea name="description" rows="3"></textarea>
            </div>
            <div class="form-group" style="display: flex; gap: 1rem; flex-wrap: wrap;">
                <div style="flex:1;">
                    <label>Дата</label>
                    <input type="date" name="date" required>
                </div>
                <div style="flex:1;">
                    <label>Время</label>
                    <input type="time" name="time" required>
                </div>
            </div>
            <button type="submit" class="cta-button primary">Создать ивент</button>
        </form>
    </div>

    <!-- Список ивентов -->
    <h3 style="font-family: 'Playfair Display', serif; color: #fff; font-size: 1.6rem; margin-bottom: 1rem;">Все ивенты</h3>
    <?php if (empty($events)): ?>
        <p style="color:#7b89a1;">Ивентов пока нет.</p>
    <?php else: ?>
        <?php foreach ($events as $ev): ?>
            <div class="event-card">
                <h4><?= htmlspecialchars($ev['title']) ?></h4>
                <div style="display: flex; gap: 1rem; flex-wrap: wrap; margin-bottom: 0.5rem;">
                    <span class="badge <?= $ev['status'] ?>"><?= $ev['status'] ?></span>
                    <span class="meta">📅 <?= $ev['event_date'] ?> в <?= substr($ev['event_time'], 0, 5) ?></span>
                    <span class="meta">👤 <?= htmlspecialchars($ev['creator_name'] ?? 'Система') ?></span>
                    <span class="meta">👥 Участников: <?= $ev['participants_count'] ?></span>
                </div>
                <p style="color:#ccd6f6; margin: 0.3rem 0;"><?= nl2br(htmlspecialchars($ev['description'])) ?></p>
                <div style="margin-top: 0.5rem; display: flex; gap: 0.5rem;">
                    <?php if ($ev['status'] == 'upcoming' || $ev['status'] == 'ongoing'): ?>
                        <a href="?cancel=<?= $ev['id'] ?>" class="btn-danger btn-sm" onclick="return confirm('Отменить ивент?')">Отменить</a>
                    <?php endif; ?>
                    <a href="#" class="btn-sm" onclick="alert('Участники:\n<?php 
                        $stmt = $pdo->prepare("SELECT user_id FROM event_participants WHERE event_id = ?");
                        $stmt->execute([$ev['id']]);
                        $users = $stmt->fetchAll();
                        echo htmlspecialchars(implode("\n", array_column($users, 'user_id')));
                    ?>');">Список участников</a>
                </div>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>
<script src="assets/panel.js"></script>
</body>
</html>