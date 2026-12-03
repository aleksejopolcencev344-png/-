<?php
session_start();
require_once __DIR__ . '/../includes/db.php';

header('Content-Type: application/json');

$user_id = $_SESSION['panel_user']['id'] ?? null;
$is_admin = $_SESSION['panel_user']['is_admin'] ?? false;

$action = $_POST['action'] ?? $_GET['action'] ?? '';

// Отправка сообщения пользователем
if ($action === 'send_message') {
    if (!$user_id) die(json_encode(['error' => 'auth']));

    $message = trim($_POST['message'] ?? '');
    $subject = trim($_POST['subject'] ?? '');
    $ticket_id = $_POST['ticket_id'] ?? null;

    if (!$ticket_id) {
        if ($subject === '') {
            echo json_encode(['error' => 'no_subject']);
            exit;
        }
        $stmt = $pdo->prepare("INSERT INTO support_tickets (user_id, subject) VALUES (?, ?)");
        $stmt->execute([$user_id, $subject]);
        $ticket_id = $pdo->lastInsertId();
    }

    if ($message === '') {
        echo json_encode(['error' => 'empty_message']);
        exit;
    }

    $stmt = $pdo->prepare("INSERT INTO support_messages (ticket_id, user_id, message, is_admin) VALUES (?, ?, ?, 0)");
    $stmt->execute([$ticket_id, $user_id, $message]);

    $pdo->prepare("UPDATE support_tickets SET updated_at = NOW() WHERE id = ?")->execute([$ticket_id]);

    echo json_encode([
        'success' => true,
        'ticket_id' => $ticket_id,
        'message' => 'Сообщение отправлено'
    ]);
    exit;
}

// Получение сообщений тикета
if ($action === 'get_messages') {
    $ticket_id = $_GET['ticket_id'] ?? 0;
    if (!$ticket_id) die(json_encode(['error' => 'no_ticket']));

    if (!$is_admin) {
        $stmt = $pdo->prepare("SELECT user_id FROM support_tickets WHERE id = ?");
        $stmt->execute([$ticket_id]);
        $ticket = $stmt->fetch();
        if ($ticket['user_id'] != $user_id) {
            die(json_encode(['error' => 'access_denied']));
        }
    }

    $stmt = $pdo->prepare("SELECT m.*, u.username, u.avatar, u.support_role FROM support_messages m LEFT JOIN panel_users u ON m.user_id = u.id WHERE m.ticket_id = ? ORDER BY m.created_at ASC");
    $stmt->execute([$ticket_id]);
    $messages = $stmt->fetchAll();

    $stmt = $pdo->prepare("SELECT * FROM support_tickets WHERE id = ?");
    $stmt->execute([$ticket_id]);
    $ticket = $stmt->fetch();

    echo json_encode([
        'ticket' => $ticket,
        'messages' => $messages
    ]);
    exit;
}

// Админ: отправка ответа
if ($action === 'admin_reply' && $is_admin) {
    $ticket_id = $_POST['ticket_id'] ?? 0;
    $message = trim($_POST['message'] ?? '');
    if (!$ticket_id || $message === '') die(json_encode(['error' => 'invalid']));

    // Получаем support_role текущего админа
    $stmt = $pdo->prepare("SELECT support_role FROM panel_users WHERE id = ?");
    $stmt->execute([$user_id]);
    $admin = $stmt->fetch();
    $support_role = $admin['support_role'] ?? 'Поддержка';

    $stmt = $pdo->prepare("UPDATE support_tickets SET status = 'in_progress' WHERE id = ? AND status = 'open'");
    $stmt->execute([$ticket_id]);

    $stmt = $pdo->prepare("INSERT INTO support_messages (ticket_id, user_id, message, is_admin) VALUES (?, ?, ?, 1)");
    $stmt->execute([$ticket_id, $user_id, $message]);

    $pdo->prepare("UPDATE support_tickets SET updated_at = NOW() WHERE id = ?")->execute([$ticket_id]);

    echo json_encode(['success' => true, 'support_role' => $support_role]);
    exit;
}

// Админ: закрыть тикет
if ($action === 'close_ticket' && $is_admin) {
    $ticket_id = $_POST['ticket_id'] ?? 0;
    $pdo->prepare("UPDATE support_tickets SET status = 'closed' WHERE id = ?")->execute([$ticket_id]);
    echo json_encode(['success' => true]);
    exit;
}

// Получение списка тикетов для админа
if ($action === 'get_tickets' && $is_admin) {
    $stmt = $pdo->query("SELECT t.*, u.username FROM support_tickets t JOIN panel_users u ON t.user_id = u.id ORDER BY t.updated_at DESC");
    $tickets = $stmt->fetchAll();
    echo json_encode($tickets);
    exit;
}

// Для пользователя: получить активный тикет
if ($action === 'get_active_ticket') {
    if (!$user_id) die(json_encode(['error' => 'auth']));
    $stmt = $pdo->prepare("SELECT * FROM support_tickets WHERE user_id = ? AND status IN ('open','in_progress') ORDER BY created_at DESC LIMIT 1");
    $stmt->execute([$user_id]);
    $ticket = $stmt->fetch();
    echo json_encode($ticket ?: null);
    exit;
}

echo json_encode(['error' => 'unknown_action']);