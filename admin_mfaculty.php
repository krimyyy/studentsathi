<?php
require_once __DIR__ . '/includes/auth.php';
require_role('admin');          // only signed-in admins can open this page

// Handle flash messages
$flash = '';
if (isset($_SESSION['flash'])) { 
    $flash = $_SESSION['flash']; 
    unset($_SESSION['flash']); 
}

// Handle POST actions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];
    
    // Add Faculty
    if ($action === 'add_faculty') {
        $name = trim($_POST['facultyName'] ?? '');
        $email = trim($_POST['facultyEmail'] ?? '');
        $contact = trim($_POST['facultyContact'] ?? '');
        $institute_id = !empty($_POST['facultyInstitute']) ? intval($_POST['facultyInstitute']) : null;
        $department = trim($_POST['facultyDepartment'] ?? '');
        // Random one-time password instead of a fixed default that everyone knows.
        $temp_password = rtrim(strtr(base64_encode(random_bytes(7)), '+/', 'xy'), '=');
        $password = password_hash($temp_password, PASSWORD_DEFAULT);
        
        if ($name && $email && $institute_id) {
            // First, create user account
            $stmt = $conn->prepare("INSERT INTO users (full_name, email, password, role, must_change_password) VALUES (?, ?, ?, 'faculty', 1)");
            if ($stmt === false) {
                $_SESSION['flash'] = 'Error preparing statement: ' . $conn->error;
            } else {
                $stmt->bind_param('sss', $name, $email, $password);
                if ($stmt->execute()) {
                    $user_id = $conn->insert_id;
                    $stmt->close();
                    
                    // Then create faculty record with name and contact
                    $stmt2 = $conn->prepare("INSERT INTO faculty (user_id, name, contact, institute_id, department) VALUES (?, ?, ?, ?, ?)");
                    $stmt2->bind_param('issis', $user_id, $name, $contact, $institute_id, $department);
                    if ($stmt2->execute()) {
                        $_SESSION['flash'] = 'Faculty added. Email: ' . $email . ' | Temporary password (shown once): ' . $temp_password;
                    } else {
                        $_SESSION['flash'] = 'Error creating faculty: ' . $stmt2->error;
                    }
                    $stmt2->close();
                } else {
                    $_SESSION['flash'] = 'Error: ' . $stmt->error;
                }
            }
            header('Location: admin_mfaculty.php');
            exit;
        } else {
            $_SESSION['flash'] = 'Please fill all required fields';
        }
    }
    
    // Update Faculty
    if ($action === 'update_faculty') {
        $faculty_id = intval($_POST['editFacultyId'] ?? 0);
        $name = trim($_POST['editFacultyName'] ?? '');
        $contact = trim($_POST['editFacultyContact'] ?? '');
        $institute_id = !empty($_POST['editFacultyInstitute']) ? intval($_POST['editFacultyInstitute']) : null;
        $department = trim($_POST['editFacultyDepartment'] ?? '');
        
        if ($faculty_id && $name && $institute_id) {
            // Update faculty table
            $stmt = $conn->prepare("UPDATE faculty SET name=?, contact=?, institute_id=?, department=? WHERE faculty_id=?");
            if ($stmt === false) {
                $_SESSION['flash'] = 'Error preparing statement: ' . $conn->error;
            } else {
                $stmt->bind_param('ssisi', $name, $contact, $institute_id, $department, $faculty_id);
                if ($stmt->execute()) {
                    $_SESSION['flash'] = 'Faculty updated successfully!';
                } else {
                    $_SESSION['flash'] = 'Error: ' . $stmt->error;
                }
                $stmt->close();
            }
            header('Location: admin_mfaculty.php');
            exit;
        } else {
            $_SESSION['flash'] = 'Please fill all required fields';
        }
    }
    
    // Delete Faculty
    if ($action === 'delete_faculty') {
        $faculty_id = intval($_POST['faculty_id'] ?? 0);
        if ($faculty_id) {
            // Get user_id first
            $result = $conn->query("SELECT user_id FROM faculty WHERE faculty_id=$faculty_id");
            if ($result && $row = $result->fetch_assoc()) {
                $user_id = $row['user_id'];
                
                // Delete faculty record
                $stmt = $conn->prepare("DELETE FROM faculty WHERE faculty_id=?");
                $stmt->bind_param('i', $faculty_id);
                $stmt->execute();
                $stmt->close();
                
                // Delete user account
                $stmt2 = $conn->prepare("DELETE FROM users WHERE user_id=?");
                $stmt2->bind_param('i', $user_id);
                if ($stmt2->execute()) {
                    $_SESSION['flash'] = 'Faculty deleted successfully';
                } else {
                    $_SESSION['flash'] = 'Error: ' . $stmt2->error;
                }
                $stmt2->close();
            }
            header('Location: admin_mfaculty.php');
            exit;
        }
    }
}

