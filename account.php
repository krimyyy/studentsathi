<?php
// My Account: profile summary and password change, for every role.
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/layout.php';
require_role('admin', 'faculty', 'student');

$user = one('SELECT full_name, email, role, password, last_login, created_at FROM users WHERE user_id = ?', [current_user_id()]);
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $current = (string) ($_POST['current_password'] ?? '');
    $new     = (string) ($_POST['new_password'] ?? '');
    $confirm = (string) ($_POST['confirm_password'] ?? '');

    if (!password_verify($current, $user['password']))  $errors[] = 'Your current password is not correct.';
    if (strlen($new) < 8 || !preg_match('/[A-Za-z]/', $new) || !preg_match('/[0-9]/', $new))
                                                        $errors[] = 'The new password needs at least 8 characters with a letter and a number.';
    if ($new !== $confirm)                              $errors[] = 'The two new passwords do not match.';
    if ($new === $current)                              $errors[] = 'Choose a password different from the current one.';

    if (!$errors) {
        q('UPDATE users SET password = ?, must_change_password = 0 WHERE user_id = ?', [password_hash($new, PASSWORD_DEFAULT), current_user_id()]);
        $_SESSION['must_change_password'] = false;
        session_regenerate_id(true);
        log_activity('Changed password');
        flash('Password changed.');
        redirect(HOME_PAGE[current_role()]);
    }
}

portal_header('My Account', 'bi-person-circle');
?>
<?php if (!empty($_SESSION['must_change_password'])): ?>
  <div class="alert alert-warning">You signed in with a temporary password. Please set your own password to continue.</div>
<?php endif; ?>
<?php if ($errors): ?>
  <div class="alert alert-danger"><ul class="mb-0 ps-3"><?php foreach ($errors as $x) echo '<li>' . e($x) . '</li>'; ?></ul></div>
<?php endif; ?>

<div class="row g-3">
  <div class="col-lg-5">
    <div class="card"><div class="card-header">Profile</div>
      <div class="card-body">
        <dl class="row mb-0 small">
          <dt class="col-4">Name</dt><dd class="col-8"><?= e($user['full_name']) ?></dd>
          <dt class="col-4">Email</dt><dd class="col-8"><?= e($user['email']) ?></dd>
          <dt class="col-4">Role</dt><dd class="col-8"><?= e(ucfirst($user['role'])) ?></dd>
          <dt class="col-4">Member since</dt><dd class="col-8"><?= nice_date($user['created_at']) ?></dd>
          <dt class="col-4">Last sign-in</dt><dd class="col-8 mb-0"><?= nice_date($user['last_login'], 'd M Y, H:i') ?></dd>
        </dl>
      </div>
    </div>
    <div class="card mt-3"><div class="card-header">What this account can do</div>
      <div class="card-body small">
        <?php foreach (PERMISSIONS[current_role()] as $p): ?>
          <span class="badge text-bg-light border me-1 mb-1"><?= e($p) ?></span>
        <?php endforeach; ?>
      </div>
    </div>
  </div>
  <div class="col-lg-7">
    <div class="card"><div class="card-header">Change password</div>
      <div class="card-body">
        <form method="POST" action="account.php" autocomplete="off">
          <div class="mb-3"><label class="form-label small" for="cp">Current password</label>
            <input type="password" class="form-control" id="cp" name="current_password" required></div>
          <div class="mb-3"><label class="form-label small" for="np">New password</label>
            <input type="password" class="form-control" id="np" name="new_password" minlength="8" required>
            <div class="form-text">At least 8 characters, with a letter and a number.</div></div>
          <div class="mb-3"><label class="form-label small" for="np2">Confirm new password</label>
            <input type="password" class="form-control" id="np2" name="confirm_password" required></div>
          <button class="btn btn-primary btn-sm">Update password</button>
        </form>
      </div>
    </div>
  </div>
</div>
<?php portal_footer();
