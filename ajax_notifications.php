<?php
session_start();
require_once __DIR__ . '/../includes/db.php';
if (empty($_SESSION['panel_user'])) die;

$userId = $_SESSION['panel_user']['id'];
$notifications = $pdo->prepare("SELECT id, title, message, created_at, is_read FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 5");
$notifications->execute([$userId]);
$notifs = $notifications->fetchAll();

$unreadCount = $pdo->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0");
$unreadCount->execute([$userId]);
$unread = $unreadCount->fetchColumn();

ob_start();
if (empty($notifs)) {
    echo '<p style="color:#7b89a1; text-align:center;">Нет уведомлений</p>';
} else {
    foreach ($notifs as $notif) {
        $readClass = $notif['is_read'] ? 'read' : '';
        echo '<div class="notif-item ' . $readClass . '" onclick="markNotificationRead(' . $notif['id'] . ')">';
        echo '<div class="notif-title">' . htmlspecialchars($notif['title']) . '</div>';
        echo '<div class="notif-message">' . nl2br(htmlspecialchars($notif['message'])) . '</div>';
        echo '<div class="notif-date">' . date('d.m.y H:i', strtotime($notif['created_at'])) . '</div>';
        echo '</div>';
    }
}
$html = ob_get_clean();

echo json_encode(['unread' => $unread, 'html' => $html]);