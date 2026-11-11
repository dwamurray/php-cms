<?php
/**
 * Image upload endpoint for Trumbowyg and featured images.
 */
define('SKIP_SECURITY_HEADERS', true);
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../auth.php';

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

if (!isLoggedIn() || !isEditor()) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'POST required']);
    exit;
}

$token = $_POST['_csrf'] ?? $_GET['_csrf'] ?? '';
if (!verifyCsrf($token)) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Invalid security token']);
    exit;
}

$file = $_FILES['fileToUpload'] ?? $_FILES['image'] ?? $_FILES['file'] ?? null;

if (!$file) {
    echo json_encode(['success' => false, 'message' => 'No file uploaded']);
    exit;
}

$error = null;
$url = handleMediaUpload($file, $error);

if ($url === null) {
    echo json_encode(['success' => false, 'message' => $error ?? 'Upload failed']);
    exit;
}

$ext = strtolower(pathinfo(parse_url($url, PHP_URL_PATH) ?: '', PATHINFO_EXTENSION));
$type = match (true) {
    $ext === 'pdf' => 'pdf',
    in_array($ext, ['doc', 'docx'], true) => 'word',
    in_array($ext, ['xls', 'xlsx'], true) => 'excel',
    default => 'image',
};

echo json_encode(['success' => true, 'file' => $url, 'type' => $type]);
