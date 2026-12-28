<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

function respond(int $status, array $payload): void
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function str_len(string $value): int
{
    if (function_exists('mb_strlen')) {
        return mb_strlen($value, 'UTF-8');
    }
    return strlen($value);
}

function get_client_ip(): string
{
    $remote = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    if (!is_string($remote) || $remote === '') {
        return 'unknown';
    }
    return $remote;
}

function check_rate_limit(string $ip, int $maxRequests = 10, int $windowSeconds = 900): bool
{
    $dir = rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'bv_rate_limit';
    if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) {
        return true; // Fail open if temp dir is not writable
    }

    $file = $dir . DIRECTORY_SEPARATOR . hash('sha256', $ip) . '.json';
    $now = time();
    $fp = @fopen($file, 'c+');
    if ($fp === false) {
        return true;
    }

    $allowed = true;
    if (flock($fp, LOCK_EX)) {
        $raw = stream_get_contents($fp);
        $timestamps = [];
        if (is_string($raw) && $raw !== '') {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                foreach ($decoded as $ts) {
                    if (is_int($ts) && ($now - $ts) < $windowSeconds) {
                        $timestamps[] = $ts;
                    }
                }
            }
        }

        if (count($timestamps) >= $maxRequests) {
            $allowed = false;
        } else {
            $timestamps[] = $now;
            ftruncate($fp, 0);
            rewind($fp);
            fwrite($fp, json_encode($timestamps));
        }
        fflush($fp);
        flock($fp, LOCK_UN);
    }

    fclose($fp);
    return $allowed;
}

// قبول طلبات POST فقط
$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? '');
if ($method !== 'POST') {
    header('Allow: POST');
    respond(405, ['ok' => false, 'error' => 'طريقة الطلب غير مدعومة.']);
}

// قراءة البيانات (JSON أو Form POST)
$input = [];
$rawBody = file_get_contents('php://input');
if (is_string($rawBody) && trim($rawBody) !== '') {
    $decoded = json_decode($rawBody, true);
    if (is_array($decoded)) {
        $input = $decoded;
    } else {
        $contentType = strtolower($_SERVER['CONTENT_TYPE'] ?? '');
        if (strpos($contentType, 'application/json') !== false) {
            respond(400, ['ok' => false, 'error' => 'صيغة البيانات المرسلة غير صالحة.']);
        }
    }
}
if (empty($input) && !empty($_POST)) {
    $input = $_POST;
}

// فحص حقل الحماية ضد الروبوتات (Honeypot)
$honeypot = trim((string)($input['website'] ?? ''));
if ($honeypot !== '') {
    respond(200, ['ok' => true, 'message' => 'تم استلام طلبك بنجاح!']);
}

// تحديد معدل الطلبات لكل IP (10 طلبات كل 15 دقيقة)
if (!check_rate_limit(get_client_ip(), 10, 900)) {
    respond(429, ['ok' => false, 'error' => 'تم تجاوز الحد المسموح من المحاولات. يرجى المحاولة بعد 15 دقيقة.']);
}

// استخراج البيانات والتحقق منها
$fullName = trim((string)($input['fullName'] ?? ''));
$phoneRaw = trim((string)($input['phone'] ?? ''));
$phoneNormalized = preg_replace('/[\s\-]+/', '', $phoneRaw) ?? '';
$email = trim((string)($input['email'] ?? ''));
$unitType = trim((string)($input['unitType'] ?? ''));
$sakani = trim((string)($input['sakani'] ?? ''));
$message = trim((string)($input['message'] ?? ''));
$marketingConsent = filter_var($input['marketingConsent'] ?? false, FILTER_VALIDATE_BOOLEAN);
$accuracyConfirmed = filter_var($input['accuracyConfirmed'] ?? false, FILTER_VALIDATE_BOOLEAN);

