<?php
/**
 * Shared page frame for all three portals: sidebar, top bar, command palette data,
 * notification bell and the display helpers every page uses.
 * The menu is built from the signed-in role, so a user only sees links they may open.
 */

// group label => [file, icon, label]
const NAV = [
    'admin' => [
        'Overview'    => [['admin_dashboard.php', 'bi-grid-1x2', 'Dashboard'], ['admin_analytics.php', 'bi-graph-up', 'Analytics']],
        'Manage'      => [['admin_minstitutes.php', 'bi-bank', 'Institutes'], ['admin_mcourses.php', 'bi-book', 'Courses'],
                          ['admin_mstudents.php', 'bi-people', 'Students'], ['admin_mfaculty.php', 'bi-person-video3', 'Faculty'],
                          ['admin_allocation.php', 'bi-diagram-3', 'Course Allocation']],
        'Communicate' => [['admin_message.php', 'bi-chat-dots', 'Messages'], ['notifications.php', 'bi-bell', 'Notifications']],
        'System'      => [['admin_activity.php', 'bi-shield-check', 'Activity Log'], ['admin_settings.php', 'bi-gear', 'Settings']],
    ],
    'faculty' => [
        'Overview' => [['faculty_dashboard.php', 'bi-grid-1x2', 'Dashboard']],
        'Teaching' => [['faculty_attendance.php', 'bi-calendar-check', 'Attendance'], ['faculty_assignments.php', 'bi-journal-text', 'Assignments'],
                       ['faculty_students.php', 'bi-people', 'My Students']],
        'Me'       => [['inbox.php', 'bi-chat-dots', 'Messages'], ['notifications.php', 'bi-bell', 'Notifications'], ['account.php', 'bi-person-circle', 'My Account']],
    ],
    'student' => [
        'Overview' => [['student_dashboard.php', 'bi-grid-1x2', 'Dashboard']],
        'Study'    => [['student_attendance.php', 'bi-calendar-check', 'My Attendance'], ['student_assignments.php', 'bi-journal-text', 'Assignments & Grades'],
                       ['student_report.php', 'bi-file-earmark-text', 'Report Card']],
        'Me'       => [['inbox.php', 'bi-chat-dots', 'Messages'], ['notifications.php', 'bi-bell', 'Notifications'], ['account.php', 'bi-person-circle', 'My Account']],
    ],
];

function brand_mark(): string
{
    return '<span class="brand-mark" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">'
         . '<path d="M2.5 9 12 4.5 21.5 9 12 13.5 2.5 9Z" fill="rgba(255,255,255,.22)"/><path d="M6.5 11.5v4.2c0 1.6 2.6 2.8 5.5 2.8s5.5-1.2 5.5-2.8v-4.2"/><path d="M21.5 9v5"/></svg></span>';
}

/** Tags every page needs in <head>. Also used by the sign-in pages. */
function head_assets(string $title): string
{
    return '<meta charset="UTF-8">' . "\n"
         . '  <meta name="viewport" content="width=device-width, initial-scale=1.0">' . "\n"
         . '  <title>' . e($title) . ' | StudentSathi</title>' . "\n"
         . '  <script>try{document.documentElement.setAttribute("data-bs-theme",localStorage.getItem("ss-theme")||"dark")}catch(e){}document.documentElement.classList.add("js")</script>' . "\n"
         . '  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">' . "\n"
         . '  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css" rel="stylesheet">' . "\n"
         . '  <link href="assets/css/app.css" rel="stylesheet">' . "\n"
         . '  ' . csrf_head() . "\n";
}

