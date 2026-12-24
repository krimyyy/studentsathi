<?php
// My Account: profile with avatar, picture upload and password change, for every role.
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/includes/data.php';
require_role('admin', 'faculty', 'student');

$uid = current_user_id();
$user = one('SELECT full_name, email, role, password, profile_image, last_login, created_at FROM users WHERE user_id = ?', [$uid]);
$errors = [];
$forced = !empty($_SESSION['must_change_password']);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && post('do') === 'photo' && !$forced) {
    if (post('remove') === '1') {
        q('UPDATE users SET profile_image = NULL WHERE user_id = ?', [$uid]);
        flash('Profile picture removed.');
    } else {
        $stored = store_avatar($_FILES['profile_image'] ?? [], $uid);
        if (strpos($stored, 'uploads/profiles/') === 0) {
            q('UPDATE users SET profile_image = ? WHERE user_id = ?', [$stored, $uid]);
            log_activity('Changed profile picture');
            flash('Profile picture updated.');
        } else {
            flash($stored, 'error');
        }
    }
    // The old picture is removed from disk once it is no longer referenced.
    if ($user['profile_image'] && strpos($user['profile_image'], 'uploads/profiles/') === 0 && strpos($user['profile_image'], '..') === false
        && scalar('SELECT profile_image FROM users WHERE user_id = ?', [$uid]) !== $user['profile_image'] && is_file(__DIR__ . '/' . $user['profile_image'])) {
        @unlink(__DIR__ . '/' . $user['profile_image']);
    }
    redirect('account.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && post('do') === 'password') {
    $current = (string) ($_POST['current_password'] ?? '');
    $new     = (string) ($_POST['new_password'] ?? '');
    $confirm = (string) ($_POST['confirm_password'] ?? '');

    if (!password_verify($current, $user['password']))  $errors[] = 'Your current password is not correct.';
    if (strlen($new) < 8 || !preg_match('/[A-Za-z]/', $new) || !preg_match('/[0-9]/', $new))
                                                        $errors[] = 'The new password needs at least 8 characters with a letter and a number.';
    if ($new !== $confirm)                              $errors[] = 'The two new passwords do not match.';
    if ($new === $current)                              $errors[] = 'Choose a password different from the current one.';

    if (!$errors) {
        q('UPDATE users SET password = ?, must_change_password = 0 WHERE user_id = ?', [password_hash($new, PASSWORD_DEFAULT), $uid]);
        $_SESSION['must_change_password'] = false;
        session_regenerate_id(true);
        log_activity('Changed password');
        flash('Password changed.');
        redirect($forced ? HOME_PAGE[current_role()] : 'account.php');
    }
}

$extra = [];
if ($user['role'] === 'student' && ($s = current_student())) {
    $extra = ['Enrolment no.' => $s['enrollment_no'], 'Programme' => $s['course'], 'Phone' => $s['phone'],
              'Institute' => scalar('SELECT name FROM institutes WHERE institute_id = ?', [(int) $s['institute_id']])];
} elseif ($user['role'] === 'faculty' && ($f = current_faculty())) {
    $extra = ['Designation' => $f['designation'], 'Department' => $f['department'], 'Contact' => $f['contact'],
              'Institute' => scalar('SELECT name FROM institutes WHERE institute_id = ?', [(int) $f['institute_id']])];
}
$recent = rows('SELECT activity, timestamp, ip FROM activity_log WHERE user_id = ? ORDER BY log_id DESC LIMIT 6', [$uid]);

portal_header('My Account', '', 'Profile, picture and password');
?>
<?php if ($forced): ?>
  <div class="alert alert-warning"><i class="bi bi-key"></i><span>You signed in with a temporary password. Set your own password to continue.</span></div>
<?php endif; ?>
<?php if ($errors): ?>
  <div class="alert alert-danger" role="alert"><i class="bi bi-exclamation-octagon"></i><ul><?php foreach ($errors as $x) echo '<li>' . e($x) . '</li>'; ?></ul></div>
<?php endif; ?>

<div class="row g-3">
  <div class="col-lg-5">
    <div class="card mb-3"><div class="card-body">
      <div class="d-flex align-items-center gap-3 mb-3">
        <?= avatar($user['full_name'], 'xl', $user['profile_image']) ?>
        <div class="min-w-0">
          <h2 class="h4 mb-1 truncate"><?= e($user['full_name']) ?></h2>
          <div class="text-2 truncate"><?= e($user['email']) ?></div>
          <div class="mt-2"><?= chip(ucfirst($user['role']), 'accent') ?></div>
        </div>
      </div>
      <?php if (!$forced): ?>
      <form method="POST" action="account.php" enctype="multipart/form-data" class="d-flex gap-2 flex-wrap align-items-center mb-3">
        <input type="hidden" name="do" value="photo">
        <input type="file" class="form-control form-control-sm" style="max-width:240px" name="profile_image" accept=".jpg,.jpeg,.png,.gif" aria-label="Choose a profile picture" required>
        <button class="btn btn-ghost btn-sm"><i class="bi bi-upload"></i>Upload</button>
      </form>
      <?php if ($user['profile_image']): ?>
      <form method="POST" action="account.php" class="mb-3"><input type="hidden" name="do" value="photo"><input type="hidden" name="remove" value="1">
        <button class="btn btn-link btn-sm p-0">Remove picture and use my initials</button></form>
      <?php endif; ?>
      <div class="form-text mb-3">JPG, PNG or GIF, 2 MB at most. Without a picture your initials are shown.</div>
      <?php endif; ?>
      <div style="border-top:1px solid var(--line)" class="pt-3">
        <?php foreach (array_filter($extra) + ['Member since' => nice_date($user['created_at']), 'Last sign-in' => nice_date($user['last_login'], 'd M Y, H:i') ?: 'First sign-in'] as $k => $v): ?>
          <div class="d-flex justify-content-between gap-3 py-1"><span class="text-3"><?= e($k) ?></span><span class="fw-500 text-end"><?= e($v) ?></span></div>
        <?php endforeach; ?>
      </div>
    </div></div>

    <div class="card"><div class="card-header"><span>What this account can do</span></div>
      <div class="card-body">
        <?php foreach (PERMISSIONS[current_role()] as $p): ?><span class="tag me-1 mb-1 d-inline-block"><?= e($p) ?></span><?php endforeach; ?>
        <p class="small text-3 mt-2 mb-0">These permissions come from the role-based access map in <span class="mono">includes/auth.php</span>.</p>
      </div>
    </div>
  </div>

  <div class="col-lg-7">
    <div class="card mb-3"><div class="card-header"><span>Change password</span></div>
      <div class="card-body">
        <form method="POST" action="account.php" autocomplete="off" style="max-width:460px">
          <input type="hidden" name="do" value="password">
          <div class="mb-3"><label class="form-label" for="cp">Current password</label>
            <div class="input-icon"><i class="bi bi-lock"></i><input type="password" class="form-control" id="cp" name="current_password" autocomplete="current-password" required>
              <button type="button" class="icon-btn peek" aria-label="Show password" aria-pressed="false"><i class="bi bi-eye"></i></button></div></div>
          <div class="mb-3"><label class="form-label" for="np">New password</label>
            <div class="input-icon"><i class="bi bi-key"></i><input type="password" class="form-control" id="np" name="new_password" minlength="8" autocomplete="new-password" data-strength="#pw-meter" required>
              <button type="button" class="icon-btn peek" aria-label="Show password" aria-pressed="false"><i class="bi bi-eye"></i></button></div>
            <div id="pw-meter">
              <div class="d-flex align-items-center gap-2"><div class="strength flex-grow-1" data-score="0"><i></i><i></i><i></i><i></i></div><span class="small text-2 strength-label" style="min-width:44px;margin-top:8px" aria-live="polite"></span></div>
              <ul class="rules"><li data-rule="len">At least 8 characters</li><li data-rule="letter">A letter</li><li data-rule="digit">A number</li><li data-rule="mix">Stronger: upper case, lower case and a symbol, or 14 characters or more</li></ul>
            </div></div>
          <div class="mb-4"><label class="form-label" for="np2">Confirm new password</label>
            <input type="password" class="form-control" id="np2" name="confirm_password" autocomplete="new-password" required>
            <div class="field-error" id="matchMsg" hidden>The two passwords do not match yet.</div></div>
          <button class="btn btn-primary"><i class="bi bi-check2"></i>Update password</button>
        </form>
      </div>
    </div>

    <div class="card"><div class="card-header"><span>My recent activity</span></div>
      <div class="card-body">
        <?php if ($recent): ?><div class="timeline">
          <?php foreach ($recent as $r): ?>
            <div class="tl-item<?= strpos($r['activity'], 'Blocked') === 0 ? ' k-blocked' : (strpos($r['activity'], 'Signed') === 0 ? ' k-signin' : ' k-change') ?>">
              <span class="what"><?= e($r['activity']) ?></span><span class="who"><?= e(time_ago($r['timestamp'])) ?></span></div>
          <?php endforeach; ?></div>
        <?php else: echo empty_state('bi-clock-history', 'No activity yet'); endif; ?>
      </div>
    </div>
  </div>
</div>
<script>
(function () {
  var a = document.getElementById('np'), b = document.getElementById('np2'), msg = document.getElementById('matchMsg');
  function check() { msg.hidden = !b.value || a.value === b.value; }
  a.addEventListener('input', check); b.addEventListener('input', check);
})();
</script>
<?php portal_footer();
