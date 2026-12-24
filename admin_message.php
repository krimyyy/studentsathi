<?php
// Admin: conversations with faculty and students, and announcements to a whole group.
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/layout.php';
require_role('admin');
require_permission('messages.send');

$me = current_user_id();
$tab = ($_GET['tab'] ?? '') === 'announce' ? 'announce' : 'chat';
$groups = ['students' => 'All students', 'faculty' => 'All faculty', 'everyone' => 'Students and faculty'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $do = post('do');

    if ($do === 'announce') {
        require_permission('announcements.post');
        $subject = post('subject', 150);
        $text = post('message', 2000);
        $to = post('to');
        $instituteId = (int) post('institute_id');
        if (mb_strlen($subject) < 3 || mb_strlen($text) < 5 || !isset($groups[$to])) {
            flash('Enter a subject, a message and choose who should receive it.', 'error');
            redirect('admin_message.php?tab=announce');
        }
        $people = [];
        if ($to !== 'faculty') {
            foreach (rows('SELECT student_id AS id, user_id FROM student' . ($instituteId ? ' WHERE institute_id = ?' : ''), $instituteId ? [$instituteId] : []) as $p) { $people[] = ['student', $p]; }
        }
        if ($to !== 'students') {
            foreach (rows('SELECT faculty_id AS id, user_id FROM faculty' . ($instituteId ? ' WHERE institute_id = ?' : ''), $instituteId ? [$instituteId] : []) as $p) { $people[] = ['faculty', $p]; }
        }
        $conn->begin_transaction();
        foreach ($people as [$type, $p]) {
            // One row per recipient, so each person has their own read state.
            q('INSERT INTO messages (sender_id, sender_type, receiver_id, receiver_type, subject, message) VALUES (?, "admin", ?, ?, ?, ?)', [$me, (int) $p['id'], $type, $subject, $text]);
            notify((int) $p['user_id'], 'message', 'Announcement: ' . $subject, mb_strimwidth($text, 0, 120, '…'), 'inbox.php');
        }
        $conn->commit();
        log_activity('Posted an announcement to ' . count($people) . ' people: ' . $subject);
        flash($people ? 'Announcement sent to ' . count($people) . ' people.' : 'Nobody matches that choice, so nothing was sent.', $people ? 'success' : 'error');
        redirect('admin_message.php?tab=announce');
    }

    if ($do === 'delete_announcement') {
        require_permission('announcements.post');
        $a = one('SELECT subject, message, created_at FROM messages WHERE message_id = ? AND sender_type = "admin" AND sender_id = ? AND subject IS NOT NULL', [(int) post('id'), $me]);
        if ($a) {
            q('DELETE FROM messages WHERE sender_type = "admin" AND sender_id = ? AND subject = ? AND message = ? AND created_at BETWEEN ? - INTERVAL 1 MINUTE AND ? + INTERVAL 1 MINUTE',
              [$me, $a['subject'], $a['message'], $a['created_at'], $a['created_at']]);
            log_activity('Deleted the announcement: ' . $a['subject']);
            flash('Announcement removed from every inbox.');
        }
        redirect('admin_message.php?tab=announce');
    }

    if ($do === 'send' && preg_match('/^(student|faculty)-(\d+)$/', post('with'), $m)) {      // used when JavaScript is off
        $text = post('message', 2000);
        $person = $m[1] === 'student' ? one('SELECT user_id FROM student WHERE student_id = ?', [(int) $m[2]]) : one('SELECT user_id FROM faculty WHERE faculty_id = ?', [(int) $m[2]]);
        if ($person && $text !== '') {
            q('INSERT INTO messages (sender_id, sender_type, receiver_id, receiver_type, subject, message) VALUES (?, "admin", ?, ?, NULL, ?)', [$me, (int) $m[2], $m[1], $text]);
            notify((int) $person['user_id'], 'message', 'New message from the admin office', mb_strimwidth($text, 0, 120, '…'), 'inbox.php');
        }
        redirect('admin_message.php?with=' . $m[0]);
    }
}