function portal_header(string $title, string $icon = '', string $subtitle = ''): void
{
    $role = current_role();
    $here = basename($_SERVER['SCRIPT_NAME']);
    $flash = flash();
    $uid = current_user_id();
    $me = one('SELECT full_name, email, profile_image FROM users WHERE user_id = ?', [$uid]) ?: ['full_name' => current_name(), 'email' => '', 'profile_image' => null];
    $unread = (int) scalar('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0', [$uid]);
    $msgUnread = unread_messages();

    // Data for the command palette: every page of this role plus a few actions.
    $palette = [];
    foreach (NAV[$role] ?? [] as $group => $links) {
        foreach ($links as [$href, $ico, $label]) {
            $palette[] = ['group' => 'Go to', 'label' => $label, 'href' => $href, 'icon' => $ico, 'keys' => $group];
        }
    }
    if ($role === 'admin') {
        $palette[] = ['group' => 'Actions', 'label' => 'Add a student', 'href' => 'admin_mstudents.php?new=1', 'icon' => 'bi-person-plus', 'keys' => 'new create'];
        $palette[] = ['group' => 'Actions', 'label' => 'Import students from CSV', 'href' => 'admin_mstudents.php?import=1', 'icon' => 'bi-upload', 'keys' => 'bulk upload'];
        $palette[] = ['group' => 'Actions', 'label' => 'Add a faculty member', 'href' => 'admin_mfaculty.php?new=1', 'icon' => 'bi-person-plus', 'keys' => 'new create teacher'];
        $palette[] = ['group' => 'Actions', 'label' => 'Post an announcement', 'href' => 'admin_message.php?tab=announce', 'icon' => 'bi-megaphone', 'keys' => 'broadcast message'];
        $palette[] = ['group' => 'Actions', 'label' => 'Download a backup', 'href' => 'admin_settings.php#backup', 'icon' => 'bi-download', 'keys' => 'export database'];
        $palette[] = ['group' => 'Actions', 'label' => 'My account', 'href' => 'account.php', 'icon' => 'bi-person-circle', 'keys' => 'profile password'];
    } elseif ($role === 'faculty') {
        $palette[] = ['group' => 'Actions', 'label' => 'Mark attendance for today', 'href' => 'faculty_attendance.php', 'icon' => 'bi-check2-square', 'keys' => 'present absent'];
        $palette[] = ['group' => 'Actions', 'label' => 'Create an assignment', 'href' => 'faculty_assignments.php?new=1', 'icon' => 'bi-plus-square', 'keys' => 'new homework'];
    } else {
        $palette[] = ['group' => 'Actions', 'label' => 'See upcoming deadlines', 'href' => 'student_assignments.php?view=calendar', 'icon' => 'bi-calendar-event', 'keys' => 'due calendar timeline'];
        $palette[] = ['group' => 'Actions', 'label' => 'Print my report card', 'href' => 'student_report.php', 'icon' => 'bi-printer', 'keys' => 'pdf grades'];
    }
    $palette[] = ['group' => 'Actions', 'label' => 'Switch between dark and light theme', 'action' => 'theme', 'icon' => 'bi-circle-half', 'keys' => 'appearance mode'];
    $palette[] = ['group' => 'Actions', 'label' => 'Sign out', 'href' => 'logout.php', 'icon' => 'bi-box-arrow-right', 'keys' => 'logout exit'];
    ?>
<!DOCTYPE html>
<html lang="en" data-bs-theme="dark">
<head>
  <?= head_assets($title) ?>
</head>
<body class="app" data-rows="<?= (int) pref('rows', ROWS_PER_PAGE) ?>" data-role="<?= e($role) ?>">
<script>try{if(localStorage.getItem('ss-sidebar')==='min')document.body.classList.add('sb-min')}catch(e){}</script>
<a class="skip-link" href="#main">Skip to content</a>

<aside class="sidebar" id="sidebar" aria-label="Main menu">
  <a class="sb-brand" href="<?= e(HOME_PAGE[$role] ?? 'login.php') ?>" aria-label="StudentSathi, go to dashboard">
    <?= brand_mark() ?><span class="brand-name">StudentSathi</span>
  </a>
  <nav class="sb-nav">
    <?php foreach (NAV[$role] ?? [] as $group => $links): ?>
      <div class="sb-label"><?= e($group) ?></div>
      <?php foreach ($links as [$href, $ico, $label]): ?>
        <a href="<?= $href ?>" class="sb-link<?= $href === $here ? ' active' : '' ?>"<?= $href === $here ? ' aria-current="page"' : '' ?>>
          <i class="bi <?= $ico ?>"></i><span><?= e($label) ?></span>
          <?php if ($href === 'notifications.php'): ?><b class="sb-count" data-notif-count<?= $unread ? '' : ' hidden' ?>><?= $unread ?></b><?php endif; ?>
          <?php if (in_array($href, ['inbox.php', 'admin_message.php'], true) && $msgUnread): ?><b class="sb-count"><?= $msgUnread ?></b><?php endif; ?>
        </a>
      <?php endforeach; ?>
    <?php endforeach; ?>
  </nav>
  <div class="sb-foot">
    <a class="sb-user" href="account.php">
      <?= avatar($me['full_name'], '', $me['profile_image']) ?>
      <span class="meta"><b class="truncate"><?= e($me['full_name']) ?></b><span><?= e(ucfirst($role)) ?> account</span></span>
    </a>
  </div>
</aside>

<div class="app-main">
  <header class="topbar">
    <button type="button" class="icon-btn nav-toggle" aria-label="Open menu" aria-controls="sidebar" aria-expanded="false"><i class="bi bi-list"></i></button>
    <button type="button" class="icon-btn sb-collapse d-none d-lg-inline-grid" aria-label="Collapse the menu" aria-pressed="false"><i class="bi bi-layout-sidebar"></i></button>
    <div class="tb-title">
      <h1><?= e($title) ?></h1>
      <?php if ($subtitle !== ''): ?><p><?= e($subtitle) ?></p><?php endif; ?>
    </div>
    <button type="button" class="tb-search" data-open-palette aria-label="Search or jump to a page (Ctrl K)">
      <i class="bi bi-search"></i><span>Search or jump to…</span><kbd>Ctrl K</kbd>
    </button>
    <button type="button" class="icon-btn theme-toggle" aria-label="Switch theme"><i class="bi bi-sun"></i><i class="bi bi-moon-stars"></i></button>
    <div class="dropdown">
      <button type="button" class="icon-btn" id="notifBell" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false" aria-label="Notifications<?= $unread ? ', ' . $unread . ' unread' : '' ?>">
        <i class="bi bi-bell"></i><span class="dot"<?= $unread ? '' : ' hidden' ?>><?= $unread > 9 ? '9+' : $unread ?></span>
      </button>
      <div class="dropdown-menu dropdown-menu-end notif-menu">
        <div class="notif-head"><span>Notifications</span><button type="button" id="notifReadAll">Mark all as read</button></div>
        <div class="notif-list" id="notifList"></div>
        <a class="notif-foot" href="notifications.php">Open the notification centre</a>
      </div>
    </div>
    <div class="dropdown">
      <button type="button" class="icon-btn" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Account menu"><?= avatar($me['full_name'], 'sm', $me['profile_image']) ?></button>
      <ul class="dropdown-menu dropdown-menu-end" style="min-width:230px">
        <li class="px-2 py-2"><div class="fw-600 truncate"><?= e($me['full_name']) ?></div><div class="text-3 small truncate"><?= e($me['email']) ?></div></li>
        <li><hr class="dropdown-divider"></li>
        <li><a class="dropdown-item" href="account.php"><i class="bi bi-person-circle"></i>My account</a></li>
        <?php if ($role === 'admin'): ?><li><a class="dropdown-item" href="admin_settings.php"><i class="bi bi-gear"></i>Settings</a></li><?php endif; ?>
        <li><button type="button" class="dropdown-item theme-toggle"><i class="bi bi-circle-half"></i>Switch theme</button></li>
        <li><hr class="dropdown-divider"></li>
        <li><a class="dropdown-item" href="logout.php"><i class="bi bi-box-arrow-right"></i>Sign out</a></li>
      </ul>
    </div>
  </header>

  <main class="content" id="main" tabindex="-1">
  <?php if ($flash): ?>
    <div class="alert alert-<?= $flash['type'] === 'error' ? 'danger' : ($flash['type'] === 'info' ? 'info' : 'success') ?> flash-inline" role="status"
         data-type="<?= e($flash['type']) ?>"<?= !empty($flash['secret']) ? ' data-sticky="1"' : '' ?>>
      <span class="msg"><?= e($flash['msg']) ?><?php if (!empty($flash['secret'])): ?><br><span class="secret-box"><?= e($flash['secret']) ?></span><?php endif; ?></span>
    </div>
  <?php endif; ?>
  <script>window.SS_NAV = <?= json_encode($palette, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES) ?>;</script>
    <?php
}

