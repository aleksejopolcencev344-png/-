<?php
session_start();
if (empty($_SESSION['panel_user'])) { die('Доступ запрещён'); }
require_once __DIR__ . '/../includes/db.php';

$code = $_GET['code'] ?? '';
$stmt = $pdo->prepare("SELECT * FROM panel_projects WHERE unique_code = ?");
$stmt->execute([$code]);
$project = $stmt->fetch();

if (!$project || $project['assigned_user_id'] != $_SESSION['panel_user']['id']) {
    die('Файл не найден или доступ запрещён');
}

// Если есть дополнительный файл – отдаём его, иначе – основное изображение (на всякий случай)
$filePath = $project['extra_file_path'] ?: $project['file_path'];
$originalName = $project['extra_original_filename'] ?: $project['original_filename'];

$file = __DIR__ . '/../uploads/' . $filePath;

if (!file_exists($file)) {
    http_response_code(404);
    die('Файл отсутствует на сервере');
}

// --- чистая отдача файла без всякого мусора ---
@ini_set('zlib.output_compression', 'Off');
while (ob_get_level()) { ob_end_clean(); }

$ext = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));
$binaryTypes = ['litematic','schematic','schem','nbt','mcstructure','zip','rar','7z','dat','bin'];
$mime = in_array($ext, $binaryTypes) ? 'application/octet-stream' : mime_content_type($file);

header('Content-Description: File Transfer');
header('Content-Type: ' . $mime);
header('Content-Disposition: attachment; filename="' . addslashes($originalName) . '"');
header('Content-Length: ' . filesize($file));
header('Cache-Control: no-cache, must-revalidate');
header('Pragma: no-cache');
header('Expires: 0');

readfile($file);
exit;