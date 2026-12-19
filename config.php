<?php
// config.php - Database, security helpers, caching
// Credentials live in config.local.php (see config.local.php.example).

$localConfig = __DIR__ . '/config.local.php';
if (!is_file($localConfig)) {
    die('Missing config.local.php. Copy config.local.php.example to config.local.php and set your database credentials.');
}
$local = require $localConfig;
foreach (['host', 'dbname', 'username', 'password'] as $key) {
    if (!is_array($local) || !array_key_exists($key, $local)) {
        die('config.local.php must return host, dbname, username, and password.');
    }
}
if (!preg_match('/^[A-Za-z0-9._-]{1,253}$/', (string)$local['host'])) {
    die('Invalid database host in config.local.php.');
}
if (!preg_match('/^[A-Za-z0-9_]{1,64}$/', (string)$local['dbname'])) {
    die('Invalid database name in config.local.php.');
}

/**
 * @param array{host:string,dbname:string,username:string,password:string} $local
 */
function cmsPdo(array $local, bool $selectDb): PDO {
    $dsn = 'mysql:host=' . $local['host'] . ';charset=utf8mb4';
    if ($selectDb) {
        $dsn .= ';dbname=' . $local['dbname'];
    }
    return new PDO(
        $dsn,
        (string)$local['username'],
        (string)$local['password'],
        [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]
    );
}

$pdo = null;
$installReason = null;
try {
    $pdo = cmsPdo($local, true);
    $usersTable = $pdo->query("SHOW TABLES LIKE 'users'")->fetch();
    if (!$usersTable) {
        $installReason = 'schema';
    }
} catch (PDOException $e) {
    $mysqlCode = (int)($e->errorInfo[1] ?? 0);
    if ($mysqlCode === 1049) {
        $installReason = 'database';
        $pdo = null;
    } else {
        error_log('Database connection failed: ' . $e->getMessage());
        die('Database connection failed. Check config.local.php.');
    }
}

if ($installReason !== null) {
    try {
        if (!defined('CMS_BOOTSTRAP')) {
            define('CMS_BOOTSTRAP', true);
        }
        require_once __DIR__ . '/install.php';
        $pdo = cmsInstall($local, $pdo);
    } catch (Throwable $e) {
        error_log('Database install failed: ' . $e->getMessage());
        $mysqlCode = $e instanceof PDOException ? (int)($e->errorInfo[1] ?? 0) : 0;
        if (in_array($mysqlCode, [1044, 1045, 1227], true)) {
            die('The database is not installed, and this MySQL user is not allowed to create it. Create the database (and grant this user access), then reload.');
        }
        die('Could not install the database. Check that MySQL is running and that config.local.php is correct.');
    }
}

define('SITE_NAME', 'MyPHP CMS');
/** Optional image logo. Leave empty for text logo. Relative path or full URL. */
define('SITE_LOGO', ''); // e.g. '/php-cms/uploads/logo.png' or set via Admin → Settings
define('SITE_LOGO_HEIGHT', 36);

/** Public self-registration is disabled; admins create accounts in Users. */
define('ALLOW_PUBLIC_REGISTRATION', false);

define('MIN_PASSWORD_LENGTH', 10);
define('RATE_LIMIT_LOGIN', 8);       // attempts per window
define('RATE_LIMIT_LOGIN_WINDOW', 900); // 15 minutes
define('RATE_LIMIT_COMMENT', 10);
define('RATE_LIMIT_COMMENT_WINDOW', 600); // 10 minutes
define('ACCOUNT_LOCKOUT_MAX', 5);          // failed logins per username
define('ACCOUNT_LOCKOUT_WINDOW', 900);     // 15 minutes
define('COMMENTS_REQUIRE_APPROVAL', true);
define('CACHE_TTL', 60); // seconds for public page fragments

/**
 * Application URL prefix (no trailing slash).
 * Override: define('BASE_URL', '/php-cms'); before this block if needed.
 */
