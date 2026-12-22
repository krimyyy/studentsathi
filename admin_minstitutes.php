<?php
require_once __DIR__ . '/includes/auth.php';
require_role('admin');          // only signed-in admins can open this page

$admin_id = current_user_id();

$message = '';
$message_type = 'info';

if (isset($_SESSION['message'])) {
    $message = $_SESSION['message'];
    $message_type = $_SESSION['message_type'] ?? 'info';
    unset($_SESSION['message']);
    unset($_SESSION['message_type']);
}

// Handle add institute
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['action']) && $_POST['action'] == 'add_institute') {
    $stmt = $conn->prepare("INSERT INTO institutes (name, address, contact) VALUES (?, ?, ?)");
    $stmt->bind_param("sss", $_POST['instituteName'], $_POST['instituteAddress'], $_POST['instituteContact']);
    if ($stmt->execute()) {
        $_SESSION['message'] = "Institute added successfully!";
        $_SESSION['message_type'] = "success";
    } else {
        $_SESSION['message'] = "Error adding institute: " . $stmt->error;
        $_SESSION['message_type'] = "error";
    }
    $stmt->close();
    header("Location: admin_minstitutes.php");
    exit();
}

// Handle delete
if (isset($_GET['action']) && $_GET['action'] == 'delete' && isset($_GET['id'])) {
    $inst_id = $_GET['id'];
    $stmt = $conn->prepare("DELETE FROM institutes WHERE institute_id = ?");
    $stmt->bind_param("i", $inst_id);
    if ($stmt->execute()) {
        $_SESSION['message'] = "Institute deleted successfully!";
        $_SESSION['message_type'] = "success";
    } else {
        $_SESSION['message'] = "Error deleting institute: " . $stmt->error;
        $_SESSION['message_type'] = "error";
    }
    $stmt->close();
    header("Location: admin_minstitutes.php");
    exit();
}

// Handle edit
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['action']) && $_POST['action'] == 'edit_institute') {
    $inst_id = $_POST['institute_id'];
    $stmt = $conn->prepare("UPDATE institutes SET name = ?, address = ?, contact = ? WHERE institute_id = ?");
    $stmt->bind_param("sssi", $_POST['instituteName'], $_POST['instituteAddress'], $_POST['instituteContact'], $inst_id);
    if ($stmt->execute()) {
        $_SESSION['message'] = "Institute updated successfully!";
        $_SESSION['message_type'] = "success";
    } else {
        $_SESSION['message'] = "Error updating institute: " . $stmt->error;
        $_SESSION['message_type'] = "error";
    }
    $stmt->close();
    header("Location: admin_minstitutes.php");
    exit();
}

$institutes_result = $conn->query("SELECT * FROM institutes ORDER BY institute_id ASC");
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
  <title>Manage Institutes | StudentSathi</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet"/>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css" rel="stylesheet"/>
  <style>
    :root {
      --sidebar-bg: #001f3f;
      --sidebar-active: #0d3c91;
      --primary-blue: #00bfff;
    }
    body { 
      font-family: 'Segoe UI', sans-serif; 
      background-color: #f4f6f9;
      overflow-x: hidden;
      height: 100vh;
      margin: 0;
    }
    .sidebar { 
      height: 100vh; 
      background-color: var(--sidebar-bg); 
      color: white; 
      padding: 15px 0;
      position: fixed; 
      width: 220px; 
    }
    .sidebar a { 
      color: white; 
      padding: 10px 15px; 
      display: block; 
      text-decoration: none; 
      transition: all 0.3s;
      font-size: 0.85rem;
    }
    .sidebar a:hover, .sidebar a.active { 
      background-color: var(--sidebar-active); 
      border-left: 4px solid var(--primary-blue); 
      padding-left: 11px;
    }
    .main-content { 
      margin-left: 220px;
      padding: 15px;
      height: 100vh;
      overflow-y: auto;
    }
    .topbar { 
      background-color: #ffffff; 
      padding: 8px 15px; 
      box-shadow: 0 1px 3px rgba(0,0,0,0.05);
      position: sticky;
      top: 0;
      z-index: 1000;
    }
    .table-responsive {
      border-radius: 8px;
      overflow: hidden;
    }
    .table th {
      font-size: 0.75rem;
      text-transform: uppercase;
      letter-spacing: 0.5px;
      background-color: #f8f9fa;
    }
    .table td {
      font-size: 0.85rem;
      vertical-align: middle;
    }
    .card.shadow-sm {
      min-height: 530px;
    }
  </style>
  <?= csrf_head() ?>
</head>
<body>
<div class="sidebar d-flex flex-column">
  <div>
    <div class="text-center mb-3">
      <a href="home.html" style="text-decoration: none; color: inherit;">
        <img src="logo.png" alt="Logo" width="35" style="cursor: pointer;">
        <h5 class="mt-2 mb-0 fs-6">StudentSathi</h5>
        <p class="small text-muted mb-0">Admin Panel</p>
      </a>
    </div>
    <a href="admin_dashboard.php"><i class="bi bi-speedometer2 me-2"></i> Dashboard</a>
    <a href="admin_minstitutes.php" class="active"><i class="bi bi-bank me-2"></i> Manage Institutes</a>
    <a href="admin_mcourses.php"><i class="bi bi-book me-2"></i> Manage Courses</a>
    <a href="admin_mstudents.php"><i class="bi bi-people-fill me-2"></i> Manage Students</a>
    <a href="admin_mfaculty.php"><i class="bi bi-person-video3 me-2"></i> Manage Faculty</a>
    <a href="admin_allocation.php"><i class="bi bi-diagram-3 me-2"></i> Course Allocation</a>
    <a href="admin_activity.php"><i class="bi bi-shield-check me-2"></i> Activity Log</a>
    <a href="admin_analytics.php"><i class="bi bi-bar-chart-fill me-2"></i> Analytics</a>
    <a href="admin_message.php"><i class="bi bi-envelope-fill me-2"></i> Messages</a>
    <a href="admin_settings.php"><i class="bi bi-gear-fill me-2"></i> Settings</a>
  </div>
  <div class="mt-auto">
    <a href="logout.php" class="logout-btn text-center d-block">
      <i class="bi bi-box-arrow-right me-2"></i> Logout
    </a>
  </div>
