<?php
/**
 * Student self-registration.
 * (In the 2025 version this page was an "Admin Registration" form that did not
 * save anything. Letting the public create admin accounts would be a security
 * hole, so only student accounts can be created here; admins add faculty.)
 */
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/layout.php';

if (current_user_id()) {
    redirect(HOME_PAGE[current_role()]);
}

$errors = [];
$form = ['full_name' => '', 'email' => '', 'phone' => '', 'institute_id' => '', 'course_id' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $form = [
        'full_name'    => post('full_name', 100),
        'email'        => strtolower(post('email', 100)),
        'phone'        => post('phone', 15),
        'institute_id' => (int) post('institute_id'),
        'course_id'    => (int) post('course_id'),
    ];
    $password = (string) ($_POST['password'] ?? '');
    $confirm  = (string) ($_POST['confirm_password'] ?? '');

    if (mb_strlen($form['full_name']) < 3)                      $errors[] = 'Enter your full name.';
    if (!filter_var($form['email'], FILTER_VALIDATE_EMAIL))     $errors[] = 'Enter a valid email address.';
    if (!preg_match('/^[0-9]{10}$/', $form['phone']))           $errors[] = 'Enter a 10-digit phone number.';
    if (strlen($password) < 8 || !preg_match('/[A-Za-z]/', $password) || !preg_match('/[0-9]/', $password))
                                                                $errors[] = 'Password needs at least 8 characters with a letter and a number.';
    if ($password !== $confirm)                                 $errors[] = 'The two passwords do not match.';

    $course = one('SELECT course_id, course_name, institute_id FROM courses WHERE course_id = ?', [$form['course_id']]);
    if (!$course || (int) $course['institute_id'] !== $form['institute_id']) {
        $errors[] = 'Choose your institute and a course offered by it.';
    }
    if (!$errors && scalar('SELECT COUNT(*) FROM users WHERE email = ?', [$form['email']]) > 0) {
        $errors[] = 'An account with this email already exists.';
    }

    if (!$errors) {
        // Both inserts succeed together or not at all.
        $conn->begin_transaction();
        try {
            q('INSERT INTO users (full_name, email, password, role) VALUES (?, ?, ?, "student")',
              [$form['full_name'], $form['email'], password_hash($password, PASSWORD_DEFAULT)]);
            $userId = $conn->insert_id;
            q('INSERT INTO student (user_id, full_name, email, phone, institute_id, course) VALUES (?, ?, ?, ?, ?, ?)',
              [$userId, $form['full_name'], $form['email'], $form['phone'], $form['institute_id'], $course['course_name']]);
            $studentId = $conn->insert_id;
            q('UPDATE student SET enrollment_no = ? WHERE student_id = ?', [sprintf('SS%s%03d', date('Y'), $studentId), $studentId]);
            q('INSERT INTO student_courses (student_id, course_id) VALUES (?, ?)', [$studentId, $form['course_id']]);
            $conn->commit();
        } catch (Throwable $ex) {
            $conn->rollback();
            throw $ex;
        }
        q('INSERT INTO activity_log (activity, user_type, user_id, ip) VALUES (?, "Student", ?, ?)',
          ['Registered a new student account', $userId, $_SERVER['REMOTE_ADDR'] ?? '']);
        notify_admins('new_students', 'system', 'New student registered', $form['full_name'] . ' joined ' . $course['course_name'] . '.',
            'admin_mstudents.php?q=' . urlencode($form['email']));
        redirect('login.php?registered=1');
    }
}

$institutes = rows('SELECT institute_id, name FROM institutes ORDER BY name');
$courses    = rows('SELECT course_id, course_name, institute_id FROM courses ORDER BY course_name');
?>
<!DOCTYPE html>
<html lang="en" data-bs-theme="dark">
<head>
  <?= head_assets('Create a student account') ?>