function portal_footer(array $scripts = []): void
{
    ?>
  </main>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="assets/js/app.js"></script>
<?php foreach ($scripts as $src): ?>
<script src="<?= e($src) ?>"></script>
<?php endforeach; ?>
</body>
</html>
    <?php
}

// ---------------------------------------------------------------- display helpers
function initials(string $name): string
{
    $parts = preg_split('/\s+/', trim(preg_replace('/^(Dr|Prof|Mr|Ms|Mrs)\.?\s+/i', '', $name))) ?: [];
    $first = mb_substr($parts[0] ?? '?', 0, 1);
    $last = count($parts) > 1 ? mb_substr(end($parts), 0, 1) : '';
    return mb_strtoupper($first . $last);
}

/** Round avatar: the uploaded picture if there is one, otherwise initials on a colour derived from the name. */
function avatar(?string $name, string $size = '', ?string $image = null): string
{
    $name = (string) $name;
    if ($image && is_file(__DIR__ . '/../' . $image)) {
        return '<img class="avatar ' . $size . '" src="' . e($image) . '" alt="">';
    }
    $h = 0;
    foreach (str_split($name) as $ch) {
        $h = ($h * 31 + ord($ch)) % 360;
    }
    return '<span class="avatar ' . $size . '" style="--h:' . $h . '" aria-hidden="true">' . e(initials($name)) . '</span>';
}

