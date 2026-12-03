<?php
session_start();
require_once __DIR__ . '/../includes/db.php';
if (empty($_SESSION['panel_user'])) {
    echo json_encode(['error' => 'auth']);
    exit;
}
$userId = $_SESSION['panel_user']['id'];

$notifications = [];
$stmt = $pdo->prepare("SELECT id, title, message, created_at, is_read FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 10");
$stmt->execute([$userId]);
$notifications = $stmt->fetchAll();

$unread = $pdo->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0");
$unread->execute([$userId]);
$unreadCount = $unread->fetchColumn();

echo json_encode([
    'unread' => $unreadCount,
    'notifications' => $notifications
]);