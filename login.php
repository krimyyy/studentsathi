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
        $user = one('SELECT user_id, full_name, password, role, must_change_password FROM users WHERE email = ?', [$email]);

        if ($user && password_verify($password, $user['password'])) {
            session_regenerate_id(true);                 // prevents session fixation
            $_SESSION['user_id']   = (int) $user['user_id'];
            $_SESSION['full_name'] = $user['full_name'];
            $_SESSION['role']      = $user['role'];
            $_SESSION['last_seen'] = time();
            $_SESSION['must_change_password'] = (bool) $user['must_change_password'];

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
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Login | StudentSathi</title>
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
      <h3 class="login-heading">Login</h3>

      <?php if (isset($_GET['expired'])): ?>
        <div class="alert alert-info py-2">You were signed out after 30 minutes of inactivity.</div>
      <?php elseif (isset($_GET['registered'])): ?>
        <div class="alert alert-success py-2">Account created. You can sign in now.</div>
      <?php elseif (isset($_GET['bye'])): ?>
        <div class="alert alert-success py-2">You have been signed out.</div>
      <?php endif; ?>
      <?php if ($error): ?><div class="alert alert-danger py-2" role="alert"><?= e($error) ?></div><?php endif; ?>

      <form action="login.php" method="POST" novalidate>
        <?= csrf_field() ?>
        <div class="form-group">
          <i class="bi bi-envelope-fill"></i>
          <input type="email" class="form-control" name="email" placeholder="Email" value="<?= e($email) ?>" required autofocus>
        </div>
        <div class="form-group">
          <i class="bi bi-lock-fill"></i>
          <input type="password" class="form-control" name="password" placeholder="Password" required>
        </div>
        <div class="d-grid mb-2">
          <button type="submit" class="btn btn-custom">LOGIN</button>
        </div>
        <div class="text-center">
          <small class="text-muted">New student? <a href="register.php" class="text-blue">Create an account</a></small>
        </div>
      </form>
    </div>
  </div>
</div>
</body>
</html>
