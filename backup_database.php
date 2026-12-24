<?php
/**
 * Database backup as one CSV file, streamed straight to the admin's browser (nothing is left on the server).
 * Admin only, and only as a POST with a CSRF token. Password hashes, sign-in attempts and personal
 * notification lists are left out. Table names come from a fixed list.
 */
require_once __DIR__ . '/includes/auth.php';
require_role('admin');
require_permission('backup.download');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('admin_settings.php#backup');
}
log_activity('Downloaded a database backup');

$tables = ['users', 'institutes', 'courses', 'faculty', 'student', 'faculty_courses', 'student_courses', 'attendance', 'assignments', 'submissions', 'messages', 'activity_log'];
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="studentsathi_backup_' . date('Y-m-d_H-i') . '.csv"');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

$out = fopen('php://output', 'w');
fwrite($out, "\xEF\xBB\xBF");
$safe = fn($cell) => preg_match('/^[=+\-@\t\r]/', (string) $cell) ? "'" . $cell : $cell;      // no spreadsheet formulas

fputcsv($out, ['StudentSathi backup', date('Y-m-d H:i:s'), 'database ' . DB_NAME, 'made by user #' . current_user_id()]);
fputcsv($out, []);
foreach ($tables as $table) {
    $result = $conn->query($table === 'users'
        ? 'SELECT user_id, full_name, email, role, must_change_password, last_login, created_at FROM users'
        : "SELECT * FROM `$table`");
    fputcsv($out, ["=== TABLE: $table ===", $result ? $result->num_rows . ' rows' : 'not found']);
    if ($result && $result->num_rows > 0) {
        fputcsv($out, array_map(fn($f) => $f->name, $result->fetch_fields()));
        while ($row = $result->fetch_row()) {
            fputcsv($out, array_map($safe, $row));
        }
    }
    fputcsv($out, []);
}
fclose($out);
exit;