</div>

<div class="main-content">
  <div class="topbar d-flex justify-content-between align-items-center mb-3">
    <div class="d-flex align-items-center gap-2">
      <h4 class="fw-bold m-0 text-primary fs-6">
        <i class="bi bi-bank me-1"></i>Manage Institutes
      </h4>
    </div>
  </div>

  <div class="card shadow-sm mb-3">
    <div class="card-body">
      <div class="d-flex justify-content-between align-items-center mb-3">
        <h5 class="card-title mb-0 fs-6">Educational Institutes</h5>
        <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#addInstituteModal">
          <i class="bi bi-plus-lg me-1"></i> Add Institute
        </button>
      </div>
      
      <div class="table-responsive">
        <table class="table table-hover">
          <thead>
            <tr>
              <th scope="col">ID</th>
              <th scope="col">Name</th>
              <th scope="col">Address</th>
              <th scope="col">Contact</th>
              <th scope="col">Actions</th>
            </tr>
          </thead>
          <tbody>
            <?php 
            if ($institutes_result && $institutes_result->num_rows > 0):
              while($inst = $institutes_result->fetch_assoc()): 
            ?>
            <tr>
              <td><?php echo $inst['institute_id']; ?></td>
              <td><?php echo htmlspecialchars($inst['name']); ?></td>
              <td><?php echo htmlspecialchars($inst['address']); ?></td>
              <td><?php echo htmlspecialchars($inst['contact']); ?></td>
              <td>
                <button class="btn btn-sm btn-outline-secondary" title="Edit"
                        onclick="editInstitute(<?php echo $inst['institute_id']; ?>, '<?php echo htmlspecialchars($inst['name'], ENT_QUOTES); ?>', '<?php echo htmlspecialchars($inst['address'], ENT_QUOTES); ?>', '<?php echo htmlspecialchars($inst['contact'], ENT_QUOTES); ?>')">
                  <i class="bi bi-pencil"></i>
                </button>
                <a href="?action=delete&id=<?php echo (int) $inst['institute_id']; ?>&csrf=<?php echo csrf_token(); ?>" class="btn btn-sm btn-outline-danger" title="Delete" onclick="return confirm('Are you sure you want to delete this institute?')">
                  <i class="bi bi-trash"></i>
                </a>
              </td>
            </tr>
            <?php 
              endwhile;
            else:
            ?>
            <tr>
              <td colspan="5" class="text-center text-muted">No institutes found</td>
            </tr>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>

<!-- Add Institute Modal -->
<div class="modal fade" id="addInstituteModal" tabindex="-1">
  <div class="modal-dialog">
    <div class="modal-content">
      <form method="POST" action="admin_minstitutes.php">
        <input type="hidden" name="action" value="add_institute">
        <div class="modal-header">
          <h5 class="modal-title">Add New Institute</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
          <div class="mb-3">
            <label class="form-label">Institute Name</label>
            <input type="text" class="form-control" name="instituteName" required>
          </div>
          <div class="mb-3">
            <label class="form-label">Address</label>
            <textarea class="form-control" name="instituteAddress" rows="2" required></textarea>
          </div>
          <div class="mb-3">
            <label class="form-label">Contact</label>
            <input type="text" class="form-control" name="instituteContact" required placeholder="Phone or Email">
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-primary">Add Institute</button>
        </div>
      </form>
    </div>
  </div>
</div>

<!-- Edit Institute Modal -->
<div class="modal fade" id="editInstituteModal" tabindex="-1">
  <div class="modal-dialog">
    <div class="modal-content">
      <form method="POST" action="admin_minstitutes.php">
        <input type="hidden" name="action" value="edit_institute">
        <input type="hidden" name="institute_id" id="editInstituteId">
        <div class="modal-header">
          <h5 class="modal-title">Edit Institute</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
          <div class="mb-3">
            <label class="form-label">Institute Name</label>
            <input type="text" class="form-control" name="instituteName" id="editInstituteName" required>
          </div>
          <div class="mb-3">
            <label class="form-label">Address</label>
            <textarea class="form-control" name="instituteAddress" id="editInstituteAddress" rows="2" required></textarea>
          </div>
          <div class="mb-3">
            <label class="form-label">Contact</label>
            <input type="text" class="form-control" name="instituteContact" id="editInstituteContact" required>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-primary">Update Institute</button>
        </div>
      </form>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
// Show messages
const serverMessage = "<?php echo addslashes($message); ?>";
const messageType = "<?php echo $message_type; ?>";
if (serverMessage) {
  if (messageType === 'success') alert('✓ ' + serverMessage);
  else if (messageType === 'error') alert('✗ ' + serverMessage);
}

// Edit Institute function
function editInstitute(id, name, address, contact) {
  document.getElementById('editInstituteId').value = id;
  document.getElementById('editInstituteName').value = name;
  document.getElementById('editInstituteAddress').value = address;
  document.getElementById('editInstituteContact').value = contact;
  const modal = new bootstrap.Modal(document.getElementById('editInstituteModal'));
  modal.show();
}
</script>
</body>
</html>