// Fetch institutes for dropdown
$institutes = $conn->query("SELECT institute_id, name FROM institutes ORDER BY name");
if (!$institutes) {
    die("Error fetching institutes: " . $conn->error);
}

// Fetch faculty with institute and user info
$faculty = $conn->query(
  "SELECT f.faculty_id, f.user_id, f.name, f.contact, f.institute_id, f.department, f.designation,
          u.email, i.name AS institute_name
   FROM faculty f
   LEFT JOIN users u ON f.user_id = u.user_id
   LEFT JOIN institutes i ON f.institute_id = i.institute_id
   ORDER BY f.faculty_id ASC"
);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
  <title>Manage Faculty | StudentSathi</title>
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
    
    /* Table styles */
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
    .status-badge {
      font-size: 0.65rem;
      padding: 3px 6px;
      border-radius: 4px;
    }
    .card.shadow-sm {
      min-height: 530px;
    }
    
    /* Mobile responsive */
    @media (max-width: 768px) {
      .sidebar {
        width: 100%;
        height: auto;
        position: relative;
      }
      .main-content {
        margin-left: 0;
      }
    }
  </style>
  <?= csrf_head() ?>
</head>
<body>
<!-- Sidebar Navigation -->
<div class="sidebar d-flex flex-column">
  <div>
    <div class="text-center mb-3">
      <img src="logo.png" alt="Logo" width="35">
      <h5 class="mt-2 mb-0 fs-6">StudentSathi</h5>
      <p class="small text-muted mb-0">Admin Panel</p>
    </div>
    <a href="admin_dashboard.php"><i class="bi bi-speedometer2 me-2"></i> Dashboard</a>
    <a href="admin_minstitutes.php"><i class="bi bi-bank me-2"></i> Manage Institutes</a>
    <a href="admin_mcourses.php"><i class="bi bi-book me-2"></i> Manage Courses</a>
    <a href="admin_mstudents.php"><i class="bi bi-people-fill me-2"></i> Manage Students</a>
    <a href="admin_mfaculty.php" class="active"><i class="bi bi-person-video3 me-2"></i> Manage Faculty</a>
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

