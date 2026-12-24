<?php
// Admin: students. The table is loaded from api/students.php (search, filters, sort and paging in SQL).
// Also here: add, edit, delete, CSV export of the current view, and bulk CSV import with a validation report.
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/includes/data.php';
require_role('admin');
require_permission('students.manage');

const IMPORT_MAX_ROWS = 300;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $do = post('do');

    if ($do === 'create' || $do === 'update') {
        $sid = (int) post('student_id');
        $name = post('name', 100);
        $email = strtolower(post('email', 100));
        $phone = post('phone', 15);
        $instituteId = (int) post('institute_id');
        $courseId = (int) post('course_id');
        $bad = student_problems($name, $email, $phone);
        if (!scalar('SELECT 1 FROM institutes WHERE institute_id = ?', [$instituteId])) $bad[] = 'Choose an institute.';
        $course = $courseId ? one('SELECT course_id, course_name FROM courses WHERE course_id = ? AND institute_id = ?', [$courseId, $instituteId]) : null;
        if ($courseId && !$course) $bad[] = 'That course does not belong to the chosen institute.';

        if ($do === 'create') {
            if (!$bad && scalar('SELECT 1 FROM users WHERE email = ?', [$email])) $bad[] = 'An account with this email already exists.';
            if ($bad) {
                flash(implode(' ', $bad), 'error');
            } else {
                $conn->begin_transaction();
                [$newId, $temp] = create_student($name, $email, $phone, $instituteId, $course);
                $conn->commit();
                log_activity('Added student ' . $name);
                flash("Student added. Sign-in email: $email. Give them this temporary password; it is shown only once.", 'success', $temp);
            }
        } else {
            $current = one('SELECT student_id, user_id, email FROM student WHERE student_id = ?', [$sid]);
            if (!$current) $bad[] = 'Student not found.';
            if (!$bad && $email !== strtolower((string) $current['email']) && scalar('SELECT 1 FROM users WHERE email = ? AND user_id <> ?', [$email, (int) $current['user_id']])) {
                $bad[] = 'Another account already uses this email.';
            }
            if ($bad) {
                flash(implode(' ', $bad), 'error');
            } else {
                $conn->begin_transaction();
                q('UPDATE student SET full_name = ?, email = ?, phone = ?, institute_id = ?, course = ? WHERE student_id = ?',
                  [$name, $email, $phone, $instituteId, $course['course_name'] ?? '', $sid]);
                if ($current['user_id']) {          // keep the login in step with the profile
                    q('UPDATE users SET full_name = ?, email = ? WHERE user_id = ?', [$name, $email, (int) $current['user_id']]);
                }
                if ($course) {
                    q('INSERT IGNORE INTO student_courses (student_id, course_id) VALUES (?, ?)', [$sid, (int) $course['course_id']]);
                }
                $conn->commit();
                log_activity('Edited student ' . $name);
                flash('Student updated.');
            }
        }
        redirect('admin_mstudents.php');
    }

    if ($do === 'delete') {
        $s = one('SELECT student_id, user_id, full_name FROM student WHERE student_id = ?', [(int) post('student_id')]);
        if ($s) {
            foreach (rows('SELECT file_path FROM submissions WHERE student_id = ? AND file_path IS NOT NULL', [(int) $s['student_id']]) as $f) {
                delete_attachment($f['file_path']);
            }
            $conn->begin_transaction();
            q('DELETE FROM student WHERE student_id = ?', [(int) $s['student_id']]);
            if ($s['user_id']) {                    // the login goes too, so a deleted student cannot sign in
                q('DELETE FROM users WHERE user_id = ? AND role = "student"', [(int) $s['user_id']]);
            }
            $conn->commit();
            log_activity('Deleted student ' . $s['full_name']);
            flash('Student deleted, together with their login, attendance and submissions.');
        }
        redirect('admin_mstudents.php');
    }

    if ($do === 'reset_password') {
        $s = one('SELECT s.full_name, s.user_id, u.email FROM student s JOIN users u ON u.user_id = s.user_id WHERE s.student_id = ?', [(int) post('student_id')]);
        if ($s) {
            $temp = rtrim(strtr(base64_encode(random_bytes(7)), '+/', 'xy'), '=');
            q('UPDATE users SET password = ?, must_change_password = 1 WHERE user_id = ?', [password_hash($temp, PASSWORD_DEFAULT), (int) $s['user_id']]);
            q('DELETE FROM login_attempts WHERE email = ?', [$s['email']]);
            log_activity('Reset the password of student ' . $s['full_name']);
            flash("New temporary password for {$s['full_name']}. It is shown only once and must be changed at the next sign-in.", 'success', $temp);
        }
        redirect('admin_mstudents.php');
    }

    // ------------------------------------------------------------ CSV import, step 1: read and check every line
    if ($do === 'import_preview') {
        require_permission('students.import');
        $file = $_FILES['csv'] ?? [];
        $problem = '';
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK)                 $problem = 'Choose a CSV file to upload.';
        elseif ($file['size'] > 512 * 1024)                                          $problem = 'The file is larger than 512 KB.';
        elseif (strtolower(pathinfo($file['name'], PATHINFO_EXTENSION)) !== 'csv')   $problem = 'Only .csv files are accepted.';
        elseif (!is_uploaded_file($file['tmp_name']))                                $problem = 'Upload failed. Try again.';
        if ($problem) {
            flash($problem, 'error');
            redirect('admin_mstudents.php?import=1');
        }

        $handle = fopen($file['tmp_name'], 'r');
        $head = fgetcsv($handle) ?: [];
        $head = array_map(fn($h) => strtolower(trim(preg_replace('/^\xEF\xBB\xBF/', '', (string) $h))), $head);
        $col = array_flip($head);
        if (!isset($col['name'], $col['email'], $col['institute'])) {
            fclose($handle);
            flash('The first line must name the columns: name, email, phone, institute, course.', 'error');
            redirect('admin_mstudents.php?import=1');
        }

        $institutes = [];
        foreach (rows('SELECT institute_id, name FROM institutes') as $i) { $institutes[strtolower($i['name'])] = (int) $i['institute_id']; }
        $courses = [];
        foreach (rows('SELECT course_id, institute_id, course_name, code FROM courses') as $c) {
            $courses[(int) $c['institute_id']][strtolower($c['course_name'])] = $c;
            if ($c['code']) { $courses[(int) $c['institute_id']][strtolower($c['code'])] = $c; }
        }

        $parsed = [];
        $seen = [];
        $line = 1;
        while (($cells = fgetcsv($handle)) !== false && count($parsed) < IMPORT_MAX_ROWS) {
            $line++;
            if ($cells === [null] || trim(implode('', $cells)) === '') continue;      // blank line
            $get = fn(string $k, int $max) => mb_substr(trim((string) ($cells[$col[$k] ?? -1] ?? '')), 0, $max);
            $r = ['line' => $line, 'name' => $get('name', 120), 'email' => strtolower($get('email', 120)), 'phone' => preg_replace('/[\s\-]/', '', $get('phone', 20)),
                  'institute' => $get('institute', 150), 'course' => $get('course', 150), 'institute_id' => 0, 'course_id' => 0];
            $errors = student_problems($r['name'], $r['email'], $r['phone']);
            $r['institute_id'] = $institutes[strtolower($r['institute'])] ?? 0;
            if (!$r['institute_id']) {
                $errors[] = 'Institute not found.';
            } elseif ($r['course'] !== '') {
                $match = $courses[$r['institute_id']][strtolower($r['course'])] ?? null;
                if ($match) { $r['course_id'] = (int) $match['course_id']; $r['course'] = $match['course_name']; }
                else        { $errors[] = 'Course not found in that institute.'; }
            }
            if (isset($seen[$r['email']]))                                             $errors[] = 'Same email as line ' . $seen[$r['email']] . '.';
            elseif ($r['email'] && scalar('SELECT 1 FROM users WHERE email = ?', [$r['email']])) $errors[] = 'An account with this email already exists.';
            $seen[$r['email']] = $seen[$r['email']] ?? $line;
            $r['errors'] = $errors;
            $parsed[] = $r;
        }
        $more = fgetcsv($handle) !== false;
        fclose($handle);
        if (!$parsed) {
            flash('The file has a header but no student lines.', 'error');
            redirect('admin_mstudents.php?import=1');
        }
        $_SESSION['import'] = ['file' => mb_substr(basename($file['name']), 0, 80), 'rows' => $parsed, 'truncated' => $more];
        redirect('admin_mstudents.php?import=review');
    }

    // ------------------------------------------------------------ CSV import, step 2: create the valid lines
    if ($do === 'import_commit') {
        require_permission('students.import');
        $created = [];
        $conn->begin_transaction();
        foreach ($_SESSION['import']['rows'] ?? [] as $r) {
            if ($r['errors'] || scalar('SELECT 1 FROM users WHERE email = ?', [$r['email']])) continue;
            $course = $r['course_id'] ? ['course_id' => $r['course_id'], 'course_name' => $r['course']] : null;
            [$sid, $temp] = create_student($r['name'], $r['email'], $r['phone'], $r['institute_id'], $course);
            $created[] = [sprintf('SS%s%03d', date('Y'), $sid), $r['name'], $r['email'], $temp];
        }
        $conn->commit();
        unset($_SESSION['import']);
        $_SESSION['import_created'] = $created;
        log_activity('Imported ' . count($created) . ' students from CSV');
        flash(count($created) . ' students imported.');
        redirect('admin_mstudents.php?import=done');
    }

    if ($do === 'import_cancel') {
        unset($_SESSION['import']);
        redirect('admin_mstudents.php');
    }
}

