<?php
/**
 * Activity log for the admin timeline, with filters and paging.
 *   GET role, kind (signin|blocked|academic|admin), q, from, to, page
 * Admin only and read-only.
 */
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/layout.php';
require_role('admin');
require_permission('activity.view');

$where = [];
$params = [];
if (in_array($_GET['role'] ?? '', ['Admin', 'Faculty', 'Student'], true)) {
    $where[] = 'l.user_type = ?';
    $params[] = $_GET['role'];
}
// Each kind is a fixed list of prefixes; nothing from the request goes into the SQL text.
$kinds = [
    'signin'   => ['Signed in%', 'Signed out%', 'Registered%', 'Changed password%'],
    'blocked'  => ['Blocked%'],
    'academic' => ['Marked attendance%', 'Created assignment%', 'Edited assignment%', 'Deleted assignment%', 'Graded%', 'Submitted%', 'Updated submission%'],
    'admin'    => ['Added%', 'Edited student%', 'Edited faculty%', 'Edited course%', 'Edited institute%', 'Deleted student%', 'Deleted faculty%', 'Deleted course%', 'Deleted institute%',
                   'Assigned%', 'Enrolled%', 'Removed%', 'Imported%', 'Exported%', 'Posted%', 'Downloaded%', 'Reset%'],
];
$kind = (string) ($_GET['kind'] ?? '');
if (isset($kinds[$kind])) {
    $where[] = '(' . implode(' OR ', array_fill(0, count($kinds[$kind]), 'l.activity LIKE ?')) . ')';
    $params = array_merge($params, $kinds[$kind]);
}
$q = trim((string) ($_GET['q'] ?? ''));
if ($q !== '') {
    $like = '%' . addcslashes(mb_substr($q, 0, 60), '%_\\') . '%';
    $where[] = '(l.activity LIKE ? OR u.full_name LIKE ? OR l.ip LIKE ?)';
    array_push($params, $like, $like, $like);
}
foreach (['from' => '>=', 'to' => '<'] as $key => $op) {
    $d = DateTime::createFromFormat('Y-m-d', (string) ($_GET[$key] ?? ''));
    if ($d) {
        $where[] = "l.timestamp $op ?";
        $params[] = $key === 'to' ? $d->modify('+1 day')->format('Y-m-d') : $d->format('Y-m-d');
    }
}
$sqlWhere = $where ? ' WHERE ' . implode(' AND ', $where) : '';
$size = 40;
$page = max(1, (int) ($_GET['page'] ?? 1));
$from = ' FROM activity_log l LEFT JOIN users u ON u.user_id = l.user_id';
$total = (int) scalar('SELECT COUNT(*)' . $from . $sqlWhere, $params);
$list = rows('SELECT l.log_id, l.timestamp, l.activity, l.user_type, l.ip, u.full_name' . $from . $sqlWhere . ' ORDER BY l.log_id DESC LIMIT ' . (($page - 1) * $size) . ', ' . $size, $params);

function activity_kind(string $a): string
{
    if (strpos($a, 'Blocked') === 0) return 'blocked';
    if (preg_match('/^(Signed|Registered|Changed password)/', $a)) return 'signin';
    if (preg_match('/^(Marked|Created assignment|Edited assignment|Deleted assignment|Graded|Submitted|Updated submission)/', $a)) return 'academic';
    return 'change';
}

json_out(['ok' => true, 'total' => $total, 'page' => $page, 'pages' => (int) ceil($total / $size), 'items' => array_map(fn($l) => [
    'id' => (int) $l['log_id'], 'day' => date('Y-m-d', strtotime($l['timestamp'])), 'day_label' => date('l, d M Y', strtotime($l['timestamp'])),
    'time' => date('H:i', strtotime($l['timestamp'])), 'activity' => (string) $l['activity'], 'role' => (string) $l['user_type'], 'name' => $l['full_name'] ?: 'Not signed in',
    'ip' => $l['ip'], 'kind' => activity_kind((string) $l['activity']),
], $list)]);