function person(?string $name, ?string $sub = '', string $href = ''): string
{
    $main = $href ? '<a class="cell-main truncate" href="' . e($href) . '">' . e($name) . '</a>' : '<span class="cell-main truncate">' . e($name) . '</span>';
    return '<div class="person">' . avatar($name) . '<div>' . $main . ($sub !== '' && $sub !== null ? '<span class="cell-sub truncate">' . e($sub) . '</span>' : '') . '</div></div>';
}

function chip(string $text, string $kind = ''): string
{
    return '<span class="chip ' . $kind . '">' . e($text) . '</span>';
}

function pct($part, $whole): ?int
{
    return $whole > 0 ? (int) round(100 * $part / $whole) : null;
}

function level(?int $p, int $warnBelow = LOW_ATTENDANCE_PERCENT): string
{
    return $p === null ? '' : ($p < $warnBelow ? 'bad' : ($p < $warnBelow + 10 ? 'warn' : 'ok'));
}

function pct_badge(?int $p, int $warnBelow = LOW_ATTENDANCE_PERCENT): string
{
    return $p === null ? '<span class="text-3">–</span>' : '<span class="chip ' . level($p, $warnBelow) . '">' . $p . '%</span>';
}

/** A thin progress bar with the number next to it. */
function meter(?int $p, int $warnBelow = LOW_ATTENDANCE_PERCENT): string
{
    if ($p === null) {
        return '<span class="text-3">–</span>';
    }
    return '<div class="meter-row"><div class="meter ' . level($p, $warnBelow) . '" role="progressbar" aria-valuenow="' . $p . '" aria-valuemin="0" aria-valuemax="100">'
         . '<span style="width:' . max(0, min(100, $p)) . '%"></span></div><b>' . $p . '%</b></div>';
}

function progress_bar(?int $p): string { return meter($p); }

function nice_date(?string $d, string $format = ''): string
{
    return $d ? date($format ?: pref('date_format', 'd M Y'), strtotime($d)) : '';
}

function time_ago(?string $d): string
{
    if (!$d) {
        return '';
    }
    $s = time() - strtotime($d);
    if ($s < 60)      return 'just now';
    if ($s < 3600)    return floor($s / 60) . ' min ago';
    if ($s < 86400)   return floor($s / 3600) . ' h ago';
    if ($s < 7 * 86400) return floor($s / 86400) . ' d ago';
    return date('d M', strtotime($d));
}