$institutes = rows('SELECT institute_id, name FROM institutes ORDER BY name');
$courses = rows('SELECT course_id, course_name, code, institute_id FROM courses ORDER BY course_name');
$total = (int) scalar('SELECT COUNT(*) FROM student');
$review = ($_GET['import'] ?? '') === 'review' ? ($_SESSION['import'] ?? null) : null;
$done = ($_GET['import'] ?? '') === 'done' && !empty($_SESSION['import_created']);

function institute_options(array $institutes): string
{
    $html = '<option value="">Choose an institute</option>';
    foreach ($institutes as $i) { $html .= '<option value="' . (int) $i['institute_id'] . '">' . e($i['name']) . '</option>'; }
    return $html;
}
function course_options(array $courses): string
{
    $html = '<option value="">No course yet</option>';
    foreach ($courses as $c) { $html .= '<option value="' . (int) $c['course_id'] . '" data-institute="' . (int) $c['institute_id'] . '">' . e($c['course_name']) . '</option>'; }
    return $html;
}

portal_header('Students', '', $total . ' students with a login');

// ---------------------------------------------------------------- import: review screen
if ($review):
    $good = count(array_filter($review['rows'], fn($r) => !$r['errors']));
    $badCount = count($review['rows']) - $good; ?>
  <a href="admin_mstudents.php" class="back-link"><i class="bi bi-arrow-left"></i> Students</a>
  <div class="page-head">
    <div><h2>Check the import</h2><p><span class="mono"><?= e($review['file']) ?></span> · <?= count($review['rows']) ?> lines read<?= $review['truncated'] ? ' (only the first ' . IMPORT_MAX_ROWS . ' are used)' : '' ?>. Nothing is saved until you confirm.</p></div>
    <div class="page-actions">
      <?php if ($badCount): ?><a class="btn btn-ghost" href="admin_export.php?what=import_errors"><i class="bi bi-download"></i>Error report (CSV)</a><?php endif; ?>
      <form method="POST"><input type="hidden" name="do" value="import_cancel"><button class="btn btn-ghost">Cancel</button></form>
      <form method="POST"><input type="hidden" name="do" value="import_commit"><button class="btn btn-primary" <?= $good ? '' : 'disabled' ?>><i class="bi bi-check2"></i>Import <?= $good ?> valid students</button></form>
    </div>
  </div>
  <div class="row g-3 mb-3">
    <?= kpi('Ready to import', $good, 'bi-check2-circle', 'Lines that passed every check', 'ok') ?>
    <?= kpi('With problems', $badCount, 'bi-exclamation-triangle', $badCount ? 'These lines are skipped' : 'No problems found', $badCount ? 'bad' : 'ok') ?>
  </div>
  <div class="card" data-table data-page-size="25">
    <div class="toolbar">
      <div class="input-icon"><i class="bi bi-search"></i><input type="search" class="form-control form-control-sm" placeholder="Search lines" aria-label="Search lines" data-table-search></div>
      <select class="form-select form-select-sm" data-table-filter="5" aria-label="Filter by result"><option value="">All lines</option><option>Ready</option><option>Problem</option></select>
    </div>
    <div class="table-responsive"><table class="table table-stack">
      <thead><tr><th data-sort="num">Line</th><th data-sort="text">Name</th><th data-sort="text">Email</th><th>Phone</th><th data-sort="text">Institute and course</th><th data-sort="text">Result</th></tr></thead>
      <tbody>
      <?php foreach ($review['rows'] as $r): ?>
        <tr>
          <td class="num" data-v="<?= (int) $r['line'] ?>"><?= (int) $r['line'] ?></td>
          <td data-v="<?= e($r['name']) ?>"><span class="cell-main"><?= e($r['name'] ?: '(empty)') ?></span></td>
          <td data-v="<?= e($r['email']) ?>"><?= e($r['email'] ?: '(empty)') ?></td>
          <td><?= e($r['phone'] ?: '–') ?></td>
          <td data-v="<?= e($r['institute']) ?>"><?= e($r['institute'] ?: '(empty)') ?><span class="cell-sub"><?= e($r['course'] ?: 'No course') ?></span></td>
          <td data-v="<?= $r['errors'] ? 'Problem' : 'Ready' ?>"><?= $r['errors'] ? chip('Problem', 'bad') . '<span class="cell-sub mt-1 text-bad">' . e(implode(' ', $r['errors'])) . '</span>' : chip('Ready', 'ok') ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
  </div>
  <?php portal_footer(); exit;
