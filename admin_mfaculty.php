<?php
// Admin: faculty members and their logins.
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/layout.php';
require_role('admin');
require_permission('faculty.manage');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $do = post('do');
    $fid = (int) post('faculty_id');
    $name = post('name', 100);
    $email = strtolower(post('email', 100));
    $contact = post('contact', 20);
    $instituteId = (int) post('institute_id');
    $department = post('department', 100);
    $designation = post('designation', 100);

    if ($do === 'create' || $do === 'update') {
        $bad = [];
        if (mb_strlen($name) < 3)                                                   $bad[] = 'Name must be at least 3 characters.';
        if ($contact !== '' && !preg_match('/^[0-9+ \-]{7,20}$/', $contact))         $bad[] = 'Contact number is not valid.';
        if (!scalar('SELECT 1 FROM institutes WHERE institute_id = ?', [$instituteId])) $bad[] = 'Choose an institute.';
        if ($do === 'create') {
            if (!filter_var($email, FILTER_VALIDATE_EMAIL))                         $bad[] = 'Email address is not valid.';
            elseif (scalar('SELECT 1 FROM users WHERE email = ?', [$email]))        $bad[] = 'An account with this email already exists.';
        }
        if ($bad) {
            flash(implode(' ', $bad), 'error');
        } elseif ($do === 'create') {
            $conn->begin_transaction();
            [$userId, $temp] = create_login($name, $email, 'faculty');
            q('INSERT INTO faculty (user_id, name, contact, institute_id, department, designation) VALUES (?, ?, ?, ?, ?, ?)',
              [$userId, $name, $contact, $instituteId, $department, $designation]);
            $conn->commit();
            log_activity('Added faculty ' . $name);
            flash("Faculty member added. Sign-in email: $email. Give them this temporary password; it is shown only once.", 'success', $temp);
        } else {
            $current = one('SELECT user_id FROM faculty WHERE faculty_id = ?', [$fid]);
            if ($current) {
                q('UPDATE faculty SET name = ?, contact = ?, institute_id = ?, department = ?, designation = ? WHERE faculty_id = ?',
                  [$name, $contact, $instituteId, $department, $designation, $fid]);
                q('UPDATE users SET full_name = ? WHERE user_id = ?', [$name, (int) $current['user_id']]);
                log_activity('Edited faculty ' . $name);
                flash('Faculty member updated.');
            }
        }
    } elseif ($do === 'delete') {
        $f = one('SELECT user_id, name FROM faculty WHERE faculty_id = ?', [$fid]);
        if ($f) {
            // Deleting the login removes the faculty row and course allocations through the foreign keys.
            q('DELETE FROM users WHERE user_id = ? AND role = "faculty"', [(int) $f['user_id']]);
            log_activity('Deleted faculty ' . $f['name']);
            flash('Faculty member deleted. Their courses are now unassigned.');
        }
    } elseif ($do === 'reset_password') {
        $f = one('SELECT f.name, f.user_id, u.email FROM faculty f JOIN users u ON u.user_id = f.user_id WHERE f.faculty_id = ?', [$fid]);
        if ($f) {
            $temp = rtrim(strtr(base64_encode(random_bytes(7)), '+/', 'xy'), '=');
            q('UPDATE users SET password = ?, must_change_password = 1 WHERE user_id = ?', [password_hash($temp, PASSWORD_DEFAULT), (int) $f['user_id']]);
            q('DELETE FROM login_attempts WHERE email = ?', [$f['email']]);
            log_activity('Reset the password of faculty ' . $f['name']);
            flash("New temporary password for {$f['name']}. It is shown only once and must be changed at the next sign-in.", 'success', $temp);
        }
    }
    redirect('admin_mfaculty.php');
}

