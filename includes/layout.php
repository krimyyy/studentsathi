<?php
/**
 * Shared page frame (sidebar + top bar) for the Faculty and Student portals
 * and the newer admin pages. The menu is built from the signed-in role, so a
 * user only ever sees links they are allowed to open.
 */

const NAV = [
    'admin' => [
        ['admin_dashboard.php',  'bi-speedometer2',   'Dashboard'],
        ['admin_minstitutes.php', 'bi-bank',          'Manage Institutes'],
        ['admin_mcourses.php',   'bi-book',           'Manage Courses'],
        ['admin_mstudents.php',  'bi-people-fill',    'Manage Students'],
        ['admin_mfaculty.php',   'bi-person-video3',  'Manage Faculty'],
        ['admin_allocation.php', 'bi-diagram-3',      'Course Allocation'],
        ['admin_analytics.php',  'bi-bar-chart-fill', 'Analytics'],
        ['admin_message.php',    'bi-envelope-fill',  'Messages'],
        ['admin_activity.php',   'bi-shield-check',   'Activity Log'],
        ['admin_settings.php',   'bi-gear-fill',      'Settings'],
    ],
    'faculty' => [
        ['faculty_dashboard.php',   'bi-speedometer2',   'Dashboard'],
        ['faculty_attendance.php',  'bi-calendar-check', 'Attendance'],
        ['faculty_assignments.php', 'bi-journal-text',   'Assignments'],
        ['faculty_students.php',    'bi-people-fill',    'My Students'],
        ['account.php',             'bi-person-circle',  'My Account'],
    ],
    'student' => [
        ['student_dashboard.php',   'bi-speedometer2',   'Dashboard'],
        ['student_attendance.php',  'bi-calendar-check', 'My Attendance'],
        ['student_assignments.php', 'bi-journal-text',   'Assignments & Grades'],
        ['student_report.php',      'bi-file-earmark-text', 'Report Card'],
        ['account.php',             'bi-person-circle',  'My Account'],
    ],
];

function portal_header(string $title, string $icon = 'bi-speedometer2'): void
{
    $role = current_role();
    $here = basename($_SERVER['SCRIPT_NAME']);
    $flash = flash();
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
  <title><?= e($title) ?> | StudentSathi</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet"/>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css" rel="stylesheet"/>
  <link href="assets/css/portal.css" rel="stylesheet"/>
  <?= csrf_head() ?>

</head>
<body>
<nav class="sidebar d-flex flex-column">
  <div>
    <div class="text-center mb-3">
      <img src="logo.png" alt="" width="35">
      <h5 class="mt-2 mb-0 fs-6">StudentSathi</h5>
      <p class="small text-white-50 mb-0"><?= e(ucfirst($role)) ?> Panel</p>
    </div>
    <?php foreach (NAV[$role] ?? [] as [$href, $ico, $label]): ?>
      <a href="<?= $href ?>" class="<?= $href === $here ? 'active' : '' ?>"><i class="bi <?= $ico ?> me-2"></i> <?= e($label) ?></a>
    <?php endforeach; ?>
  </div>
  <div class="mt-auto">
    <a href="logout.php" class="logout-btn text-center d-block"><i class="bi bi-box-arrow-right me-2"></i> Logout</a>
  </div>
</nav>

<main class="main-content">
  <div class="topbar d-flex justify-content-between align-items-center mb-3">
    <h1 class="fw-bold m-0 text-primary fs-6"><i class="bi <?= e($icon) ?> me-1"></i><?= e($title) ?></h1>
    <span class="text-muted small"><i class="bi bi-person-circle me-1"></i><?= e(current_name()) ?></span>
  </div>
  <?php if ($flash): ?>
    <div class="alert alert-<?= $flash['type'] === 'error' ? 'danger' : 'success' ?> alert-dismissible fade show" role="alert">
      <?= e($flash['msg']) ?>
      <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
  <?php endif;
}

function portal_footer(): void
{
    ?>
</main>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
    <?php
}

/** Small display helpers used by several pages. */
function pct($part, $whole): ?int
{
    return $whole > 0 ? (int) round(100 * $part / $whole) : null;
}

function pct_badge(?int $p, int $warnBelow = LOW_ATTENDANCE_PERCENT): string
{
    if ($p === null) {
        return '<span class="text-muted">&ndash;</span>';
    }
    $class = $p < $warnBelow ? 'text-bg-danger' : ($p < $warnBelow + 10 ? 'text-bg-warning' : 'text-bg-success');
    return '<span class="badge ' . $class . '">' . $p . '%</span>';
}

function progress_bar(?int $p): string
{
    $p = $p ?? 0;
    $class = $p < LOW_ATTENDANCE_PERCENT ? 'bg-danger' : 'bg-primary';
    return '<div class="progress" role="progressbar" aria-valuenow="' . $p . '" aria-valuemin="0" aria-valuemax="100">'
         . '<div class="progress-bar ' . $class . '" style="width:' . $p . '%"></div></div>';
}

function nice_date(?string $d, string $format = 'd M Y'): string
{
    return $d ? date($format, strtotime($d)) : '';
}

function stat_card(string $label, $value, string $icon, string $note = ''): string
{
    return '<div class="col-6 col-lg-3"><div class="card stat-card h-100"><div class="card-body">'
         . '<div class="d-flex justify-content-between"><span class="stat-label">' . e($label) . '</span><i class="bi ' . $icon . ' text-primary"></i></div>'
         . '<div class="stat-value">' . e($value) . '</div><div class="stat-note">' . e($note) . '</div></div></div></div>';
}

/** Latest announcements/messages sent to the signed-in faculty member or student. */
function announcements(string $type, int $id, int $limit = 4): array
{
    return rows('SELECT subject, message, created_at FROM messages WHERE receiver_type = ? AND receiver_id = ?
                 ORDER BY created_at DESC LIMIT ' . (int) $limit, [$type, $id]);
}

function announcement_list(array $items): string
{
    if (!$items) {
        return '<p class="text-muted small mb-0">No announcements yet.</p>';
    }
    $html = '';
    foreach ($items as $a) {
        $html .= '<div class="announcement"><strong>' . e($a['subject'] ?: 'Message') . '</strong>'
               . '<span class="text-muted small ms-2">' . nice_date($a['created_at'], 'd M') . '</span>'
               . '<div class="small">' . nl2br(e($a['message'])) . '</div></div>';
    }
    return $html;
}