</head>
<body>
<div class="auth">
  <aside class="auth-side">
    <a class="sb-brand p-0" href="home.html" style="height:auto"><?= brand_mark() ?><span class="brand-name">StudentSathi</span></a>
    <div>
      <h2>One portal for the admin office, the faculty room and every student.</h2>
      <p class="lead">Attendance, assignments, marks and messages in one place, with each person seeing only what belongs to them.</p>
      <ul class="auth-points">
        <li><i class="bi bi-shield-lock"></i><span><b>Role-based access</b>Every page and every JSON endpoint checks who is asking.</span></li>
        <li><i class="bi bi-calendar-check"></i><span><b>Attendance in seconds</b>A keyboard-friendly sheet marks a whole class quickly.</span></li>
        <li><i class="bi bi-graph-up"></i><span><b>Early warning</b>Low attendance and low scores are flagged before the term ends.</span></li>
      </ul>
    </div>
    <p class="small text-3 mb-0">Built with HTML, CSS, JavaScript, Bootstrap, PHP and MySQL.</p>
  </aside>
  <main class="auth-main">
    <div class="auth-top">
      <a class="sb-brand p-0 mobile-brand" href="home.html" style="height:auto"><?= brand_mark() ?><span class="brand-name">StudentSathi</span></a>
      <a class="back-link mb-0 d-none d-md-inline-flex" href="home.html"><i class="bi bi-arrow-left"></i> Back to home</a>
      <button type="button" class="icon-btn theme-toggle ms-auto" aria-label="Switch theme"><i class="bi bi-sun"></i><i class="bi bi-moon-stars"></i></button>
    </div>
    <div class="auth-box" style="max-width:460px">
      <h1>Create a student account</h1>
      <p>Pick your institute and main course. You can be enrolled in more courses later.</p>

      <?php if ($errors): ?>
        <div class="alert alert-danger" role="alert"><i class="bi bi-exclamation-octagon"></i>
          <ul><?php foreach ($errors as $err) echo '<li>' . e($err) . '</li>'; ?></ul>
        </div>
      <?php endif; ?>

      <form method="POST" action="register.php" novalidate>
        <?= csrf_field() ?>
        <div class="mb-3"><label class="form-label" for="full_name">Full name</label>
          <input type="text" class="form-control" id="full_name" name="full_name" maxlength="100" value="<?= e($form['full_name']) ?>" autocomplete="name" required></div>
        <div class="row g-3 mb-3">
          <div class="col-sm-7"><label class="form-label" for="email">Email</label>
            <input type="email" class="form-control" id="email" name="email" maxlength="100" value="<?= e($form['email']) ?>" autocomplete="email" required></div>
          <div class="col-sm-5"><label class="form-label" for="phone">Phone (10 digits)</label>
            <input type="tel" class="form-control" id="phone" name="phone" maxlength="10" inputmode="numeric" value="<?= e($form['phone']) ?>" autocomplete="tel-national" required></div>
        </div>
        <div class="mb-3"><label class="form-label" for="institute">Institute</label>
          <select class="form-select" name="institute_id" id="institute" required>
            <option value="">Select an institute</option>
            <?php foreach ($institutes as $i): ?>
              <option value="<?= (int) $i['institute_id'] ?>" <?= $form['institute_id'] == $i['institute_id'] ? 'selected' : '' ?>><?= e($i['name']) ?></option>
            <?php endforeach; ?>
          </select></div>
        <div class="mb-3"><label class="form-label" for="course">Course</label>
          <select class="form-select" name="course_id" id="course" required>
            <option value="">Select a course</option>
            <?php foreach ($courses as $c): ?>
              <option value="<?= (int) $c['course_id'] ?>" data-institute="<?= (int) $c['institute_id'] ?>" <?= $form['course_id'] == $c['course_id'] ? 'selected' : '' ?>><?= e($c['course_name']) ?></option>
            <?php endforeach; ?>
          </select></div>
        <div class="mb-3"><label class="form-label" for="password">Password</label>
          <div class="input-icon"><i class="bi bi-lock"></i>
            <input type="password" class="form-control" id="password" name="password" minlength="8" autocomplete="new-password" data-strength="#pw-meter" required>
            <button type="button" class="icon-btn peek" aria-label="Show password" aria-pressed="false"><i class="bi bi-eye"></i></button></div>
          <div id="pw-meter">
            <div class="strength" data-score="0"><i></i><i></i><i></i><i></i></div>
            <ul class="rules"><li data-rule="len">At least 8 characters</li><li data-rule="letter">A letter</li><li data-rule="digit">A number</li></ul>
          </div>
        </div>
        <div class="mb-4"><label class="form-label" for="confirm_password">Confirm password</label>
          <input type="password" class="form-control" id="confirm_password" name="confirm_password" autocomplete="new-password" required></div>
        <button type="submit" class="btn btn-primary btn-lg w-100">Create account</button>
      </form>
      <p class="text-2 small mt-4 mb-0">Already have an account? <a href="login.php">Sign in</a></p>
    </div>
  </main>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="assets/js/app.js"></script>
<script>
// Show only the courses offered by the selected institute.
(function () {
  var institute = document.getElementById('institute'), course = document.getElementById('course');
  function filterCourses() {
    Array.prototype.forEach.call(course.options, function (option) {
      if (!option.value) { return; }
      var match = option.dataset.institute === institute.value;
      option.hidden = !match;
      option.disabled = !match;
      if (!match && option.selected) { course.value = ''; }
    });
  }
  institute.addEventListener('change', filterCourses);
  filterCourses();
})();
</script>
</body>
</html>
