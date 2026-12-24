<?php
/**
 * Admin conversations with one faculty member or student.
 *   GET  ?with=student-12&after=<message_id>   new messages in that thread (also marks incoming ones as read)
 *   POST with, message                         send a message
 * Admin only; POST needs the CSRF token (checked in require_role).
 */
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/layout.php';
require_role('admin');
require_permission('messages.send');

$me = current_user_id();
if (!preg_match('/^(student|faculty)-(\d+)$/', (string) ($_REQUEST['with'] ?? ''), $m)) {
    json_out(['ok' => false, 'error' => 'Unknown conversation.'], 422);
}
[$type, $id] = [$m[1], (int) $m[2]];
$person = $type === 'student' ? one('SELECT user_id, full_name AS name FROM student WHERE student_id = ?', [$id])
                              : one('SELECT user_id, name FROM faculty WHERE faculty_id = ?', [$id]);
if (!$person) {
    json_out(['ok' => false, 'error' => 'This person no longer exists.'], 404);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $text = post('message', 2000);
    if (mb_strlen($text) < 1) {
        json_out(['ok' => false, 'error' => 'Write a message first.'], 422);
    }
    q('INSERT INTO messages (sender_id, sender_type, receiver_id, receiver_type, subject, message) VALUES (?, "admin", ?, ?, NULL, ?)', [$me, $id, $type, $text]);
    notify((int) $person['user_id'], 'message', 'New message from the admin office', mb_strimwidth($text, 0, 120, '…'), 'inbox.php');
}

$after = (int) ($_REQUEST['after'] ?? 0);
$list = rows('SELECT message_id, sender_type, subject, message, created_at FROM messages
              WHERE message_id > ? AND ((sender_type = "admin" AND sender_id = ? AND receiver_type = ? AND receiver_id = ?)
                 OR (sender_type = ? AND sender_id = ? AND receiver_type = "admin"))
              ORDER BY message_id', [$after, $me, $type, $id, $type, $id]);
q('UPDATE messages SET is_read = 1 WHERE receiver_type = "admin" AND sender_type = ? AND sender_id = ? AND is_read = 0', [$type, $id]);

json_out(['ok' => true, 'messages' => array_map(fn($x) => [
    'id' => (int) $x['message_id'], 'mine' => $x['sender_type'] === 'admin', 'subject' => $x['subject'], 'text' => $x['message'],
    'time' => nice_date($x['created_at'], 'd M, H:i'),
], $list)]);