endif; ?>

<?php if ($done): ?>
  <div class="alert alert-success d-flex flex-wrap align-items-center gap-3"><i class="bi bi-check2-circle"></i>
    <span class="flex-grow-1"><?= count($_SESSION['import_created']) ?> students were imported. Each one has a temporary password and must change it at first sign-in. Download the list now; it can be downloaded only once.</span>
    <a class="btn btn-primary btn-sm" href="admin_export.php?what=import_logins"><i class="bi bi-download"></i>Download logins (CSV)</a>
  </div>
<?php endif; ?>

<div class="card" id="studentsCard" data-size="<?= (int) pref('rows', ROWS_PER_PAGE) ?>">
  <div class="toolbar">
    <div class="input-icon"><i class="bi bi-search"></i><input type="search" class="form-control form-control-sm" id="fQ" placeholder="Search name, email, phone or enrolment no." aria-label="Search students" value="<?= e($_GET['q'] ?? '') ?>"></div>
    <select class="form-select form-select-sm" id="fInstitute" aria-label="Filter by institute"><option value="">All institutes</option>
      <?php foreach ($institutes as $i): ?><option value="<?= (int) $i['institute_id'] ?>"><?= e($i['name']) ?></option><?php endforeach; ?></select>
    <select class="form-select form-select-sm" id="fCourse" aria-label="Filter by course"><option value="">All courses</option>
      <?php foreach ($courses as $c): ?><option value="<?= (int) $c['course_id'] ?>"><?= e($c['course_name']) ?></option><?php endforeach; ?></select>
    <select class="form-select form-select-sm" id="fStatus" aria-label="Filter by standing"><option value="">Any standing</option><option value="risk" <?= ($_GET['status'] ?? '') === 'risk' ? 'selected' : '' ?>>Needs attention</option><option value="ok">On track</option></select>
    <span class="spacer"></span>
    <a class="btn btn-ghost btn-sm" id="exportLink" href="admin_export.php?what=students"><i class="bi bi-download"></i>Export CSV</a>
    <button type="button" class="btn btn-ghost btn-sm" data-bs-toggle="modal" data-bs-target="#importModal"><i class="bi bi-upload"></i>Import CSV</button>
    <button type="button" class="btn btn-primary btn-sm" id="addBtn"><i class="bi bi-plus-lg"></i>Add student</button>
  </div>
  <div class="table-responsive">
    <table class="table table-stack" id="studentsTable">
      <thead><tr>
        <th data-key="name" tabindex="0">Student</th><th data-key="institute" tabindex="0">Institute and programme</th>
        <th data-key="attendance" tabindex="0" style="min-width:150px">Attendance</th><th data-key="score" tabindex="0">Score</th>
        <th data-key="joined" tabindex="0">Joined</th><th><span class="visually-hidden">Actions</span></th>
      </tr></thead>
      <tbody aria-live="polite"></tbody>
    </table>
  </div>
  <div class="table-foot"><span id="studentsInfo">Loading students</span><div class="pager" id="studentsPager"></div></div>
