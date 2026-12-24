<?php
// Notification centre for every role. Each query is tied to the signed-in user, so nobody can read another person's notices.
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/layout.php';
require_role('admin', 'faculty', 'student');

$uid = current_user_id();

// Opening a notification marks it as read and goes to the page it points to (local pages only).
if (isset($_GET['open'])) {
    $n = one('SELECT notification_id, link FROM notifications WHERE notification_id = ? AND user_id = ?', [(int) $_GET['open'], $uid]);
    if ($n) {
        q('UPDATE notifications SET is_read = 1 WHERE notification_id = ?', [(int) $n['notification_id']]);
        if (preg_match('/^[a-z_]+\.php(\?[\w=&%.+@\-]*)?(#[\w\-]*)?$/', (string) $n['link'])) {
            redirect($n['link']);
        }
    }
    redirect('notifications.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (post('do') === 'read_all') {
        q('UPDATE notifications SET is_read = 1 WHERE user_id = ?', [$uid]);
        flash('All notifications marked as read.');
    } elseif (post('do') === 'clear_read') {
        q('DELETE FROM notifications WHERE user_id = ? AND is_read = 1', [$uid]);
        flash('Read notifications cleared.');
    }
    redirect('notifications.php');
}

$types = ['assignment' => ['Assignments', 'bi-journal-plus'], 'grade' => ['Marks', 'bi-award'], 'attendance' => ['Attendance', 'bi-calendar-x'],
          'message' => ['Messages', 'bi-chat-dots'], 'submission' => ['Submissions', 'bi-inbox'], 'system' => ['System', 'bi-shield-exclamation']];
$type = isset($types[$_GET['type'] ?? '']) ? $_GET['type'] : '';
$counts = array_column(rows('SELECT type, COUNT(*) AS n FROM notifications WHERE user_id = ? GROUP BY type', [$uid]), 'n', 'type');
$items = rows('SELECT * FROM notifications WHERE user_id = ?' . ($type ? ' AND type = ?' : '') . ' ORDER BY created_at DESC, notification_id DESC LIMIT 100',
              $type ? [$uid, $type] : [$uid]);
$unread = (int) scalar('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0', [$uid]);

portal_header('Notifications', '', $unread ? $unread . ' unread' : 'You are all caught up');
?>
<div class="page-head">
  <div class="seg" role="group" aria-label="Filter by kind" style="max-width:100%;overflow-x:auto">
    <a href="notifications.php" class="<?= $type ? '' : 'active' ?>">All <span class="text-3"><?= array_sum($counts) ?></span></a>
    <?php foreach ($types as $key => [$label]): if (empty($counts[$key])) continue; ?>
      <a href="?type=<?= $key ?>" class="<?= $type === $key ? 'active' : '' ?>"><?= $label ?> <span class="text-3"><?= (int) $counts[$key] ?></span></a>
    <?php endforeach; ?>
  </div>
  <div class="page-actions">
    <form method="POST"><input type="hidden" name="do" value="read_all"><button class="btn btn-ghost btn-sm" <?= $unread ? '' : 'disabled' ?>><i class="bi bi-check2-all"></i>Mark all as read</button></form>
    <form method="POST" data-confirm="Remove every notification you have already read?" data-confirm-ok="Clear"><input type="hidden" name="do" value="clear_read"><button class="btn btn-ghost btn-sm"><i class="bi bi-trash3"></i>Clear read</button></form>
  </div>
</div>

<div class="card">
  <?php if (!$items): ?>
    <div class="card-body"><?= empty_state('bi-bell', 'Nothing here yet', 'New assignments, posted marks, low attendance and messages will show up in this list.') ?></div>
  <?php else: $day = ''; foreach ($items as $n):
      $d = date('Y-m-d', strtotime($n['created_at']));
      if ($d !== $day): $day = $d; ?>
        <div class="px-3 pt-3 pb-1 small text-3" style="letter-spacing:.06em;text-transform:uppercase;font-size:.68rem"><?= $d === date('Y-m-d') ? 'Today' : ($d === date('Y-m-d', strtotime('-1 day')) ? 'Yesterday' : nice_date($d, 'l, d M Y')) ?></div>
      <?php endif; ?>
      <a class="notif<?= $n['is_read'] ? '' : ' unread' ?>" href="?open=<?= (int) $n['notification_id'] ?>">
        <span class="ico <?= e($n['type']) ?>"><i class="bi <?= $types[$n['type']][1] ?? 'bi-bell' ?>"></i></span>
        <span class="min-w-0 flex-grow-1"><b><?= e($n['title']) ?></b><p><?= e($n['body']) ?></p><time datetime="<?= e($n['created_at']) ?>"><?= e(time_ago($n['created_at'])) ?></time></span>
      </a>
  <?php endforeach; endif; ?>
</div>
<?php portal_footer();
