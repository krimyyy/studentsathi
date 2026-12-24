<?php
/**
 * Sign-in for all three roles. After a successful login the user is sent to
 * the dashboard that belongs to their role.
 *
 * Changes from the 2025 version: bcrypt only (MD5 removed), lock-out after
 * repeated failures, new session id on login, CSRF token, and no JavaScript
 * alerts that revealed whether an email address exists.
 */
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/layout.php';

if (current_user_id()) {
    redirect(HOME_PAGE[current_role()] ?? 'logout.php');
}

$error = '';
$email = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $email = strtolower(post('email', 100));
    $password = (string) ($_POST['password'] ?? '');
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';

    $failures = (int) scalar(
        'SELECT COUNT(*) FROM login_attempts WHERE ip = ? AND email = ? AND attempted_at > NOW() - INTERVAL ? MINUTE',
        [$ip, $email, LOGIN_LOCK_MINUTES]
    );

    if ($failures >= MAX_LOGIN_ATTEMPTS) {
        $error = 'Too many failed attempts. Please wait ' . LOGIN_LOCK_MINUTES . ' minutes and try again.';
    } else {
        $user = one('SELECT user_id, full_name, password, role, must_change_password, system_settings FROM users WHERE email = ?', [$email]);

        if ($user && password_verify($password, $user['password'])) {
            session_regenerate_id(true);                 // prevents session fixation
            $_SESSION['user_id']   = (int) $user['user_id'];
            $_SESSION['full_name'] = $user['full_name'];
            $_SESSION['role']      = $user['role'];
            $_SESSION['last_seen'] = time();
            $_SESSION['must_change_password'] = (bool) $user['must_change_password'];
            load_prefs($user['system_settings']);

            // Move the hash to the current algorithm settings if they have changed.
            if (password_needs_rehash($user['password'], PASSWORD_DEFAULT)) {
                q('UPDATE users SET password = ? WHERE user_id = ?', [password_hash($password, PASSWORD_DEFAULT), (int) $user['user_id']]);
            }
            q('UPDATE users SET last_login = NOW() WHERE user_id = ?', [(int) $user['user_id']]);
            q('DELETE FROM login_attempts WHERE ip = ? AND email = ?', [$ip, $email]);
            log_activity('Signed in');

            redirect($user['must_change_password'] ? 'account.php' : HOME_PAGE[$user['role']]);
        }

        q('INSERT INTO login_attempts (ip, email) VALUES (?, ?)', [$ip, $email]);
        $error = 'Incorrect email or password.';         // one message for both cases
    }
}
?>
<!DOCTYPE html>
<html lang="en" data-bs-theme="dark">
<head>
  <?= head_assets('Sign in') ?>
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
    <div class="auth-box">
      <h1>Sign in</h1>
      <p>Use the account given to you by your institute.</p>

      <?php if (isset($_GET['expired'])): ?>
        <div class="alert alert-info" role="status"><i class="bi bi-clock-history"></i><span>You were signed out after 30 minutes of inactivity.</span></div>
      <?php elseif (isset($_GET['registered'])): ?>
        <div class="alert alert-success" role="status"><i class="bi bi-check-circle"></i><span>Account created. You can sign in now.</span></div>
      <?php elseif (isset($_GET['bye'])): ?>
        <div class="alert alert-success" role="status"><i class="bi bi-check-circle"></i><span>You have been signed out.</span></div>
      <?php endif; ?>
      <?php if ($error): ?><div class="alert alert-danger" role="alert"><i class="bi bi-exclamation-octagon"></i><span><?= e($error) ?></span></div><?php endif; ?>

      <form action="login.php" method="POST" novalidate>
        <?= csrf_field() ?>
        <div class="mb-3">
          <label class="form-label" for="email">Email</label>
          <div class="input-icon"><i class="bi bi-envelope"></i>
            <input type="email" class="form-control" id="email" name="email" placeholder="you@institute.edu" value="<?= e($email) ?>" autocomplete="username" required autofocus></div>
        </div>
        <div class="mb-4">
          <label class="form-label" for="password">Password</label>
          <div class="input-icon"><i class="bi bi-lock"></i>
            <input type="password" class="form-control" id="password" name="password" placeholder="Your password" autocomplete="current-password" required>
            <button type="button" class="icon-btn peek" aria-label="Show password" aria-pressed="false"><i class="bi bi-eye"></i></button></div>
        </div>
        <button type="submit" class="btn btn-primary btn-lg w-100">Sign in <i class="bi bi-arrow-right"></i></button>
      </form>
      <p class="text-2 small mt-4 mb-0">New student? <a href="register.php">Create an account</a>. Faculty accounts are created by the admin.</p>
    </div>
    <p class="auth-foot mb-0">Signed out automatically after 30 minutes without activity. Five wrong passwords lock sign-in for <?= LOGIN_LOCK_MINUTES ?> minutes.</p>
  </main>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="assets/js/app.js"></script>
</body>
</html>
