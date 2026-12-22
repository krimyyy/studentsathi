<?php
/**
 * Student self-registration.
 * (In the 2025 version this page was an "Admin Registration" form that did not
 * save anything. Letting the public create admin accounts would be a security
 * hole, so only student accounts can be created here; admins add faculty.)
 */
require_once __DIR__ . '/includes/auth.php';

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
        redirect('login.php?registered=1');
    }
}

$institutes = rows('SELECT institute_id, name FROM institutes ORDER BY name');
$courses    = rows('SELECT course_id, course_name, institute_id FROM courses ORDER BY course_name');
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
  <title>Student Registration | StudentSathi</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet" />
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css" rel="stylesheet" />
  <link href="assets/css/auth.css" rel="stylesheet" />
</head>
<body class="auth-page">

<a href="home.html" class="top-logo">
  <img src="logo.png" alt="StudentSathi Logo">
  <span>StudentSathi</span>
</a>

<div class="login-container">
  <div class="login-card">
    <div class="login-image"></div>
    <div class="login-form">
      <h3 class="login-heading">Student Registration</h3>

      <?php if ($errors): ?>
        <div class="alert alert-danger py-2" role="alert">
          <ul class="mb-0 ps-3"><?php foreach ($errors as $err) echo '<li>' . e($err) . '</li>'; ?></ul>
        </div>
      <?php endif; ?>

      <form method="POST" action="register.php" novalidate>
        <?= csrf_field() ?>
        <div class="form-group">
          <i class="bi bi-person-fill"></i>
          <input type="text" class="form-control" name="full_name" placeholder="Full Name" maxlength="100" value="<?= e($form['full_name']) ?>" required>
        </div>
        <div class="form-group">
          <i class="bi bi-envelope-fill"></i>
          <input type="email" class="form-control" name="email" placeholder="Email Address" maxlength="100" value="<?= e($form['email']) ?>" required>
        </div>
        <div class="form-group">
          <i class="bi bi-telephone-fill"></i>
          <input type="tel" class="form-control" name="phone" placeholder="Phone Number (10 digits)" maxlength="10" value="<?= e($form['phone']) ?>" required>
        </div>
        <div class="form-group">
          <i class="bi bi-bank"></i>
          <select class="form-select" name="institute_id" id="institute" required>
            <option value="">Select Institute</option>
            <?php foreach ($institutes as $i): ?>
              <option value="<?= (int) $i['institute_id'] ?>" <?= $form['institute_id'] == $i['institute_id'] ? 'selected' : '' ?>><?= e($i['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group">
          <i class="bi bi-book"></i>
          <select class="form-select" name="course_id" id="course" required>
            <option value="">Select Course</option>
            <?php foreach ($courses as $c): ?>
              <option value="<?= (int) $c['course_id'] ?>" data-institute="<?= (int) $c['institute_id'] ?>" <?= $form['course_id'] == $c['course_id'] ? 'selected' : '' ?>><?= e($c['course_name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group">
          <i class="bi bi-lock-fill"></i>
          <input type="password" class="form-control" name="password" placeholder="Password" minlength="8" required>
        </div>
        <p class="hint">At least 8 characters, with a letter and a number.</p>
        <div class="form-group">
          <i class="bi bi-lock-fill"></i>
          <input type="password" class="form-control" name="confirm_password" placeholder="Confirm Password" required>
        </div>

        <div class="d-grid mb-2">
          <button type="submit" class="btn btn-custom">Register</button>
        </div>
        <div class="text-center">
          <small class="text-muted">Already have an account? <a href="login.php" class="text-blue">Login here</a></small>
        </div>
      </form>
    </div>
  </div>
</div>

<script>
// Show only the courses offered by the selected institute.
const institute = document.getElementById('institute');
const course = document.getElementById('course');
function filterCourses() {
  for (const option of course.options) {
    if (!option.value) continue;
    const match = option.dataset.institute === institute.value;
    option.hidden = !match;
    if (!match && option.selected) course.value = '';
  }
}
institute.addEventListener('change', filterCourses);
filterCourses();
</script>
</body>
</html>