if (!defined('BASE_URL')) {
    $docRoot = isset($_SERVER['DOCUMENT_ROOT'])
        ? rtrim(str_replace('\\', '/', realpath($_SERVER['DOCUMENT_ROOT']) ?: $_SERVER['DOCUMENT_ROOT']), '/')
        : '';
    $appRoot = str_replace('\\', '/', realpath(__DIR__) ?: __DIR__);
    $base = '';
    if ($docRoot !== '' && str_starts_with($appRoot, $docRoot)) {
        $base = substr($appRoot, strlen($docRoot));
    }
    if ($base === '' && isset($_SERVER['SCRIPT_NAME'])) {
        $script = str_replace('\\', '/', $_SERVER['SCRIPT_NAME']);
        if (preg_match('#^(.*?)/admin(?:/|$)#', $script, $m)) {
            $base = $m[1];
        } elseif (preg_match('#^(.*)/[^/]+\.php$#', $script, $m)) {
            $base = $m[1];
        }
    }
    define('BASE_URL', rtrim($base, '/') ?: '');
}

$isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443)
    || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');

if (session_status() === PHP_SESSION_NONE) {
    $cookiePath = (BASE_URL === '') ? '/' : BASE_URL . '/';
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => $cookiePath,
        'secure'   => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

if (!empty($GLOBALS['cms_just_installed'])) {
    setFlash('warning', 'Database installed. Sign in with the default admin account from the README and change that password immediately.');
}

// Security headers (skip for JSON upload endpoint that sets its own Content-Type early)
if (!defined('SKIP_SECURITY_HEADERS')) {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header("Content-Security-Policy: default-src 'self'; img-src 'self' data: https:; style-src 'self' 'unsafe-inline'; script-src 'self' 'unsafe-inline'; font-src 'self' data:; connect-src 'self'; frame-ancestors 'self'; base-uri 'self'; form-action 'self'");
    if ($isHttps) {
        header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
    }
}

$uploadDir = __DIR__ . '/uploads';
if (!is_dir($uploadDir)) {
    mkdir($uploadDir, 0755, true);
}
define('UPLOAD_DIR', $uploadDir);
define('UPLOAD_URL', BASE_URL . '/uploads');
define('MAX_UPLOAD_SIZE', 5 * 1024 * 1024);
define('MAX_PDF_SIZE', 15 * 1024 * 1024);
define('MAX_OFFICE_SIZE', 15 * 1024 * 1024);
define('ALLOWED_IMAGE_TYPES', ['image/jpeg', 'image/png', 'image/gif', 'image/webp']);
define('ALLOWED_IMAGE_EXTS', ['jpg', 'jpeg', 'png', 'gif', 'webp']);

$cacheDir = __DIR__ . '/cache';
if (!is_dir($cacheDir)) {
    mkdir($cacheDir, 0755, true);
}
define('CACHE_DIR', $cacheDir);

// ---------------------------------------------------------------------------
// CSRF
// ---------------------------------------------------------------------------

function csrfToken(): string {
    if (empty($_SESSION['_csrf'])) {
        $_SESSION['_csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['_csrf'];
}

function csrfField(): string {
    return '<input type="hidden" name="_csrf" value="' . htmlspecialchars(csrfToken(), ENT_QUOTES, 'UTF-8') . '">';
}

function verifyCsrf(?string $token = null): bool {
    $token = $token ?? ($_POST['_csrf'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    $session = $_SESSION['_csrf'] ?? '';
    return is_string($token) && $session !== '' && hash_equals($session, $token);
}

function requireCsrf(): void {
    if (!verifyCsrf()) {
        http_response_code(403);
        die('Invalid security token. Please go back and try again.');
    }
}

// ---------------------------------------------------------------------------
// Rate limiting (file-based)
// ---------------------------------------------------------------------------

function clientIp(): string {
    return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
}

function rateLimitKey(string $action): string {
    return $action . ':' . clientIp();
}

function rateLimitCheck(string $action, int $max, int $windowSeconds): bool {
    return rateLimitHit(rateLimitKey($action), $max, $windowSeconds);
}

/** Per-username lockout. Returns true when the account may attempt login. */
function accountLockoutCheck(string $username): bool {
    $username = strtolower(trim($username));
    if ($username === '') {
        return true;
    }
    return rateLimitPeek('acct:' . $username, ACCOUNT_LOCKOUT_MAX, ACCOUNT_LOCKOUT_WINDOW);
}

function accountLockoutFail(string $username): void {
    $username = strtolower(trim($username));
    if ($username === '') {
        return;
    }
    rateLimitHit('acct:' . $username, ACCOUNT_LOCKOUT_MAX + 100, ACCOUNT_LOCKOUT_WINDOW);
}

function accountLockoutClear(string $username): void {
    $username = strtolower(trim($username));
    $file = CACHE_DIR . '/ratelimit/' . hash('sha256', 'acct:' . $username) . '.json';
    if (is_file($file)) {
        @unlink($file);
    }
}

function rateLimitPeek(string $key, int $max, int $windowSeconds): bool {
    $hits = rateLimitRead($key, $windowSeconds);
    return count($hits) < $max;
}

function rateLimitHit(string $key, int $max, int $windowSeconds): bool {
    $dir = CACHE_DIR . '/ratelimit';
    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
    }
    $now = time();
    $hits = rateLimitRead($key, $windowSeconds);
    if (count($hits) >= $max) {
        return false;
    }
    $hits[] = $now;
    $file = $dir . '/' . hash('sha256', $key) . '.json';
    file_put_contents($file, json_encode($hits), LOCK_EX);
    return true;
}

function rateLimitRead(string $key, int $windowSeconds): array {
    $file = CACHE_DIR . '/ratelimit/' . hash('sha256', $key) . '.json';
    $now = time();
    if (!is_file($file)) {
        return [];
    }
    $data = json_decode((string)file_get_contents($file), true);
    if (!is_array($data)) {
        return [];
    }
    return array_values(array_filter($data, static fn($t) => is_int($t) && $t > $now - $windowSeconds));
}

// ---------------------------------------------------------------------------
// Simple file cache (public pages)
// ---------------------------------------------------------------------------

function cacheGet(string $key): mixed {
    $file = CACHE_DIR . '/' . hash('sha256', $key) . '.cache';
    if (!is_file($file)) {
        return null;
    }
    $raw = file_get_contents($file);
    if ($raw === false) {
        return null;
    }
    $payload = @unserialize($raw);
    if (!is_array($payload) || !isset($payload['exp'], $payload['data'])) {
        return null;
    }
    if ($payload['exp'] < time()) {
        @unlink($file);
        return null;
    }
    return $payload['data'];
}

function cacheSet(string $key, mixed $data, int $ttl = CACHE_TTL): void {
    if (!is_dir(CACHE_DIR)) {
        mkdir(CACHE_DIR, 0755, true);
    }
    $file = CACHE_DIR . '/' . hash('sha256', $key) . '.cache';
    file_put_contents($file, serialize(['exp' => time() + $ttl, 'data' => $data]), LOCK_EX);
}

function cacheDelete(string $key): void {
    $file = CACHE_DIR . '/' . hash('sha256', $key) . '.cache';
    if (is_file($file)) {
        @unlink($file);
    }
}

/** Bust public content caches after post/category changes. */
function cacheBustContent(): void {
    if (!is_dir(CACHE_DIR)) {
        return;
    }
    foreach (glob(CACHE_DIR . '/*.cache') ?: [] as $file) {
        @unlink($file);
    }
}

// ---------------------------------------------------------------------------
// Utilities
// ---------------------------------------------------------------------------

function slugify(string $text): string {
    $text = preg_replace('~[^\pL\d]+~u', '-', $text);
    $text = @iconv('utf-8', 'us-ascii//TRANSLIT', $text) ?: $text;
    $text = preg_replace('~[^-\w]+~', '', $text);
    $text = trim($text, '-');
    $text = preg_replace('~-+~', '-', $text);
    $text = strtolower($text);
    return $text ?: 'n-a';
}

function setFlash(string $type, string $message): void {
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function getFlash(): ?array {
    if (!empty($_SESSION['flash'])) {
        $flash = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $flash;
    }
    return null;
}

function handleImageUpload(array $file, ?string &$error = null): ?string {
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
        $error = 'Upload failed (error code ' . ($file['error'] ?? '?') . ').';
        return null;
    }
    if (($file['size'] ?? 0) > MAX_UPLOAD_SIZE) {
        $error = 'Image must be under ' . (MAX_UPLOAD_SIZE / 1024 / 1024) . 'MB.';
        return null;
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']);
    if (!in_array($mime, ALLOWED_IMAGE_TYPES, true)) {
        $error = 'Only JPEG, PNG, GIF, and WebP images are allowed.';
        return null;
    }

    $extMap = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/gif'  => 'gif',
        'image/webp' => 'webp',
    ];
    $ext = $extMap[$mime] ?? 'jpg';
    $name = bin2hex(random_bytes(12)) . '.' . $ext;
    $dest = UPLOAD_DIR . '/' . $name;

    if (!reencodeImage($file['tmp_name'], $dest, $mime)) {
        $error = 'Could not process the image. Upload a real JPEG, PNG, GIF, or WebP (php-gd is required).';
        return null;
    }

    return UPLOAD_URL . '/' . $name;
}

/**
 * Store a PDF after checking the MIME type and the %PDF- header.
 */
function handlePdfUpload(array $file, ?string &$error = null): ?string {
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
        $error = 'Upload failed (error code ' . ($file['error'] ?? '?') . ').';
        return null;
    }
    if (($file['size'] ?? 0) > MAX_PDF_SIZE) {
        $error = 'PDF must be under ' . (int)(MAX_PDF_SIZE / 1024 / 1024) . 'MB.';
        return null;
    }
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']);
    if ($mime !== 'application/pdf') {
        $error = 'That file is not a PDF.';
        return null;
    }
    $head = (string)file_get_contents($file['tmp_name'], false, null, 0, 5);
    if ($head !== '%PDF-') {
        $error = 'That file is not a PDF.';
        return null;
    }
    $name = bin2hex(random_bytes(12)) . '.pdf';
    $dest = UPLOAD_DIR . '/' . $name;
    if (!move_uploaded_file($file['tmp_name'], $dest)) {
        $error = 'Could not save the PDF.';
        return null;
    }
    return UPLOAD_URL . '/' . $name;
}

/**
 * docx/xlsx must be a real Office zip. doc/xls must be an OLE file.
 * Macro-enabled files (vbaProject.bin) are rejected.
 */
function officeKind(string $tmp): ?string {
    $head = (string)file_get_contents($tmp, false, null, 0, 8);
    if (str_starts_with($head, "PK\x03\x04")) {
        if (!class_exists('ZipArchive')) {
            return null;
        }
        $zip = new ZipArchive();
        if ($zip->open($tmp) !== true) {
            return null;
        }
        $word = $zip->locateName('word/document.xml') !== false;
        $excel = $zip->locateName('xl/workbook.xml') !== false;
        $macros = $zip->locateName('word/vbaProject.bin') !== false
            || $zip->locateName('xl/vbaProject.bin') !== false;
        $zip->close();
        if ($macros || ($word && $excel)) {
            return null;
        }
        if ($word) {
            return 'docx';
        }
        if ($excel) {
            return 'xlsx';
        }
        return null;
    }
    if (!str_starts_with($head, "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1")) {
        return null;
    }
    $raw = (string)file_get_contents($tmp);
    $wordName = iconv('UTF-8', 'UTF-16LE', 'WordDocument');
    $bookName = iconv('UTF-8', 'UTF-16LE', 'Workbook');
    $oldBook = iconv('UTF-8', 'UTF-16LE', 'Book');
    $hasWord = $wordName !== false && str_contains($raw, $wordName);
    $hasBook = ($bookName !== false && str_contains($raw, $bookName))
        || ($oldBook !== false && str_contains($raw, $oldBook));
    if ($hasWord && !$hasBook) {
        return 'doc';
    }
    if ($hasBook && !$hasWord) {
        return 'xls';
    }
    return null;
}

function handleOfficeUpload(array $file, ?string &$error = null): ?string {
    if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
        $error = 'Upload failed (error code ' . ($file['error'] ?? '?') . ').';
        return null;
    }
    if (($file['size'] ?? 0) > MAX_OFFICE_SIZE) {
        $error = 'Word and Excel files must be under ' . (int)(MAX_OFFICE_SIZE / 1024 / 1024) . 'MB.';
        return null;
    }
    $ext = officeKind($file['tmp_name']);
    if ($ext === null) {
        $error = 'That file is not a Word or Excel document. Macro-enabled files are not allowed.';
        return null;
    }
    $name = bin2hex(random_bytes(12)) . '.' . $ext;
    $dest = UPLOAD_DIR . '/' . $name;
    if (!move_uploaded_file($file['tmp_name'], $dest)) {
        $error = 'Could not save the file.';
        return null;
    }
    return UPLOAD_URL . '/' . $name;
}

/**
 * Image (re-encoded), PDF, Word, or Excel. Other types are rejected.
 */
function handleMediaUpload(array $file, ?string &$error = null): ?string {
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE || !is_file($file['tmp_name'] ?? '')) {
        $error = 'No file uploaded.';
        return null;
    }
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']);
    if ($mime === 'application/pdf') {
        return handlePdfUpload($file, $error);
    }
    if (in_array($mime, ALLOWED_IMAGE_TYPES, true)) {
        return handleImageUpload($file, $error);
    }
    if (officeKind($file['tmp_name']) !== null) {
        return handleOfficeUpload($file, $error);
    }
    $error = 'Only images, PDF, Word, and Excel files are allowed.';
    return null;
}

/**
 * Decode and re-save so polyglot payloads and metadata are dropped.
 */
function reencodeImage(string $tmp, string $dest, string $mime): bool {
    if (!extension_loaded('gd')) {
        return false;
    }
    $img = match ($mime) {
        'image/jpeg' => @imagecreatefromjpeg($tmp),
        'image/png'  => @imagecreatefrompng($tmp),
        'image/gif'  => @imagecreatefromgif($tmp),
        'image/webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($tmp) : false,
        default      => false,
    };
    if (!$img) {
        return false;
    }
    $w = imagesx($img);
    $h = imagesy($img);
    if ($w < 1 || $h < 1 || $w > 8000 || $h > 8000) {
        imagedestroy($img);
        return false;
    }
    $canvas = imagecreatetruecolor($w, $h);
    if ($mime === 'image/png' || $mime === 'image/gif' || $mime === 'image/webp') {
        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);
        $clear = imagecolorallocatealpha($canvas, 0, 0, 0, 127);
        imagefilledrectangle($canvas, 0, 0, $w, $h, $clear);
        imagealphablending($canvas, true);
    }
    imagecopy($canvas, $img, 0, 0, 0, 0, $w, $h);
    imagedestroy($img);

    $ok = match ($mime) {
        'image/jpeg' => imagejpeg($canvas, $dest, 85),
        'image/png'  => imagepng($canvas, $dest, 6),
        'image/gif'  => imagegif($canvas, $dest),
        'image/webp' => function_exists('imagewebp') ? imagewebp($canvas, $dest, 85) : false,
        default      => false,
    };
    imagedestroy($canvas);
    if (!$ok || !is_file($dest) || filesize($dest) < 1) {
        @unlink($dest);
        return false;
    }
    return true;
}

