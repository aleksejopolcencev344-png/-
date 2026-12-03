<?php
session_start();
if (empty($_SESSION['panel_user']) || !$_SESSION['panel_user']['is_admin']) {
    die('Доступ запрещён');
}
require_once __DIR__ . '/../includes/db.php';

$projectId = $_GET['project_id'] ?? 0;
$stmt = $pdo->prepare("SELECT * FROM panel_projects WHERE id = ?");
$stmt->execute([$projectId]);
$project = $stmt->fetch();
if (!$project) die('Проект не найден');

// Принять заявку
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

        // Уведомление владельцу проекта (если это не админский проект)
        if ($project['owner_id'] && $project['owner_id'] != $_SESSION['panel_user']['id']) {
            $ownerNotifTitle = 'На ваш проект назначен исполнитель';
            $ownerNotifMessage = 'Пользователь ' . htmlspecialchars($app['username']) . ' назначен исполнителем проекта "' . htmlspecialchars($project['title']) . '".';
            $stmt = $pdo->prepare("INSERT INTO notifications (user_id, title, message) VALUES (?, ?, ?)");
            $stmt->execute([$project['owner_id'], $ownerNotifTitle, $ownerNotifMessage]);
        }

        echo "<script>alert('Заявка принята! Исполнитель назначен.'); window.location.href='admin_projects';</script>";
        exit;
    }
}

// Отменить решение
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
        if ($project['owner_id'] && $project['owner_id'] != $_SESSION['panel_user']['id']) {
            $ownerNotifTitle = 'Исполнитель отменён';
            $ownerNotifMessage = 'Исполнитель проекта "' . htmlspecialchars($project['title']) . '" был отменён. Проект снова открыт.';
            $stmt = $pdo->prepare("INSERT INTO notifications (user_id, title, message) VALUES (?, ?, ?)");
            $stmt->execute([$project['owner_id'], $ownerNotifTitle, $ownerNotifMessage]);
        }

        echo "<script>alert('Решение отменено. Проект снова открыт.'); window.location.href='admin_applications?project_id=" . $projectId . "';</script>";
        exit;
    }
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
    <title>Заявки проекта | Esten Panel</title>

    <link rel="icon" type="image/png" sizes="32x32" href="/favicon-32x32.png">
    <link rel="icon" type="image/png" sizes="48x48" href="/favicon-48x48.png">
    <link rel="icon" type="image/png" sizes="96x96" href="/favicon-96x96.png">
    <link rel="apple-touch-icon" sizes="180x180" href="/favicon-180x180.png">
    <link rel="shortcut icon" type="image/x-icon" href="/favicon.ico">

    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600&family=Playfair+Display:wght@500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/panel.css">
    <style>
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

        /* ========== МОБИЛЬНАЯ АДАПТАЦИЯ ========== */
        @media (max-width: 768px) {
            .nav {
                display: none !important;
            }

            .mobile-topbar {
                position: fixed;
                top: 0;
                left: 0;
                width: 100%;
                height: 56px;
                background: rgba(8, 18, 36, 0.9);
                backdrop-filter: blur(15px);
                border-bottom: 1px solid rgba(94,234,212,0.2);
                display: flex;
                align-items: center;
                justify-content: space-between;
                padding: 0 1rem;
                z-index: 10002;
                box-shadow: 0 4px 20px rgba(0,0,0,0.4);
            }
            .mobile-topbar-title {
                font-family: 'Playfair Display', serif;
                font-size: 1.2rem;
                color: #5eead4;
                letter-spacing: 0.5px;
                flex: 1;
                text-align: center;
            }

            .mobile-menu-btn {
                background: none;
                border: none;
                cursor: pointer;
                display: flex;
                align-items: center;
                justify-content: center;
                padding: 0.3rem;
                border-radius: 8px;
                transition: background 0.2s;
            }
            .mobile-menu-btn:hover {
                background: rgba(255,255,255,0.05);
            }
            .mobile-menu-btn svg {
                stroke: #5eead4;
            }

            .mobile-overlay {
                position: fixed;
                top: 0; left: 0;
                width: 100%; height: 100%;
                background: rgba(0,0,0,0.6);
                backdrop-filter: blur(2px);
                z-index: 10000;
                opacity: 0;
                visibility: hidden;
                transition: opacity 0.3s, visibility 0.3s;
            }
            .mobile-overlay.show {
                opacity: 1;
                visibility: visible;
            }

            .mobile-nav-panel {
                position: fixed;
                top: 0;
                left: -280px;
                width: 280px;
                height: 100%;
                background: #0a0f1f;
                border-right: 1px solid rgba(94,234,212,0.2);
                box-shadow: 10px 0 30px rgba(0,0,0,0.8);
                z-index: 10003;
                overflow-y: auto;
                transition: left 0.3s ease;
                padding: 1.5rem 1rem;
                display: flex;
                flex-direction: column;
            }
            .mobile-nav-panel.show {
                left: 0;
            }
            .mobile-nav-panel .nav-links {
                display: flex !important;
                flex-direction: column;
                gap: 0.3rem;
                width: 100%;
                background: transparent;
                margin-top: 1rem;
            }
            .mobile-nav-panel .nav-links a {
                display: block;
                padding: 0.9rem 1rem;
                font-size: 0.95rem;
                font-weight: 500;
                color: #b0c0d0;
                text-decoration: none;
                border-radius: 12px;
                transition: 0.2s;
                border: 1px solid transparent;
            }
            .mobile-nav-panel .nav-links a:hover,
            .mobile-nav-panel .nav-links a.active {
                background: rgba(94,234,212,0.1);
                color: #5eead4;
                border-color: rgba(94,234,212,0.3);
            }
            .mobile-nav-panel .logout-btn {
                margin-top: auto;
                width: 100%;
                justify-content: center;
                padding: 0.8rem;
                font-size: 0.9rem;
                border-radius: 12px;
                text-decoration: none;
                display: inline-flex;
                align-items: center;
                gap: 0.4rem;
                background: rgba(255, 77, 77, 0.15);
                border: 1px solid rgba(255, 77, 77, 0.3);
                color: #ff6b6b;
            }

            .content {
                padding-top: 76px;
            }
        }
    </style>