$institutes = rows('SELECT institute_id, name FROM institutes ORDER BY name');
$faculty = rows(
    'SELECT f.*, u.email, u.last_login, i.name AS institute,
            (SELECT GROUP_CONCAT(c.code ORDER BY c.code SEPARATOR ", ") FROM faculty_courses fc JOIN courses c ON c.course_id = fc.course_id WHERE fc.faculty_id = f.faculty_id) AS codes,
            (SELECT COUNT(*) FROM faculty_courses fc WHERE fc.faculty_id = f.faculty_id) AS courses,
            (SELECT COUNT(DISTINCT sc.student_id) FROM faculty_courses fc JOIN student_courses sc ON sc.course_id = fc.course_id WHERE fc.faculty_id = f.faculty_id) AS students,
            (SELECT COUNT(*) FROM submissions b JOIN assignments g ON g.assignment_id = b.assignment_id JOIN faculty_courses fc ON fc.course_id = g.course_id
              WHERE fc.faculty_id = f.faculty_id AND b.marks IS NULL) AS to_grade
     FROM faculty f JOIN users u ON u.user_id = f.user_id LEFT JOIN institutes i ON i.institute_id = f.institute_id ORDER BY f.name');

portal_header('Faculty', '', count($faculty) . ' faculty members');
?>
<div class="card" data-table>
  <div class="toolbar">
    <div class="input-icon"><i class="bi bi-search"></i><input type="search" class="form-control form-control-sm" placeholder="Search name, email or department" aria-label="Search faculty" data-table-search value="<?= e($_GET['q'] ?? '') ?>"></div>
    <select class="form-select form-select-sm" data-table-filter="1" aria-label="Filter by institute"><option value="">All institutes</option>
      <?php foreach ($institutes as $i): ?><option><?= e($i['name']) ?></option><?php endforeach; ?></select>
    <span class="spacer"></span>
    <button type="button" class="btn btn-primary btn-sm" data-new data-target="#facultyModal"><i class="bi bi-plus-lg"></i>Add faculty</button>
  </div>
  <div class="table-responsive"><table class="table table-stack">
    <thead><tr><th data-sort="text">Faculty member</th><th data-sort="text">Institute</th><th data-sort="num">Courses</th><th data-sort="num">Students</th><th data-sort="num">To grade</th><th data-sort="text">Last sign-in</th><th><span class="visually-hidden">Actions</span></th></tr></thead>
    <tbody>
    <?php foreach ($faculty as $f):
        $edit = ['faculty_id' => (int) $f['faculty_id'], 'name' => $f['name'], 'email' => $f['email'], 'contact' => $f['contact'], 'institute_id' => (int) $f['institute_id'],
                 'department' => $f['department'], 'designation' => $f['designation']]; ?>
      <tr>
        <td data-v="<?= e($f['name'] . ' ' . $f['email'] . ' ' . $f['department']) ?>" class="full"><?= person($f['name'], trim(($f['designation'] ?: 'Faculty') . ' · ' . $f['email'])) ?></td>
        <td data-v="<?= e($f['institute']) ?>"><?= e($f['institute'] ?: 'No institute') ?><span class="cell-sub"><?= e($f['department'] ?: 'No department') ?></span></td>
        <td data-v="<?= (int) $f['courses'] ?>"><?= $f['courses'] ? '<span class="num">' . (int) $f['courses'] . '</span><span class="cell-sub mono">' . e($f['codes']) . '</span>' : chip('None', 'warn') ?></td>
        <td data-v="<?= (int) $f['students'] ?>" class="num"><?= (int) $f['students'] ?></td>
        <td data-v="<?= (int) $f['to_grade'] ?>"><?= $f['to_grade'] ? '<span class="chip warn plain">' . (int) $f['to_grade'] . '</span>' : '<span class="text-3">0</span>' ?></td>
        <td data-v="<?= e($f['last_login'] ?: '0') ?>" class="text-nowrap"><?= $f['last_login'] ? e(time_ago($f['last_login'])) : '<span class="text-3">Never</span>' ?></td>
        <td class="actions">
          <button type="button" class="btn btn-ghost btn-sm" data-edit="<?= e(json_encode($edit)) ?>" data-target="#facultyModal">Edit</button>
          <div class="dropdown d-inline-block"><button type="button" class="btn btn-ghost btn-sm btn-icon" data-bs-toggle="dropdown" aria-expanded="false" aria-label="More actions for <?= e($f['name']) ?>"><i class="bi bi-three-dots"></i></button>
            <ul class="dropdown-menu dropdown-menu-end">
              <li><a class="dropdown-item" href="admin_allocation.php?faculty=<?= (int) $f['faculty_id'] ?>"><i class="bi bi-diagram-3"></i> Allocate courses</a></li>
              <li><form method="POST" data-confirm="Create a new temporary password for <?= e($f['name']) ?>? Their current password stops working." data-confirm-ok="Reset password">
                <input type="hidden" name="do" value="reset_password"><input type="hidden" name="faculty_id" value="<?= (int) $f['faculty_id'] ?>"><button class="dropdown-item"><i class="bi bi-key"></i> Reset password</button></form></li>
              <li><hr class="dropdown-divider"></li>
              <li><form method="POST" data-confirm="Delete <?= e($f['name']) ?> and their login? Their courses become unassigned. This cannot be undone.">
                <input type="hidden" name="do" value="delete"><input type="hidden" name="faculty_id" value="<?= (int) $f['faculty_id'] ?>"><button class="dropdown-item text-bad"><i class="bi bi-trash3"></i> Delete</button></form></li>
            </ul></div>
        </td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$faculty) echo empty_row(7, 'bi-person-badge', 'No faculty yet', 'Add the first faculty member with the button above.'); ?>
    </tbody>
  </table></div>