function kpi(string $label, $value, string $icon, string $note = '', string $state = '', string $href = ''): string
{
    $tag = $href ? 'a href="' . e($href) . '"' : 'div';
    return '<div class="col-6 col-xl-3"><' . $tag . ' class="kpi ' . ($state ? 'is-' . $state : '') . '">'
         . '<div class="kpi-top"><span class="kpi-label">' . e($label) . '</span><span class="kpi-icon"><i class="bi ' . $icon . '"></i></span></div>'
         . '<div class="kpi-value">' . $value . '</div><div class="kpi-note">' . e($note) . '</div></' . ($href ? 'a' : 'div') . '></div>';
}

function stat_card(string $label, $value, string $icon, string $note = ''): string { return kpi($label, e($value), $icon, $note); }

function empty_state(string $icon, string $title, string $text = '', string $actionHtml = ''): string
{
    return '<div class="empty"><i class="bi ' . $icon . '"></i><b>' . e($title) . '</b>' . ($text ? '<p>' . e($text) . '</p>' : '')
         . ($actionHtml ? '<div class="mt-3">' . $actionHtml . '</div>' : '') . '</div>';
}

function empty_row(int $cols, string $icon, string $title, string $text = ''): string
{
    return '<tr class="empty-row"><td colspan="' . $cols . '">' . empty_state($icon, $title, $text) . '</td></tr>';
}

function grade_letter(?int $percent): string
{
    if ($percent === null) return '–';
    foreach ([85 => 'A+', 75 => 'A', 65 => 'B', 50 => 'C'] as $min => $letter) {
        if ($percent >= $min) return $letter;
    }
    return 'D';
}

/** "Mon, Wed, Fri" from the stored "1,3,5". */
function day_names(?string $days): string
{
    $names = [1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 7 => 'Sun'];
    $out = [];
    foreach (array_filter(explode(',', (string) $days)) as $d) {
        $out[] = $names[(int) $d] ?? '';
    }
    return implode(', ', array_filter($out));
}

function meets_today(?string $days): bool
{
    return in_array(date('N'), explode(',', (string) $days), true);
}

function hm(?string $time): string
{
    return $time ? substr($time, 0, 5) : '';
}

// ---------------------------------------------------------------- shared data
/** Id used in the messages table: user_id for admins, faculty_id / student_id for the others. */
function message_identity(): array
{
    $role = current_role();
    if ($role === 'faculty') {
        return ['faculty', (int) (current_faculty()['faculty_id'] ?? 0)];
    }
    if ($role === 'student') {
        return ['student', (int) (current_student()['student_id'] ?? 0)];
    }
    return ['admin', current_user_id()];
}

function unread_messages(): int
{
    [$type, $id] = message_identity();
    return $id ? (int) scalar('SELECT COUNT(*) FROM messages WHERE receiver_type = ? AND receiver_id = ? AND is_read = 0', [$type, $id]) : 0;
}

