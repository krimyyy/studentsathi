<?php
// Admin: own profile, which notifications to receive, display preferences, backup and system facts.
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/layout.php';
require_role('admin');

$uid = current_user_id();
$user = one('SELECT full_name, email, password, profile_image, notification_prefs, system_settings FROM users WHERE user_id = ?', [$uid]);

// The notices an admin can switch off. Each key is checked by notify_admins() in includes/auth.php.
$notices = [
    'new_students' => ['New registrations', 'When a student creates an account on the registration page.'],
    'security'     => ['Blocked access', 'When someone opens a page or endpoint their role is not allowed to use.'],
    'messages'     => ['Messages', 'When a faculty member or student writes to the admin office.'],
];
$formats = ['d M Y', 'd/m/Y', 'Y-m-d', 'M d, Y'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $do = post('do');
    if ($do === 'profile') {
        $name = post('full_name', 100);
        $email = strtolower(post('email', 100));
        $bad = [];
        if (mb_strlen($name) < 3)                                                             $bad[] = 'Name must be at least 3 characters.';
        if (!filter_var($email, FILTER_VALIDATE_EMAIL))                                       $bad[] = 'Email address is not valid.';
        elseif (scalar('SELECT 1 FROM users WHERE email = ? AND user_id <> ?', [$email, $uid])) $bad[] = 'Another account already uses this email.';
        if ($email !== strtolower($user['email']) && !password_verify((string) ($_POST['current_password'] ?? ''), $user['password'])) {
            $bad[] = 'Enter your current password to change the sign-in email.';
        }
        if ($bad) {
            flash(implode(' ', $bad), 'error');
        } else {
            q('UPDATE users SET full_name = ?, email = ? WHERE user_id = ?', [$name, $email, $uid]);
            $_SESSION['full_name'] = $name;
            log_activity('Updated own profile');
            flash('Profile saved.');
        }
    } elseif ($do === 'notifications') {
        $prefs = [];
        foreach ($notices as $key => $_) { $prefs[$key] = isset($_POST[$key]) ? 1 : 0; }
        q('UPDATE users SET notification_prefs = ? WHERE user_id = ?', [json_encode($prefs), $uid]);
        flash('Notification choices saved.');
    } elseif ($do === 'display') {
        $settings = ['date_format' => in_array(post('date_format'), $formats, true) ? post('date_format') : 'd M Y',
                     'records_per_page' => in_array((int) post('records_per_page'), [10, 25, 50], true) ? (int) post('records_per_page') : ROWS_PER_PAGE];
        q('UPDATE users SET system_settings = ? WHERE user_id = ?', [json_encode($settings), $uid]);
        load_prefs(json_encode($settings));
        flash('Display preferences saved.');
    }
    redirect('admin_settings.php');
}

$prefs = json_decode($user['notification_prefs'] ?? '', true) ?: [];
$tables = ['users' => 'Logins', 'student' => 'Students', 'faculty' => 'Faculty', 'courses' => 'Courses', 'attendance' => 'Attendance marks', 'assignments' => 'Assignments',
           'submissions' => 'Submissions', 'messages' => 'Messages', 'notifications' => 'Notifications', 'activity_log' => 'Activity log entries'];
$lastBackup = scalar('SELECT MAX(timestamp) FROM activity_log WHERE activity = "Downloaded a database backup"');