/**
 * Allow https and same-site relative URLs. Block javascript:, data:, and odd schemes.
 * Images may be a local /uploads file or an https URL. Plain http images are rejected.
 */
function isSafeUrl(string $value, bool $image = false): bool {
    $v = html_entity_decode(trim($value), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $v = preg_replace('/[\x00-\x20]+/u', '', $v) ?? '';
    if ($v === '' || str_contains($v, '\\')) {
        return false;
    }
    if (preg_match('#^[a-z][a-z0-9+.-]*:#i', $v)) {
        if ($image) {
            return (bool)preg_match('#^https://[a-z0-9][a-z0-9.-]*#i', $v);
        }
        return (bool)preg_match('#^https?://#i', $v);
    }
    if (str_starts_with($v, '//')) {
        return false;
    }
    if ($image) {
        $path = $v;
        if (defined('BASE_URL') && BASE_URL !== '' && str_starts_with($path, BASE_URL . '/')) {
            $path = substr($path, strlen(BASE_URL));
        }
        return (bool)preg_match('#^/uploads/[A-Za-z0-9._-]+$#', $path);
    }
    return $v[0] === '/' || $v[0] === '#' || $v[0] === '?' || !str_contains($v, ':');
}

/**
 * HTML Purifier instance. Post HTML is cleaned on save and again on display.
 */
function htmlPurifier(): HTMLPurifier {
    static $purifier = null;
    if ($purifier instanceof HTMLPurifier) {
        return $purifier;
    }
    require_once __DIR__ . '/vendor/htmlpurifier/library/HTMLPurifier.auto.php';
    $cache = CACHE_DIR . '/htmlpurifier';
    if (!is_dir($cache)) {
        mkdir($cache, 0755, true);
    }
    $config = HTMLPurifier_Config::createDefault();
    $config->set('Cache.SerializerPath', $cache);
    $config->set('HTML.Doctype', 'HTML 4.01 Transitional');
    $config->set(
        'HTML.Allowed',
        'p,br,b,strong,i,em,u,s,del,ul,ol,li,a[href|title|target|rel],'
        . 'img[src|alt|title|width|height|style],h1,h2,h3,h4,blockquote,pre,code,'
        . 'span[style],div,hr,table,thead,tbody,tr,th[colspan|rowspan],td[colspan|rowspan],sub,sup'
    );
    $config->set('CSS.AllowedProperties', [
        'color', 'background-color', 'text-align', 'font-size',
        'width', 'max-width', 'height', 'max-height',
    ]);
    $config->set('Attr.AllowedFrameTargets', ['_blank']);
    $config->set('HTML.TargetBlank', true);
    $config->set('HTML.Nofollow', true);
    $config->set('URI.DisableExternalResources', false);
    $config->set('URI.AllowedSchemes', ['http' => true, 'https' => true]);
    $purifier = new HTMLPurifier($config);
    return $purifier;
}

/**
 * Clean editor HTML with HTML Purifier.
 * Images may be local uploads or https URLs. Anything else is removed.
 */
function sanitizeHtml(string $html): string {
    if (trim($html) === '') {
        return '';
    }
    $clean = htmlPurifier()->purify($html);

    $doc = new DOMDocument();
    $wrapped = '<?xml encoding="utf-8"?><div id="sanitize-root">' . $clean . '</div>';
    libxml_use_internal_errors(true);
    $doc->loadHTML($wrapped, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
    libxml_clear_errors();
    $root = $doc->getElementById('sanitize-root');
    if (!$root) {
        return $clean;
    }
    $images = [];
    foreach ($root->getElementsByTagName('img') as $img) {
        $images[] = $img;
    }
    foreach ($images as $img) {
        $src = $img->getAttribute('src');
        if (!isSafeUrl($src, true) && $img->parentNode) {
            $img->parentNode->removeChild($img);
        }
    }
    $out = '';
    foreach ($root->childNodes as $child) {
        $out .= $doc->saveHTML($child);
    }
    return $out;
}

function logActivity(string $action, ?string $entityType = null, ?int $entityId = null, ?string $detail = null, ?int $userId = null): void {
    global $pdo;
    try {
        if ($userId === null && !empty($_SESSION['user_id'])) {
            $userId = (int)$_SESSION['user_id'];
        }
        $stmt = $pdo->prepare("
            INSERT INTO activity_log (user_id, action, entity_type, entity_id, detail)
            VALUES (:uid, :action, :etype, :eid, :detail)
        ");
        $stmt->execute([
            ':uid'    => $userId,
            ':action' => $action,
            ':etype'  => $entityType,
            ':eid'    => $entityId,
            ':detail' => $detail !== null ? mb_substr($detail, 0, 500) : null,
        ]);
    } catch (Throwable $e) {
        error_log('logActivity failed: ' . $e->getMessage());
    }
}

function ensureSchema(): void {
    global $pdo;
    static $done = false;
    if ($done) {
        return;
    }
    try {
        $cols = $pdo->query("SHOW COLUMNS FROM posts LIKE 'featured_image'")->fetch();
        if (!$cols) {
            $pdo->exec("ALTER TABLE posts ADD COLUMN featured_image VARCHAR(500) NULL AFTER featured");
        }

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS comments (
                id INT AUTO_INCREMENT PRIMARY KEY,
                post_id INT NOT NULL,
                user_id INT NOT NULL,
                body TEXT NOT NULL,
                is_approved BOOLEAN DEFAULT TRUE,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                FOREIGN KEY (post_id) REFERENCES posts(id) ON DELETE CASCADE,
                FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
            )
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS activity_log (
                id INT AUTO_INCREMENT PRIMARY KEY,
                user_id INT NULL,
                action VARCHAR(80) NOT NULL,
                entity_type VARCHAR(40) NULL,
                entity_id INT NULL,
                detail VARCHAR(500) NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
            )
        ");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS settings (
                setting_key VARCHAR(64) PRIMARY KEY,
                setting_value TEXT NULL,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            )
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS votes (
                id INT AUTO_INCREMENT PRIMARY KEY,
                user_id INT NOT NULL,
                entity_type ENUM('post','comment') NOT NULL,
                entity_id INT NOT NULL,
                value TINYINT NOT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY uniq_user_entity (user_id, entity_type, entity_id),
                INDEX idx_entity (entity_type, entity_id),
                FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
            )
        ");
    } catch (Throwable $e) {
        error_log('ensureSchema: ' . $e->getMessage());
    }
    $done = true;
}

/**
 * Get a site setting (DB override, then constant fallback).
 */
function getSetting(string $key, ?string $default = null): ?string {
    global $pdo;
    static $cache = [];
    if (array_key_exists($key, $cache)) {
        return $cache[$key];
    }
    try {
        ensureSchema();
        $stmt = $pdo->prepare("SELECT setting_value FROM settings WHERE setting_key = :k");
        $stmt->execute([':k' => $key]);
        $row = $stmt->fetch();
        if ($row && $row['setting_value'] !== null && $row['setting_value'] !== '') {
            $cache[$key] = $row['setting_value'];
            return $cache[$key];
        }
    } catch (Throwable $e) {
        error_log('getSetting: ' . $e->getMessage());
    }
    $cache[$key] = $default;
    return $default;
}

function setSetting(string $key, ?string $value): void {
    global $pdo;
    ensureSchema();
    $stmt = $pdo->prepare("
        INSERT INTO settings (setting_key, setting_value) VALUES (:k, :v)
        ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)
    ");
    $stmt->execute([':k' => $key, ':v' => $value]);
}

/**
 * Resolved logo URL (DB setting wins over SITE_LOGO constant).
 */
function siteLogoUrl(): string {
    $fromDb = getSetting('site_logo', '');
    if ($fromDb !== null && $fromDb !== '') {
        return $fromDb;
    }
    return defined('SITE_LOGO') ? (string)SITE_LOGO : '';
}

function siteLogoHtml(string $extraClass = ''): string {
    $url = siteLogoUrl();
    $name = htmlspecialchars(SITE_NAME, ENT_QUOTES, 'UTF-8');
    $cls = trim('site-logo ' . $extraClass);
    if ($url !== '') {
        $src = htmlspecialchars($url, ENT_QUOTES, 'UTF-8');
        $h = (int)SITE_LOGO_HEIGHT;
        return '<span class="' . $cls . '"><img src="' . $src . '" alt="' . $name . '" class="site-logo-img" height="' . $h . '"></span>';
    }
    return '<span class="' . $cls . ' site-logo-text">' . $name . '</span>';
}

/**
 * Plain-text excerpt for listings. Decodes HTML entities left by the editor
 * (such as >) before escaping, so they are not shown literally.
 */
function listingExcerpt(?string $excerpt, string $html, int $limit, bool $ellipsisIfShort = false): string {
    $text = trim((string)$excerpt);
    $ellipsis = false;
    if ($text === '') {
        $text = trim(strip_tags($html));
    }
    $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    if (trim((string)$excerpt) === '') {
        if (mb_strlen($text) > $limit) {
            $text = rtrim(mb_substr($text, 0, $limit));
            $ellipsis = true;
        } elseif ($ellipsisIfShort && $text !== '') {
            $ellipsis = true;
        }
    }
    $out = htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    return $ellipsis ? $out . '…' : $out;
}

/**
 * Vote score for one entity. Returns ['score' => int, 'mine' => 1|-1|0].
 */
function getVoteSummary(string $entityType, int $entityId, ?int $userId = null): array {
    global $pdo;
    $stmt = $pdo->prepare("SELECT COALESCE(SUM(value), 0) FROM votes WHERE entity_type = :t AND entity_id = :id");
    $stmt->execute([':t' => $entityType, ':id' => $entityId]);
    $score = (int)$stmt->fetchColumn();
    $mine = 0;
    if ($userId) {
        $m = $pdo->prepare("SELECT value FROM votes WHERE entity_type = :t AND entity_id = :id AND user_id = :uid");
        $m->execute([':t' => $entityType, ':id' => $entityId, ':uid' => $userId]);
        $mine = (int)($m->fetchColumn() ?: 0);
    }
    return ['score' => $score, 'mine' => $mine];
}

/**
 * Batch vote summaries for many ids. Returns [id => ['score'=>, 'mine'=>]].
 */
function getVoteSummaries(string $entityType, array $ids, ?int $userId = null): array {
    global $pdo;
    $out = [];
    foreach ($ids as $id) {
        $out[(int)$id] = ['score' => 0, 'mine' => 0];
    }
    if (!$ids) {
        return $out;
    }
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $pdo->prepare("SELECT entity_id, SUM(value) AS score FROM votes WHERE entity_type = ? AND entity_id IN ($placeholders) GROUP BY entity_id");
    $stmt->execute(array_merge([$entityType], array_map('intval', $ids)));
    foreach ($stmt->fetchAll() as $row) {
        $out[(int)$row['entity_id']]['score'] = (int)$row['score'];
    }
    if ($userId) {
        $stmt = $pdo->prepare("SELECT entity_id, value FROM votes WHERE entity_type = ? AND user_id = ? AND entity_id IN ($placeholders)");
        $stmt->execute(array_merge([$entityType, $userId], array_map('intval', $ids)));
        foreach ($stmt->fetchAll() as $row) {
            $out[(int)$row['entity_id']]['mine'] = (int)$row['value'];
        }
    }
    return $out;
}

/**
 * Apply a vote. $value is 1 or -1. Clicking the same value again removes the vote.
 */
function castVote(int $userId, string $entityType, int $entityId, int $value): void {
    global $pdo;
    if (!in_array($entityType, ['post', 'comment'], true) || !in_array($value, [1, -1], true)) {
        return;
    }
    $stmt = $pdo->prepare("SELECT value FROM votes WHERE user_id = :uid AND entity_type = :t AND entity_id = :id");
    $stmt->execute([':uid' => $userId, ':t' => $entityType, ':id' => $entityId]);
    $existing = $stmt->fetchColumn();
    if ($existing !== false && (int)$existing === $value) {
        $pdo->prepare("DELETE FROM votes WHERE user_id = :uid AND entity_type = :t AND entity_id = :id")
            ->execute([':uid' => $userId, ':t' => $entityType, ':id' => $entityId]);
        return;
    }
    $pdo->prepare("
        INSERT INTO votes (user_id, entity_type, entity_id, value)
        VALUES (:uid, :t, :id, :v)
        ON DUPLICATE KEY UPDATE value = VALUES(value)
    ")->execute([':uid' => $userId, ':t' => $entityType, ':id' => $entityId, ':v' => $value]);
}

function renderVoteWidget(string $entityType, int $entityId, int $score, int $mine, bool $loggedIn): string {
    $upActive = $mine === 1 ? ' active' : '';
    $downActive = $mine === -1 ? ' active' : '';
    $scoreClass = $score > 0 ? ' positive' : ($score < 0 ? ' negative' : '');
    $html = '<div class="vote-widget" data-entity="' . htmlspecialchars($entityType) . '" data-id="' . $entityId . '">';
    if ($loggedIn) {
        $html .= '<form method="post" class="vote-form">';
        $html .= csrfField();
        $html .= '<input type="hidden" name="vote_entity" value="' . htmlspecialchars($entityType) . '">';
        $html .= '<input type="hidden" name="vote_id" value="' . $entityId . '">';
        $html .= '<button type="submit" name="vote_value" value="1" class="vote-btn up' . $upActive . '" title="Upvote">▲</button>';
        $html .= '<span class="vote-score' . $scoreClass . '">' . $score . '</span>';
        $html .= '<button type="submit" name="vote_value" value="-1" class="vote-btn down' . $downActive . '" title="Downvote">▼</button>';
        $html .= '</form>';
    } else {
        $html .= '<span class="vote-btn disabled" title="Log in to vote">▲</span>';
        $html .= '<span class="vote-score' . $scoreClass . '">' . $score . '</span>';
        $html .= '<span class="vote-btn disabled" title="Log in to vote">▼</span>';
    }
    $html .= '</div>';
    return $html;
}