</div>

<!-- add / edit -->
<div class="modal fade" id="studentModal" tabindex="-1" aria-labelledby="studentTitle" aria-hidden="true" data-auto-open><div class="modal-dialog modal-dialog-centered"><form class="modal-content" method="POST" action="admin_mstudents.php" id="studentForm">
  <div class="modal-header"><h2 class="modal-title" id="studentTitle">Add student</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
  <div class="modal-body">
    <input type="hidden" name="do" value="create"><input type="hidden" name="student_id" value="">
    <div class="mb-3"><label class="form-label" for="s_name">Full name</label><input class="form-control" id="s_name" name="name" minlength="3" maxlength="100" required></div>
    <div class="row g-3 mb-3">
      <div class="col-sm-7"><label class="form-label" for="s_email">Email (used to sign in)</label><input type="email" class="form-control" id="s_email" name="email" maxlength="100" required></div>
      <div class="col-sm-5"><label class="form-label" for="s_phone">Phone</label><input class="form-control" id="s_phone" name="phone" pattern="[0-9]{10}" maxlength="10" inputmode="numeric" placeholder="10 digits"></div>
    </div>
    <div class="mb-3"><label class="form-label" for="s_inst">Institute</label><select class="form-select" id="s_inst" name="institute_id" required><?= institute_options($institutes) ?></select></div>
    <div class="mb-1"><label class="form-label" for="s_course">Main course</label><select class="form-select" id="s_course" name="course_id"><?= course_options($courses) ?></select>
      <div class="form-text">The student is enrolled in this course straight away. More courses can be added in Course Allocation.</div></div>
    <p class="form-text mb-0 mt-3" id="studentHint">A login is created with a random temporary password. It is shown to you once and the student must change it at first sign-in.</p>
  </div>
  <div class="modal-footer"><button type="button" class="btn btn-ghost" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary" id="studentSave">Add student</button></div>