portal_header('Settings', '', 'Profile, notifications, display and backup');
?>
<div class="row g-3">
  <div class="col-lg-6">
    <div class="card mb-3"><div class="card-header"><span>Profile</span><a class="more" href="account.php">Picture and password <i class="bi bi-arrow-right"></i></a></div>
      <div class="card-body">
        <div class="d-flex align-items-center gap-3 mb-3"><?= avatar($user['full_name'], 'lg', $user['profile_image']) ?><div><div class="fw-600"><?= e($user['full_name']) ?></div><div class="small text-3">Administrator</div></div></div>
        <form method="POST" action="admin_settings.php">
          <input type="hidden" name="do" value="profile">
          <div class="mb-3"><label class="form-label" for="full_name">Full name</label><input class="form-control" id="full_name" name="full_name" minlength="3" maxlength="100" value="<?= e($user['full_name']) ?>" required></div>
          <div class="mb-3"><label class="form-label" for="email">Sign-in email</label><input type="email" class="form-control" id="email" name="email" maxlength="100" value="<?= e($user['email']) ?>" data-original="<?= e($user['email']) ?>" required></div>
          <div class="mb-3" id="pwRow" hidden><label class="form-label" for="current_password">Current password</label><input type="password" class="form-control" id="current_password" name="current_password" autocomplete="current-password">
            <div class="form-text">Needed because the sign-in email is changing.</div></div>
          <button class="btn btn-primary"><i class="bi bi-check2"></i>Save profile</button>
        </form>
      </div>
    </div>

    <div class="card mb-3"><div class="card-header"><span>Notifications</span><a class="more" href="notifications.php">Open the list <i class="bi bi-arrow-right"></i></a></div>
      <div class="card-body">
        <form method="POST" action="admin_settings.php">
          <input type="hidden" name="do" value="notifications">
          <?php foreach ($notices as $key => [$label, $text]): ?>
            <div class="switch-row"><label for="n_<?= $key ?>"><b><?= $label ?></b><span><?= $text ?></span></label>
              <div class="form-check form-switch m-0"><input class="form-check-input" type="checkbox" role="switch" id="n_<?= $key ?>" name="<?= $key ?>" <?= ($prefs[$key] ?? 1) ? 'checked' : '' ?>></div></div>
          <?php endforeach; ?>
          <button class="btn btn-primary mt-3"><i class="bi bi-check2"></i>Save choices</button>
        </form>
      </div>
    </div>

    <div class="card"><div class="card-header"><span>Display</span></div>
      <div class="card-body">
        <form method="POST" action="admin_settings.php" class="row g-3">
          <input type="hidden" name="do" value="display">
          <div class="col-sm-6"><label class="form-label" for="date_format">Date format</label><select class="form-select" id="date_format" name="date_format">
            <?php foreach ($formats as $f): ?><option value="<?= $f ?>" <?= pref('date_format', 'd M Y') === $f ? 'selected' : '' ?>><?= date($f) ?></option><?php endforeach; ?></select></div>
          <div class="col-sm-6"><label class="form-label" for="records_per_page">Rows per table page</label><select class="form-select" id="records_per_page" name="records_per_page">
            <?php foreach ([10, 25, 50] as $n): ?><option <?= (int) pref('rows', ROWS_PER_PAGE) === $n ? 'selected' : '' ?>><?= $n ?></option><?php endforeach; ?></select></div>
          <div class="col-12 d-flex align-items-center gap-3 flex-wrap"><button class="btn btn-primary"><i class="bi bi-check2"></i>Save display</button>
            <button type="button" class="btn btn-ghost theme-toggle-text" onclick="SS.toggleTheme()"><i class="bi bi-circle-half"></i>Switch light or dark theme</button></div>
        </form>
      </div>
    </div>
  </div>

  <div class="col-lg-6">
    <div class="card mb-3" id="backup"><div class="card-header"><span>Backup</span></div>
      <div class="card-body">
        <p class="text-2 small">Downloads one CSV file with every table. It is built on request and sent straight to your browser, so no copy stays on the server. Password hashes and sign-in attempts are left out.</p>
        <form method="POST" action="backup_database.php" class="d-flex align-items-center gap-3 flex-wrap">
          <button class="btn btn-primary"><i class="bi bi-download"></i>Download backup</button>
          <span class="small text-3">Last backup: <?= $lastBackup ? e(nice_date($lastBackup, 'd M Y, H:i')) : 'never' ?></span>
        </form>
      </div>
    </div>

    <div class="card mb-3"><div class="card-header"><span>Security rules in force</span></div>
      <div class="card-body">
        <div class="kv"><span>Session timeout</span><span><?= SESSION_TIMEOUT / 60 ?> minutes without activity</span></div>
        <div class="kv"><span>Sign-in lock</span><span><?= MAX_LOGIN_ATTEMPTS ?> wrong passwords, then <?= LOGIN_LOCK_MINUTES ?> minutes</span></div>
        <div class="kv"><span>Passwords</span><span>bcrypt hashes, 8+ characters with a letter and a number</span></div>
        <div class="kv"><span>Forms and endpoints</span><span>CSRF token on every POST</span></div>
        <div class="kv"><span>Attendance requirement</span><span><?= LOW_ATTENDANCE_PERCENT ?>%</span></div>
        <div class="kv"><span>Attachment size limit</span><span><?= MAX_UPLOAD_BYTES / 1048576 ?> MB</span></div>
        <p class="form-text mb-0 mt-2">These values are set in <span class="mono">includes/config.php</span>.</p>
      </div>
    </div>

    <div class="card"><div class="card-header"><span>System</span></div>
      <div class="card-body">
        <div class="kv"><span>PHP</span><span class="mono"><?= e(PHP_VERSION) ?></span></div>
        <div class="kv"><span>MySQL</span><span class="mono"><?= e($conn->server_info) ?></span></div>
        <div class="kv"><span>Database</span><span class="mono"><?= e(DB_NAME) ?></span></div>
        <div class="kv"><span>Time zone</span><span><?= e(APP_TIMEZONE) ?>, now <?= date('H:i') ?></span></div>
        <?php foreach ($tables as $t => $label): ?>
          <div class="kv"><span><?= $label ?></span><span class="num"><?= number_format((int) scalar("SELECT COUNT(*) FROM `$t`")) ?></span></div>
        <?php endforeach; ?>
      </div>
    </div>
  </div>
</div>
<script>
(function () {
  var email = document.getElementById('email'), row = document.getElementById('pwRow'), pw = document.getElementById('current_password');
  email.addEventListener('input', function () { var changed = email.value.trim().toLowerCase() !== email.dataset.original.toLowerCase(); row.hidden = !changed; pw.required = changed; });
})();
</script>
<?php portal_footer();