$fullNameLen = str_len($fullName);
if ($fullNameLen < 3 || $fullNameLen > 120) {
    respond(422, ['ok' => false, 'error' => 'يرجى إدخال الاسم الكامل بشكل صحيح (من 3 إلى 120 حرفاً).']);
}

if (!preg_match('/^(05|5|\+9665|009665)[0-9]{8}$/', $phoneNormalized)) {
    respond(422, ['ok' => false, 'error' => 'يرجى إدخال رقم جوال سعودي صحيح (يبدأ بـ 05 ويتكون من 10 أرقام).']);
}

if ($email === '' || str_len($email) > 150 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
    respond(422, ['ok' => false, 'error' => 'يرجى إدخال بريد إلكتروني صحيح.']);
}

$allowedUnits = [
    '',
    'فلل (Villas)',
    'دبلكس (Duplex)',
    'تاون هاوس (Townhouse)',
    'وحدات منفصلة (Detached Units)',
];
if (!in_array($unitType, $allowedUnits, true)) {
    respond(422, ['ok' => false, 'error' => 'نوع الوحدة المختار غير صالح.']);
}

if ($sakani !== 'نعم' && $sakani !== 'لا') {
    respond(422, ['ok' => false, 'error' => 'يرجى تحديد ما إذا كنت من مستفيدي برنامج سكني (نعم أو لا).']);
}

$messageWords = $message === '' ? [] : (preg_split('/\s+/u', $message, -1, PREG_SPLIT_NO_EMPTY) ?: []);
if (count($messageWords) > 400 || str_len($message) > 5000) {
    respond(422, ['ok' => false, 'error' => 'يجب ألا تتجاوز الرسالة 400 كلمة.']);
}

if (!$marketingConsent || !$accuracyConfirmed) {
    respond(422, ['ok' => false, 'error' => 'يرجى الموافقة على جميع شروط التواصل وصحة البيانات قبل إرسال الطلب.']);
}

// التأكد من توفر إضافة pdo_pgsql
if (!extension_loaded('pdo_pgsql')) {
    error_log('buraidah-view register.php: PHP extension pdo_pgsql is not enabled.');
    respond(500, ['ok' => false, 'error' => 'إعدادات الخادم غير مكتملة حالياً. يرجى المحاولة لاحقاً.']);
}

// تحميل رابط الاتصال بـ Neon من متغير البيئة أو config.php
$databaseUrl = getenv('DATABASE_URL');
if (!is_string($databaseUrl) || trim($databaseUrl) === '') {
    $configPath = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'config.php';
    if (is_file($configPath)) {
        $config = require $configPath;
        if (is_array($config) && isset($config['database_url']) && is_string($config['database_url'])) {
            $databaseUrl = $config['database_url'];
        }
    }
}

$databaseUrl = is_string($databaseUrl) ? trim($databaseUrl) : '';
if ($databaseUrl === '' || strpos($databaseUrl, 'USER:PASSWORD@') !== false) {
    error_log('buraidah-view register.php: DATABASE_URL is missing or still uses placeholder value.');
    respond(500, ['ok' => false, 'error' => 'تعذر الاتصال بقاعدة البيانات حالياً. يرجى المحاولة لاحقاً.']);
}

// تحليل رابط اتصال PostgreSQL لبناء DSN لـ PDO
$parts = parse_url($databaseUrl);
if ($parts === false || empty($parts['host']) || empty($parts['path'])) {
    error_log('buraidah-view register.php: Invalid DATABASE_URL format.');
    respond(500, ['ok' => false, 'error' => 'تعذر الاتصال بقاعدة البيانات حالياً. يرجى المحاولة لاحقاً.']);
}

$host = $parts['host'];
$port = isset($parts['port']) ? (int)$parts['port'] : 5432;
$dbName = ltrim($parts['path'], '/');
$user = isset($parts['user']) ? rawurldecode($parts['user']) : '';
$pass = isset($parts['pass']) ? rawurldecode($parts['pass']) : '';

