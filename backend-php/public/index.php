<?php

declare(strict_types=1);

$configFile = dirname(__DIR__) . '/config.php';
if (file_exists($configFile)) {
    $cfg = require $configFile;
    if (is_array($cfg)) {
        foreach ($cfg as $k => $v) {
            if (is_string($k) && is_string($v) && getenv($k) === false) {
                putenv("{$k}={$v}");
            }
        }
    }
}

require_once dirname(__DIR__) . '/src/Database.php';
require_once dirname(__DIR__) . '/src/Auth.php';
require_once dirname(__DIR__) . '/src/Store.php';
require_once dirname(__DIR__) . '/src/PdfHelper.php';

use Coco\Auth;
use Coco\Database;
use Coco\PdfHelper;
use Coco\Store;

// CORS
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
$hostOrigin = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? '');
$envOrigins = array_filter(array_map('trim', explode(',', (string) getenv('COCO_ALLOWED_ORIGINS'))));
$allowedOrigins = array_unique(array_merge([$hostOrigin, 'https://crm.coco-lacreche.com', 'http://localhost:4200', 'http://127.0.0.1:4200'], $envOrigins));
if ($origin !== '' && in_array($origin, $allowedOrigins, true)) {
    header("Access-Control-Allow-Origin: {$origin}");
    header('Vary: Origin');
    header('Access-Control-Allow-Credentials: true');
}
header('Access-Control-Allow-Methods: GET, POST, PATCH, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Role, X-Parent-Id');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