/** Latest announcements/messages sent to the signed-in faculty member or student. */
function announcements(string $type, int $id, int $limit = 4): array
{
    return rows('SELECT subject, message, created_at, is_read FROM messages WHERE receiver_type = ? AND receiver_id = ? AND sender_type = "admin"
                 ORDER BY created_at DESC LIMIT ' . (int) $limit, [$type, $id]);
}

function announcement_list(array $items): string
{
    if (!$items) {
        return empty_state('bi-megaphone', 'No announcements yet', 'Messages from the admin office will show here.');
    }
    $html = '';
    foreach ($items as $a) {
        $html .= '<div class="list-row"><div class="date-tile"><b>' . date('d', strtotime($a['created_at'])) . '</b><span>' . date('M', strtotime($a['created_at'])) . '</span></div>'
               . '<div class="grow"><span class="title">' . e($a['subject'] ?: 'Message') . '</span>'
               . '<div class="meta" style="white-space:normal">' . e(mb_strimwidth($a['message'], 0, 140, '…')) . '</div></div></div>';
    }
    return $html;
}

/**
 * Early-warning list. One row per student and course with the reasons that flag it:
 *   1. attendance below the required percentage
 *   2. average score below 50% in graded work
 *   3. two or more assignments missed (past due, nothing submitted)
 * Optional filters: a faculty member (only their courses), an institute, a course.
 */
function risk_rows(?int $facultyId = null, ?int $instituteId = null, ?int $courseId = null): array
{
    $sql = 'SELECT s.student_id, s.full_name, s.enrollment_no, c.course_id, c.course_name, c.code,
        (SELECT COUNT(*) FROM attendance a WHERE a.student_id = s.student_id AND a.course_id = c.course_id) AS classes,
        (SELECT COUNT(*) FROM attendance a WHERE a.student_id = s.student_id AND a.course_id = c.course_id AND a.status <> "Absent") AS attended,
        (SELECT ROUND(100 * SUM(b.marks) / SUM(g.max_marks)) FROM submissions b JOIN assignments g ON g.assignment_id = b.assignment_id
          WHERE b.student_id = s.student_id AND g.course_id = c.course_id AND b.marks IS NOT NULL) AS score,
        (SELECT COUNT(*) FROM assignments g WHERE g.course_id = c.course_id AND g.due_date < CURDATE()
          AND NOT EXISTS (SELECT 1 FROM submissions b WHERE b.assignment_id = g.assignment_id AND b.student_id = s.student_id)) AS missed
     FROM student_courses sc
     JOIN student s ON s.student_id = sc.student_id
     JOIN courses c ON c.course_id = sc.course_id';
    $where = [];
    $params = [];
    if ($facultyId) {
        $sql .= ' JOIN faculty_courses fc ON fc.course_id = c.course_id AND fc.faculty_id = ?';
        $params[] = $facultyId;
    }
    if ($instituteId) { $where[] = 'c.institute_id = ?'; $params[] = $instituteId; }
    if ($courseId)    { $where[] = 'c.course_id = ?';    $params[] = $courseId; }
    $records = rows($sql . ($where ? ' WHERE ' . implode(' AND ', $where) : ''), $params);

    $flagged = [];
    foreach ($records as $r) {
        $att = pct($r['attended'], $r['classes']);
        $reasons = [];
        if ($att !== null && $att < LOW_ATTENDANCE_PERCENT)  $reasons[] = "Attendance $att%";
        if ($r['score'] !== null && $r['score'] < 50)        $reasons[] = "Average score {$r['score']}%";
        if ($r['missed'] >= 2)                               $reasons[] = "{$r['missed']} assignments missed";
        if ($reasons) {
            $flagged[] = $r + ['attendance' => $att, 'reasons' => $reasons, 'level' => count($reasons) >= 2 ? 'High' : 'Watch'];
        }
    }
    usort($flagged, fn($a, $b) => count($b['reasons']) <=> count($a['reasons']) ?: ($a['attendance'] ?? 100) <=> ($b['attendance'] ?? 100));
    return $flagged;
}

function risk_table(array $rows, bool $showCourse = true): string
{
    if (!$rows) {
        return empty_state('bi-emoji-smile', 'No student is flagged', 'Everyone is above the attendance and score thresholds.');
    }
    $html = '<div class="table-responsive"><table class="table table-stack"><thead><tr><th>Student</th>' . ($showCourse ? '<th>Course</th>' : '') . '<th>Risk</th><th>Why</th></tr></thead><tbody>';
    foreach ($rows as $r) {
        $html .= '<tr><td>' . person($r['full_name'], $r['enrollment_no']) . '</td>'
               . ($showCourse ? '<td>' . e($r['course_name']) . '</td>' : '')
               . '<td>' . chip($r['level'], $r['level'] === 'High' ? 'bad' : 'warn') . '</td><td>';
        foreach ($r['reasons'] as $why) {
            $html .= '<span class="tag me-1">' . e($why) . '</span>';
        }
        $html .= '</td></tr>';
    }
    return $html . '</tbody></table></div>';
}