$queryParams = [];
if (!empty($parts['query'])) {
    parse_str($parts['query'], $queryParams);
}
$sslMode = isset($queryParams['sslmode']) && is_string($queryParams['sslmode']) && $queryParams['sslmode'] !== ''
    ? $queryParams['sslmode']
    : 'require';

$dsn = sprintf('pgsql:host=%s;port=%d;dbname=%s;sslmode=%s', $host, $port, $dbName, $sslMode);
if (isset($queryParams['options']) && is_string($queryParams['options']) && $queryParams['options'] !== '') {
    $dsn .= ';options=' . $queryParams['options'];
}

try {
    $pdo = new PDO($dsn, $user, $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);

    // إنشاء الجدول تلقائياً إذا لم يكن موجوداً
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS interest_leads (
            id BIGSERIAL PRIMARY KEY,
            full_name VARCHAR(120) NOT NULL,
            phone VARCHAR(25) NOT NULL,
            email VARCHAR(150) NOT NULL,
            unit_type VARCHAR(80),
            sakani_beneficiary VARCHAR(10) NOT NULL,
            message TEXT,
            marketing_consent BOOLEAN NOT NULL DEFAULT FALSE,
            accuracy_confirmed BOOLEAN NOT NULL DEFAULT FALSE,
            project_name VARCHAR(80) NOT NULL DEFAULT 'بريدة فيو',
            created_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
        )"
    );

    // ترقية آمنة في حال كان الجدول موجوداً مسبقاً بدون الأعمدة الجديدة
    $pdo->exec(
        'ALTER TABLE interest_leads ADD COLUMN IF NOT EXISTS marketing_consent BOOLEAN NOT NULL DEFAULT FALSE'
    );
    $pdo->exec(
        'ALTER TABLE interest_leads ADD COLUMN IF NOT EXISTS message TEXT'
    );
    $pdo->exec(
        'ALTER TABLE interest_leads ADD COLUMN IF NOT EXISTS accuracy_confirmed BOOLEAN NOT NULL DEFAULT FALSE'
    );

    $stmt = $pdo->prepare(
        'INSERT INTO interest_leads (full_name, phone, email, unit_type, sakani_beneficiary, message, marketing_consent, accuracy_confirmed, project_name)
         VALUES (:full_name, :phone, :email, :unit_type, :sakani, :message, :marketing_consent, :accuracy_confirmed, :project_name)
         RETURNING id'
    );

    $stmt->bindValue(':full_name', $fullName, PDO::PARAM_STR);
    $stmt->bindValue(':phone', $phoneNormalized, PDO::PARAM_STR);
    $stmt->bindValue(':email', $email, PDO::PARAM_STR);
    if ($unitType !== '') {
        $stmt->bindValue(':unit_type', $unitType, PDO::PARAM_STR);
    } else {
        $stmt->bindValue(':unit_type', null, PDO::PARAM_NULL);
    }
    $stmt->bindValue(':sakani', $sakani, PDO::PARAM_STR);
    if ($message !== '') {
        $stmt->bindValue(':message', $message, PDO::PARAM_STR);
    } else {
        $stmt->bindValue(':message', null, PDO::PARAM_NULL);
    }
    $stmt->bindValue(':marketing_consent', true, PDO::PARAM_BOOL);
    $stmt->bindValue(':accuracy_confirmed', true, PDO::PARAM_BOOL);
    $stmt->bindValue(':project_name', 'بريدة فيو', PDO::PARAM_STR);
    $stmt->execute();

    $id = $stmt->fetchColumn();

    respond(201, [
        'ok' => true,
        'id' => $id !== false ? (int)$id : null,
        'message' => 'تم استلام طلبك بنجاح!',
    ]);
} catch (Throwable $e) {
    error_log('buraidah-view register.php error: ' . $e->getMessage());
    respond(500, ['ok' => false, 'error' => 'حدث خطأ أثناء حفظ البيانات. يرجى المحاولة مرة أخرى لاحقاً.']);
}
