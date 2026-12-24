<?php
/**
 * StudentSathi security layer. Every page starts with:
 *
 *     require_once __DIR__ . '/includes/auth.php';
 *     require_role('admin');            // or 'faculty', 'student'
 *
 * It provides: the database connection, a hardened session, role-based access
 * control (RBAC) with a permission map, CSRF protection, output escaping and
 * an activity log.
 */

require_once __DIR__ . '/config.php';

// ---------------------------------------------------------------- session
if (session_status() === PHP_SESSION_NONE && PHP_SAPI !== 'cli') {
    session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'secure' => !empty($_SERVER['HTTPS'])]);
    session_name('studentsathi');
    session_start();
}

// ---------------------------------------------------------------- errors
// Database errors are shown as a short friendly page. The technical message is
// written to the PHP error log and never shown to the visitor.
/** True when the request is for a JSON endpoint in /api. */
function is_api(): bool
{
    return strpos(str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? ''), '/api/') !== false;
}

/** Send JSON and stop. */
function json_out($data, int $code = 200): void
{
    if (!headers_sent()) {
        http_response_code($code);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
    }
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/** A small full-page message in the portal style (errors, access denied). JSON for /api requests. */
function stop_page(int $code, string $title, string $text, string $href = '', string $label = ''): void
{
    if (is_api()) {
        json_out(['ok' => false, 'error' => $text], $code);
    }
    if (!headers_sent()) {
        http_response_code($code);
    }
    $link = $href !== '' ? '<a class="btn btn-primary" href="' . e($href) . '">' . e($label) . '</a>'
                         : '<a class="btn btn-primary" href="javascript:history.back()">Go back</a>';
    echo '<!DOCTYPE html><html lang="en" data-bs-theme="dark"><head><meta charset="utf-8">'
       . '<meta name="viewport" content="width=device-width, initial-scale=1"><title>' . e($title) . ' | StudentSathi</title>'
       . '<script>try{document.documentElement.setAttribute("data-bs-theme",localStorage.getItem("ss-theme")||"dark")}catch(e){}</script>'
       . '<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">'
       . '<link href="assets/css/app.css" rel="stylesheet"></head><body class="stop-page"><main class="stop-card">'
       . '<div class="stop-code">' . $code . '</div><h1>' . e($title) . '</h1><p>' . e($text) . '</p>' . $link . '</main></body></html>';
    exit;
}

set_exception_handler(function (Throwable $ex) {
    error_log('StudentSathi: ' . $ex->getMessage() . ' in ' . $ex->getFile() . ':' . $ex->getLine());
    $duplicate = $ex instanceof mysqli_sql_exception && $ex->getCode() === 1062;
    stop_page($duplicate ? 409 : 500, $duplicate ? 'Already exists' : 'Something went wrong',
        $duplicate ? 'A record with the same email or details already exists.'
                   : 'Something went wrong while saving or loading data. Please try again.');
});

// ---------------------------------------------------------------- database
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
$conn->set_charset('utf8mb4');
$conn->query("SET time_zone = '" . date('P') . "'");   // PHP and MySQL agree on what "today" is

/** Run a prepared statement with bound parameters (this is what prevents SQL injection). */
function q(string $sql, array $params = [])
{
    global $conn;
    $stmt = $conn->prepare($sql);
    if ($params) {
        $types = '';
        foreach ($params as $p) {
            $types .= is_int($p) ? 'i' : (is_float($p) ? 'd' : 's');
        }
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    $result = $stmt->get_result();
    return $result === false ? $stmt : $result;
}

function rows(string $sql, array $params = []): array { return q($sql, $params)->fetch_all(MYSQLI_ASSOC); }
function one(string $sql, array $params = []): ?array { return q($sql, $params)->fetch_assoc() ?: null; }
function scalar(string $sql, array $params = [])
{
    $row = q($sql, $params)->fetch_row();
    return $row ? $row[0] : null;
}

// ---------------------------------------------------------------- helpers
/** Escape a value before printing it into HTML (prevents cross-site scripting). */
function e($value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function post(string $key, int $maxLen = 255): string
{
    $v = $_POST[$key] ?? '';
    return is_string($v) ? mb_substr(trim($v), 0, $maxLen) : '';
}

function redirect(string $to): void
{
    header('Location: ' . $to);
    exit;
}

/**
 * One-time message shown as a toast on the next page.
 * $secret is for a temporary password: it is shown once, in a box that is easy to copy, and the toast stays open.
 */
function flash(?string $message = null, string $type = 'success', string $secret = '')
{
    if ($message !== null) {
        $_SESSION['portal_flash'] = ['msg' => $message, 'type' => $type, 'secret' => $secret];
        return null;
    }
    $f = $_SESSION['portal_flash'] ?? null;
    unset($_SESSION['portal_flash']);
    return $f;
}

// ---------------------------------------------------------------- CSRF
function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . csrf_token() . '">';
}

/** Tags for <head>: assets/js/csrf.js reads the token and adds it to every form and fetch() call. */
function csrf_head(): string
{
    return '<meta name="csrf-token" content="' . csrf_token() . '">' . "\n" . '  <script src="assets/js/csrf.js"></script>';
}

function csrf_ok(): bool
{
    $sent = $_POST['csrf'] ?? ($_GET['csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''));
    return is_string($sent) && !empty($_SESSION['csrf']) && hash_equals($_SESSION['csrf'], $sent);
}

function require_csrf(): void
{
    if (!csrf_ok()) {
        stop_page(419, 'Request expired', 'Your session expired or the request was not sent from this site. Go back, refresh the page and try again.');
    }
}

// ---------------------------------------------------------------- role-based access control
/**
 * Permission map: what each role is allowed to do.
 * Pages call require_role() for coarse access and can() for individual actions.
 */
const PERMISSIONS = [
    'admin' => [
        'institutes.manage', 'courses.manage', 'students.manage', 'faculty.manage',
        'analytics.view', 'announcements.post', 'messages.send', 'backup.download', 'activity.view',
        'students.import', 'students.export',
    ],
    'faculty' => [
        'courses.view_assigned', 'students.view_enrolled', 'attendance.mark',
        'assignments.manage', 'submissions.grade', 'announcements.view', 'messages.reply',
    ],
    'student' => [
        'courses.view_enrolled', 'attendance.view_own', 'assignments.submit',
        'grades.view_own', 'announcements.view', 'messages.reply',
    ],
];

const HOME_PAGE = ['admin' => 'admin_dashboard.php', 'faculty' => 'faculty_dashboard.php', 'student' => 'student_dashboard.php'];

function current_user_id(): int   { return (int) ($_SESSION['user_id'] ?? 0); }
function current_role(): string   { return (string) ($_SESSION['role'] ?? ''); }
function current_name(): string   { return (string) ($_SESSION['full_name'] ?? ''); }

function can(string $permission): bool
{
    return in_array($permission, PERMISSIONS[current_role()] ?? [], true);
}

/**
 * Gatekeeper for a page.
 *  - not signed in            -> login page
 *  - idle for too long        -> signed out
 *  - signed in, wrong role    -> 403 page (a student cannot open admin or faculty pages)
 *  - any POST / state change  -> CSRF token required
 */
function require_role(string ...$roles): void
{
    $api = is_api();
    if (!current_user_id()) {
        $api ? json_out(['ok' => false, 'error' => 'Please sign in again.'], 401) : redirect('login.php');
    }
    if (time() - ($_SESSION['last_seen'] ?? 0) > SESSION_TIMEOUT) {
        $_SESSION = [];
        session_destroy();
        $api ? json_out(['ok' => false, 'error' => 'You were signed out after a period of inactivity.'], 401) : redirect('login.php?expired=1');
    }
    $_SESSION['last_seen'] = time();

    if (!in_array(current_role(), $roles, true)) {
        log_activity('Blocked: tried to open ' . basename($_SERVER['SCRIPT_NAME']));
        // Every attempt is logged; admins get at most one notification per person every ten minutes.
        if (time() - ($_SESSION['block_notice'] ?? 0) > 600) {
            $_SESSION['block_notice'] = time();
            notify_admins('security', 'system', 'Blocked access attempt',
                current_name() . ' (' . current_role() . ') tried to open ' . basename($_SERVER['SCRIPT_NAME']) . '.', 'admin_activity.php?kind=blocked');
        }
        stop_page(403, 'Access denied', 'Your account (' . current_role() . ') is not allowed to open this page.',
            HOME_PAGE[current_role()] ?? 'login.php', 'Back to my dashboard');
    }

    if ($_SERVER['REQUEST_METHOD'] !== 'GET' || isset($_GET['action'])) {
        require_csrf();
    }

    // Accounts created by an admin start with a temporary password that must be replaced first.
    if (!empty($_SESSION['must_change_password']) && basename($_SERVER['SCRIPT_NAME']) !== 'account.php') {
        $api ? json_out(['ok' => false, 'error' => 'Set your own password first.'], 403) : redirect('account.php');
    }
}

/** Faculty may only work with courses assigned to them. Returns the course row or stops with 403. */
function faculty_course(int $facultyId, int $courseId): array
{
    $course = one('SELECT c.* FROM courses c JOIN faculty_courses fc ON fc.course_id = c.course_id
                   WHERE fc.faculty_id = ? AND c.course_id = ?', [$facultyId, $courseId]);
    if (!$course) {
        log_activity('Blocked: course #' . $courseId . ' is not assigned to this faculty member');
        stop_page(403, 'Not your course', 'This course is not assigned to you.', 'faculty_dashboard.php', 'Back to my dashboard');
    }
    return $course;
}

function require_permission(string $permission): void
{
    if (!can($permission)) {
        stop_page(403, 'Access denied', 'You do not have permission for this action.');
    }
}

/** The faculty / student record that belongs to the signed-in account. */
function current_faculty(): ?array
{
    return one('SELECT * FROM faculty WHERE user_id = ?', [current_user_id()]);
}

function current_student(): ?array
{
    return one('SELECT * FROM student WHERE user_id = ?', [current_user_id()]);
}

// ---------------------------------------------------------------- accounts
/**
 * Create a login for a new faculty member or student.
 * Returns [user_id, temporary password]. The password is random, shown once to
 * the admin, and the user must change it at first sign-in.
 */
function create_login(string $name, string $email, string $role): array
{
    global $conn;
    $temp = rtrim(strtr(base64_encode(random_bytes(7)), '+/', 'xy'), '=');
    q('INSERT INTO users (full_name, email, password, role, must_change_password) VALUES (?, ?, ?, ?, 1)',
      [$name, $email, password_hash($temp, PASSWORD_DEFAULT), $role]);
    return [$conn->insert_id, $temp];
}

function log_activity(string $activity): void
{
    $type = ucfirst(current_role()) ?: null;
    q('INSERT INTO activity_log (activity, user_type, user_id, ip) VALUES (?, ?, ?, ?)',
      [mb_substr($activity, 0, 500), $type, current_user_id() ?: null, $_SERVER['REMOTE_ADDR'] ?? '']);
}

// ---------------------------------------------------------------- notifications
/** Add one entry to a person's notification centre. */
function notify(int $userId, string $type, string $title, string $body = '', string $link = ''): void
{
    if ($userId <= 0) {
        return;
    }
    q('INSERT INTO notifications (user_id, type, title, body, link) VALUES (?, ?, ?, ?, ?)',
      [$userId, $type, mb_substr($title, 0, 160), mb_substr($body, 0, 400), mb_substr($link, 0, 255)]);
}

/** Notify every admin who has not switched this kind of notice off in Settings. */
function notify_admins(string $prefKey, string $type, string $title, string $body = '', string $link = ''): void
{
    foreach (rows('SELECT user_id, notification_prefs FROM users WHERE role = "admin"') as $a) {
        $prefs = json_decode($a['notification_prefs'] ?? '', true) ?: [];
        if (($prefs[$prefKey] ?? 1) && (int) $a['user_id'] !== current_user_id()) {
            notify((int) $a['user_id'], $type, $title, $body, $link);
        }
    }
}

/** A display preference of the signed-in user (date format, rows per page). */
function pref(string $key, $default = null)
{
    return $_SESSION['prefs'][$key] ?? $default;
}

function load_prefs(?string $json): void
{
    $p = json_decode($json ?? '', true) ?: [];
    $formats = ['d M Y', 'd/m/Y', 'Y-m-d', 'M d, Y'];
    $_SESSION['prefs'] = [
        'date_format' => in_array($p['date_format'] ?? '', $formats, true) ? $p['date_format'] : 'd M Y',
        'rows'        => in_array((int) ($p['records_per_page'] ?? 0), [10, 25, 50], true) ? (int) $p['records_per_page'] : ROWS_PER_PAGE,
    ];
}
