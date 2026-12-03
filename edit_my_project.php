<?php
session_start();
if (empty($_SESSION['panel_user'])) { header('Location: login'); exit; }
require_once __DIR__ . '/../includes/db.php';
$user = $_SESSION['panel_user'];

$projectId = $_GET['id'] ?? 0;
$stmt = $pdo->prepare("SELECT * FROM panel_projects WHERE id = ? AND owner_id = ?");
$stmt->execute([$projectId, $user['id']]);
$project = $stmt->fetch();
if (!$project) die('Проект не найден или доступ запрещён.');

$message = '';
$image_extensions = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
$extra_allowed_extensions = ['zip', 'rar', '7z', 'schem', 'schematic', 'nbt', 'mcstructure', 'litematic', 'pdf', 'doc', 'docx', 'txt', 'mp3', 'wav'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update'])) {
    $title = trim($_POST['title'] ?? '');
    $desc = trim($_POST['description'] ?? '');
    $image = $_FILES['image'] ?? null;
    $extraFile = $_FILES['extra_file'] ?? null;

    $uploadDir = __DIR__ . '/../uploads/';
    $newImagePath = $project['file_path'];
    $newExtraPath = $project['extra_file_path'];
    $newExtraName = $project['extra_original_filename'];

    if ($image && $image['error'] === UPLOAD_ERR_OK) {
        $imageExt = strtolower(pathinfo($image['name'], PATHINFO_EXTENSION));
        if (in_array($imageExt, $image_extensions)) {
            $imageFilename = uniqid('proj_img_') . '.' . $imageExt;
            if (move_uploaded_file($image['tmp_name'], $uploadDir . $imageFilename)) {
                @unlink($uploadDir . $project['file_path']);
                $newImagePath = $imageFilename;
            }
        }
    }

    if ($extraFile && $extraFile['error'] === UPLOAD_ERR_OK) {
        $extraExt = strtolower(pathinfo($extraFile['name'], PATHINFO_EXTENSION));
        if (in_array($extraExt, $extra_allowed_extensions)) {
            $extraFilename = uniqid('proj_extra_') . '.' . $extraExt;
            if (move_uploaded_file($extraFile['tmp_name'], $uploadDir . $extraFilename)) {
                @unlink($uploadDir . $project['extra_file_path']);
                $newExtraPath = $extraFilename;
                $newExtraName = $extraFile['name'];
            }
        }
    }

    $stmt = $pdo->prepare("UPDATE panel_projects SET title = ?, description = ?, file_path = ?, extra_file_path = ?, extra_original_filename = ? WHERE id = ?");
    $stmt->execute([$title, $desc, $newImagePath, $newExtraPath, $newExtraName, $projectId]);
    $message = 'Проект обновлён.';
    header("Location: edit_my_project?id=$projectId");
    exit;
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>Редактирование проекта | Esten Panel</title>
    <link rel="icon" type="image/png" sizes="32x32" href="/favicon-32x32.png">
    <link rel="icon" type="image/png" sizes="48x48" href="/favicon-48x48.png">
    <link rel="icon" type="image/png" sizes="96x96" href="/favicon-96x96.png">
    <link rel="apple-touch-icon" sizes="180x180" href="/favicon-180x180.png">
    <link rel="shortcut icon" type="image/x-icon" href="/favicon.ico">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600&family=Playfair+Display:wght@500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/panel.css">
    <style>
        .nav { display: flex; align-items: center; justify-content: space-between; background: rgba(8, 18, 36, 0.85); backdrop-filter: blur(25px); border: 1px solid rgba(255, 255, 255, 0.1); border-radius: 40px; padding: 0.5rem 1.5rem; margin: 1rem auto 1.5rem auto; width: fit-content; max-width: calc(100% - 2rem); box-shadow: 0 10px 20px rgba(0,0,0,0.4); }
        .nav-links { display: flex; gap: 0.4rem; overflow-x: auto; white-space: nowrap; flex-wrap: nowrap; scrollbar-width: none; }
        .nav-links::-webkit-scrollbar { display: none; }
        .nav-links a { flex-shrink: 0; color: #b0c0d0; text-decoration: none; padding: 0.5rem 1.2rem; border-radius: 30px; font-size: 0.85rem; font-weight: 500; transition: all 0.2s; border: 1px solid transparent; }
        .nav-links a:hover { color: #5eead4; background: rgba(94,234,212,0.1); border-color: rgba(94,234,212,0.2); }
        .nav-links a.active { background: rgba(94,234,212,0.15); color: #5eead4; font-weight: 600; border-color: rgba(94,234,212,0.3); }
        .logout-btn { display: inline-flex; align-items: center; gap: 8px; background: rgba(255, 77, 77, 0.15); border: 1px solid rgba(255, 77, 77, 0.3); color: #ff6b6b; padding: 0.5rem 1.2rem; border-radius: 30px; font-size: 0.85rem; font-weight: 500; text-decoration: none; transition: all 0.3s; flex-shrink: 0; margin-left: 1rem; }
        .logout-btn:hover { background: rgba(255, 77, 77, 0.25); color: #fff; }
        .logout-btn svg { stroke: #ff6b6b; transition: stroke 0.3s; }
        .logout-btn:hover svg { stroke: #fff; }

        /* Десктоп: скрываем мобильные элементы */
        .mobile-topbar, .mobile-overlay, .mobile-nav-panel { display: none; }

        /* ========== МОБИЛЬНАЯ АДАПТАЦИЯ ========== */
        @media (max-width: 768px) {
            .nav { display: none !important; }

            .mobile-topbar {
                display: flex !important;
                position: fixed;
                top: 0;
                left: 0;
                width: 100%;
                height: 56px;
                background: rgba(8, 18, 36, 0.9);
                backdrop-filter: blur(15px);
                border-bottom: 1px solid rgba(94,234,212,0.2);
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
                display: block;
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
                display: block;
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
<div class="mobile-topbar" id="mobileTopbar">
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

<!-- Оверлей и боковая панель -->
<div class="mobile-overlay" id="mobileOverlay"></div>
<div class="mobile-nav-panel" id="mobileNavPanel">
    <div class="nav-links"></div>
</div>

<div class="content">
    <div class="nav" style="max-width: 100%; width: 100%; margin-left: auto; margin-right: auto;">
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

    <h2 style="font-family: 'Playfair Display', serif; color: #fff; font-size: 2rem; margin-bottom: 1.5rem;">Редактирование проекта</h2>
    <?php if ($message): ?><p style="color:#5eead4;"><?= htmlspecialchars($message) ?></p><?php endif; ?>
    <div class="glass-card">
        <form method="post" enctype="multipart/form-data">
            <input type="hidden" name="update" value="1">
            <div class="form-group"><label>Название</label><input type="text" name="title" value="<?= htmlspecialchars($project['title']) ?>" required></div>
            <div class="form-group"><label>Описание</label><textarea name="description" rows="4"><?= htmlspecialchars($project['description']) ?></textarea></div>
            <div class="form-group">
                <label>Изображение (оставьте пустым, чтобы не менять)</label>
                <div class="custom-file">
                    <input type="file" name="image" id="editImage" accept="image/*">
                    <label for="editImage" class="file-button">Заменить изображение</label>
                    <span class="file-name" id="editImageName">Текущее: <?= htmlspecialchars($project['original_filename'] ?? '') ?></span>
                </div>
            </div>
            <div class="form-group">
                <label>Дополнительный файл (оставьте пустым, чтобы не менять)</label>
                <div class="custom-file">
                    <input type="file" name="extra_file" id="editExtraFile">
                    <label for="editExtraFile" class="file-button">Заменить файл</label>
                    <span class="file-name" id="editExtraFileName">Текущий: <?= htmlspecialchars($project['extra_original_filename'] ?? 'отсутствует') ?></span>
                </div>
                <?php if ($project['extra_file_path'] && $project['unique_code']): ?>
                    <p style="margin-top: 0.5rem;">
                        <a href="download?code=<?= $project['unique_code'] ?>" class="cta-button" style="padding:0.4rem 1rem;">Скачать текущий файл</a>
                    </p>
                <?php endif; ?>
            </div>
            <button type="submit" class="cta-button primary">Сохранить изменения</button>
            <a href="my_projects" class="cta-button" style="margin-left: 1rem;">Отмена</a>
        </form>
    </div>
</div>
<script>
document.getElementById('editImage')?.addEventListener('change', function() {
    document.getElementById('editImageName').textContent = this.files[0]?.name || 'Текущее: <?= htmlspecialchars($project['original_filename'] ?? '') ?>';
});
document.getElementById('editExtraFile')?.addEventListener('change', function() {
    document.getElementById('editExtraFileName').textContent = this.files[0]?.name || 'Текущий: <?= htmlspecialchars($project['extra_original_filename'] ?? 'отсутствует') ?>';
});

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