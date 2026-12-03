<?php
session_start();
if (empty($_SESSION['panel_user']) || !$_SESSION['panel_user']['is_admin']) {
    die('Доступ запрещён');
}
require_once __DIR__ . '/../includes/db.php';

$userId = $_GET['user_id'] ?? 0;
if (!$userId) die('Не указан пользователь.');

// Получаем паспорт пользователя (если есть)
$stmt = $pdo->prepare("SELECT * FROM passports WHERE user_id = ?");
$stmt->execute([$userId]);
$passport = $stmt->fetch();

// Данные пользователя
$stmt = $pdo->prepare("SELECT * FROM panel_users WHERE id = ?");
$stmt->execute([$userId]);
$user = $stmt->fetch();
if (!$user) die('Пользователь не найден.');

// Если паспорта нет – создаём
if (!$passport) {
    $stmt = $pdo->prepare("SELECT MAX(id) as max_id FROM passports");
    $stmt->execute();
    $maxId = $stmt->fetchColumn();
    $nextId = ($maxId ?? 0) + 1;
    $passportNumber = 'EST-' . date('Y') . '-' . str_pad($nextId, 4, '0', STR_PAD_LEFT);
    $stmt = $pdo->prepare("INSERT INTO passports (user_id, passport_number, issued_date) VALUES (?, ?, CURDATE())");
    $stmt->execute([$userId, $passportNumber]);
    $passportId = $pdo->lastInsertId();
} else {
    $passportId = $passport['id'];
}

// Обработка сохранения основных данных
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_main'])) {
    $number = trim($_POST['passport_number'] ?? '');
    $issuedDate = trim($_POST['issued_date'] ?? '');
    $issuedBy = trim($_POST['issued_by'] ?? '');
    if ($number && $issuedDate) {
        $stmt = $pdo->prepare("UPDATE passports SET passport_number=?, issued_date=?, issued_by=? WHERE id=?");
        $stmt->execute([$number, $issuedDate, $issuedBy, $passportId]);
    }

    // Обновляем Discord ID пользователя
    $newDiscord = trim($_POST['discord_id'] ?? '');
    $stmt = $pdo->prepare("UPDATE panel_users SET discord_id=? WHERE id=?");
    $stmt->execute([$newDiscord, $userId]);

    header("Location: admin_passport_edit?user_id=$userId");
    exit;
}

// Дополнительные поля (добавление / редактирование / удаление)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['add_field'])) {
        $fieldName = trim($_POST['field_name'] ?? '');
        $fieldValue = trim($_POST['field_value'] ?? '');
        if ($fieldName !== '') {
            $stmt = $pdo->prepare("INSERT INTO passport_extra_fields (passport_id, field_name, field_value) VALUES (?, ?, ?)");
            $stmt->execute([$passportId, $fieldName, $fieldValue]);
        }
    } elseif (isset($_POST['update_field'])) {
        $fieldId = $_POST['field_id'] ?? 0;
        $fieldValue = trim($_POST['field_value'] ?? '');
        $stmt = $pdo->prepare("UPDATE passport_extra_fields SET field_value=? WHERE id=?");
        $stmt->execute([$fieldValue, $fieldId]);
    } elseif (isset($_POST['delete_field'])) {
        $fieldId = $_POST['field_id'] ?? 0;
        $stmt = $pdo->prepare("DELETE FROM passport_extra_fields WHERE id=?");
        $stmt->execute([$fieldId]);
    }
    header("Location: admin_passport_edit?user_id=$userId");
    exit;
}

// Актуальные данные после всех изменений
$stmt = $pdo->prepare("SELECT * FROM passports WHERE id = ?");
$stmt->execute([$passportId]);
$passport = $stmt->fetch();