<!-- Main Content Area -->
<div class="main-content">
  <!-- Topbar with User Info -->
  <div class="topbar d-flex justify-content-between align-items-center mb-3">
    <div class="d-flex align-items-center gap-2">
      <h4 class="fw-bold m-0 text-primary fs-6">
        <i class="bi bi-person-video3 me-1"></i>Manage Faculty
      </h4>
    </div>
    <div class="d-flex align-items-center gap-2">
      <div class="dropdown">
        <button class="btn btn-link text-muted p-0" type="button" id="notificationDropdown" data-bs-toggle="dropdown">
          <i class="bi bi-bell-fill fs-6"></i>
          <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger" style="font-size: 0.5rem;">
            3
          </span>
        </button>
        <ul class="dropdown-menu dropdown-menu-end" aria-labelledby="notificationDropdown">
          <li><h6 class="dropdown-header fs-6">Notifications</h6></li>
          <li><a class="dropdown-item fs-6" href="#">New student registration</a></li>
          <li><a class="dropdown-item fs-6" href="#">Faculty meeting reminder</a></li>
          <li><a class="dropdown-item fs-6" href="#">System maintenance scheduled</a></li>
        </ul>
      </div>
      <span class="text-muted small fs-6" id="lastLogin">Today, 10:30 AM</span>
      <img src="logo.png" alt="Admin" class="rounded-circle" id="adminAvatar" width="25" height="25">
    </div>
  </div>

  <!-- Flash Message -->
  <?php if ($flash): ?>
  <div class="alert alert-info alert-dismissible fade show" role="alert">
    <?php echo htmlspecialchars($flash); ?>
    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
  </div>
  <?php endif; ?>

  <!-- Faculty Management Content -->
  <div class="card shadow-sm mb-3">
    <div class="card-body">
      <div class="d-flex justify-content-between align-items-center mb-3">
        <h5 class="card-title mb-0 fs-6">Faculty Members</h5>
        <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#addFacultyModal">
          <i class="bi bi-plus-lg me-1"></i> Add Faculty
        </button>
      </div>
      
      <div class="row mb-3">
        <div class="col-md-6">
          <div class="input-group input-group-sm">
            <span class="input-group-text"><i class="bi bi-search"></i></span>
            <input type="text" class="form-control form-control-sm" placeholder="Search faculty..." id="searchInput">
          </div>
        </div>
        <div class="col-md-6">
          <select class="form-select form-select-sm" id="sortFilter">
            <option selected value="">Sort by</option>
            <option value="name-asc">Name (A-Z)</option>
            <option value="name-desc">Name (Z-A)</option>
            <option value="recent">Recently Added</option>
          </select>
        </div>
      </div>
      
      <div class="table-responsive">
        <table class="table table-hover">
          <thead>
            <tr>
              <th scope="col">ID</th>
              <th scope="col">Name</th>
              <th scope="col">Email</th>
              <th scope="col">Contact</th>
              <th scope="col">Institute</th>
              <th scope="col">Department</th>
              <th scope="col">Actions</th>
            </tr>
          </thead>
          <tbody id="facultyTableBody">
            <?php if ($faculty && $faculty->num_rows > 0): ?>
              <?php while($row = $faculty->fetch_assoc()): ?>
              <tr data-id="<?php echo (int)$row['faculty_id']; ?>">
                <td><?php echo (int)$row['faculty_id']; ?></td>
                <td>
                  <div class="d-flex align-items-center">
                    <img src="logo.png" alt="Faculty" class="rounded-circle me-2" width="30" height="30">
                    <span><?php echo htmlspecialchars($row['name']); ?></span>
                  </div>
                </td>
                <td><?php echo htmlspecialchars($row['email']); ?></td>
                <td><?php echo htmlspecialchars($row['contact'] ?? 'N/A'); ?></td>
                <td><?php echo htmlspecialchars($row['institute_name'] ?? 'N/A'); ?></td>
                <td><?php echo htmlspecialchars($row['department'] ?? 'N/A'); ?></td>
                <td>
                  <button class="btn btn-sm btn-outline-primary view-btn" title="View" 
                          data-bs-toggle="modal" data-bs-target="#viewFacultyModal"
                          data-id="<?php echo (int)$row['faculty_id']; ?>"
                          data-name="<?php echo htmlspecialchars($row['name'], ENT_QUOTES); ?>"
                          data-email="<?php echo htmlspecialchars($row['email'], ENT_QUOTES); ?>"
                          data-contact="<?php echo htmlspecialchars($row['contact'] ?? '', ENT_QUOTES); ?>"
                          data-institute="<?php echo htmlspecialchars($row['institute_name'] ?? '', ENT_QUOTES); ?>"
                          data-department="<?php echo htmlspecialchars($row['department'] ?? '', ENT_QUOTES); ?>"
                          data-designation="<?php echo htmlspecialchars($row['designation'] ?? '', ENT_QUOTES); ?>">
                    <i class="bi bi-eye"></i></button>
                  <button class="btn btn-sm btn-outline-secondary edit-btn" title="Edit" 
                          data-bs-toggle="modal" data-bs-target="#editFacultyModal"
                          data-id="<?php echo (int)$row['faculty_id']; ?>"
                          data-name="<?php echo htmlspecialchars($row['name'], ENT_QUOTES); ?>"
                          data-email="<?php echo htmlspecialchars($row['email'], ENT_QUOTES); ?>"
                          data-contact="<?php echo htmlspecialchars($row['contact'] ?? '', ENT_QUOTES); ?>"
                          data-institute="<?php echo (int)$row['institute_id']; ?>"
                          data-department="<?php echo htmlspecialchars($row['department'] ?? '', ENT_QUOTES); ?>">
                    <i class="bi bi-pencil"></i></button>
                  <form method="POST" action="admin_mfaculty.php" class="d-inline" onsubmit="return confirm('Delete this faculty member?');">
                    <input type="hidden" name="action" value="delete_faculty">
                    <input type="hidden" name="faculty_id" value="<?php echo (int)$row['faculty_id']; ?>">
                    <button class="btn btn-sm btn-outline-danger" title="Delete"><i class="bi bi-trash"></i></button>
                  </form>
                </td>
              </tr>
              <?php endwhile; ?>
            <?php else: ?>
              <tr><td colspan="7" class="text-center text-muted">No faculty members found.</td></tr>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>

