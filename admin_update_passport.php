<?php
session_start();
if (empty($_SESSION['panel_user']) || !$_SESSION['panel_user']['is_admin']) {
    die(json_encode(['success' => false, 'error' => 'Доступ запрещён']));
}
require_once __DIR__ . '/../includes/db.php';

$action = $_GET['action'] ?? '';

// Получение полной информации о паспорте (все колонки, кроме id, user_id)
if ($action === 'get') {
    $input = json_decode(file_get_contents('php://input'), true);
    $userId = (int)($input['user_id'] ?? 0);
    if (!$userId) {
        echo json_encode(['success' => false, 'error' => 'Не указан user_id']);
        exit;
    }
    $stmt = $pdo->prepare("SELECT * FROM passports WHERE user_id = ?");
    $stmt->execute([$userId]);
    $passport = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($passport) {
        // Удаляем служебные поля, чтобы не редактировать их вручную
        unset($passport['id'], $passport['user_id']);
        // Отдаём все оставшиеся поля как есть (включая extra_fields)
        echo json_encode(['success' => true, 'passport' => $passport]);
    } else {
        echo json_encode(['success' => true, 'passport' => null]);
    }
    exit;
}

// Обновление паспорта (принимает произвольные поля из формы)
if ($action === 'update') {
    $input = json_decode(file_get_contents('php://input'), true);
    $userId = (int)($input['user_id'] ?? 0);
    $fields = $input['fields'] ?? [];   // ассоциативный массив поле => значение
    $extraFields = $input['extra_fields'] ?? null; // может быть массивом или null

    if (!$userId || empty($fields)) {
        echo json_encode(['success' => false, 'error' => 'Не переданы данные']);
        exit;
    }

    // Проверяем, существует ли паспорт
    $stmt = $pdo->prepare("SELECT id FROM passports WHERE user_id = ?");
    $stmt->execute([$userId]);
    if (!$stmt->fetch()) {
        echo json_encode(['success' => false, 'error' => 'Паспорт не найден']);
        exit;
    }

    // Преобразуем extraFields в JSON, если передано
    if ($extraFields !== null) {
        if (is_array($extraFields)) {
            $fields['extra_fields'] = json_encode($extraFields, JSON_UNESCAPED_UNICODE);
        } elseif (is_string($extraFields)) {
            $fields['extra_fields'] = $extraFields; // уже JSON
        } else {
            $fields['extra_fields'] = null;
        }
    }

    // Формируем динамический UPDATE
    $setClauses = [];
    $params = [];
    foreach ($fields as $column => $value) {
        // Разрешены любые колонки, кроме id и user_id
        if (in_array($column, ['id', 'user_id'])) continue;
        $setClauses[] = "`$column` = ?";
        $params[] = $value;
    }
    if (empty($setClauses)) {
        echo json_encode(['success' => false, 'error' => 'Нет допустимых полей']);
        exit;
    }
    $params[] = $userId;
    $sql = "UPDATE passports SET " . implode(', ', $setClauses) . " WHERE user_id = ?";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    echo json_encode(['success' => true]);
    exit;
}

echo json_encode(['success' => false, 'error' => 'Неизвестное действие']);