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
set_exception_handler(function (Throwable $ex) {
    error_log('StudentSathi: ' . $ex->getMessage() . ' in ' . $ex->getFile() . ':' . $ex->getLine());
    $duplicate = $ex instanceof mysqli_sql_exception && $ex->getCode() === 1062;
    $text = $duplicate ? 'A record with the same email or details already exists.'
                       : 'Something went wrong while saving or loading data. Please try again.';
    if (!headers_sent()) {
        http_response_code($duplicate ? 409 : 500);
    }
    echo '<!DOCTYPE html><meta charset="utf-8"><title>StudentSathi</title>
          <div style="font-family:Segoe UI,sans-serif;max-width:480px;margin:15vh auto;text-align:center">
          <h2>' . ($duplicate ? 'Already exists' : 'Something went wrong') . '</h2><p>' . $text . '</p>
          <p><a href="javascript:history.back()">Go back</a></p></div>';
});

// ---------------------------------------------------------------- database
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
$conn->set_charset('utf8mb4');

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

function flash(?string $message = null, string $type = 'success')
{
    if ($message !== null) {
        $_SESSION['portal_flash'] = ['msg' => $message, 'type' => $type];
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
    return '<meta name="csrf-token" content="' . csrf_token() . '">' . "\n" . '  <script src="assets/js/csrf.js"></script>' . "\n"
         . '  <link href="assets/css/responsive.css" rel="stylesheet">' . "\n" . '  <script src="assets/js/nav.js"></script>';
}

function csrf_ok(): bool
{
    $sent = $_POST['csrf'] ?? ($_GET['csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''));
    return is_string($sent) && !empty($_SESSION['csrf']) && hash_equals($_SESSION['csrf'], $sent);
}

function require_csrf(): void
{
    if (!csrf_ok()) {
        http_response_code(419);
        exit('Your session expired or the request was not sent from this site. Go back, refresh the page and try again.');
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
    ],
    'faculty' => [
        'courses.view_assigned', 'students.view_enrolled', 'attendance.mark',
        'assignments.manage', 'submissions.grade', 'announcements.view',
    ],
    'student' => [
        'courses.view_enrolled', 'attendance.view_own', 'assignments.submit',
        'grades.view_own', 'announcements.view',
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
    if (!current_user_id()) {
        redirect('login.php');
    }
    if (time() - ($_SESSION['last_seen'] ?? 0) > SESSION_TIMEOUT) {
        $_SESSION = [];
        session_destroy();
        redirect('login.php?expired=1');
    }
    $_SESSION['last_seen'] = time();

    if (!in_array(current_role(), $roles, true)) {
        log_activity('Blocked: tried to open ' . basename($_SERVER['SCRIPT_NAME']));
        http_response_code(403);
        $home = HOME_PAGE[current_role()] ?? 'login.php';
        exit('<!DOCTYPE html><meta charset="utf-8"><title>Access denied</title>
              <div style="font-family:Segoe UI,sans-serif;max-width:480px;margin:15vh auto;text-align:center">
              <h2>Access denied</h2><p>Your account (' . e(current_role()) . ') is not allowed to open this page.</p>
              <p><a href="' . e($home) . '">Back to my dashboard</a></p></div>');
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST' || isset($_GET['action'])) {
        require_csrf();
    }

    // Accounts created by an admin start with a temporary password that must be replaced first.
    if (!empty($_SESSION['must_change_password']) && basename($_SERVER['SCRIPT_NAME']) !== 'account.php') {
        redirect('account.php');
    }
}

/** Faculty may only work with courses assigned to them. Returns the course row or stops with 403. */
function faculty_course(int $facultyId, int $courseId): array
{
    $course = one('SELECT c.* FROM courses c JOIN faculty_courses fc ON fc.course_id = c.course_id
                   WHERE fc.faculty_id = ? AND c.course_id = ?', [$facultyId, $courseId]);
    if (!$course) {
        log_activity('Blocked: course #' . $courseId . ' is not assigned to this faculty member');
        http_response_code(403);
        exit('This course is not assigned to you.');
    }
    return $course;
}

function require_permission(string $permission): void
{
    if (!can($permission)) {
        http_response_code(403);
        exit('You do not have permission for this action.');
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