$extraFields = $pdo->prepare("SELECT * FROM passport_extra_fields WHERE passport_id = ?");
$extraFields->execute([$passportId]);
$extraFields = $extraFields->fetchAll();
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>Редактирование паспорта | Esten Panel</title>

    <!-- Favicon -->
    <link rel="icon" type="image/png" sizes="32x32" href="/favicon-32x32.png">
    <link rel="icon" type="image/png" sizes="48x48" href="/favicon-48x48.png">
    <link rel="icon" type="image/png" sizes="96x96" href="/favicon-96x96.png">
    <link rel="apple-touch-icon" sizes="180x180" href="/favicon-180x180.png">
    <link rel="shortcut icon" type="image/x-icon" href="/favicon.ico">

    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/panel.css">
    <style>
        .section { margin-bottom: 2rem; }
        .field-row { display: flex; gap: 1rem; align-items: center; margin-bottom: 1rem; flex-wrap: wrap; }
        .field-row label { color: #7b89a1; min-width: 140px; font-size: 0.85rem; text-transform: uppercase; letter-spacing: 0.5px; }
        .field-row input[type="text"],
        .field-row input[type="date"] {
            flex: 1;
            min-width: 200px;
            padding: 0.7rem 1rem;
            background: rgba(255,255,255,0.03);
            border: 1px solid rgba(255,255,255,0.1);
            border-radius: 10px;
            color: #fff;
            font-family: 'Inter', sans-serif;
            font-size: 0.9rem;
        }
        .extra-field { display: flex; gap: 0.5rem; align-items: center; margin-bottom: 0.5rem; }
        .extra-field span { color: #5eead4; min-width: 120px; font-size: 0.85rem; }
        .extra-field input[type="text"] {
            flex: 1;
            padding: 0.5rem;
            background: rgba(255,255,255,0.05);
            border: 1px solid rgba(255,255,255,0.1);
            border-radius: 8px;
            color: #fff;
            font-family: 'Inter', sans-serif;
        }
        .btn-xs {
            padding: 0.3rem 0.8rem;
            font-size: 0.75rem;
            border-radius: 20px;
        }
        .add-field-form {
            display: flex;
            gap: 0.5rem;
            margin-top: 1rem;
            flex-wrap: wrap;
        }
        .add-field-form input {
            padding: 0.5rem;
            background: rgba(255,255,255,0.05);
            border: 1px solid rgba(255,255,255,0.1);
            border-radius: 8px;
            color: #fff;
            font-family: 'Inter', sans-serif;
        }
        .view-link {
            margin-left: 1rem;
            font-size: 0.85rem;
        }

        /* Новая навигация — идентична admin_clan_applications.php */
        .nav {
            display: flex;
            align-items: center;
            justify-content: space-between;
            background: rgba(8, 18, 36, 0.85);
            backdrop-filter: blur(25px);
            -webkit-backdrop-filter: blur(25px);
            border: 1px solid rgba(255, 255, 255, 0.1);
            border-radius: 40px;
            padding: 0.5rem 1.5rem;
            margin: 1rem auto 1.5rem auto;
            width: fit-content;
            max-width: calc(100% - 2rem);
            box-shadow: 0 10px 20px rgba(0,0,0,0.4);
            position: relative;
            z-index: 2;
        }
        .nav-links {
            display: flex;
            gap: 0.4rem;
            overflow-x: auto;
            white-space: nowrap;
            flex-wrap: nowrap !important;
            scrollbar-width: none;
            -ms-overflow-style: none;
        }
        .nav-links::-webkit-scrollbar { display: none; }
        .nav-links a {
            flex-shrink: 0;
            color: #b0c0d0;
            text-decoration: none;
            padding: 0.5rem 1.2rem;
            border-radius: 30px;
            font-size: 0.85rem;
            font-weight: 500;
            transition: all 0.2s;
            letter-spacing: 0.3px;
            border: 1px solid transparent;
        }
        .nav-links a:hover {
            color: #5eead4;
            background: rgba(94, 234, 212, 0.1);
            border-color: rgba(94,234,212,0.2);
        }
        .nav-links a.active {
            background: rgba(94, 234, 212, 0.15);
            color: #5eead4;
            font-weight: 600;
            border-color: rgba(94,234,212,0.3);
        }
        .logout-btn {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            background: rgba(255, 77, 77, 0.15);
            border: 1px solid rgba(255, 77, 77, 0.3);
            color: #ff6b6b;
            padding: 0.5rem 1.2rem;
            border-radius: 30px;
            font-size: 0.85rem;
            font-weight: 500;
            text-decoration: none;
            transition: all 0.3s;
            flex-shrink: 0;
            margin-left: 1rem;
            white-space: nowrap;
        }
        .logout-btn:hover {
            background: rgba(255, 77, 77, 0.25);
            border-color: #ff6b6b;
            color: #fff;
        }
        .logout-btn svg {
            stroke: #ff6b6b;
            transition: stroke 0.3s;
        }
        .logout-btn:hover svg {
            stroke: #fff;
        }

        @media (max-width: 768px) {
            .nav {
                padding: 0.5rem 1rem;
                margin: 0.5rem auto 1rem auto;
            }
            .nav-links a {
                padding: 0.4rem 0.9rem;
                font-size: 0.8rem;
            }
            .logout-btn {
                padding: 0.4rem 0.9rem;
                font-size: 0.8rem;
            }
        }
    </style>
</head>
<body>
<canvas id="molecularCanvas"></canvas>

<!-- Навигация вне контента -->
<div class="nav">
    <div class="nav-links">
        <a href="dashboard">Главная</a>
        <a href="admin_users">Пользователи</a>
        <a href="admin_passport_edit?user_id=<?= $userId ?>" class="active">Паспорт <?= htmlspecialchars($user['username']) ?></a>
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
    <div style="display: flex; align-items: center; gap: 1rem; margin-bottom: 1.5rem;">
        <h2 style="color:#fff; margin:0;">Паспорт: <?= htmlspecialchars($user['minecraft_nick'] ?: $user['username']) ?></h2>
        <a href="passport?view_as_user=<?= $userId ?>" target="_blank" class="cta-button view-link">👁️ Посмотреть как гражданин</a>
    </div>

    <!-- Основные данные -->
    <div class="glass-card section">
        <h3 style="color:#5eead4; margin-bottom:1rem;">Основные данные</h3>
        <form method="post">
            <input type="hidden" name="save_main" value="1">
            <div class="field-row">
                <label>Номер паспорта</label>
                <input type="text" name="passport_number" value="<?= htmlspecialchars($passport['passport_number']) ?>">
            </div>
            <div class="field-row">
                <label>Дата выдачи</label>
                <input type="date" name="issued_date" value="<?= htmlspecialchars($passport['issued_date']) ?>">
            </div>
            <div class="field-row">
                <label>Кем выдан</label>
                <input type="text" name="issued_by" value="<?= htmlspecialchars($passport['issued_by']) ?>">
            </div>
            <div class="field-row">
                <label>Discord ID</label>
                <input type="text" name="discord_id" value="<?= htmlspecialchars($user['discord_id'] ?? '') ?>">
            </div>
            <button type="submit" class="cta-button primary" style="margin-top:0.5rem;">Сохранить</button>
        </form>
    </div>

    <!-- Дополнительные поля -->
    <div class="glass-card section">
        <h3 style="color:#5eead4; margin-bottom:1rem;">Дополнительные поля</h3>
        <?php foreach ($extraFields as $ef): ?>
            <div class="extra-field">
                <span><?= htmlspecialchars($ef['field_name']) ?>:</span>
                <form method="post" style="display:flex; gap:0.5rem; flex:1;">
                    <input type="hidden" name="field_id" value="<?= $ef['id'] ?>">
                    <input type="text" name="field_value" value="<?= htmlspecialchars($ef['field_value']) ?>">
                    <button type="submit" name="update_field" class="cta-button btn-xs">✓</button>
                    <button type="submit" name="delete_field" class="cta-button danger btn-xs">✕</button>
                </form>
            </div>
        <?php endforeach; ?>

        <form method="post" class="add-field-form">
            <input type="text" name="field_name" placeholder="Название поля" style="flex:1; min-width:140px;">
            <input type="text" name="field_value" placeholder="Значение" style="flex:2; min-width:200px;">
            <button type="submit" name="add_field" class="cta-button primary">Добавить</button>
        </form>
    </div>
</div>
<script src="assets/panel.js"></script>
</body>
</html>