</form></div></div>

<!-- import -->
<div class="modal fade" id="importModal" tabindex="-1" aria-labelledby="importTitle" aria-hidden="true" data-auto-open="import"><div class="modal-dialog modal-dialog-centered"><form class="modal-content" method="POST" action="admin_mstudents.php" enctype="multipart/form-data">
  <div class="modal-header"><h2 class="modal-title" id="importTitle">Import students from CSV</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
  <div class="modal-body">
    <input type="hidden" name="do" value="import_preview">
    <ol class="small text-2 ps-3 mb-3">
      <li>Download the <a href="admin_export.php?what=import_template">template</a>. Columns: <span class="mono">name, email, phone, institute, course</span>.</li>
      <li>Institute must match a name in the system. Course is optional and can be the course name or its code.</li>
      <li>Upload the file. Every line is checked and you see the result before anything is saved.</li>
    </ol>
    <label class="dropzone d-block" for="csv"><i class="bi bi-filetype-csv"></i><b id="csvName">Choose a CSV file</b><span>Up to <?= IMPORT_MAX_ROWS ?> students, 512 KB at most</span>
      <input type="file" class="visually-hidden" id="csv" name="csv" accept=".csv,text/csv" required></label>
  </div>
  <div class="modal-footer"><button type="button" class="btn btn-ghost" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary"><i class="bi bi-search"></i>Check file</button></div>
</form></div></div>

<form method="POST" action="admin_mstudents.php" id="rowAction" hidden><input type="hidden" name="do"><input type="hidden" name="student_id"></form>
<?php portal_footer(['assets/js/students.js']);
