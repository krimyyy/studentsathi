<?php
// Faculty and students: messages and announcements from the admin office, with a reply box.
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/layout.php';
require_role('faculty', 'student');
require_permission('messages.reply');

[$type, $id] = message_identity();
if (!$id) {
    stop_page(403, 'Profile missing', 'Your account is not linked to a faculty or student record yet. Ask the admin office.');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $text = post('message', 2000);
    if (mb_strlen($text) < 2) {
        flash('Write a message first.', 'error');
    } else {
        // Replies go to the admin who wrote last, or to the first admin account.
        $admin = (int) (scalar('SELECT sender_id FROM messages WHERE receiver_type = ? AND receiver_id = ? AND sender_type = "admin" ORDER BY created_at DESC LIMIT 1', [$type, $id])
                 ?: scalar('SELECT user_id FROM users WHERE role = "admin" ORDER BY user_id LIMIT 1'));
        q('INSERT INTO messages (sender_id, sender_type, receiver_id, receiver_type, subject, message) VALUES (?, ?, ?, "admin", ?, ?)',
          [$id, $type, $admin, post('subject', 255) ?: null, $text]);
        notify_admins('messages', 'message', 'New message from ' . current_name(), mb_strimwidth($text, 0, 120, '…'), 'admin_message.php?with=' . $type . '-' . $id);
        log_activity('Sent a message to the admin office');
        flash('Message sent to the admin office.');
    }
    redirect('inbox.php');
}

$thread = rows('SELECT message_id, sender_type, subject, message, created_at, is_read FROM messages
                WHERE (receiver_type = ? AND receiver_id = ?) OR (sender_type = ? AND sender_id = ? AND receiver_type = "admin")
                ORDER BY created_at, message_id', [$type, $id, $type, $id]);
q('UPDATE messages SET is_read = 1 WHERE receiver_type = ? AND receiver_id = ? AND is_read = 0', [$type, $id]);

portal_header('Messages', '', 'Announcements and messages from the admin office');
?>
<div class="card" style="max-width:860px">
  <div class="chat-head"><?= avatar('Admin Office') ?><div><div class="fw-600">Admin office</div><div class="small text-3"><?= count($thread) ?> messages</div></div></div>
  <div class="chat-body" id="thread" style="max-height:58vh;min-height:260px" tabindex="0" aria-label="Message history">
    <?php foreach ($thread as $m): $mine = $m['sender_type'] !== 'admin'; ?>
      <div class="bubble<?= $mine ? ' me' : '' ?>">
        <?php if ($m['subject']): ?><b><?= e($m['subject']) ?></b><?php endif; ?>
        <?= nl2br(e($m['message'])) ?>
        <time datetime="<?= e($m['created_at']) ?>"><?= $mine ? 'You' : 'Admin office' ?> · <?= nice_date($m['created_at'], 'd M, H:i') ?><?= !$mine && !$m['is_read'] ? ' · new' : '' ?></time>
      </div>
    <?php endforeach; ?>
    <?php if (!$thread) echo empty_state('bi-chat-dots', 'No messages yet', 'Announcements from the admin office will show here. You can also write to them below.'); ?>
  </div>
  <form class="chat-form" method="POST" action="inbox.php">
    <label class="visually-hidden" for="message">Write a message to the admin office</label>
    <textarea class="form-control" id="message" name="message" rows="2" maxlength="2000" placeholder="Write to the admin office" required></textarea>
    <button class="btn btn-primary"><i class="bi bi-send"></i><span class="d-none d-sm-inline">Send</span></button>
  </form>
</div>
<script>(function () { var t = document.getElementById('thread'); t.scrollTop = t.scrollHeight; })();</script>
<?php portal_footer();
