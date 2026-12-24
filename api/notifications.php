<?php
/**
 * Notification centre. A user can only read and change their own notifications:
 * every query is tied to the signed-in user id.
 *   GET  ?limit=8&page=1&type=grade   list
 *   POST do=read_all | do=read&id=5   mark as read (CSRF token required)
 */
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/layout.php';
require_role('admin', 'faculty', 'student');

$uid = current_user_id();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $do = post('do');
    if ($do === 'read_all') {
        q('UPDATE notifications SET is_read = 1 WHERE user_id = ?', [$uid]);
    } elseif ($do === 'read') {
        q('UPDATE notifications SET is_read = 1 WHERE user_id = ? AND notification_id = ?', [$uid, (int) post('id')]);
    } elseif ($do === 'clear_read') {
        q('DELETE FROM notifications WHERE user_id = ? AND is_read = 1', [$uid]);
    } else {
        json_out(['ok' => false, 'error' => 'Unknown action.'], 400);
    }
    json_out(['ok' => true, 'unread' => (int) scalar('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0', [$uid])]);
}

$limit = max(1, min(50, (int) ($_GET['limit'] ?? 8)));
$page = max(1, (int) ($_GET['page'] ?? 1));
$types = ['assignment', 'grade', 'attendance', 'message', 'submission', 'system'];
$type = in_array($_GET['type'] ?? '', $types, true) ? $_GET['type'] : '';
$only = ($_GET['only'] ?? '') === 'unread';

$where = 'user_id = ?' . ($type ? ' AND type = ?' : '') . ($only ? ' AND is_read = 0' : '');
$params = $type ? [$uid, $type] : [$uid];
$total = (int) scalar("SELECT COUNT(*) FROM notifications WHERE $where", $params);
$items = [];
foreach (rows("SELECT notification_id, type, title, body, link, is_read, created_at FROM notifications WHERE $where
               ORDER BY created_at DESC, notification_id DESC LIMIT " . (($page - 1) * $limit) . ", $limit", $params) as $n) {
    $items[] = ['id' => (int) $n['notification_id'], 'type' => $n['type'], 'title' => $n['title'], 'body' => (string) $n['body'],
                'is_read' => (bool) $n['is_read'], 'ago' => time_ago($n['created_at']), 'date' => date('Y-m-d', strtotime($n['created_at']))];
}
json_out(['ok' => true, 'items' => $items, 'total' => $total, 'pages' => (int) ceil($total / $limit), 'page' => $page,
          'unread' => (int) scalar('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0', [$uid])]);
