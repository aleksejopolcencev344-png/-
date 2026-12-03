<?php
session_start();
if (empty($_SESSION['panel_user']) || !$_SESSION['panel_user']['is_admin']) {
    die(json_encode(['success' => false, 'error' => 'Доступ запрещён']));
}
require_once __DIR__ . '/../includes/db.php';

$currentUser = $_SESSION['panel_user'];
$action = $_GET['action'] ?? '';

if ($action === 'get') {
    $targetUserId = (int)($_GET['user_id'] ?? 0);
    if (!$targetUserId) {
        echo json_encode(['success' => false, 'error' => 'Не указан user_id']);
        exit;
    }
    $stmt = $pdo->prepare("SELECT * FROM panel_users WHERE id = ?");
    $stmt->execute([$targetUserId]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$user) {
        echo json_encode(['success' => false, 'error' => 'Пользователь не найден']);
        exit;
    }
    // Все поля, которые нужны в модалке
    $fields = ['id', 'username', 'role', 'can_create_projects', 'support_role', 'admin_rank',
               'is_admin',
               'can_manage_users', 'can_manage_projects', 'can_manage_applications',
               'can_manage_files', 'can_manage_gallery', 'can_manage_housing',
               'can_manage_support', 'can_manage_user_projects', 'can_manage_settings',
               'can_edit_permissions'];
    $out = [];
    foreach ($fields as $f) {
        $out[$f] = $user[$f] ?? null;
    }
    echo json_encode($out);
    exit;
}

$data = json_decode(file_get_contents('php://input'), true);
$targetUserId = (int)($data['user_id'] ?? 0);
$field = $data['field'] ?? '';
$value = $data['value'] ?? null;

if (!$targetUserId || !$field) {
    echo json_encode(['success' => false, 'error' => 'Не переданы обязательные параметры']);
    exit;
}

if ($targetUserId == $currentUser['id']) {
    echo json_encode(['success' => false, 'error' => 'Нельзя изменить самого себя']);
    exit;
}

$stmt = $pdo->prepare("SELECT * FROM panel_users WHERE id = ?");
$stmt->execute([$targetUserId]);
$targetUser = $stmt->fetch();
if (!$targetUser) {
    echo json_encode(['success' => false, 'error' => 'Пользователь не найден']);
    exit;
}

// Проверка прав (иерархия)
if (($currentUser['admin_rank'] ?? '') !== 'Главный администратор') {
    if (!$currentUser['can_edit_permissions']) {
        echo json_encode(['success' => false, 'error' => 'Нет прав на изменение прав']);
        exit;
    }
    $rankHierarchy = [
        'Младший модератор' => 1,
        'Модератор' => 2,
        'Старший модератор' => 3,
        'Администратор' => 4,
        'Главный администратор' => 5
    ];
    $currentRank = $currentUser['admin_rank'] ?? null;
    $targetRank = $targetUser['admin_rank'] ?? null;
    if ($currentRank && $targetRank && ($rankHierarchy[$currentRank] ?? 0) <= ($rankHierarchy[$targetRank] ?? 0)) {
        echo json_encode(['success' => false, 'error' => 'Вы не можете редактировать равного или старшего по званию']);
        exit;
    }
}

$allowedFields = [
    'role', 'can_create_projects', 'support_role',
    'can_manage_users', 'can_manage_projects', 'can_manage_applications',
    'can_manage_files', 'can_manage_gallery', 'can_manage_housing',
    'can_manage_support', 'can_manage_user_projects', 'can_manage_settings',
    'can_edit_permissions', 'admin_rank', 'is_admin'
];

if (!in_array($field, $allowedFields)) {
    echo json_encode(['success' => false, 'error' => 'Недопустимое поле']);
    exit;
}

// Валидация значений
if (in_array($field, ['role'])) {
    $allowedRoles = ['Participant', 'Conseiller', 'Ami', 'Fondateur'];
    if (!in_array($value, $allowedRoles)) {
        echo json_encode(['success' => false, 'error' => 'Недопустимая роль']);
        exit;
    }
} elseif (in_array($field, ['support_role'])) {
    $allowedSupportRoles = ['Технический администратор', 'Ассистент поддержки', 'Модератор', 'Руководитель', ''];
    if (!in_array($value, $allowedSupportRoles)) {
        echo json_encode(['success' => false, 'error' => 'Недопустимая роль поддержки']);
        exit;
    }
} elseif (in_array($field, ['admin_rank'])) {
    $allowedRanks = ['Младший модератор', 'Модератор', 'Старший модератор', 'Администратор', 'Главный администратор', null, ''];
    if (!in_array($value, $allowedRanks)) {
        echo json_encode(['success' => false, 'error' => 'Недопустимое звание']);
        exit;
    }
    if ($value === '') $value = null;
} elseif (in_array($field, ['is_admin'])) {
    $value = (int)$value ? 1 : 0;
} else {
    $value = (int)$value ? 1 : 0;
}

$stmt = $pdo->prepare("UPDATE panel_users SET `$field` = ? WHERE id = ?");
$stmt->execute([$value, $targetUserId]);

echo json_encode(['success' => true, 'new_value' => $value]);