</div>

<div class="modal fade" id="facultyModal" tabindex="-1" aria-hidden="true" aria-label="Faculty form" data-noun="faculty" data-open-new><div class="modal-dialog modal-dialog-centered"><form class="modal-content" method="POST" action="admin_mfaculty.php">
  <div class="modal-header"><h2 class="modal-title">Add faculty</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
  <div class="modal-body">
    <input type="hidden" name="do" value="create"><input type="hidden" name="faculty_id" value="">
    <div class="mb-3"><label class="form-label" for="f_name">Full name</label><input class="form-control" id="f_name" name="name" minlength="3" maxlength="100" required></div>
    <div class="row g-3 mb-3">
      <div class="col-sm-7"><label class="form-label" for="f_email">Email (used to sign in)</label><input type="email" class="form-control" id="f_email" name="email" maxlength="100" required>
        <div class="form-text" data-when="edit" hidden>The sign-in email cannot be changed here.</div></div>
      <div class="col-sm-5"><label class="form-label" for="f_contact">Contact</label><input class="form-control" id="f_contact" name="contact" maxlength="20" inputmode="tel"></div>
    </div>
    <div class="mb-3"><label class="form-label" for="f_inst">Institute</label><select class="form-select" id="f_inst" name="institute_id" required><option value="">Choose an institute</option>
      <?php foreach ($institutes as $i): ?><option value="<?= (int) $i['institute_id'] ?>"><?= e($i['name']) ?></option><?php endforeach; ?></select></div>
    <div class="row g-3">
      <div class="col-sm-6"><label class="form-label" for="f_dept">Department</label><input class="form-control" id="f_dept" name="department" maxlength="100"></div>
      <div class="col-sm-6"><label class="form-label" for="f_desig">Designation</label><input class="form-control" id="f_desig" name="designation" maxlength="100" placeholder="Assistant Professor"></div>
    </div>
    <p class="form-text mb-0 mt-3" data-when="new">A login is created with a random temporary password, shown to you once.</p>
  </div>
  <div class="modal-footer"><button type="button" class="btn btn-ghost" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary" data-save>Add faculty</button></div>
</form></div></div>
<script>
document.querySelector('#facultyModal form').addEventListener('ss:filled', function () {
  this.elements.email.readOnly = this.elements.do.value === 'update';
});
</script>
<?php portal_footer(['assets/js/crud.js']);
