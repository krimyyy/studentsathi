<?php
/**
 * Queries shared by pages and JSON endpoints (student list, CSV export).
 */

/**
 * Student list with attendance and score, filtered and sorted.
 * $f keys: q, institute, course, status (risk|ok), sort, dir, page, size (size 0 = everything).
 * Returns [rows, total].
 */
function students_query(array $f): array
{
    $base = 'SELECT s.student_id, s.full_name, s.email, s.phone, s.enrollment_no, s.institute_id, s.course, s.created_at, i.name AS institute,
                (SELECT COUNT(*) FROM student_courses sc WHERE sc.student_id = s.student_id) AS courses,
                (SELECT ROUND(100 * SUM(a.status <> "Absent") / COUNT(*)) FROM attendance a WHERE a.student_id = s.student_id) AS attendance,
                (SELECT ROUND(100 * SUM(b.marks) / SUM(g.max_marks)) FROM submissions b JOIN assignments g ON g.assignment_id = b.assignment_id
                  WHERE b.student_id = s.student_id AND b.marks IS NOT NULL) AS score
             FROM student s LEFT JOIN institutes i ON i.institute_id = s.institute_id';
    $where = [];
    $params = [];

    $q = trim((string) ($f['q'] ?? ''));
    if ($q !== '') {
        $like = '%' . addcslashes(mb_substr($q, 0, 60), '%_\\') . '%';
        $where[] = '(t.full_name LIKE ? OR t.email LIKE ? OR t.enrollment_no LIKE ? OR t.phone LIKE ?)';
        array_push($params, $like, $like, $like, $like);
    }
    if (!empty($f['institute'])) {
        $where[] = 't.institute_id = ?';
        $params[] = (int) $f['institute'];
    }
    if (!empty($f['course'])) {
        $where[] = 'EXISTS (SELECT 1 FROM student_courses x WHERE x.student_id = t.student_id AND x.course_id = ?)';
        $params[] = (int) $f['course'];
    }
    if (($f['status'] ?? '') === 'risk') {
        $where[] = '(t.attendance < ' . LOW_ATTENDANCE_PERCENT . ' OR t.score < 50)';
    } elseif (($f['status'] ?? '') === 'ok') {
        $where[] = '(t.attendance >= ' . LOW_ATTENDANCE_PERCENT . ' AND (t.score IS NULL OR t.score >= 50))';
    }
    $sqlWhere = $where ? ' WHERE ' . implode(' AND ', $where) : '';

    // Sorting uses a fixed list of column names, never text from the request.
    $sortable = ['name' => 't.full_name', 'enrollment' => 't.enrollment_no', 'institute' => 't.institute', 'attendance' => 't.attendance',
                 'score' => 't.score', 'joined' => 't.created_at'];
    $order = $sortable[$f['sort'] ?? ''] ?? 't.full_name';
    $dir = strtolower((string) ($f['dir'] ?? '')) === 'desc' ? 'DESC' : 'ASC';

    $total = (int) scalar("SELECT COUNT(*) FROM ($base) t$sqlWhere", $params);
    $sql = "SELECT * FROM ($base) t$sqlWhere ORDER BY $order IS NULL, $order $dir, t.student_id";
    $size = (int) ($f['size'] ?? 0);
    if ($size > 0) {
        $page = max(1, (int) ($f['page'] ?? 1));
        $sql .= ' LIMIT ' . (($page - 1) * $size) . ', ' . $size;
    }
    return [rows($sql, $params), $total];
}

/** Creates a student with a login. Returns [student_id, temporary password]. Caller validates input first. */
function create_student(string $name, string $email, string $phone, int $instituteId, ?array $course): array
{
    global $conn;
    [$userId, $temp] = create_login($name, $email, 'student');
    q('INSERT INTO student (user_id, full_name, email, phone, institute_id, course) VALUES (?, ?, ?, ?, ?, ?)',
      [$userId, $name, $email, $phone, $instituteId, $course['course_name'] ?? '']);
    $sid = $conn->insert_id;
    q('UPDATE student SET enrollment_no = ? WHERE student_id = ?', [sprintf('SS%s%03d', date('Y'), $sid), $sid]);
    if ($course) {
        // Enrolled straight away so attendance and assignments work from day one.
        q('INSERT IGNORE INTO student_courses (student_id, course_id) VALUES (?, ?)', [$sid, (int) $course['course_id']]);
    }
    return [$sid, $temp];
}

