<?php
// Admin: activity log (sign-ins, blocked access attempts, attendance, grading, deletions).
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/layout.php';
require_role('admin');
require_permission('activity.view');

$type = in_array($_GET['type'] ?? '', ['Admin', 'Faculty', 'Student'], true) ? $_GET['type'] : '';
$sql = 'SELECT l.timestamp, l.activity, l.user_type, l.ip, u.full_name FROM activity_log l LEFT JOIN users u ON u.user_id = l.user_id';
$logs = rows($sql . ($type ? ' WHERE l.user_type = ?' : '') . ' ORDER BY l.log_id DESC LIMIT 200', $type ? [$type] : []);

portal_header('Activity Log', 'bi-shield-check');
?>
<div class="card mb-3"><div class="card-body d-flex gap-2 align-items-center flex-wrap">
  <span class="small text-muted">Show:</span>
  <?php foreach (['' => 'Everyone', 'Admin' => 'Admin', 'Faculty' => 'Faculty', 'Student' => 'Students'] as $value => $label): ?>
    <a class="btn btn-sm <?= $type === $value ? 'btn-primary' : 'btn-outline-primary' ?>" href="?type=<?= $value ?>"><?= $label ?></a>
  <?php endforeach; ?>
  <span class="small text-muted ms-auto">Latest 200 entries</span>
</div></div>
<div class="card"><div class="table-responsive">
  <table class="table mb-0">
    <thead><tr><th>When</th><th>Who</th><th>Role</th><th>Activity</th><th>IP address</th></tr></thead>
    <tbody>
    <?php foreach ($logs as $l): ?>
      <tr><td class="text-nowrap"><?= nice_date($l['timestamp'], 'd M Y, H:i') ?></td><td><?= e($l['full_name'] ?: '–') ?></td><td><?= e($l['user_type']) ?></td>
          <td><?= strpos($l['activity'], 'Blocked') === 0 ? '<span class="badge text-bg-danger me-1">Blocked</span>' : '' ?><?= e($l['activity']) ?></td><td><?= e($l['ip']) ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$logs): ?><tr><td colspan="5" class="text-muted">Nothing logged yet.</td></tr><?php endif; ?>
    </tbody>
  </table>
</div></div>
<?php portal_footer();
