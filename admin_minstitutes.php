<?php
// Admin: institutes. Deleting is a POST with a CSRF token (the old page used a plain link).
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/layout.php';
require_role('admin');
require_permission('institutes.manage');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $do = post('do');
    $id = (int) post('institute_id');
    if ($do === 'create' || $do === 'update') {
        $name = post('name', 150);
        if (mb_strlen($name) < 3) {
            flash('The institute name must be at least 3 characters.', 'error');
        } elseif (scalar('SELECT 1 FROM institutes WHERE name = ? AND institute_id <> ?', [$name, $do === 'update' ? $id : 0])) {
            flash('An institute with this name already exists.', 'error');
        } elseif ($do === 'create') {
            q('INSERT INTO institutes (name, address, contact) VALUES (?, ?, ?)', [$name, post('address', 255), post('contact', 100)]);
            log_activity('Added institute ' . $name);
            flash('Institute added.');
        } else {
            q('UPDATE institutes SET name = ?, address = ?, contact = ? WHERE institute_id = ?', [$name, post('address', 255), post('contact', 100), $id]);
            log_activity('Edited institute ' . $name);
            flash('Institute updated.');
        }
    } elseif ($do === 'delete') {
        $i = one('SELECT name, (SELECT COUNT(*) FROM courses c WHERE c.institute_id = i.institute_id) AS courses FROM institutes i WHERE institute_id = ?', [$id]);
        if ($i && $i['courses'] > 0) {
            flash("{$i['name']} still has {$i['courses']} courses. Delete or move them first, so attendance and marks are not lost by accident.", 'error');
        } elseif ($i) {
            q('DELETE FROM institutes WHERE institute_id = ?', [$id]);
            log_activity('Deleted institute ' . $i['name']);
            flash('Institute deleted.');
        }
    }
    redirect('admin_minstitutes.php');
}

$institutes = rows(
    'SELECT i.*,
        (SELECT COUNT(*) FROM courses c WHERE c.institute_id = i.institute_id) AS courses,
        (SELECT COUNT(*) FROM faculty f WHERE f.institute_id = i.institute_id) AS faculty,
        (SELECT COUNT(*) FROM student s WHERE s.institute_id = i.institute_id) AS students,
        (SELECT ROUND(100 * SUM(a.status <> "Absent") / COUNT(*)) FROM attendance a JOIN courses c ON c.course_id = a.course_id WHERE c.institute_id = i.institute_id) AS attendance
     FROM institutes i ORDER BY i.name');

portal_header('Institutes', '', count($institutes) . ' institutes');
?>
<div class="page-head">
  <div class="input-icon" style="max-width:320px;flex:1"><i class="bi bi-search"></i><input type="search" class="form-control" id="instSearch" placeholder="Search institutes" aria-label="Search institutes" value="<?= e($_GET['q'] ?? '') ?>"></div>
  <button type="button" class="btn btn-primary" data-new data-target="#instModal"><i class="bi bi-plus-lg"></i>Add institute</button>
</div>

<div class="row g-3" id="instGrid">
<?php foreach ($institutes as $i):
    $edit = ['institute_id' => (int) $i['institute_id'], 'name' => $i['name'], 'address' => $i['address'], 'contact' => $i['contact']]; ?>
  <div class="col-md-6 col-xl-4" data-name="<?= e(strtolower($i['name'] . ' ' . $i['address'])) ?>">
    <div class="card h-100"><div class="card-body d-flex flex-column">
      <div class="d-flex align-items-start gap-3 mb-3">
        <?= avatar($i['name'], 'lg') ?>
        <div class="min-w-0 flex-grow-1"><h2 class="h6 mb-1"><?= e($i['name']) ?></h2>
          <div class="small text-3"><i class="bi bi-geo-alt"></i> <?= e($i['address'] ?: 'No address') ?></div>
          <div class="small text-3"><i class="bi bi-telephone"></i> <?= e($i['contact'] ?: 'No contact') ?></div></div>
      </div>
      <div class="d-flex gap-2 mb-3">
        <a class="mini-stat" href="admin_mcourses.php?q=<?= urlencode($i['name']) ?>"><b><?= (int) $i['courses'] ?></b><span>Courses</span></a>
        <a class="mini-stat" href="admin_mfaculty.php?q=<?= urlencode($i['name']) ?>"><b><?= (int) $i['faculty'] ?></b><span>Faculty</span></a>
        <a class="mini-stat" href="admin_mstudents.php"><b><?= (int) $i['students'] ?></b><span>Students</span></a>
      </div>
      <div class="mb-3"><div class="small text-3 mb-1">Attendance across its courses</div><?= $i['attendance'] === null ? '<span class="text-3 small">No classes marked yet</span>' : meter((int) $i['attendance']) ?></div>
      <div class="d-flex gap-2 mt-auto">
        <button type="button" class="btn btn-ghost btn-sm flex-grow-1" data-edit="<?= e(json_encode($edit)) ?>" data-target="#instModal"><i class="bi bi-pencil"></i>Edit</button>
        <a class="btn btn-ghost btn-sm flex-grow-1" href="admin_analytics.php?institute=<?= (int) $i['institute_id'] ?>"><i class="bi bi-graph-up"></i>Analytics</a>
        <form method="POST" data-confirm="Delete <?= e($i['name']) ?>? This cannot be undone.">
          <input type="hidden" name="do" value="delete"><input type="hidden" name="institute_id" value="<?= (int) $i['institute_id'] ?>">
          <button class="btn btn-outline-danger btn-sm btn-icon" aria-label="Delete <?= e($i['name']) ?>"><i class="bi bi-trash3"></i></button></form>
      </div>
    </div></div>
  </div>
<?php endforeach; ?>
</div>
<div class="card mt-3" id="instEmpty" <?= $institutes ? 'hidden' : '' ?>><div class="card-body"><?= empty_state('bi-building', 'No institutes found', 'Add an institute, or clear the search.') ?></div></div>

<div class="modal fade" id="instModal" tabindex="-1" aria-hidden="true" aria-label="Institute form" data-noun="institute" data-open-new><div class="modal-dialog modal-dialog-centered"><form class="modal-content" method="POST" action="admin_minstitutes.php">
  <div class="modal-header"><h2 class="modal-title">Add institute</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
  <div class="modal-body">
    <input type="hidden" name="do" value="create"><input type="hidden" name="institute_id" value="">
    <div class="mb-3"><label class="form-label" for="i_name">Name</label><input class="form-control" id="i_name" name="name" minlength="3" maxlength="150" required></div>
    <div class="mb-3"><label class="form-label" for="i_addr">Address</label><input class="form-control" id="i_addr" name="address" maxlength="255"></div>
    <div><label class="form-label" for="i_contact">Contact</label><input class="form-control" id="i_contact" name="contact" maxlength="100" placeholder="Phone or email"></div>
  </div>
  <div class="modal-footer"><button type="button" class="btn btn-ghost" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary" data-save>Add institute</button></div>
</form></div></div>
<script>
(function () {
  var box = document.getElementById('instSearch'), cards = document.querySelectorAll('#instGrid > [data-name]'), none = document.getElementById('instEmpty');
  function run() {
    var q = box.value.trim().toLowerCase(), shown = 0;
    cards.forEach(function (c) { c.hidden = q !== '' && c.dataset.name.indexOf(q) === -1; if (!c.hidden) { shown++; } });
    none.hidden = shown > 0;
  }
  box.addEventListener('input', run); run();
})();
</script>
<?php portal_footer(['assets/js/crud.js']);