// Everyone the admin can write to, with the last message and unread count of each conversation.
// Announcements (admin messages with a subject) do not start a conversation; they still show inside a thread.
$people = rows(
    'SELECT "student" AS type, s.student_id AS id, s.full_name AS name, s.enrollment_no AS sub FROM student s
     UNION ALL SELECT "faculty", f.faculty_id, f.name, COALESCE(f.designation, "Faculty") FROM faculty f ORDER BY name');
$last = [];
foreach (rows('SELECT IF(sender_type = "admin", receiver_type, sender_type) AS type, IF(sender_type = "admin", receiver_id, sender_id) AS id,
                      MAX(message_id) AS last_id, SUM(receiver_type = "admin" AND is_read = 0) AS unread
               FROM messages WHERE (sender_type = "admin" AND sender_id = ? AND subject IS NULL) OR receiver_type = "admin" GROUP BY type, id', [$me]) as $c) {
    $last[$c['type'] . '-' . $c['id']] = $c;
}
$lastText = [];
if ($last) {
    $ids = implode(',', array_map(fn($c) => (int) $c['last_id'], $last));
    foreach (rows("SELECT message_id, message, created_at, sender_type FROM messages WHERE message_id IN ($ids)") as $t) { $lastText[(int) $t['message_id']] = $t; }
}
$threads = [];
foreach ($people as $p) {
    $key = $p['type'] . '-' . $p['id'];
    if (isset($last[$key])) {
        $t = $lastText[(int) $last[$key]['last_id']] ?? null;
        $threads[] = $p + ['key' => $key, 'unread' => (int) $last[$key]['unread'], 'last_id' => (int) $last[$key]['last_id'], 'text' => $t['message'] ?? '', 'at' => $t['created_at'] ?? '', 'mine' => ($t['sender_type'] ?? '') === 'admin'];
    }
}
usort($threads, fn($a, $b) => $b['last_id'] <=> $a['last_id']);

$with = preg_match('/^(student|faculty)-(\d+)$/', (string) ($_GET['with'] ?? ''), $m) ? $m[0] : ($tab === 'chat' && $threads ? $threads[0]['key'] : '');
$current = null;
foreach ($people as $p) { if ($p['type'] . '-' . $p['id'] === $with) { $current = $p; } }
$messages = [];
if ($current) {
    $messages = rows('SELECT message_id, sender_type, subject, message, created_at FROM messages
                      WHERE (sender_type = "admin" AND sender_id = ? AND receiver_type = ? AND receiver_id = ?) OR (sender_type = ? AND sender_id = ? AND receiver_type = "admin")
                      ORDER BY message_id', [$me, $current['type'], (int) $current['id'], $current['type'], (int) $current['id']]);
    q('UPDATE messages SET is_read = 1 WHERE receiver_type = "admin" AND sender_type = ? AND sender_id = ? AND is_read = 0', [$current['type'], (int) $current['id']]);
}

$sent = rows('SELECT MIN(message_id) AS id, subject, message, MIN(created_at) AS created_at, COUNT(*) AS people, SUM(is_read) AS seen,
                     SUM(receiver_type = "student") AS students, SUM(receiver_type = "faculty") AS faculty
              FROM messages WHERE sender_type = "admin" AND sender_id = ? AND subject IS NOT NULL
              GROUP BY subject, message, DATE_FORMAT(created_at, "%Y-%m-%d %H:%i") ORDER BY created_at DESC LIMIT 40', [$me]);
$institutes = rows('SELECT institute_id, name FROM institutes ORDER BY name');

portal_header('Messages', '', 'Conversations and announcements');
?>
<ul class="nav nav-tabs mb-3">
  <li class="nav-item"><a class="nav-link<?= $tab === 'chat' ? ' active' : '' ?>" href="admin_message.php"<?= $tab === 'chat' ? ' aria-current="page"' : '' ?>><i class="bi bi-chat-dots"></i> Conversations</a></li>
  <li class="nav-item"><a class="nav-link<?= $tab === 'announce' ? ' active' : '' ?>" href="?tab=announce"<?= $tab === 'announce' ? ' aria-current="page"' : '' ?>><i class="bi bi-megaphone"></i> Announcements</a></li>
</ul>

<?php if ($tab === 'announce'): ?>
<div class="row g-3">
  <div class="col-lg-5">
    <div class="card"><div class="card-header"><span>New announcement</span></div>
      <div class="card-body">
        <form method="POST" action="admin_message.php?tab=announce" data-confirm="Send this announcement now? Everyone in the chosen group gets it in their inbox and notifications." data-confirm-ok="Send">
          <input type="hidden" name="do" value="announce">
          <div class="mb-3"><label class="form-label" for="a_subject">Subject</label><input class="form-control" id="a_subject" name="subject" minlength="3" maxlength="150" required></div>
          <div class="mb-3"><label class="form-label" for="a_message">Message</label><textarea class="form-control" id="a_message" name="message" rows="5" minlength="5" maxlength="2000" required></textarea></div>
          <div class="row g-3 mb-3">
            <div class="col-sm-6"><label class="form-label" for="a_to">Send to</label><select class="form-select" id="a_to" name="to"><?php foreach ($groups as $k => $label): ?><option value="<?= $k ?>"><?= $label ?></option><?php endforeach; ?></select></div>
            <div class="col-sm-6"><label class="form-label" for="a_inst">Institute</label><select class="form-select" id="a_inst" name="institute_id"><option value="0">All institutes</option>
              <?php foreach ($institutes as $i): ?><option value="<?= (int) $i['institute_id'] ?>"><?= e($i['name']) ?></option><?php endforeach; ?></select></div>
          </div>
          <button class="btn btn-primary"><i class="bi bi-send"></i>Send announcement</button>
        </form>
      </div>
    </div>
  </div>
  <div class="col-lg-7">
    <div class="card"><div class="card-header"><span>Sent announcements</span><span class="sub"><?= count($sent) ?></span></div>
      <div class="card-body">
        <?php foreach ($sent as $a): ?>
          <div class="list-row align-items-start">
            <div class="date-tile"><b><?= date('d', strtotime($a['created_at'])) ?></b><span><?= date('M', strtotime($a['created_at'])) ?></span></div>
            <div class="grow"><span class="title"><?= e($a['subject']) ?></span>
              <div class="meta" style="white-space:normal"><?= e(mb_strimwidth($a['message'], 0, 220, '…')) ?></div>
              <div class="d-flex gap-2 flex-wrap mt-2"><?php if ($a['students']): ?><span class="tag"><?= (int) $a['students'] ?> students</span><?php endif; ?><?php if ($a['faculty']): ?><span class="tag"><?= (int) $a['faculty'] ?> faculty</span><?php endif; ?>
                <span class="tag">Read by <?= (int) $a['seen'] ?> of <?= (int) $a['people'] ?></span></div></div>
            <form method="POST" action="admin_message.php?tab=announce" data-confirm="Remove “<?= e($a['subject']) ?>” from every inbox?">
              <input type="hidden" name="do" value="delete_announcement"><input type="hidden" name="id" value="<?= (int) $a['id'] ?>">
              <button class="btn btn-outline-danger btn-sm btn-icon" aria-label="Delete announcement <?= e($a['subject']) ?>"><i class="bi bi-trash3"></i></button></form>
          </div>
        <?php endforeach; ?>
        <?php if (!$sent) echo empty_state('bi-megaphone', 'No announcements yet', 'Write the first one with the form on the left.'); ?>
      </div>
    </div>
  </div>
</div>

<?php else: ?>
<div class="card chat<?= $current && isset($_GET['with']) ? ' has-thread' : '' ?>">
  <div class="chat-list">
    <div class="toolbar"><div class="input-icon"><i class="bi bi-search"></i><input type="search" class="form-control form-control-sm" id="threadFind" placeholder="Search conversations" aria-label="Search conversations"></div>
      <button type="button" class="btn btn-primary btn-sm btn-icon" data-bs-toggle="modal" data-bs-target="#newChat" aria-label="New conversation" title="New conversation"><i class="bi bi-pencil-square"></i></button></div>
    <div class="pick-list" id="threadList">
      <?php foreach ($threads as $t): ?>
        <a class="pick<?= $t['key'] === $with ? ' active' : '' ?>" href="?with=<?= $t['key'] ?>" data-name="<?= e(strtolower($t['name'])) ?>">
          <span class="d-flex align-items-center gap-2 min-w-0"><?= avatar($t['name'], 'sm') ?>
            <span class="min-w-0"><b class="truncate d-block"><?= e($t['name']) ?></b><span class="small text-3 truncate d-block"><?= $t['mine'] ? 'You: ' : '' ?><?= e(mb_strimwidth($t['text'], 0, 46, '…')) ?></span></span></span>
          <span class="text-end small text-3 text-nowrap"><?= e(time_ago($t['at'])) ?><?= $t['unread'] ? '<br><span class="badge-count">' . $t['unread'] . '</span>' : '' ?></span>
        </a>
      <?php endforeach; ?>
      <?php if (!$threads) echo empty_state('bi-chat-dots', 'No conversations yet', 'Start one with the pencil button.'); ?>
    </div>
  </div>
  <div class="chat-main">
    <?php if ($current): ?>
      <div class="chat-head"><a class="btn btn-ghost btn-sm btn-icon d-md-none" href="admin_message.php" aria-label="Back to conversations"><i class="bi bi-arrow-left"></i></a>
        <?= avatar($current['name']) ?><div class="min-w-0"><div class="fw-600 truncate"><?= e($current['name']) ?></div><div class="small text-3"><?= ucfirst($current['type']) ?> · <?= e($current['sub']) ?></div></div></div>
      <div class="chat-body" id="thread" tabindex="0" aria-label="Message history" aria-live="polite" data-with="<?= e($with) ?>" data-last="<?= (int) ($messages ? end($messages)['message_id'] : 0) ?>">
        <?php foreach ($messages as $x): $mine = $x['sender_type'] === 'admin'; ?>
          <div class="bubble<?= $mine ? ' me' : '' ?>"><?php if ($x['subject']): ?><b><?= e($x['subject']) ?></b><?php endif; ?><?= nl2br(e($x['message'])) ?><time datetime="<?= e($x['created_at']) ?>"><?= nice_date($x['created_at'], 'd M, H:i') ?></time></div>
        <?php endforeach; ?>
        <?php if (!$messages): ?><div class="empty" id="threadEmpty"><i class="bi bi-chat"></i><b>No messages yet</b><p>Say hello to <?= e($current['name']) ?>.</p></div><?php endif; ?>
      </div>
      <form class="chat-form" method="POST" action="admin_message.php" id="chatForm">
        <input type="hidden" name="do" value="send"><input type="hidden" name="with" value="<?= e($with) ?>">
        <label class="visually-hidden" for="chatText">Message</label>
        <textarea class="form-control" id="chatText" name="message" rows="1" maxlength="2000" placeholder="Write a message. Enter sends, Shift+Enter adds a line." required></textarea>
        <button class="btn btn-primary"><i class="bi bi-send"></i><span class="d-none d-sm-inline">Send</span></button>
      </form>
    <?php else: ?>
      <?= empty_state('bi-chat-square-text', 'Pick a conversation', 'Choose one from the list or start a new one.', '<button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#newChat">New conversation</button>') ?>
    <?php endif; ?>
  </div>
</div>

<div class="modal fade" id="newChat" tabindex="-1" aria-labelledby="newChatTitle" aria-hidden="true"><div class="modal-dialog modal-dialog-centered modal-dialog-scrollable"><div class="modal-content">
  <div class="modal-header"><h2 class="modal-title" id="newChatTitle">New conversation</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
  <div class="modal-body">
    <div class="input-icon mb-2"><i class="bi bi-search"></i><input type="search" class="form-control" id="peopleFind" placeholder="Search students and faculty" aria-label="Search people"></div>
    <div class="pick-list" id="peopleList">
      <?php foreach ($people as $p): ?>
        <a class="pick" href="?with=<?= $p['type'] . '-' . (int) $p['id'] ?>" data-name="<?= e(strtolower($p['name'] . ' ' . $p['sub'])) ?>">
          <span class="d-flex align-items-center gap-2 min-w-0"><?= avatar($p['name'], 'sm') ?><span class="min-w-0"><b class="truncate d-block"><?= e($p['name']) ?></b><span class="small text-3"><?= e($p['sub']) ?></span></span></span>
          <span class="chip plain"><?= ucfirst($p['type']) ?></span></a>
      <?php endforeach; ?>
    </div>
  </div>
</div></div></div>
<?php endif; ?>
<?php portal_footer($tab === 'chat' ? ['assets/js/chat.js'] : []);