<!-- Add Faculty Modal -->
<div class="modal fade" id="addFacultyModal" tabindex="-1" aria-labelledby="addFacultyModalLabel" aria-hidden="true">
  <div class="modal-dialog">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title fs-6" id="addFacultyModalLabel">Add New Faculty Member</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <form id="addFacultyForm" method="POST" action="admin_mfaculty.php">
          <input type="hidden" name="action" value="add_faculty">
          <div class="mb-3">
            <label class="form-label">Full Name</label>
            <input type="text" class="form-control" name="facultyName" required>
          </div>
          <div class="mb-3">
            <label class="form-label">Email</label>
            <input type="email" class="form-control" name="facultyEmail" required>
          </div>
          <div class="mb-3">
            <label class="form-label">Contact</label>
            <input type="tel" class="form-control" name="facultyContact" placeholder="e.g., 9876543210">
          </div>
          <div class="mb-3">
            <label class="form-label">Institute</label>
            <select class="form-select" name="facultyInstitute" required>
              <option value="">Select Institute</option>
              <?php 
              if ($institutes && $institutes->num_rows > 0) {
                  $institutes->data_seek(0);
                  while($inst = $institutes->fetch_assoc()) {
                      echo '<option value="'.(int)$inst['institute_id'].'">'.htmlspecialchars($inst['name']).'</option>';
                  }
              }
              ?>
            </select>
          </div>
          <div class="mb-3">
            <label class="form-label">Department</label>
            <input type="text" class="form-control" name="facultyDepartment" placeholder="e.g., Computer Science">
          </div>
          <div class="modal-footer">
            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
            <button type="submit" class="btn btn-primary">Save Faculty</button>
          </div>
        </form>
      </div>
    </div>
  </div>
</div>

<!-- Edit Faculty Modal -->
<div class="modal fade" id="editFacultyModal" tabindex="-1" aria-labelledby="editFacultyModalLabel" aria-hidden="true">
  <div class="modal-dialog">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title fs-6" id="editFacultyModalLabel">Edit Faculty Member</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <form id="editFacultyForm" method="POST" action="admin_mfaculty.php">
          <input type="hidden" name="action" value="update_faculty">
          <input type="hidden" name="editFacultyId" id="editFacultyId">
          <div class="mb-3">
            <label class="form-label">Full Name</label>
            <input type="text" class="form-control" name="editFacultyName" id="editFacultyName" required>
          </div>
          <div class="mb-3">
            <label class="form-label">Email</label>
            <input type="email" class="form-control" name="editFacultyEmail" id="editFacultyEmail" required readonly>
          </div>
          <div class="mb-3">
            <label class="form-label">Contact</label>
            <input type="tel" class="form-control" name="editFacultyContact" id="editFacultyContact" placeholder="e.g., 9876543210">
          </div>
          <div class="mb-3">
            <label class="form-label">Institute</label>
            <select class="form-select" name="editFacultyInstitute" id="editFacultyInstitute" required>
              <option value="">Select Institute</option>
              <?php 
              if ($institutes && $institutes->num_rows > 0) {
                  $institutes->data_seek(0);
                  while($inst = $institutes->fetch_assoc()) {
                      echo '<option value="'.(int)$inst['institute_id'].'">'.htmlspecialchars($inst['name']).'</option>';
                  }
              }
              ?>
            </select>
          </div>
          <div class="mb-3">
            <label class="form-label">Department</label>
            <input type="text" class="form-control" name="editFacultyDepartment" id="editFacultyDepartment" placeholder="e.g., Computer Science">
          </div>
          <div class="modal-footer">
            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
            <button type="submit" class="btn btn-primary">Update Faculty</button>
          </div>
        </form>
      </div>
    </div>
  </div>
