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
$url = handleImageUpload($file, $error);

if ($url === null) {
    echo json_encode(['success' => false, 'message' => $error ?? 'Upload failed']);
    exit;
}

echo json_encode(['success' => true, 'file' => $url]);