/** Validation shared by the add form and the CSV import. Returns a list of problems (empty = fine). */
function student_problems(string $name, string $email, string $phone): array
{
    $bad = [];
    if (mb_strlen($name) < 3 || mb_strlen($name) > 100)          $bad[] = 'Name must be 3 to 100 characters.';
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 100) $bad[] = 'Email address is not valid.';
    if ($phone !== '' && !preg_match('/^[0-9]{10}$/', $phone))   $bad[] = 'Phone must be 10 digits.';
    return $bad;
}

// ---------------------------------------------------------------- file uploads
/** What a student may attach to a submission: extension => accepted MIME types (checked from the file content). */
const ATTACHMENT_TYPES = [
    'pdf'  => ['application/pdf'],
    'txt'  => ['text/plain'],
    'png'  => ['image/png'],
    'jpg'  => ['image/jpeg'],
    'jpeg' => ['image/jpeg'],
    'zip'  => ['application/zip', 'application/x-zip-compressed'],
    'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip'],
];

/**
 * Checks and stores an uploaded attachment.
 * Returns [stored path, original name] on success, or a sentence describing the problem.
 * The file gets a random name with a fixed extension and lives in a folder the web server never serves.
 */
function store_attachment(array $file, string $prefix)
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
        return 'The file could not be uploaded. Please try again.';
    }
    if ($file['size'] > MAX_UPLOAD_BYTES) {
        return 'The file is larger than ' . (MAX_UPLOAD_BYTES / 1048576) . ' MB.';
    }
    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!isset(ATTACHMENT_TYPES[$ext])) {
        return 'Allowed file types: ' . implode(', ', array_keys(ATTACHMENT_TYPES)) . '.';
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    if (!in_array($mime, ATTACHMENT_TYPES[$ext], true)) {
        return 'The file content does not match its extension.';
    }
    $dir = __DIR__ . '/../uploads/submissions';
    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
    }
    $stored = 'uploads/submissions/' . $prefix . '_' . bin2hex(random_bytes(12)) . '.' . $ext;
    if (!move_uploaded_file($file['tmp_name'], __DIR__ . '/../' . $stored)) {
        return 'The file could not be saved.';
    }
    $name = mb_substr(preg_replace('/[^\w .()\-]+/u', '_', basename($file['name'])), 0, 120);
    return [$stored, $name];
}

function delete_attachment(?string $path): void
{
    if ($path && strpos($path, 'uploads/submissions/') === 0 && strpos($path, '..') === false && is_file(__DIR__ . '/../' . $path)) {
        @unlink(__DIR__ . '/../' . $path);
    }
}

/** Profile pictures: real images only, 2 MB at most, stored under a random name. Returns the path or an error sentence. */
function store_avatar(array $file, int $userId)
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
        return 'The picture could not be uploaded.';
    }
    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    $ok = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'gif' => 'image/gif'];
    if (!isset($ok[$ext]) || $ok[$ext] !== $mime || @getimagesize($file['tmp_name']) === false) {
        return 'Use a JPG, PNG or GIF picture.';
    }
    if ($file['size'] > 2 * 1024 * 1024) {
        return 'The picture must be 2 MB or smaller.';
    }
    if (!is_dir(__DIR__ . '/../uploads/profiles')) {
        mkdir(__DIR__ . '/../uploads/profiles', 0755, true);
    }
    $path = 'uploads/profiles/user_' . $userId . '_' . bin2hex(random_bytes(6)) . '.' . $ext;
    return move_uploaded_file($file['tmp_name'], __DIR__ . '/../' . $path) ? $path : 'The picture could not be saved.';
}