function jsonResponse(mixed $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function getJsonBody(): array
{
    $raw = file_get_contents('php://input');
    if (!$raw)
        return [];
    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : [];
}

function requireAuth(): array
{
    $user = Auth::extractUser();
    if (!$user) {
        jsonResponse(['error' => 'Authentification requise.'], 401);
    }
    return $user;
}

function requireAdmin(): array
{
    $user = requireAuth();
    if (($user['role'] ?? '') !== 'admin') {
        jsonResponse(['error' => 'Accès réservé à l’administration.'], 403);
    }
    return $user;
}

function requireVinia(): array
{
    $user = requireAdmin();
    if (strtolower((string) ($user['email'] ?? '')) !== 'viniasambe@gmail.com') {
        jsonResponse(['error' => 'Accès réservé à Vinia.'], 403);
    }
    return $user;
}

function makeId(string $prefix): string
{
    return $prefix . '-' . (int) (microtime(true) * 1000) . '-' . bin2hex(random_bytes(3));
}

function ensureMonthlyInvoicesGenerated(PDO $pdo, string $month): void
{
    $chk = $pdo->prepare('SELECT COUNT(*) FROM coco_invoices WHERE month = ?');
    $chk->execute([$month]);
    if ((int) $chk->fetchColumn() > 0) {
        return;
    }
    $students = $pdo->query('SELECT * FROM coco_students')->fetchAll();
    if (empty($students)) {
        return;
    }
    $classes = [];
    foreach ($pdo->query('SELECT * FROM coco_classes')->fetchAll() as $c) {
        $classes[$c['id']] = $c;
    }
    $seq = 0;
    foreach ($students as $s) {
        if (!empty($s['archived']))
            continue;
        $seq++;
        $items = [];
        $savedPeIds = !empty($s['payment_element_ids']) ? (json_decode((string) $s['payment_element_ids'], true) ?: []) : [];
        if (!empty($savedPeIds)) {
            $ph = implode(',', array_fill(0, count($savedPeIds), '?'));
            $peStmt = $pdo->prepare("SELECT label, price FROM coco_payment_elements WHERE id IN ({$ph}) ORDER BY sort_order ASC, label ASC");
            $peStmt->execute($savedPeIds);
            foreach ($peStmt->fetchAll() as $pe) {
                $items[] = ['label' => $pe['label'], 'amount' => (int) $pe['price']];
            }
        }
        if (empty($items)) {
            $cls = $classes[$s['class_id']] ?? null;
            $items = [['label' => 'Scolarité', 'amount' => $cls ? (int) $cls['monthly_tuition'] : 0]];
            if (!empty($s['canteen']) && $cls && (int) $cls['canteen_fee'] > 0) {
                $items[] = ['label' => 'Cantine', 'amount' => (int) $cls['canteen_fee']];
            }
        }
        $total = array_sum(array_column($items, 'amount'));
        $invId = makeId('inv');
        $invNum = 'FAC-' . str_replace('-', '', $month) . '-' . str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
        $pdo->prepare("INSERT IGNORE INTO coco_invoices (id, number, student_id, parent_id, class_id, month, due_date, items, total, status) VALUES (?,?,?,?,?,?,?,?,?,'Impayée')")
            ->execute([$invId, $invNum, $s['id'], $s['parent_id'], $s['class_id'], $month, "{$month}-10", json_encode($items, JSON_UNESCAPED_UNICODE), $total]);
    }
}

function ensureSchemaColumns(PDO $pdo): void
{
    $marker = dirname(__DIR__) . '/logs/.schema-v5';
    if (file_exists($marker)) {
        return;
    }
    $alters = [
        'ALTER TABLE coco_students ADD COLUMN archived TINYINT(1) NOT NULL DEFAULT 0',
        'ALTER TABLE coco_students ADD COLUMN payment_element_ids TEXT NULL',
        'ALTER TABLE coco_classes ADD COLUMN archived TINYINT(1) NOT NULL DEFAULT 0',
        "ALTER TABLE coco_teachers ADD COLUMN national_id VARCHAR(100) NOT NULL DEFAULT ''",
    ];
    foreach ($alters as $sql) {
        try {
            $pdo->exec($sql);
        } catch (\Throwable) {
        }
    }
    $logDir = dirname($marker);
    if (!is_dir($logDir)) {
        @mkdir($logDir, 0755, true);
    }
    @file_put_contents($marker, date('c'));
}

$method = $_SERVER['REQUEST_METHOD'];
$uri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$pdo = Database::get();
ensureSchemaColumns($pdo);

try {
    // --- HEALTH ---
    if ($method === 'GET' && $uri === '/api/health') {
        $dbOk = Database::ping();
        jsonResponse(['status' => $dbOk ? 'ok' : 'degraded', 'db' => $dbOk ? 'mariadb' : 'down']);
    }

    // --- CLIENT ERROR LOGS ---
    if ($method === 'POST' && $uri === '/api/client-logs') {
        $b = getJsonBody();
        $logDir = dirname(__DIR__) . '/logs';
        if (!is_dir($logDir)) {
            @mkdir($logDir, 0755, true);
        }
        $msg = substr((string) ($b['message'] ?? 'Unknown error'), 0, 500);
        $url = substr((string) ($b['url'] ?? ''), 0, 300);
        $stack = substr((string) ($b['stack'] ?? ''), 0, 1500);
        $line = sprintf("[%s] URL=%s | MSG=%s | STACK=%s\n", date('Y-m-d H:i:s'), $url, $msg, str_replace("\n", " \\n ", $stack));
        @file_put_contents($logDir . '/frontend-errors.log', $line, FILE_APPEND);
        jsonResponse(['ok' => true]);
    }

    // --- AUTH ---
    if ($method === 'POST' && $uri === '/api/auth/login') {
        $pdo->exec("INSERT IGNORE INTO coco_users (id, email, name, role, password_hash) VALUES ('usr-admin-viniasambe', 'viniasambe@gmail.com', 'Vinia', 'admin', '\$2y\$12\$68x3dPuUlXlu19oE8IGpqe8q8GmTOAuCV1SokeSSGIMLTc5ipcfBa')");
        $body = getJsonBody();
        $email = trim((string) ($body['email'] ?? ''));
        $password = (string) ($body['password'] ?? '');
        if ($email === '' || $password === '') {
            jsonResponse(['error' => 'E-mail et mot de passe obligatoires.'], 400);
        }
        $user = Store::findUserByEmail($email);
        if (!$user || !Auth::verifyPassword($password, $user['password_hash'])) {
            jsonResponse(['error' => 'Identifiants invalides.'], 401);
        }
        $token = Auth::signToken($user);
        Auth::setSessionCookie($token);
        jsonResponse([
            'token' => $token,
            'user' => [
                'id' => $user['id'],
                'email' => $user['email'],
                'name' => $user['name'],
                'role' => $user['role'],
            ],
        ]);
    }

    if ($method === 'POST' && $uri === '/api/auth/logout') {
        Auth::clearSessionCookie();
        jsonResponse(['ok' => true]);
    }

    if ($method === 'GET' && $uri === '/api/auth/me') {
        $user = requireAuth();
        jsonResponse(['user' => $user]);
    }

    // --- SCHOOL & BACKUP ---
    if ($method === 'GET' && $uri === '/api/school') {
        requireAuth();
        jsonResponse(Store::getSchool());
    }

    if ($method === 'PUT' && $uri === '/api/school') {
        requireVinia();
        $b = getJsonBody();
        $year = trim((string) ($b['schoolYear'] ?? $b['school_year'] ?? ''));
        if (!preg_match('/^\d{4}-\d{4}$/', $year)) {
            jsonResponse(['error' => 'Format d’année scolaire invalide (ex: 2026-2027).'], 400);
        }
        $pdo->prepare('UPDATE coco_school_meta SET school_year = ?, updated_at = NOW() WHERE id = 1')->execute([$year]);
        jsonResponse(Store::getSchool());
    }

    // --- ADMIN USERS ---
    if ($method === 'GET' && $uri === '/api/admin/users') {
        requireVinia();
        $rows = $pdo->query('SELECT id, email, name, role, created_at FROM coco_users ORDER BY created_at ASC')->fetchAll();
        jsonResponse(['items' => $rows]);
    }

    if ($method === 'POST' && $uri === '/api/admin/users') {
        requireVinia();
        $b = getJsonBody();
        $email = strtolower(trim((string) ($b['email'] ?? '')));
        $name = trim((string) ($b['name'] ?? 'Admin'));
        $password = (string) ($b['password'] ?? '');
        $role = ($b['role'] ?? 'admin') === 'parent' ? 'parent' : 'admin';
        if ($email === '' || strlen($password) < 6) {
            jsonResponse(['error' => 'E-mail et mot de passe (6 caractères min.) obligatoires.'], 400);
        }
        $chk = $pdo->prepare('SELECT id FROM coco_users WHERE LOWER(email) = LOWER(?) LIMIT 1');
        $chk->execute([$email]);
        if ($chk->fetch()) {
            jsonResponse(['error' => 'Un compte avec cet e-mail existe déjà.'], 409);
        }
        $id = makeId('usr');
        $hash = password_hash($password, PASSWORD_BCRYPT);
        $pdo->prepare('INSERT INTO coco_users (id, email, name, role, password_hash) VALUES (?,?,?,?,?)')
            ->execute([$id, $email, $name, $role, $hash]);
        jsonResponse(['id' => $id, 'email' => $email, 'name' => $name, 'role' => $role], 201);
    }

    if ($method === 'PATCH' && preg_match('#^/api/admin/users/([^/]+)$#', $uri, $m)) {
        requireVinia();
        $b = getJsonBody();
        $email = isset($b['email']) ? strtolower(trim((string) $b['email'])) : null;
        $name = isset($b['name']) ? trim((string) $b['name']) : null;
        $hash = !empty($b['password']) ? password_hash((string) $b['password'], PASSWORD_BCRYPT) : null;
        $pdo->prepare('UPDATE coco_users SET email = COALESCE(?, email), name = COALESCE(?, name), password_hash = COALESCE(?, password_hash) WHERE id = ?')
            ->execute([$email, $name, $hash, $m[1]]);
        jsonResponse(['ok' => true]);
    }

    if ($method === 'DELETE' && preg_match('#^/api/admin/users/([^/]+)$#', $uri, $m)) {
        $me = requireVinia();
        if ($me['id'] === $m[1]) {
            jsonResponse(['error' => 'Impossible de supprimer votre propre compte connecté.'], 400);
        }
        $pdo->prepare('DELETE FROM coco_users WHERE id = ?')->execute([$m[1]]);
        jsonResponse(['ok' => true]);
    }

    if ($method === 'GET' && $uri === '/api/admin/backup') {
        requireAdmin();
        jsonResponse(Store::getSnapshot());
    }

    // --- DASHBOARD ---
    if ($method === 'GET' && $uri === '/api/dashboard') {
        $me = requireAdmin();
        $reqMonth = trim((string) ($_GET['month'] ?? ''));
        $month = preg_match('/^\d{4}-\d{2}$/', $reqMonth) ? $reqMonth : Store::getCurrentMonth();
        if ($month === Store::getCurrentMonth()) {
            ensureMonthlyInvoicesGenerated($pdo, $month);
        }
        $snap = Store::getSnapshot();

        $monthInvoices = array_values(array_filter($snap['invoices'], fn($i) => $i['month'] === $month));
        $collected = array_sum(array_map(fn($i) => $i['status'] === 'Payée' ? (int) $i['total'] : 0, $monthInvoices));
        $unpaid = array_values(array_filter($monthInvoices, fn($i) => $i['status'] === 'Impayée'));
        $toRecover = array_sum(array_map(fn($i) => (int) $i['total'], $unpaid));

        $paidStudentIds = [];
        foreach ($monthInvoices as $inv) {
            if ($inv['status'] === 'Payée')
                $paidStudentIds[$inv['student_id']] = true;
        }

        $paidStudents = 0;
        $absentToday = 0;
        foreach ($snap['students'] as $s) {
            if (isset($paidStudentIds[$s['id']]))
                $paidStudents++;
            if (!$s['present_today'])
                $absentToday++;
        }

        $activeParents = count(array_filter($snap['parents'], fn($p) => $p['account_status'] === 'Actif'));
        $pendingInv = count(array_filter($snap['parents'], fn($p) => $p['account_status'] === 'Invitation envoyée'));

        $todayIso = Store::getTodayIso();
        $upcoming = array_slice(array_values(array_filter($snap['events'], fn($e) => $e['date'] >= $todayIso)), 0, 3);

        $classStats = [];
        foreach ($snap['classes'] as $cls) {
            $clsStudents = array_values(array_filter($snap['students'], fn($s) => $s['class_id'] === $cls['id']));
            $clsInv = array_values(array_filter($monthInvoices, fn($i) => $i['class_id'] === $cls['id']));
            $exp = array_sum(array_map(fn($i) => (int) $i['total'], $clsInv));
            $col = array_sum(array_map(fn($i) => $i['status'] === 'Payée' ? (int) $i['total'] : 0, $clsInv));
            $pres = count(array_filter($clsStudents, fn($s) => (bool) $s['present_today']));
            $cnt = count($clsStudents);

            $classStats[] = [
                'classId' => $cls['id'],
                'className' => $cls['name'],
                'level' => $cls['level'],
                'leadTeacher' => $cls['lead_teacher'],
                'studentCount' => $cnt,
                'paidCount' => count(array_filter($clsInv, fn($i) => $i['status'] === 'Payée')),
                'unpaidCount' => count(array_filter($clsInv, fn($i) => $i['status'] === 'Impayée')),
                'expectedAmount' => $exp,
                'collectedAmount' => $col,
                'remainingAmount' => $exp - $col,
                'collectionRate' => $exp > 0 ? (int) round(($col / $exp) * 100) : 0,
                'presentTodayCount' => $pres,
                'attendanceRate' => $cnt > 0 ? (int) round(($pres / $cnt) * 100) : 0,
            ];
        }

        jsonResponse([
            'director' => $me['name'] ?: ($snap['school']['director'] ?? 'Vinia'),
            'currentMonth' => $month,
            'availableMonths' => [$month],
            'stats' => [
                'totalStudents' => count($snap['students']),
                'paidStudents' => $paidStudents,
                'unpaidStudents' => count($snap['students']) - $paidStudents,
                'totalTeachers' => count($snap['teachers']),
                'totalParents' => count($snap['parents']),
                'activeParents' => $activeParents,
                'pendingInvitations' => $pendingInv,
                'collectedThisMonth' => $collected,
                'toRecover' => $toRecover,
            ],
            'classStats' => $classStats,
            'toProcess' => [
                ['id' => 'unpaid-invoices', 'count' => count($unpaid), 'variant' => count($unpaid) > 0 ? 'danger' : 'success', 'route' => '/facturation', 'queryParams' => ['unpaid' => '1']],
                ['id' => 'pending-invitations', 'count' => $pendingInv, 'variant' => $pendingInv > 0 ? 'warning' : 'success', 'route' => '/familles', 'queryParams' => ['status' => 'Invitation envoyée']],
                ['id' => 'absent-today', 'count' => $absentToday, 'variant' => 'neutral', 'route' => '/eleves', 'queryParams' => ['absent' => '1']],
            ],
            'upcomingEvents' => $upcoming,
        ]);
    }

    // --- STUDENTS ---
    if ($method === 'GET' && $uri === '/api/students/fuzzy-search') {
        requireAuth();
        $q = trim((string) ($_GET['q'] ?? ''));
        if ($q === '')
            jsonResponse([]);
        $like = '%' . $q . '%';
        $stmt = $pdo->prepare('SELECT * FROM coco_students WHERE first_name LIKE ? OR last_name LIKE ? OR matricule LIKE ? LIMIT 20');
        $stmt->execute([$like, $like, $like]);
        jsonResponse(array_map([Store::class, 'mapStudent'], $stmt->fetchAll()));
    }

    if ($method === 'GET' && $uri === '/api/students') {
        requireAdmin();
        $month = Store::getCurrentMonth();
        $sql = "SELECT s.*, c.name AS class_name, p.full_name AS parent_name,
                       (SELECT i.status FROM coco_invoices i WHERE i.student_id = s.id AND i.month = ? LIMIT 1) AS invoice_status
                FROM coco_students s
                LEFT JOIN coco_classes c ON c.id = s.class_id
                LEFT JOIN coco_parents p ON p.id = s.parent_id
                WHERE COALESCE(s.archived, 0) = 0
                ORDER BY s.last_name ASC, s.first_name ASC";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$month]);
        $rows = $stmt->fetchAll();
        $items = array_map(function ($r) {
            $s = Store::mapStudent($r);
            $s['fullName'] = trim(($s['firstName'] ?? '') . ' ' . ($s['lastName'] ?? ''));
            $s['className'] = $r['class_name'] ?? '';
            $s['parentName'] = $r['parent_name'] ?? '';
            $s['paymentStatus'] = $r['invoice_status'] ?? 'Impayée';
            return $s;
        }, $rows);

        $classIdFilter = trim((string) ($_GET['classId'] ?? ''));
        $qFilter = mb_strtolower(trim((string) ($_GET['q'] ?? '')));
        $payFilter = trim((string) ($_GET['paymentStatus'] ?? ''));
        $absentFilter = trim((string) ($_GET['absent'] ?? ''));

        $filtered = array_values(array_filter($items, function ($s) use ($classIdFilter, $qFilter, $payFilter, $absentFilter) {
            if ($classIdFilter !== '' && $s['classId'] !== $classIdFilter)
                return false;
            if ($payFilter !== '' && $s['paymentStatus'] !== $payFilter)
                return false;
            if ($absentFilter === '1' && $s['presentToday'])
                return false;
            if ($qFilter !== '') {
                $hay = mb_strtolower($s['fullName'] . ' ' . $s['matricule'] . ' ' . $s['parentName'] . ' ' . $s['className']);
                if (!str_contains($hay, $qFilter))
                    return false;
            }
            return true;
        }));

        $totalClasses = (int) $pdo->query('SELECT COUNT(*) FROM coco_classes WHERE COALESCE(archived, 0) = 0')->fetchColumn();
        $avgRate = count($items) > 0 ? (int) round(array_sum(array_column($items, 'monthlyAttendanceRate')) / count($items)) : 100;
        jsonResponse([
            'stats' => [
                'totalStudents' => count($items),
                'totalClasses' => $totalClasses,
                'monthlyAttendanceRate' => $avgRate,
            ],
            'items' => $filtered,
        ]);
    }

    if ($method === 'POST' && $uri === '/api/students') {
        requireAdmin();
        $b = getJsonBody();
        $classId = (string) ($b['classId'] ?? '');
        $clsStmt = $pdo->prepare('SELECT * FROM coco_classes WHERE id = ?');
        $clsStmt->execute([$classId]);
        $cls = $clsStmt->fetch();
        if (!$cls)
            jsonResponse(['error' => 'Classe invalide.'], 400);

        $pdo->beginTransaction();
        try {
            $parentId = $b['parentId'] ?? null;
            if ($parentId) {
                $pCheck = $pdo->prepare('SELECT id FROM coco_parents WHERE id = ?');
                $pCheck->execute([$parentId]);
                if (!$pCheck->fetch()) {
                    $pdo->rollBack();
                    jsonResponse(['error' => 'Responsable légal introuvable.'], 400);
                }
            } else {
                $np = $b['parent'] ?? $b['newParentData'] ?? $b['newParent'] ?? $b;
                $parentId = makeId('par');
                $pdo->prepare("INSERT INTO coco_parents (id, full_name, relationship, phone, email, address, account_status, last_invited_at) VALUES (?,?,?,?,?,?, 'Invitation envoyée', NOW())")
                    ->execute([$parentId, $np['fullName'] ?? 'Parent', $np['relationship'] ?? 'Parent', $np['phone'] ?? '', $np['email'] ?? '', $np['address'] ?? 'Dakar']);
            }

            $year = date('Y');
            $matStmt = $pdo->prepare("SELECT COALESCE(MAX(CAST(SUBSTRING_INDEX(matricule, '-', -1) AS UNSIGNED)), 0) FROM coco_students WHERE matricule LIKE ?");
            $matStmt->execute(["COCO-{$year}-%"]);
            $nextMat = (int) $matStmt->fetchColumn() + 1;
            $stuId = makeId('stu');
            $matricule = "COCO-{$year}-" . str_pad((string) $nextMat, 4, '0', STR_PAD_LEFT);
            $schoolYear = (string) ($b['schoolYear'] ?? Store::getCurrentSchoolYear());
            $enrollmentType = ($b['enrollmentType'] ?? '') === 'reinscription' ? 'reinscription' : 'inscription';

            $pdo->prepare("INSERT INTO coco_students (id, matricule, first_name, last_name, gender, birth_date, birth_place, class_id, parent_id, school_year, enrollment_type, canteen, address, doctor_info, blood_group, dietary_regime, present_today, monthly_attendance_rate, documents) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,1,100,?)")
                ->execute([
                    $stuId,
                    $matricule,
                    $b['firstName'] ?? '',
                    $b['lastName'] ?? '',
                    $b['gender'] ?? 'F',
                    $b['birthDate'] ?? '',
                    $b['birthPlace'] ?? '',
                    $classId,
                    $parentId,
                    $schoolYear,
                    $enrollmentType,
                    !empty($b['canteen']) ? 1 : 0,
                    $b['address'] ?? '',
                    $b['doctorInfo'] ?? '',
                    $b['bloodGroup'] ?? '',
                    $b['dietaryRegime'] ?? '',
                    json_encode($b['documents'] ?? [])
                ]);

            $month = Store::getCurrentMonth();
            $invId = makeId('inv');
            $seqStmt = $pdo->prepare("SELECT COALESCE(MAX(CAST(SUBSTRING_INDEX(number, '-', -1) AS UNSIGNED)), 0) FROM coco_invoices WHERE month = ?");
            $seqStmt->execute([$month]);
            $invSeq = (int) $seqStmt->fetchColumn() + 1;
            $invNum = 'FAC-' . str_replace('-', '', $month) . '-' . str_pad((string) $invSeq, 4, '0', STR_PAD_LEFT);

            $selectedPeIds = is_array($b['paymentElementIds'] ?? null) ? array_values(array_filter(array_map('strval', $b['paymentElementIds']))) : [];
            $items = [];
            if (!empty($selectedPeIds)) {
                $ph = implode(',', array_fill(0, count($selectedPeIds), '?'));
                $peStmt = $pdo->prepare("SELECT label, price FROM coco_payment_elements WHERE id IN ({$ph}) ORDER BY sort_order ASC, label ASC");
                $peStmt->execute($selectedPeIds);
                foreach ($peStmt->fetchAll() as $pe) {
                    $items[] = ['label' => $pe['label'], 'amount' => (int) $pe['price']];
                }
            }
            if (empty($items)) {
                $items = [['label' => 'Scolarité', 'amount' => (int) $cls['monthly_tuition']]];
                if (!empty($b['canteen']) && (int) $cls['canteen_fee'] > 0) {
                    $items[] = ['label' => 'Cantine', 'amount' => (int) $cls['canteen_fee']];
                }
            }
            $total = array_sum(array_column($items, 'amount'));
            $pdo->prepare("INSERT INTO coco_invoices (id, number, student_id, parent_id, class_id, month, due_date, items, total, status) VALUES (?,?,?,?,?,?,?,?,?,'Impayée')")
                ->execute([$invId, $invNum, $stuId, $parentId, $classId, $month, "{$month}-10", json_encode($items, JSON_UNESCAPED_UNICODE), $total]);

            $pdo->commit();
            $stuRow = $pdo->prepare('SELECT * FROM coco_students WHERE id = ?');
            $stuRow->execute([$stuId]);
            $mappedStudent = Store::mapStudent($stuRow->fetch());
            jsonResponse(array_merge($mappedStudent, ['student' => $mappedStudent]), 201);
        } catch (Throwable $e) {
            if ($pdo->inTransaction())
                $pdo->rollBack();
            throw $e;
        }
    }

    if ($method === 'POST' && $uri === '/api/students/attendance/reset-all') {
        requireAdmin();
        $b = getJsonBody();
        $classId = trim((string) ($b['classId'] ?? ''));
        $today = Store::getTodayIso();
        $pdo->beginTransaction();
        if ($classId !== '') {
            $pdo->prepare('DELETE a FROM coco_student_absences a INNER JOIN coco_students s ON s.id = a.student_id WHERE a.absence_date = ? AND s.class_id = ?')
                ->execute([$today, $classId]);
            $pdo->prepare('UPDATE coco_students SET present_today = 1 WHERE present_today = 0 AND class_id = ?')
                ->execute([$classId]);
        } else {
            $pdo->prepare('DELETE FROM coco_student_absences WHERE absence_date = ?')->execute([$today]);
            $pdo->exec('UPDATE coco_students SET present_today = 1 WHERE present_today = 0');
        }
        $pdo->commit();
        jsonResponse(['ok' => true]);
    }

    if ($method === 'GET' && preg_match('#^/api/students/([^/]+)/attendance$#', $uri, $m)) {
        requireAuth();
        $curMonth = Store::getCurrentMonth();
        $reqMonth = trim((string) ($_GET['month'] ?? ''));
        $month = preg_match('/^\d{4}-\d{2}$/', $reqMonth) ? $reqMonth : $curMonth;
        $stmt = $pdo->prepare('SELECT absence_date FROM coco_student_absences WHERE student_id = ? AND absence_date LIKE ? ORDER BY absence_date ASC');
        $stmt->execute([$m[1], "{$month}-%"]);
        $dates = $stmt->fetchAll(PDO::FETCH_COLUMN);
        $mStmt = $pdo->prepare('SELECT DISTINCT SUBSTRING(absence_date, 1, 7) FROM coco_student_absences WHERE student_id = ? ORDER BY 1 DESC');
        $mStmt->execute([$m[1]]);
        $availMonths = array_values(array_unique(array_merge([$curMonth, $month], $mStmt->fetchAll(PDO::FETCH_COLUMN))));
        rsort($availMonths);
        jsonResponse([
            'studentId' => $m[1],
            'month' => $month,
            'todayIso' => Store::getTodayIso(),
            'availableMonths' => $availMonths,
            'absences' => $dates,
            'absentDates' => $dates,
        ]);
    }

    if ($method === 'PATCH' && preg_match('#^/api/students/([^/]+)/attendance$#', $uri, $m)) {
        requireAdmin();
        $b = getJsonBody();
        $isPresent = (bool) ($b['presentToday'] ?? true);
        $today = Store::getTodayIso();
        $targetDate = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($b['date'] ?? '')) ? $b['date'] : $today;

        $pdo->beginTransaction();
        $chk = $pdo->prepare('SELECT id FROM coco_students WHERE id = ?');
        $chk->execute([$m[1]]);
        if (!$chk->fetch()) {
            $pdo->rollBack();
            jsonResponse(['error' => 'Élève introuvable.'], 404);
        }
        if ($isPresent) {
            $pdo->prepare('DELETE FROM coco_student_absences WHERE student_id = ? AND absence_date = ?')->execute([$m[1], $targetDate]);
        } else {
            $pdo->prepare('INSERT IGNORE INTO coco_student_absences (student_id, absence_date) VALUES (?, ?)')->execute([$m[1], $targetDate]);
        }
        $curMonth = substr($today, 0, 7);
        $daysInMonth = (int) date('t', strtotime("{$curMonth}-01"));
        $absStmt = $pdo->prepare('SELECT COUNT(*) FROM coco_student_absences WHERE student_id = ? AND absence_date LIKE ?');
        $absStmt->execute([$m[1], "{$curMonth}-%"]);
        $absCount = (int) $absStmt->fetchColumn();
        $rate = max(0, (int) round((($daysInMonth - $absCount) / $daysInMonth) * 100));

        if ($targetDate === $today) {
            $pdo->prepare('UPDATE coco_students SET present_today = ?, monthly_attendance_rate = ? WHERE id = ?')->execute([$isPresent ? 1 : 0, $rate, $m[1]]);
        } else {
            $pdo->prepare('UPDATE coco_students SET monthly_attendance_rate = ? WHERE id = ?')->execute([$rate, $m[1]]);
        }
        $pdo->commit();

        $s = $pdo->prepare('SELECT * FROM coco_students WHERE id = ?');
        $s->execute([$m[1]]);
        $absDatesStmt = $pdo->prepare('SELECT absence_date FROM coco_student_absences WHERE student_id = ? AND absence_date LIKE ? ORDER BY absence_date ASC');
        $absDatesStmt->execute([$m[1], "{$curMonth}-%"]);
        jsonResponse([
            'student' => Store::mapStudent($s->fetch()),
            'absentDates' => $absDatesStmt->fetchAll(PDO::FETCH_COLUMN),
        ]);
    }

    if ($method === 'DELETE' && preg_match('#^/api/students/([^/]+)$#', $uri, $m)) {
        requireVinia();
        $pdo->prepare('DELETE FROM coco_students WHERE id = ?')->execute([$m[1]]);
        jsonResponse(['ok' => true]);
    }

    if ($method === 'POST' && preg_match('#^/api/students/([^/]+)/archive$#', $uri, $m)) {
        requireAdmin();
        $b = getJsonBody();
        $archived = isset($b['archived']) ? (!empty($b['archived']) ? 1 : 0) : 1;
        $pdo->prepare('UPDATE coco_students SET archived = ? WHERE id = ?')->execute([$archived, $m[1]]);
        jsonResponse(['ok' => true, 'archived' => (bool) $archived]);
    }

    if ($method === 'POST' && preg_match('#^/api/classes/([^/]+)/archive$#', $uri, $m)) {
        requireAdmin();
        $b = getJsonBody();
        $archived = isset($b['archived']) ? (!empty($b['archived']) ? 1 : 0) : 1;
        $pdo->beginTransaction();
        $pdo->prepare('UPDATE coco_classes SET archived = ? WHERE id = ?')->execute([$archived, $m[1]]);
        $pdo->prepare('UPDATE coco_students SET archived = ? WHERE class_id = ?')->execute([$archived, $m[1]]);
        $pdo->commit();
        jsonResponse(['ok' => true, 'archived' => (bool) $archived]);
    }

    if ($method === 'GET' && preg_match('#^/api/students/([^/]+)$#', $uri, $m)) {
        requireAuth();
        $stmt = $pdo->prepare('SELECT * FROM coco_students WHERE id = ?');
        $stmt->execute([$m[1]]);
        $row = $stmt->fetch();
        if (!$row)
            jsonResponse(['error' => 'Élève introuvable.'], 404);

        $stu = Store::mapStudent($row);
        $stu['fullName'] = trim(($stu['firstName'] ?? '') . ' ' . ($stu['lastName'] ?? ''));

        $pStmt = $pdo->prepare('SELECT * FROM coco_parents WHERE id = ?');
        $pStmt->execute([$stu['parentId']]);
        $pRow = $pStmt->fetch();
        $parent = $pRow ? Store::mapParent($pRow) : null;

        $cStmt = $pdo->prepare('SELECT * FROM coco_classes WHERE id = ?');
        $cStmt->execute([$stu['classId']]);
        $cRow = $cStmt->fetch();
        $classInfo = $cRow ? Store::mapClass($cRow) : null;

        $iStmt = $pdo->prepare('SELECT * FROM coco_invoices WHERE student_id = ? ORDER BY month DESC');
        $iStmt->execute([$stu['id']]);
        $invoices = array_map([Store::class, 'mapInvoice'], $iStmt->fetchAll());

        $stu['className'] = $classInfo['name'] ?? '';
        $stu['parentName'] = $parent['fullName'] ?? '';
        $stu['parentPhone'] = $parent['phone'] ?? '';
        $stu['parentEmail'] = $parent['email'] ?? '';
        $curMonth = Store::getCurrentMonth();
        $curInv = array_values(array_filter($invoices, fn($i) => $i['month'] === $curMonth));
        $stu['paymentStatus'] = $curInv[0]['status'] ?? 'Impayée';
        $curInvTotal = array_sum(array_column($curInv, 'total'));
        $stu['monthlyTuition'] = $classInfo['monthlyTuition'] ?? 0;
        $stu['canteenFee'] = !empty($stu['canteen']) ? ($classInfo['canteenFee'] ?? 0) : 0;
        $stu['monthlyTotal'] = $curInvTotal > 0 ? $curInvTotal : ($stu['monthlyTuition'] + $stu['canteenFee']);

        $siblings = [];
        if (!empty($stu['parentId'])) {
            $sibStmt = $pdo->prepare('SELECT s.*, c.name AS class_name FROM coco_students s LEFT JOIN coco_classes c ON c.id = s.class_id WHERE s.parent_id = ? AND s.id != ? AND COALESCE(s.archived, 0) = 0 ORDER BY s.first_name ASC');
            $sibStmt->execute([$stu['parentId'], $stu['id']]);
            $siblings = array_map(function ($sr) {
                $sib = Store::mapStudent($sr);
                $sib['fullName'] = trim(($sib['firstName'] ?? '') . ' ' . ($sib['lastName'] ?? ''));
                $sib['className'] = $sr['class_name'] ?? '';
                return $sib;
            }, $sibStmt->fetchAll());
        }

        jsonResponse([
            'student' => $stu,
            'parent' => $parent,
            'classInfo' => $classInfo,
            'invoices' => $invoices,
            'siblings' => $siblings,
        ]);
    }

    if ($method === 'PATCH' && preg_match('#^/api/students/([^/]+)$#', $uri, $m)) {
        requireAdmin();
        $b = getJsonBody();
        $pdo->prepare('UPDATE coco_students SET
            first_name = COALESCE(?, first_name),
            last_name = COALESCE(?, last_name),
            gender = COALESCE(?, gender),
            birth_date = COALESCE(?, birth_date),
            birth_place = COALESCE(?, birth_place),
            class_id = COALESCE(?, class_id),
            school_year = COALESCE(?, school_year),
            canteen = COALESCE(?, canteen),
            address = COALESCE(?, address),
            doctor_info = COALESCE(?, doctor_info),
            blood_group = COALESCE(?, blood_group),
            dietary_regime = COALESCE(?, dietary_regime)
            WHERE id = ?')
            ->execute([
                $b['firstName'] ?? null,
                $b['lastName'] ?? null,
                $b['gender'] ?? null,
                $b['birthDate'] ?? null,
                $b['birthPlace'] ?? null,
                $b['classId'] ?? null,
                $b['schoolYear'] ?? null,
                isset($b['canteen']) ? (!empty($b['canteen']) ? 1 : 0) : null,
                $b['address'] ?? null,
                $b['doctorInfo'] ?? null,
                $b['bloodGroup'] ?? null,
                $b['dietaryRegime'] ?? null,
                $m[1]
            ]);
        $r = $pdo->prepare('SELECT * FROM coco_students WHERE id = ?');
        $r->execute([$m[1]]);
        $row = $r->fetch();
        if (!$row)
            jsonResponse(['error' => 'Élève introuvable.'], 404);
        jsonResponse(Store::mapStudent($row));
    }

    if ($method === 'POST' && preg_match('#^/api/students/([^/]+)/invoices$#', $uri, $m)) {
        requireAdmin();
        $b = getJsonBody();
        $elementIds = is_array($b['paymentElementIds'] ?? null) ? array_values(array_filter(array_map('strval', $b['paymentElementIds']))) : [];
        if (empty($elementIds)) {
            jsonResponse(['error' => 'Sélectionnez au moins un élément à facturer.'], 400);
        }
        $sStmt = $pdo->prepare('SELECT * FROM coco_students WHERE id = ?');
        $sStmt->execute([$m[1]]);
        $stu = $sStmt->fetch();
        if (!$stu) {
            jsonResponse(['error' => 'Élève introuvable.'], 404);
        }

        $placeholders = implode(',', array_fill(0, count($elementIds), '?'));
        $peStmt = $pdo->prepare("SELECT * FROM coco_payment_elements WHERE id IN ({$placeholders}) ORDER BY sort_order ASC, label ASC");
        $peStmt->execute($elementIds);
        $elements = $peStmt->fetchAll();
        if (empty($elements)) {
            jsonResponse(['error' => 'Éléments de paiement introuvables.'], 400);
        }

        $items = array_map(fn($el) => ['label' => $el['label'], 'amount' => (int) $el['price']], $elements);
        $total = array_sum(array_column($items, 'amount'));
        $month = preg_match('/^\d{4}-\d{2}$/', (string) ($b['month'] ?? '')) ? $b['month'] : Store::getCurrentMonth();

        $seqStmt = $pdo->prepare("SELECT COALESCE(MAX(CAST(SUBSTRING_INDEX(number, '-', -1) AS UNSIGNED)), 0) FROM coco_invoices WHERE month = ?");
        $seqStmt->execute([$month]);
        $invSeq = (int) $seqStmt->fetchColumn() + 1;
        $invId = makeId('inv');
        $invNum = 'FAC-' . str_replace('-', '', $month) . '-' . str_pad((string) $invSeq, 4, '0', STR_PAD_LEFT);

        $pdo->prepare("INSERT INTO coco_invoices (id, number, student_id, parent_id, class_id, month, due_date, items, total, status) VALUES (?,?,?,?,?,?,?,?,?,'Impayée')")
            ->execute([$invId, $invNum, $stu['id'], $stu['parent_id'], $stu['class_id'], $month, "{$month}-10", json_encode($items, JSON_UNESCAPED_UNICODE), $total]);

        $pdo->prepare('UPDATE coco_students SET payment_element_ids = ? WHERE id = ?')
            ->execute([json_encode($elementIds), $stu['id']]);

        $r = $pdo->prepare('SELECT * FROM coco_invoices WHERE id = ?');
        $r->execute([$invId]);
        jsonResponse(Store::mapInvoice($r->fetch()), 201);
    }

    // --- PARENTS ---
    if ($method === 'GET' && $uri === '/api/parents/match') {
        requireAdmin();
        $phone = trim((string) ($_GET['phone'] ?? ''));
        $email = strtolower(trim((string) ($_GET['email'] ?? '')));
        $q = trim((string) ($_GET['q'] ?? ''));
        $phoneDigits = preg_replace('/\D+/', '', $phone) ?: '';

        if ($phoneDigits === '' && $email === '' && $q === '') {
            jsonResponse(['match' => null]);
        }

        $match = null;
        if ($email !== '') {
            $stmt = $pdo->prepare('SELECT * FROM coco_parents WHERE LOWER(email) = ? LIMIT 1');
            $stmt->execute([$email]);
            $row = $stmt->fetch();
            if ($row) {
                $match = Store::mapParent($row);
            }
        }
        if (!$match && strlen($phoneDigits) >= 7) {
            $suffix = substr($phoneDigits, -9);
            $all = $pdo->query('SELECT * FROM coco_parents')->fetchAll();
            foreach ($all as $row) {
                $rowDigits = preg_replace('/\D+/', '', (string) ($row['phone'] ?? '')) ?: '';
                if ($rowDigits !== '' && (str_contains($rowDigits, $suffix) || str_contains($phoneDigits, $rowDigits))) {
                    $match = Store::mapParent($row);
                    break;
                }
            }
        }
        if (!$match && $q !== '') {
            $like = '%' . $q . '%';
            $stmt = $pdo->prepare('SELECT * FROM coco_parents WHERE full_name LIKE ? OR phone LIKE ? OR email LIKE ? LIMIT 1');
            $stmt->execute([$like, $like, $like]);
            $row = $stmt->fetch();
            if ($row) {
                $match = Store::mapParent($row);
            }
        }

        jsonResponse(['match' => $match]);
    }

    if ($method === 'GET' && $uri === '/api/parents') {
        requireAdmin();
        $rows = $pdo->query('SELECT * FROM coco_parents ORDER BY full_name ASC')->fetchAll();
        $stuRows = $pdo->query('SELECT s.id, s.parent_id, s.first_name, s.last_name, s.matricule, c.name AS class_name FROM coco_students s LEFT JOIN coco_classes c ON c.id = s.class_id WHERE COALESCE(s.archived, 0) = 0 ORDER BY s.last_name ASC, s.first_name ASC')->fetchAll();
        $childrenByParent = [];
        foreach ($stuRows as $sr) {
            $pid = $sr['parent_id'] ?? '';
            if ($pid === '')
                continue;
            $childrenByParent[$pid][] = [
                'id' => $sr['id'],
                'fullName' => trim(($sr['first_name'] ?? '') . ' ' . ($sr['last_name'] ?? '')),
                'matricule' => $sr['matricule'],
                'className' => $sr['class_name'] ?? '',
            ];
        }
        $items = array_map(function ($r) use ($childrenByParent) {
            $p = Store::mapParent($r);
            $p['children'] = $childrenByParent[$p['id']] ?? [];
            return $p;
        }, $rows);
        $active = count(array_filter($items, fn($p) => $p['accountStatus'] === 'Actif'));
        $pending = count(array_filter($items, fn($p) => $p['accountStatus'] === 'Invitation envoyée'));

        $qFilter = mb_strtolower(trim((string) ($_GET['q'] ?? '')));
        $statusFilter = trim((string) ($_GET['status'] ?? ''));

        $filtered = array_values(array_filter($items, function ($p) use ($qFilter, $statusFilter) {
            if ($statusFilter !== '' && $p['accountStatus'] !== $statusFilter) {
                return false;
            }
            if ($qFilter !== '') {
                $childrenHay = implode(' ', array_map(
                    fn($c) => ($c['fullName'] ?? '') . ' ' . ($c['matricule'] ?? '') . ' ' . ($c['className'] ?? ''),
                    $p['children'] ?? []
                ));
                $hay = mb_strtolower(
                    ($p['fullName'] ?? '') . ' ' .
                    ($p['phone'] ?? '') . ' ' .
                    ($p['email'] ?? '') . ' ' .
                    ($p['address'] ?? '') . ' ' .
                    $childrenHay
                );
                if (!str_contains($hay, $qFilter)) {
                    return false;
                }
            }
            return true;
        }));

        jsonResponse([
            'stats' => [
                'totalParents' => count($items),
                'activeAccounts' => $active,
                'pendingInvitations' => $pending,
            ],
            'items' => $filtered,
        ]);
    }

    if ($method === 'POST' && $uri === '/api/parents/invite') {
        requireAdmin();
        $b = getJsonBody();
        $id = makeId('par');
        $pdo->prepare("INSERT INTO coco_parents (id, full_name, relationship, phone, email, address, account_status, last_invited_at) VALUES (?,?,?,?,?,?, 'Invitation envoyée', NOW())")
            ->execute([$id, $b['fullName'] ?? '', $b['relationship'] ?? 'Parent', $b['phone'] ?? '', $b['email'] ?? '', $b['address'] ?? 'Dakar']);
        if (!empty($b['studentId'])) {
            $pdo->prepare('UPDATE coco_students SET parent_id = ? WHERE id = ?')->execute([$id, (string) $b['studentId']]);
        }
        $r = $pdo->prepare('SELECT * FROM coco_parents WHERE id = ?');
        $r->execute([$id]);
        $mappedParent = Store::mapParent($r->fetch());
        jsonResponse(array_merge($mappedParent, ['parent' => $mappedParent]), 201);
    }

    if ($method === 'PATCH' && preg_match('#^/api/parents/([^/]+)$#', $uri, $m)) {
        requireAdmin();
        $b = getJsonBody();
        $pdo->prepare('UPDATE coco_parents SET full_name = COALESCE(?, full_name), relationship = COALESCE(?, relationship), phone = COALESCE(?, phone), email = COALESCE(?, email), address = COALESCE(?, address) WHERE id = ?')
            ->execute([$b['fullName'] ?? null, $b['relationship'] ?? null, $b['phone'] ?? null, $b['email'] ?? null, $b['address'] ?? null, $m[1]]);
        $r = $pdo->prepare('SELECT * FROM coco_parents WHERE id = ?');
        $r->execute([$m[1]]);
        $row = $r->fetch();
        if (!$row)
            jsonResponse(['error' => 'Parent introuvable.'], 404);
        $mappedParent = Store::mapParent($row);
        jsonResponse(array_merge($mappedParent, ['parent' => $mappedParent]));
    }

    if ($method === 'POST' && preg_match('#^/api/parents/([^/]+)/resend-invite$#', $uri, $m)) {
        requireAdmin();
        $pdo->prepare("UPDATE coco_parents SET last_invited_at = NOW(), account_status = IF(account_status = 'Actif', 'Actif', 'Invitation envoyée') WHERE id = ?")->execute([$m[1]]);
        $r = $pdo->prepare('SELECT * FROM coco_parents WHERE id = ?');
        $r->execute([$m[1]]);
        $row = $r->fetch();
        if (!$row)
            jsonResponse(['error' => 'Parent introuvable.'], 404);
        $mappedParent = Store::mapParent($row);
        jsonResponse(array_merge($mappedParent, [
            'parent' => $mappedParent,
            'message' => 'Invitation renvoyée à ' . $mappedParent['fullName'] . '.',
        ]));
    }

    if ($method === 'GET' && $uri === '/api/parent-portal/me') {
        $user = requireAuth();
        $previewParentId = trim((string) ($_SERVER['HTTP_X_PARENT_ID'] ?? ''));
        $parentRow = null;
        if (($user['role'] ?? '') === 'admin' && $previewParentId !== '') {
            $pStmt = $pdo->prepare('SELECT * FROM coco_parents WHERE id = ? LIMIT 1');
            $pStmt->execute([$previewParentId]);
            $parentRow = $pStmt->fetch() ?: null;
        } else {
            $pStmt = $pdo->prepare('SELECT * FROM coco_parents WHERE LOWER(email) = LOWER(?) LIMIT 1');
            $pStmt->execute([(string) ($user['email'] ?? '')]);
            $parentRow = $pStmt->fetch() ?: null;
        }
        if (!$parentRow) {
            jsonResponse([
                'user' => $user,
                'parent' => ['id' => '', 'fullName' => $user['name'] ?? '', 'phone' => '', 'email' => $user['email'] ?? ''],
                'children' => [],
                'invoices' => [],
            ]);
        }
        $parent = Store::mapParent($parentRow);
        $curMonth = Store::getCurrentMonth();
        $sStmt = $pdo->prepare("SELECT s.*, c.name AS class_name,
                                       (SELECT i.status FROM coco_invoices i WHERE i.student_id = s.id AND i.month = ? LIMIT 1) AS invoice_status
                                FROM coco_students s
                                LEFT JOIN coco_classes c ON c.id = s.class_id
                                WHERE s.parent_id = ? AND COALESCE(s.archived, 0) = 0
                                ORDER BY s.first_name ASC");
        $sStmt->execute([$curMonth, $parent['id']]);
        $children = array_map(function ($r) {
            $s = Store::mapStudent($r);
            $s['fullName'] = trim(($s['firstName'] ?? '') . ' ' . ($s['lastName'] ?? ''));
            $s['className'] = $r['class_name'] ?? '';
            $s['paymentStatus'] = $r['invoice_status'] ?? 'Impayée';
            return $s;
        }, $sStmt->fetchAll());

        $iStmt = $pdo->prepare('SELECT i.* FROM coco_invoices i INNER JOIN coco_students s ON s.id = i.student_id WHERE (i.parent_id = ? OR s.parent_id = ?) AND COALESCE(s.archived, 0) = 0 ORDER BY i.month DESC, i.created_at DESC');
        $iStmt->execute([$parent['id'], $parent['id']]);
        $invoices = array_map([Store::class, 'mapInvoice'], $iStmt->fetchAll());

        jsonResponse([
            'user' => $user,
            'parent' => $parent,
            'children' => $children,
            'invoices' => $invoices,
        ]);
    }

    // --- CLASSES ---
    if ($method === 'GET' && $uri === '/api/classes') {
        requireAdmin();
        $rows = $pdo->query('SELECT * FROM coco_classes WHERE COALESCE(archived, 0) = 0 ORDER BY name ASC')->fetchAll();
        $items = array_map([Store::class, 'mapClass'], $rows);
        $totalStudents = (int) $pdo->query('SELECT COUNT(*) FROM coco_students WHERE COALESCE(archived, 0) = 0')->fetchColumn();
        $totalUnpaid = (int) $pdo->query("SELECT COUNT(*) FROM coco_invoices i INNER JOIN coco_students s ON s.id = i.student_id WHERE i.status = 'Impayée' AND COALESCE(s.archived, 0) = 0")->fetchColumn();
        jsonResponse([
            'stats' => [
                'totalClasses' => count($items),
                'totalStudents' => $totalStudents,
                'totalUnpaid' => $totalUnpaid,
            ],
            'items' => $items,
        ]);
    }

    if ($method === 'POST' && $uri === '/api/classes') {
        requireAdmin();
        $b = getJsonBody();
        $id = makeId('cls');
        $pdo->prepare('INSERT INTO coco_classes (id, name, level, room, lead_teacher, monthly_tuition, canteen_fee) VALUES (?,?,?,?,?,?,?)')
            ->execute([$id, $b['name'] ?? '', $b['level'] ?? '', $b['room'] ?? '', $b['leadTeacher'] ?? '', (int) ($b['monthlyTuition'] ?? 0), (int) ($b['canteenFee'] ?? 0)]);
        $r = $pdo->prepare('SELECT * FROM coco_classes WHERE id = ?');
        $r->execute([$id]);
        $mappedClass = Store::mapClass($r->fetch());
        jsonResponse(array_merge($mappedClass, ['class' => $mappedClass]), 201);
    }

    if ($method === 'GET' && preg_match('#^/api/classes/([^/]+)$#', $uri, $m)) {
        requireAdmin();
        $stmt = $pdo->prepare('SELECT * FROM coco_classes WHERE id = ?');
        $stmt->execute([$m[1]]);
        $row = $stmt->fetch();
        if (!$row)
            jsonResponse(['error' => 'Classe introuvable.'], 404);
        $cls = Store::mapClass($row);
        $sStmt = $pdo->prepare('SELECT * FROM coco_students WHERE class_id = ? AND COALESCE(archived, 0) = 0 ORDER BY last_name ASC, first_name ASC');
        $sStmt->execute([$m[1]]);
        $students = array_map(function ($r) use ($cls) {
            $s = Store::mapStudent($r);
            $s['fullName'] = trim(($s['firstName'] ?? '') . ' ' . ($s['lastName'] ?? ''));
            $s['className'] = $cls['name'];
            return $s;
        }, $sStmt->fetchAll());
        $cls['students'] = $students;
        $cls['studentCount'] = count($students);
        jsonResponse($cls);
    }

    if ($method === 'PATCH' && preg_match('#^/api/classes/([^/]+)$#', $uri, $m)) {
        requireAdmin();
        $b = getJsonBody();
        $pdo->prepare('UPDATE coco_classes SET name = COALESCE(?, name), level = COALESCE(?, level), room = COALESCE(?, room), lead_teacher = COALESCE(?, lead_teacher), monthly_tuition = COALESCE(?, monthly_tuition), canteen_fee = COALESCE(?, canteen_fee) WHERE id = ?')
            ->execute([$b['name'] ?? null, $b['level'] ?? null, $b['room'] ?? null, $b['leadTeacher'] ?? null, isset($b['monthlyTuition']) ? (int) $b['monthlyTuition'] : null, isset($b['canteenFee']) ? (int) $b['canteenFee'] : null, $m[1]]);
        $r = $pdo->prepare('SELECT * FROM coco_classes WHERE id = ?');
        $r->execute([$m[1]]);
        $row = $r->fetch();
        if (!$row)
            jsonResponse(['error' => 'Classe introuvable.'], 404);
        $mappedClass = Store::mapClass($row);
        jsonResponse(array_merge($mappedClass, ['class' => $mappedClass]));
    }

    if ($method === 'DELETE' && preg_match('#^/api/classes/([^/]+)$#', $uri, $m)) {
        requireAdmin();
        $pdo->prepare('DELETE FROM coco_classes WHERE id = ?')->execute([$m[1]]);
        jsonResponse(['ok' => true, 'message' => 'Classe supprimée.']);
    }

    // --- TEACHERS ---
    if ($method === 'GET' && $uri === '/api/teachers') {
        requireAdmin();
        $rows = $pdo->query('SELECT * FROM coco_teachers ORDER BY full_name ASC')->fetchAll();
        $clsRows = $pdo->query('SELECT id, name, lead_teacher FROM coco_classes WHERE COALESCE(archived, 0) = 0 ORDER BY name ASC')->fetchAll();
        $classesByTeacher = [];
        $leadClassIdByTeacher = [];
        $assignedClassesCount = 0;
        foreach ($clsRows as $cr) {
            $lt = mb_strtolower(trim((string) ($cr['lead_teacher'] ?? '')));
            if ($lt !== '') {
                $assignedClassesCount++;
                $classesByTeacher[$lt][] = $cr['name'];
                if (!isset($leadClassIdByTeacher[$lt])) {
                    $leadClassIdByTeacher[$lt] = $cr['id'];
                }
            }
        }
        $items = array_map(function ($r) use ($classesByTeacher, $leadClassIdByTeacher) {
            $t = Store::mapTeacher($r);
            $key = mb_strtolower(trim((string) ($t['fullName'] ?? '')));
            $t['assignedClasses'] = $classesByTeacher[$key] ?? [];
            $t['leadClassId'] = $leadClassIdByTeacher[$key] ?? null;
            return $t;
        }, $rows);
        $active = count(array_filter($items, fn($t) => $t['status'] === 'Actif'));

        $qFilter = mb_strtolower(trim((string) ($_GET['q'] ?? '')));
        $statusFilter = trim((string) ($_GET['status'] ?? ''));
        $filtered = array_values(array_filter($items, function ($t) use ($qFilter, $statusFilter) {
            if ($statusFilter !== '' && $t['status'] !== $statusFilter) {
                return false;
            }
            if ($qFilter !== '') {
                $hay = mb_strtolower(
                    ($t['fullName'] ?? '') . ' ' .
                    ($t['phone'] ?? '') . ' ' .
                    ($t['email'] ?? '') . ' ' .
                    ($t['address'] ?? '') . ' ' .
                    ($t['nationalId'] ?? '') . ' ' .
                    implode(' ', $t['assignedClasses'] ?? [])
                );
                if (!str_contains($hay, $qFilter)) {
                    return false;
                }
            }
            return true;
        }));

        jsonResponse([
            'stats' => [
                'totalTeachers' => count($items),
                'activeTeachers' => $active,
                'assignedClassesCount' => $assignedClassesCount,
            ],
            'items' => $filtered,
        ]);
    }

    if ($method === 'POST' && $uri === '/api/teachers') {
        requireAdmin();
        $b = getJsonBody();
        $id = makeId('tch');
        $full = trim(($b['firstName'] ?? '') . ' ' . ($b['lastName'] ?? ''));
        $fullName = trim((string) ($b['fullName'] ?? $full)) ?: $full;
        $pdo->prepare('INSERT INTO coco_teachers (id, civility, first_name, last_name, full_name, phone, email, address, national_id, photo, status) VALUES (?,?,?,?,?,?,?,?,?,?,?)')
            ->execute([$id, $b['civility'] ?? 'Madame', $b['firstName'] ?? '', $b['lastName'] ?? '', $fullName, $b['phone'] ?? '', $b['email'] ?? '', $b['address'] ?? '', $b['nationalId'] ?? '', $b['photo'] ?? null, $b['status'] ?? 'Actif']);
        if (!empty($b['leadClassId'])) {
            $pdo->prepare('UPDATE coco_classes SET lead_teacher = ? WHERE id = ?')->execute([$fullName, (string) $b['leadClassId']]);
        }
        $r = $pdo->prepare('SELECT * FROM coco_teachers WHERE id = ?');
        $r->execute([$id]);
        $mappedTeacher = Store::mapTeacher($r->fetch());
        jsonResponse(array_merge($mappedTeacher, ['teacher' => $mappedTeacher]), 201);
    }

    if ($method === 'PATCH' && preg_match('#^/api/teachers/([^/]+)$#', $uri, $m)) {
        requireAdmin();
        $b = getJsonBody();
        $oldStmt = $pdo->prepare('SELECT * FROM coco_teachers WHERE id = ?');
        $oldStmt->execute([$m[1]]);
        $oldRow = $oldStmt->fetch();
        if (!$oldRow)
            jsonResponse(['error' => 'Enseignant introuvable.'], 404);

        $newFirst = $b['firstName'] ?? $oldRow['first_name'];
        $newLast = $b['lastName'] ?? $oldRow['last_name'];
        $computedFull = trim($newFirst . ' ' . $newLast);
        $newFull = isset($b['fullName']) ? trim((string) $b['fullName']) : $computedFull;

        $pdo->prepare('UPDATE coco_teachers SET civility = COALESCE(?, civility), first_name = COALESCE(?, first_name), last_name = COALESCE(?, last_name), full_name = ?, phone = COALESCE(?, phone), email = COALESCE(?, email), address = COALESCE(?, address), national_id = COALESCE(?, national_id), photo = COALESCE(?, photo), status = COALESCE(?, status) WHERE id = ?')
            ->execute([$b['civility'] ?? null, $b['firstName'] ?? null, $b['lastName'] ?? null, $newFull, $b['phone'] ?? null, $b['email'] ?? null, $b['address'] ?? null, $b['nationalId'] ?? null, array_key_exists('photo', $b) ? $b['photo'] : null, $b['status'] ?? null, $m[1]]);

        if (array_key_exists('leadClassId', $b)) {
            $pdo->prepare("UPDATE coco_classes SET lead_teacher = '' WHERE LOWER(lead_teacher) = LOWER(?)")->execute([$oldRow['full_name']]);
            if (!empty($b['leadClassId'])) {
                $pdo->prepare('UPDATE coco_classes SET lead_teacher = ? WHERE id = ?')->execute([$newFull, (string) $b['leadClassId']]);
            }
        } elseif ($newFull !== $oldRow['full_name']) {
            $pdo->prepare('UPDATE coco_classes SET lead_teacher = ? WHERE LOWER(lead_teacher) = LOWER(?)')->execute([$newFull, $oldRow['full_name']]);
        }

        $r = $pdo->prepare('SELECT * FROM coco_teachers WHERE id = ?');
        $r->execute([$m[1]]);
        $mappedTeacher = Store::mapTeacher($r->fetch());
        jsonResponse(array_merge($mappedTeacher, ['teacher' => $mappedTeacher]));
    }

    if ($method === 'DELETE' && preg_match('#^/api/teachers/([^/]+)$#', $uri, $m)) {
        requireAdmin();
        $pdo->prepare('DELETE FROM coco_teachers WHERE id = ?')->execute([$m[1]]);
        jsonResponse(['ok' => true, 'message' => 'Enseignant supprimé.']);
    }

    // --- PAYMENT ELEMENTS ---
    if ($method === 'GET' && $uri === '/api/payment-elements') {
        requireAuth();
        $rows = $pdo->query('SELECT * FROM coco_payment_elements ORDER BY sort_order ASC, label ASC')->fetchAll();
        $items = array_map([Store::class, 'mapPaymentElement'], $rows);
        $qFilter = mb_strtolower(trim((string) ($_GET['q'] ?? '')));
        if ($qFilter !== '') {
            $items = array_values(array_filter($items, fn($el) => str_contains(mb_strtolower((string) ($el['label'] ?? '')), $qFilter)));
        }
        jsonResponse([
            'total' => count($items),
            'items' => $items,
        ]);
    }

    if ($method === 'POST' && $uri === '/api/payment-elements') {
        requireAdmin();
        $b = getJsonBody();
        $id = makeId('pe');
        $price = (int) ($b['price'] ?? $b['amount'] ?? 0);
        $pdo->prepare('INSERT INTO coco_payment_elements (id, label, price, sort_order) VALUES (?,?,?,?)')
            ->execute([$id, $b['label'] ?? '', $price, (int) ($b['sortOrder'] ?? 0)]);
        $r = $pdo->prepare('SELECT * FROM coco_payment_elements WHERE id = ?');
        $r->execute([$id]);
        $mappedEl = Store::mapPaymentElement($r->fetch());
        jsonResponse(array_merge($mappedEl, ['element' => $mappedEl]), 201);
    }

    if ($method === 'PATCH' && preg_match('#^/api/payment-elements/([^/]+)$#', $uri, $m)) {
        requireAdmin();
        $b = getJsonBody();
        $price = isset($b['price']) ? (int) $b['price'] : (isset($b['amount']) ? (int) $b['amount'] : null);
        $pdo->prepare('UPDATE coco_payment_elements SET label = COALESCE(?, label), price = COALESCE(?, price), sort_order = COALESCE(?, sort_order) WHERE id = ?')
            ->execute([$b['label'] ?? null, $price, isset($b['sortOrder']) ? (int) $b['sortOrder'] : null, $m[1]]);
        $r = $pdo->prepare('SELECT * FROM coco_payment_elements WHERE id = ?');
        $r->execute([$m[1]]);
        $row = $r->fetch();
        if (!$row)
            jsonResponse(['error' => 'Élément introuvable.'], 404);
        $mappedEl = Store::mapPaymentElement($row);
        jsonResponse(array_merge($mappedEl, ['element' => $mappedEl]));
    }

    if ($method === 'DELETE' && preg_match('#^/api/payment-elements/([^/]+)$#', $uri, $m)) {
        requireAdmin();
        $pdo->prepare('DELETE FROM coco_payment_elements WHERE id = ?')->execute([$m[1]]);
        jsonResponse(['ok' => true, 'message' => 'Élément supprimé.']);
    }

    // --- INVOICES ---
    if ($method === 'GET' && $uri === '/api/invoices') {
        requireAdmin();
        $reqMonth = trim((string) ($_GET['month'] ?? ''));
        $month = preg_match('/^\d{4}-\d{2}$/', $reqMonth) ? $reqMonth : Store::getCurrentMonth();
        if ($month === Store::getCurrentMonth()) {
            ensureMonthlyInvoicesGenerated($pdo, $month);
        }
        $rows = $pdo->query('SELECT i.* FROM coco_invoices i INNER JOIN coco_students s ON s.id = i.student_id WHERE COALESCE(s.archived, 0) = 0 ORDER BY i.created_at DESC')->fetchAll();
        $items = array_map([Store::class, 'mapInvoice'], $rows);
        $monthItems = array_values(array_filter($items, fn($i) => $i['month'] === $month));
        $totalAmount = array_sum(array_column($monthItems, 'total'));
        $paidItems = array_values(array_filter($monthItems, fn($i) => $i['status'] === 'Payée'));
        $collected = array_sum(array_column($paidItems, 'total'));

        $stuRows = $pdo->query("SELECT s.*, c.name AS class_name, c.monthly_tuition, c.canteen_fee, p.full_name AS parent_name, p.phone AS parent_phone, p.email AS parent_email FROM coco_students s LEFT JOIN coco_classes c ON c.id = s.class_id LEFT JOIN coco_parents p ON p.id = s.parent_id WHERE COALESCE(s.archived, 0) = 0 ORDER BY s.last_name ASC, s.first_name ASC")->fetchAll();
        $invByStudent = [];
        foreach ($monthItems as $inv) {
            $invByStudent[$inv['studentId']] = $inv;
        }
        $studentRows = [];
        foreach ($stuRows as $sr) {
            $inv = $invByStudent[$sr['id']] ?? null;
            $fallbackAmt = (int) ($sr['monthly_tuition'] ?? 0) + (!empty($sr['canteen']) ? (int) ($sr['canteen_fee'] ?? 0) : 0);
            $studentRows[] = [
                'studentId' => $sr['id'],
                'studentName' => trim(($sr['first_name'] ?? '') . ' ' . ($sr['last_name'] ?? '')),
                'studentMatricule' => $sr['matricule'],
                'classId' => $sr['class_id'] ?? '',
                'className' => $sr['class_name'] ?? '',
                'parentName' => $sr['parent_name'] ?? '',
                'parentPhone' => $sr['parent_phone'] ?? '',
                'parentEmail' => $sr['parent_email'] ?? '',
                'canteen' => (bool) $sr['canteen'],
                'hasInvoice' => $inv !== null,
                'invoice' => $inv,
                'amount' => $inv ? (int) $inv['total'] : $fallbackAmt,
                'status' => $inv ? $inv['status'] : 'Impayée',
            ];
        }

        // Compute paymentsByClass on all month invoices
        $clsRows = $pdo->query('SELECT id, name FROM coco_classes WHERE COALESCE(archived, 0) = 0 ORDER BY name ASC')->fetchAll();
        $paymentsByClass = [];
        foreach ($clsRows as $cr) {
            $clsInv = array_values(array_filter($monthItems, fn($i) => $i['classId'] === $cr['id']));
            $clsExpected = array_sum(array_column($clsInv, 'total'));
            $clsPaid = array_values(array_filter($clsInv, fn($i) => $i['status'] === 'Payée'));
            $clsCollected = array_sum(array_column($clsPaid, 'total'));
            $paymentsByClass[] = [
                'classId' => $cr['id'],
                'className' => $cr['name'],
                'paidCount' => count($clsPaid),
                'totalInvoices' => count($clsInv),
                'collectedAmount' => $clsCollected,
                'remainingAmount' => $clsExpected - $clsCollected,
                'rate' => $clsExpected > 0 ? (int) round(($clsCollected / $clsExpected) * 100) : 0,
            ];
        }

        // Apply filters (classId, q, unpaidOnly)
        $classIdFilter = trim((string) ($_GET['classId'] ?? ''));
        $qFilter = mb_strtolower(trim((string) ($_GET['q'] ?? '')));
        $unpaidOnly = trim((string) ($_GET['unpaidOnly'] ?? '')) === '1';

        $filteredStudentRows = array_values(array_filter($studentRows, function ($row) use ($classIdFilter, $qFilter, $unpaidOnly) {
            if ($classIdFilter !== '' && $row['classId'] !== $classIdFilter) {
                return false;
            }
            if ($unpaidOnly && $row['status'] === 'Payée') {
                return false;
            }
            if ($qFilter !== '') {
                $invNum = $row['invoice']['number'] ?? '';
                $hay = mb_strtolower($row['studentName'] . ' ' . $row['studentMatricule'] . ' ' . $row['parentName'] . ' ' . $row['className'] . ' ' . $invNum);
                if (!str_contains($hay, $qFilter)) {
                    return false;
                }
            }
            return true;
        }));
        $allowedStuIds = array_flip(array_column($filteredStudentRows, 'studentId'));
        $filteredItems = array_values(array_filter($monthItems, fn($i) => isset($allowedStuIds[$i['studentId']])));

        $allMonths = array_values(array_unique(array_merge([$month], array_column($items, 'month'))));
        rsort($allMonths);

        jsonResponse([
            'month' => $month,
            'availableMonths' => $allMonths,
            'stats' => [
                'generatedCount' => count($monthItems),
                'totalAmount' => $totalAmount,
                'paidCount' => count($paidItems),
                'collectedAmount' => $collected,
                'remainingAmount' => $totalAmount - $collected,
                'collectionRate' => $totalAmount > 0 ? (int) round(($collected / $totalAmount) * 100) : 0,
            ],
            'items' => $filteredItems,
            'studentRows' => $filteredStudentRows,
            'paymentsByClass' => $paymentsByClass,
        ]);
    }

    if ($method === 'POST' && $uri === '/api/invoices/clear') {
        requireAdmin();
        $b = getJsonBody();
        $month = preg_match('/^\d{4}-\d{2}$/', (string) ($b['month'] ?? '')) ? $b['month'] : Store::getCurrentMonth();
        $stmt = $pdo->prepare('DELETE FROM coco_invoices WHERE month = ?');
        $stmt->execute([$month]);
        jsonResponse(['ok' => true, 'deleted' => $stmt->rowCount()]);
    }

    if ($method === 'POST' && $uri === '/api/invoices/generate') {
        requireAdmin();
        $b = getJsonBody();
        $month = preg_match('/^\d{4}-\d{2}$/', (string) ($b['month'] ?? '')) ? $b['month'] : Store::getCurrentMonth();
        $targetStudentIds = is_array($b['studentIds'] ?? null) && !empty($b['studentIds'])
            ? array_flip(array_map('strval', $b['studentIds']))
            : null;
        $pdo->beginTransaction();
        try {
            $students = $pdo->query('SELECT * FROM coco_students WHERE COALESCE(archived, 0) = 0')->fetchAll();
            $classes = [];
            foreach ($pdo->query('SELECT * FROM coco_classes')->fetchAll() as $c)
                $classes[$c['id']] = $c;
            $existing = $pdo->prepare('SELECT student_id FROM coco_invoices WHERE month = ?');
            $existing->execute([$month]);
            $hasInv = array_flip($existing->fetchAll(PDO::FETCH_COLUMN));

            $created = [];
            $seqStmt = $pdo->prepare("SELECT COALESCE(MAX(CAST(SUBSTRING_INDEX(number, '-', -1) AS UNSIGNED)), 0) FROM coco_invoices WHERE month = ?");
            $seqStmt->execute([$month]);
            $seq = (int) $seqStmt->fetchColumn();
            foreach ($students as $s) {
                if ($targetStudentIds !== null && !isset($targetStudentIds[$s['id']]))
                    continue;
                if (isset($hasInv[$s['id']]))
                    continue;
                $seq++;
                $items = [];
                $savedPeIds = !empty($s['payment_element_ids']) ? (json_decode((string) $s['payment_element_ids'], true) ?: []) : [];
                if (!empty($savedPeIds)) {
                    $ph = implode(',', array_fill(0, count($savedPeIds), '?'));
                    $peStmt = $pdo->prepare("SELECT label, price FROM coco_payment_elements WHERE id IN ({$ph}) ORDER BY sort_order ASC, label ASC");
                    $peStmt->execute($savedPeIds);
                    foreach ($peStmt->fetchAll() as $pe) {
                        $items[] = ['label' => $pe['label'], 'amount' => (int) $pe['price']];
                    }
                }
                if (empty($items)) {
                    $cls = $classes[$s['class_id']] ?? null;
                    $items = [['label' => 'Scolarité', 'amount' => $cls ? (int) $cls['monthly_tuition'] : 0]];
                    if (!empty($s['canteen']) && $cls && (int) $cls['canteen_fee'] > 0) {
                        $items[] = ['label' => 'Cantine', 'amount' => (int) $cls['canteen_fee']];
                    }
                }
                $total = array_sum(array_column($items, 'amount'));
                $invId = makeId('inv');
                $invNum = 'FAC-' . str_replace('-', '', $month) . '-' . str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
                $pdo->prepare("INSERT INTO coco_invoices (id, number, student_id, parent_id, class_id, month, due_date, items, total, status) VALUES (?,?,?,?,?,?,?,?,?,'Impayée')")
                    ->execute([$invId, $invNum, $s['id'], $s['parent_id'], $s['class_id'], $month, "{$month}-10", json_encode($items, JSON_UNESCAPED_UNICODE), $total]);
                $r = $pdo->prepare('SELECT * FROM coco_invoices WHERE id = ?');
                $r->execute([$invId]);
                $created[] = Store::mapInvoice($r->fetch());
            }
            $pdo->commit();
            jsonResponse(['created' => $created, 'count' => count($created), 'generatedCount' => count($created)]);
        } catch (Throwable $e) {
            if ($pdo->inTransaction())
                $pdo->rollBack();
            throw $e;
        }
    }

    if ($method === 'POST' && $uri === '/api/invoices/batch-pay') {
        requireAdmin();
        $b = getJsonBody();
        $month = preg_match('/^\d{4}-\d{2}$/', (string) ($b['month'] ?? '')) ? $b['month'] : Store::getCurrentMonth();
        $studentIds = is_array($b['studentIds'] ?? null) ? $b['studentIds'] : [];
        $pm = (string) ($b['paymentMethod'] ?? 'Espèces');
        $paidAt = (string) ($b['paidAt'] ?? Store::getTodayIso());

        $pdo->beginTransaction();
        try {
            $updated = [];
            foreach ($studentIds as $sid) {
                $invStmt = $pdo->prepare('SELECT id FROM coco_invoices WHERE student_id = ? AND month = ? LIMIT 1');
                $invStmt->execute([$sid, $month]);
                $invId = $invStmt->fetchColumn();
                if ($invId) {
                    $pdo->prepare("UPDATE coco_invoices SET status = 'Payée', payment_method = ?, paid_at = ? WHERE id = ?")
                        ->execute([$pm, $paidAt, $invId]);
                    $r = $pdo->prepare('SELECT * FROM coco_invoices WHERE id = ?');
                    $r->execute([$invId]);
                    $updated[] = Store::mapInvoice($r->fetch());
                }
            }
            $pdo->commit();
            jsonResponse(['updated' => $updated, 'count' => count($updated), 'updatedCount' => count($updated)]);
        } catch (Throwable $e) {
            if ($pdo->inTransaction())
                $pdo->rollBack();
            throw $e;
        }
    }

    if ($method === 'GET' && $uri === '/api/invoices/download-zip') {
        requireAdmin();
        $reqMonth = trim((string) ($_GET['month'] ?? ''));
        $month = preg_match('/^\d{4}-\d{2}$/', $reqMonth) ? $reqMonth : Store::getCurrentMonth();
        $rawIds = trim((string) ($_GET['ids'] ?? ''));
        $filterIds = $rawIds !== '' ? array_values(array_filter(array_map('trim', explode(',', $rawIds)))) : [];

        if (!empty($filterIds)) {
            $ph = implode(',', array_fill(0, count($filterIds), '?'));
            $stmt = $pdo->prepare("SELECT * FROM coco_invoices WHERE month = ? AND (student_id IN ({$ph}) OR id IN ({$ph}))");
            $stmt->execute(array_merge([$month], $filterIds, $filterIds));
        } else {
            $stmt = $pdo->prepare('SELECT * FROM coco_invoices WHERE month = ?');
            $stmt->execute([$month]);
        }
        $invs = $stmt->fetchAll();

        $tmpZip = tempnam(sys_get_temp_dir(), 'coco_zip_');
        $zip = new ZipArchive();
        $zip->open($tmpZip, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        foreach ($invs as $inv) {
            $s = $pdo->prepare('SELECT * FROM coco_students WHERE id = ?');
            $s->execute([$inv['student_id']]);
            $stu = $s->fetch() ?: [];
            $p = $pdo->prepare('SELECT * FROM coco_parents WHERE id = ?');
            $p->execute([$inv['parent_id']]);
            $par = $p->fetch() ?: [];
            $c = $pdo->prepare('SELECT * FROM coco_classes WHERE id = ?');
            $c->execute([$inv['class_id']]);
            $cls = $c->fetch() ?: [];
            $pdf = PdfHelper::buildInvoicePdf($inv, $stu, $par, $cls);
            $zip->addFromString(($inv['number'] ?: $inv['id']) . '.pdf', $pdf);
        }
        $zip->close();
        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="factures-' . $month . '.zip"');
        readfile($tmpZip);
        unlink($tmpZip);
        exit;
    }

    if ($method === 'GET' && preg_match('#^/api/invoices/([^/]+)/pdf$#', $uri, $m)) {
        requireAuth();
        $stmt = $pdo->prepare('SELECT * FROM coco_invoices WHERE id = ?');
        $stmt->execute([$m[1]]);
        $inv = $stmt->fetch();
        if (!$inv)
            jsonResponse(['error' => 'Facture introuvable.'], 404);
        $s = $pdo->prepare('SELECT * FROM coco_students WHERE id = ?');
        $s->execute([$inv['student_id']]);
        $stu = $s->fetch() ?: [];
        $p = $pdo->prepare('SELECT * FROM coco_parents WHERE id = ?');
        $p->execute([$inv['parent_id']]);
        $par = $p->fetch() ?: [];
        $c = $pdo->prepare('SELECT * FROM coco_classes WHERE id = ?');
        $c->execute([$inv['class_id']]);
        $cls = $c->fetch() ?: [];

        $pdf = PdfHelper::buildInvoicePdf($inv, $stu, $par, $cls);
        header('Content-Type: application/pdf');
        header('Content-Disposition: inline; filename="' . ($inv['number'] ?: $inv['id']) . '.pdf"');
        echo $pdf;
        exit;
    }

    if ($method === 'PATCH' && preg_match('#^/api/invoices/([^/]+)/pay$#', $uri, $m)) {
        requireAdmin();
        $b = getJsonBody();
        $pdo->prepare("UPDATE coco_invoices SET status = 'Payée', payment_method = ?, paid_at = ? WHERE id = ?")
            ->execute([$b['paymentMethod'] ?? 'Espèces', $b['paidAt'] ?? Store::getTodayIso(), $m[1]]);
        $r = $pdo->prepare('SELECT * FROM coco_invoices WHERE id = ?');
        $r->execute([$m[1]]);
        $row = $r->fetch();
        if (!$row)
            jsonResponse(['error' => 'Facture introuvable.'], 404);
        jsonResponse(Store::mapInvoice($row));
    }

    if ($method === 'PATCH' && preg_match('#^/api/invoices/([^/]+)$#', $uri, $m)) {
        requireAdmin();
        $b = getJsonBody();
        $itemsJson = null;
        $computedTotal = isset($b['total']) ? (int) $b['total'] : null;
        if (isset($b['items']) && is_array($b['items'])) {
            $cleanItems = [];
            foreach ($b['items'] as $it) {
                $lbl = trim((string) ($it['label'] ?? ''));
                if ($lbl === '')
                    continue;
                $cleanItems[] = ['label' => $lbl, 'amount' => max(0, (int) ($it['amount'] ?? 0))];
            }
            $itemsJson = json_encode($cleanItems, JSON_UNESCAPED_UNICODE);
            $computedTotal = array_sum(array_column($cleanItems, 'amount'));
        }
        $pdo->prepare('UPDATE coco_invoices SET items = COALESCE(?, items), total = COALESCE(?, total), due_date = COALESCE(?, due_date), status = COALESCE(?, status), payment_method = COALESCE(?, payment_method), paid_at = COALESCE(?, paid_at) WHERE id = ?')
            ->execute([$itemsJson, $computedTotal, $b['dueDate'] ?? null, $b['status'] ?? null, $b['paymentMethod'] ?? null, $b['paidAt'] ?? null, $m[1]]);
        $r = $pdo->prepare('SELECT * FROM coco_invoices WHERE id = ?');
        $r->execute([$m[1]]);
        $row = $r->fetch();
        if (!$row)
            jsonResponse(['error' => 'Facture introuvable.'], 404);
        $mappedInv = Store::mapInvoice($row);
        jsonResponse(array_merge($mappedInv, ['invoice' => $mappedInv]));
    }

    if ($method === 'DELETE' && preg_match('#^/api/invoices/([^/]+)$#', $uri, $m)) {
        requireAdmin();
        $pdo->prepare('DELETE FROM coco_invoices WHERE id = ?')->execute([$m[1]]);
        jsonResponse(['ok' => true, 'message' => 'Facture supprimée.']);
    }

    // --- EVENTS ---
    if ($method === 'GET' && $uri === '/api/events') {
        requireAuth();
        $rows = $pdo->query('SELECT * FROM coco_events ORDER BY date ASC')->fetchAll();
        $todayIso = Store::getTodayIso();
        $upcoming = array_values(array_filter($rows, fn($e) => $e['date'] >= $todayIso));
        jsonResponse([
            'items' => $rows,
            'upcoming' => $upcoming,
        ]);
    }

    if ($method === 'POST' && $uri === '/api/events') {
        requireAdmin();
        $b = getJsonBody();
        $id = makeId('evt');
        $pdo->prepare('INSERT INTO coco_events (id, title, date, time, category, variant, description) VALUES (?,?,?,?,?,?,?)')
            ->execute([$id, $b['title'] ?? '', $b['date'] ?? Store::getTodayIso(), $b['time'] ?? '', $b['category'] ?? 'Événement', $b['variant'] ?? 'info', $b['description'] ?? '']);
        $r = $pdo->prepare('SELECT * FROM coco_events WHERE id = ?');
        $r->execute([$id]);
        $evt = $r->fetch();
        jsonResponse(array_merge($evt, ['event' => $evt]), 201);
    }

    jsonResponse(['error' => 'Route non trouvée.'], 404);
} catch (Throwable $e) {
    $logDir = dirname(__DIR__) . '/logs';
    if (!is_dir($logDir)) {
        @mkdir($logDir, 0755, true);
    }
    $line = sprintf("[%s] %s %s - %s in %s:%d\n", date('Y-m-d H:i:s'), $method, $uri, $e->getMessage(), $e->getFile(), $e->getLine());
    @file_put_contents($logDir . '/error.log', $line, FILE_APPEND);
    $isProd = getenv('NODE_ENV') === 'production';
    jsonResponse(['error' => $isProd ? 'Erreur interne du serveur.' : 'Erreur serveur : ' . $e->getMessage()], 500);
}
