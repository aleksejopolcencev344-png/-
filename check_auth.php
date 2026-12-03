<?php
session_start();
header('Content-Type: application/json');

if (isset($_SESSION['panel_user']) && !empty($_SESSION['panel_user']['id'])) {
    echo json_encode([
        'success' => true,
        'user' => [
            'id' => $_SESSION['panel_user']['id'],
            'username' => $_SESSION['panel_user']['username'] ?? '',
        ]
    ]);
} else {
    echo json_encode(['success' => false]);
}