// ---------------------------------------------------------------- grading
/** Loads an assignment only if it belongs to one of this faculty member's courses, otherwise null. */
function faculty_assignment(int $fid, int $id): ?array
{
    return one('SELECT g.*, c.course_name, c.code FROM assignments g JOIN courses c ON c.course_id = g.course_id
                JOIN faculty_courses fc ON fc.course_id = g.course_id AND fc.faculty_id = ?
                WHERE g.assignment_id = ?', [$fid, $id]);
}

/**
 * Saves marks for one submission. Used by the grading form and by api/grade.php.
 * Returns an error sentence, or an array with the saved values and the new class average.
 */
function grade_submission(int $fid, array $a, int $submissionId, string $marks, string $remarks)
{
    if (!ctype_digit($marks) || (int) $marks > (int) $a['max_marks']) {
        return 'Marks must be a whole number from 0 to ' . (int) $a['max_marks'] . '.';
    }
    $sub = one('SELECT b.submission_id, b.marks, s.user_id FROM submissions b JOIN student s ON s.student_id = b.student_id
                WHERE b.submission_id = ? AND b.assignment_id = ?', [$submissionId, (int) $a['assignment_id']]);
    if (!$sub) {
        return 'This submission does not belong to the assignment.';
    }
    q('UPDATE submissions SET marks = ?, remarks = ?, graded_by = ?, graded_at = NOW() WHERE submission_id = ?',
      [(int) $marks, $remarks, $fid, $submissionId]);
    log_activity("Graded a submission for \"{$a['title']}\"");
    if ($sub['user_id']) {
        notify((int) $sub['user_id'], 'grade', ($sub['marks'] === null ? 'Marks posted: ' : 'Marks updated: ') . $a['title'],
            'You scored ' . (int) $marks . ' out of ' . (int) $a['max_marks'] . ' in ' . $a['course_name'] . '.', 'student_assignments.php?id=' . (int) $a['assignment_id']);
    }
    $stats = one('SELECT COUNT(*) AS graded, ROUND(AVG(marks), 1) AS average FROM submissions WHERE assignment_id = ? AND marks IS NOT NULL', [(int) $a['assignment_id']]);
    return ['marks' => (int) $marks, 'graded' => (int) $stats['graded'], 'average' => $stats['average'], 'percent' => (int) round(100 * (int) $marks / max(1, (int) $a['max_marks']))];
}

/** Weekly attendance percentage for the last $weeks weeks. Optional filters: faculty, institute, course. */
function attendance_trend(int $weeks = 10, ?int $facultyId = null, ?int $instituteId = null, ?int $courseId = null): array
{
    $sql = 'SELECT YEARWEEK(a.date, 1) AS yw, MIN(a.date) AS first_day, COUNT(*) AS total, SUM(a.status <> "Absent") AS attended, SUM(a.status = "Late") AS late
            FROM attendance a JOIN courses c ON c.course_id = a.course_id';
    $where = ['a.date >= CURDATE() - INTERVAL ? WEEK'];
    $params = [$weeks];
    if ($facultyId) {
        $sql .= ' JOIN faculty_courses fc ON fc.course_id = a.course_id AND fc.faculty_id = ?';
        array_unshift($params, $facultyId);
    }
    if ($instituteId) { $where[] = 'c.institute_id = ?'; $params[] = $instituteId; }
    if ($courseId)    { $where[] = 'a.course_id = ?';    $params[] = $courseId; }
    $out = ['labels' => [], 'percent' => [], 'late' => []];
    foreach (rows($sql . ' WHERE ' . implode(' AND ', $where) . ' GROUP BY yw ORDER BY yw', $params) as $w) {
        $monday = date('d M', strtotime('monday this week', strtotime($w['first_day'])));
        $out['labels'][] = $monday;
        $out['percent'][] = (int) round(100 * $w['attended'] / max(1, $w['total']));
        $out['late'][] = (int) round(100 * $w['late'] / max(1, $w['total']));
    }
    return $out;
}