</div>

<!-- View Faculty Modal -->
<div class="modal fade" id="viewFacultyModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title">Faculty Details</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body" id="facultyDetails">
        <!-- Details will be populated here -->
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
      </div>
    </div>
  </div>
</div>

<!-- Scripts -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
  // View Faculty
  document.querySelectorAll('.view-btn').forEach(btn => {
    btn.addEventListener('click', function() {
      const name = this.getAttribute('data-name');
      const email = this.getAttribute('data-email');
      const contact = this.getAttribute('data-contact');
      const institute = this.getAttribute('data-institute');
      const department = this.getAttribute('data-department');
      const designation = this.getAttribute('data-designation');
      const id = this.getAttribute('data-id');
      
      document.getElementById('facultyDetails').innerHTML = `
        <div class="text-center mb-3">
          <img src="logo.png" alt="Faculty" class="rounded-circle" width="100" height="100">
        </div>
        <p><strong>ID:</strong> ${id}</p>
        <p><strong>Name:</strong> ${name}</p>
        <p><strong>Email:</strong> ${email}</p>
        <p><strong>Contact:</strong> ${contact || 'N/A'}</p>
        <p><strong>Institute:</strong> ${institute}</p>
        <p><strong>Department:</strong> ${department || 'N/A'}</p>
        <p><strong>Designation:</strong> ${designation || 'N/A'}</p>
      `;
    });
  });
  
  // Edit Faculty - populate form
  document.querySelectorAll('.edit-btn').forEach(btn => {
    btn.addEventListener('click', function() {
      document.getElementById('editFacultyId').value = this.getAttribute('data-id');
      document.getElementById('editFacultyName').value = this.getAttribute('data-name');
      document.getElementById('editFacultyEmail').value = this.getAttribute('data-email');
      document.getElementById('editFacultyContact').value = this.getAttribute('data-contact');
      document.getElementById('editFacultyInstitute').value = this.getAttribute('data-institute');
      document.getElementById('editFacultyDepartment').value = this.getAttribute('data-department');
    });
  });
  
  // Search functionality
  document.getElementById('searchInput').addEventListener('input', function() {
    const searchTerm = this.value.toLowerCase();
    const rows = document.querySelectorAll('#facultyTableBody tr[data-id]');
    
    rows.forEach(row => {
      const nameEl = row.cells[1].querySelector('span');
      if (!nameEl) return;
      
      const name = nameEl.textContent.toLowerCase();
      const email = row.cells[2].textContent.toLowerCase();
      const contact = row.cells[3].textContent.toLowerCase();
      const institute = row.cells[4].textContent.toLowerCase();
      const department = row.cells[5].textContent.toLowerCase();
      
      if (name.includes(searchTerm) || email.includes(searchTerm) || 
          contact.includes(searchTerm) || institute.includes(searchTerm) || 
          department.includes(searchTerm)) {
        row.style.display = '';
      } else {
        row.style.display = 'none';
      }
    });
  });
  
  // Sort functionality
  document.getElementById('sortFilter').addEventListener('change', function() {
    const sortBy = this.value;
    const tbody = document.getElementById('facultyTableBody');
    const rows = Array.from(tbody.querySelectorAll('tr[data-id]'));
    
    if (!sortBy || rows.length === 0) return;
    
    rows.sort((a, b) => {
      const aNameEl = a.cells[1].querySelector('span');
      const bNameEl = b.cells[1].querySelector('span');
      
      if (!aNameEl || !bNameEl) return 0;
      
      const aValue = aNameEl.textContent; // name
      const bValue = bNameEl.textContent; // name
      
      if (sortBy === 'name-asc') {
        return aValue.localeCompare(bValue);
      } else if (sortBy === 'name-desc') {
        return bValue.localeCompare(aValue);
      } else if (sortBy === 'recent') {
        const aId = parseInt(a.getAttribute('data-id'));
        const bId = parseInt(b.getAttribute('data-id'));
        return bId - aId;
      }
      return 0;
    });
    
    // Re-add sorted rows
    rows.forEach(row => tbody.appendChild(row));
  });
});
</script>
</body>
</html>