</head>
<body>
<canvas id="molecularCanvas"></canvas>

<!-- Мобильная верхняя панель -->
<div class="mobile-topbar" id="mobileTopbar" style="display:none;">
    <button class="mobile-menu-btn" id="mobileMenuBtn">
        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round">
            <line x1="3" y1="6" x2="21" y2="6"/>
            <line x1="3" y1="12" x2="21" y2="12"/>
            <line x1="3" y1="18" x2="21" y2="18"/>
        </svg>
    </button>
    <div class="mobile-topbar-title">Esten Panel</div>
    <div style="width:36px;"></div>
</div>

<div class="mobile-overlay" id="mobileOverlay"></div>
<div class="mobile-nav-panel" id="mobileNavPanel">
    <div class="nav-links"></div>
</div>

<div class="nav">
    <div class="nav-links">
        <a href="dashboard">Главная</a>
        <a href="admin_projects">Проекты</a>
        <a href="admin_clan_applications">Заявки</a>
        <a href="admin_users">Пользователи</a>
        <a href="admin_public_files">Файлы</a>
        <a href="admin_gallery">Галерея</a>
        <a href="admin_housing">Недвижимость</a>
        <a href="admin_support">Поддержка</a>
        <a href="admin_settings">Настройки</a>
        <a href="admin_applications?project_id=<?= $projectId ?>" class="active">Заявки проекта</a>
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
    <h2 style="font-family: 'Playfair Display', serif; color: #fff; font-size: 2rem;">Заявки: <?= htmlspecialchars($project['title']) ?></h2>
    <?php if (empty($applications)): ?>
        <div class="glass-card" style="text-align: center; color: #7b89a1;">Заявок пока нет</div>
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

<script>
// ========== МОБИЛЬНОЕ МЕНЮ ==========
(function() {
    const topbar = document.getElementById('mobileTopbar');
    const btn = document.getElementById('mobileMenuBtn');
    const panel = document.getElementById('mobileNavPanel');
    const overlay = document.getElementById('mobileOverlay');

    if (!topbar || !btn || !panel || !overlay) return;

    function handleMobile() {
        if (window.innerWidth <= 768) {
            topbar.style.display = 'flex';
        } else {
            topbar.style.display = 'none';
            panel.classList.remove('show');
            overlay.classList.remove('show');
        }
    }
    handleMobile();
    window.addEventListener('resize', handleMobile);

    // Копируем ссылки из оригинальной .nav в боковую панель
    const originalNav = document.querySelector('.nav');
    if (originalNav) {
        const navLinksContainer = panel.querySelector('.nav-links');
        if (navLinksContainer.children.length === 0) {
            const links = originalNav.querySelectorAll('a');
            links.forEach(link => {
                const clone = link.cloneNode(true);
                clone.style.marginLeft = '0';
                navLinksContainer.appendChild(clone);
            });
        }
    }

    btn.addEventListener('click', function() {
        panel.classList.add('show');
        overlay.classList.add('show');
    });
    overlay.addEventListener('click', function() {
        panel.classList.remove('show');
        overlay.classList.remove('show');
    });
    panel.addEventListener('click', function(e) {
        if (e.target.tagName === 'A') {
            panel.classList.remove('show');
            overlay.classList.remove('show');
        }
    });
})();
</script>
<script src="assets/panel.js"></script>
</body>
</html>