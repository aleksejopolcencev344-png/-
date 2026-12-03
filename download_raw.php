<?php
// Отключаем любой вывод до начала передачи файла
ob_clean();
error_reporting(0);
ini_set('display_errors', 0);

if (!isset($_GET['file'])) {
    die('Файл не указан.');
}

$file = basename($_GET['file']);
$filePath = __DIR__ . '/../uploads/' . $file;

if (!file_exists($filePath)) {
    http_response_code(404);
    die('Файл не найден.');
}

$originalName = $file;
if (isset($_GET['original'])) {
    $originalName = basename($_GET['original']);
}

$ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
$binaryTypes = ['litematic','schematic','schem','nbt','mcstructure','zip','rar','7z','dat','bin'];
$mime = in_array($ext, $binaryTypes) ? 'application/octet-stream' : mime_content_type($filePath);

@ini_set('zlib.output_compression', 'Off');
while (ob_get_level()) { ob_end_clean(); }

header('Content-Description: File Transfer');
header('Content-Type: ' . $mime);
header('Content-Disposition: attachment; filename="' . addslashes($originalName) . '"');
header('Content-Length: ' . filesize($filePath));
header('Cache-Control: no-cache, must-revalidate');
header('Pragma: no-cache');
header('Expires: 0');

readfile($filePath);
exit;