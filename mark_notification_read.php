<?php
session_start();
require_once __DIR__ . '/../includes/db.php';
if (empty($_SESSION['panel_user'])) die;
$id = $_GET['id'] ?? 0;
$stmt = $pdo->prepare("UPDATE notifications SET is_read = 1 WHERE id = ? AND user_id = ?");
$stmt->execute([$id, $_SESSION['panel_user']['id']]);
echo 'ok';