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
    
    // Add Course
    if ($action === 'add_course') {
        $course_name = trim($_POST['courseName'] ?? '');
        $institute_id = !empty($_POST['courseInstitute']) ? intval($_POST['courseInstitute']) : null;
        $description = trim($_POST['courseDescription'] ?? '');
        
        if ($course_name && $institute_id) {
            $stmt = $conn->prepare("INSERT INTO courses (course_name, institute_id, description) VALUES (?, ?, ?)");
            $stmt->bind_param('sis', $course_name, $institute_id, $description);
            if ($stmt->execute()) {
                $_SESSION['flash'] = 'Course added successfully!';
            } else {
                $_SESSION['flash'] = 'Error: ' . $stmt->error;
            }
            $stmt->close();
            header('Location: admin_mcourses.php');
            exit;
        } else {
            $_SESSION['flash'] = 'Please fill all required fields';
        }
    }
    
    // Update Course
    if ($action === 'update_course') {
        $course_id = intval($_POST['editCourseId'] ?? 0);
        $course_name = trim($_POST['editCourseName'] ?? '');
        $institute_id = !empty($_POST['editCourseInstitute']) ? intval($_POST['editCourseInstitute']) : null;
        $description = trim($_POST['editCourseDescription'] ?? '');
        
        if ($course_id && $course_name && $institute_id) {
            $stmt = $conn->prepare("UPDATE courses SET course_name=?, institute_id=?, description=? WHERE course_id=?");
            $stmt->bind_param('sisi', $course_name, $institute_id, $description, $course_id);
            if ($stmt->execute()) {
                $_SESSION['flash'] = 'Course updated successfully!';
            } else {
                $_SESSION['flash'] = 'Error: ' . $stmt->error;
            }
            $stmt->close();
            header('Location: admin_mcourses.php');
            exit;
        } else {
            $_SESSION['flash'] = 'Please fill all required fields';
        }
    }
    
    // Delete Course
    if ($action === 'delete_course') {
        $course_id = intval($_POST['course_id'] ?? 0);
        if ($course_id) {
            $stmt = $conn->prepare("DELETE FROM courses WHERE course_id=?");
            $stmt->bind_param('i', $course_id);
            if ($stmt->execute()) {
                $_SESSION['flash'] = 'Course deleted successfully';
            } else {
                $_SESSION['flash'] = 'Error: ' . $stmt->error;
            }
            $stmt->close();
            header('Location: admin_mcourses.php');
            exit;
        }
    }
}

// Fetch institutes for dropdown
$institutes = $conn->query("SELECT institute_id, name FROM institutes ORDER BY name");

// Fetch courses with institute info
$courses_result = $conn->query(
    "SELECT c.course_id, c.course_name, c.description, c.institute_id, i.name AS institute_name
     FROM courses c
     LEFT JOIN institutes i ON c.institute_id = i.institute_id
     ORDER BY c.course_id ASC"
);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
  <title>Manage Courses | StudentSathi</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet"/>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css" rel="stylesheet"/>
  <style>
    :root { --sidebar-bg: #001f3f; --sidebar-active: #0d3c91; --primary-blue: #00bfff; }
    body { font-family: 'Segoe UI', sans-serif; background-color: #f4f6f9; overflow-x: hidden; height: 100vh; margin: 0; }
    .sidebar { height: 100vh; background-color: var(--sidebar-bg); color: white; padding: 15px 0; position: fixed; width: 220px; }
    .sidebar a { color: white; padding: 10px 15px; display: block; text-decoration: none; transition: all 0.3s; font-size: 0.85rem; }
    .sidebar a:hover, .sidebar a.active { background-color: var(--sidebar-active); border-left: 4px solid var(--primary-blue); padding-left: 11px; }
    .main-content { margin-left: 220px; padding: 15px; height: 100vh; overflow-y: auto; }
    .topbar { background-color: #ffffff; padding: 8px 15px; box-shadow: 0 1px 3px rgba(0,0,0,0.05); position: sticky; top: 0; z-index: 1000; }
    .table-responsive { border-radius: 8px; overflow: hidden; }
    .table th { font-size: 0.75rem; text-transform: uppercase; letter-spacing: 0.5px; background-color: #f8f9fa; }
    .table td { font-size: 0.85rem; vertical-align: middle; }
    .card.shadow-sm { min-height: 530px; }
    @media (max-width: 768px) { .sidebar { width: 100%; height: auto; position: relative; } .main-content { margin-left: 0; } }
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
    <a href="admin_mcourses.php" class="active"><i class="bi bi-book me-2"></i> Manage Courses</a>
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

<!-- Main Content Area -->
<div class="main-content">
  <!-- Topbar -->
  <div class="topbar d-flex justify-content-between align-items-center mb-3">
    <div class="d-flex align-items-center gap-2">
      <h4 class="fw-bold m-0 text-primary fs-6">
        <i class="bi bi-book me-1"></i>Manage Courses
      </h4>
    </div>
    <div class="d-flex align-items-center gap-2">
      <span class="text-muted small fs-6">Admin Panel</span>
      <img src="logo.png" alt="Admin" class="rounded-circle" width="25" height="25">
    </div>
  </div>

  <!-- Flash Message -->
  <?php if ($flash): ?>
  <div class="alert alert-info alert-dismissible fade show" role="alert">
    <?php echo htmlspecialchars($flash); ?>
    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
  </div>
  <?php endif; ?>

  <!-- Course Management Content -->
  <div class="card shadow-sm mb-3">
    <div class="card-body">
      <div class="d-flex justify-content-between align-items-center mb-3">
        <h5 class="card-title mb-0 fs-6">Course Records</h5>
        <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#addCourseModal">
          <i class="bi bi-plus-lg me-1"></i> Add Course
        </button>
      </div>
      
      <div class="row mb-3">
        <div class="col-md-6">
          <div class="input-group input-group-sm">
            <span class="input-group-text"><i class="bi bi-search"></i></span>
            <input type="text" class="form-control form-control-sm" id="courseSearch" placeholder="Search courses...">
          </div>
        </div>
      </div>
      
      <div class="table-responsive">
        <table class="table table-hover" id="coursesTable">
          <thead>
            <tr>
              <th scope="col">ID</th>
              <th scope="col">Course Name</th>
              <th scope="col">Institute</th>
              <th scope="col">Description</th>
              <th scope="col">Actions</th>
            </tr>
          </thead>
          <tbody id="coursesTableBody">
            <?php if ($courses_result && $courses_result->num_rows > 0): ?>
              <?php while($row = $courses_result->fetch_assoc()): ?>
              <tr data-id="<?php echo (int)$row['course_id']; ?>" data-name="<?php echo htmlspecialchars($row['course_name']); ?>">
                <td><?php echo (int)$row['course_id']; ?></td>
                <td><strong><?php echo htmlspecialchars($row['course_name']); ?></strong></td>
                <td><?php echo htmlspecialchars($row['institute_name'] ?? 'N/A'); ?></td>
                <td><?php echo htmlspecialchars(substr($row['description'] ?? '', 0, 50)); ?><?php echo strlen($row['description'] ?? '') > 50 ? '...' : ''; ?></td>
                <td>
                  <button class="btn btn-sm btn-outline-primary view-btn" title="View" 
                          data-bs-toggle="modal" data-bs-target="#viewCourseModal"
                          data-id="<?php echo (int)$row['course_id']; ?>"
                          data-name="<?php echo htmlspecialchars($row['course_name'], ENT_QUOTES); ?>"
                          data-institute="<?php echo htmlspecialchars($row['institute_name'] ?? '', ENT_QUOTES); ?>"
                          data-description="<?php echo htmlspecialchars($row['description'] ?? '', ENT_QUOTES); ?>">
                    <i class="bi bi-eye"></i></button>
                  <button class="btn btn-sm btn-outline-secondary edit-btn" title="Edit" 
                          data-bs-toggle="modal" data-bs-target="#editCourseModal"
                          data-id="<?php echo (int)$row['course_id']; ?>"
                          data-name="<?php echo htmlspecialchars($row['course_name'], ENT_QUOTES); ?>"
                          data-institute="<?php echo (int)$row['institute_id']; ?>"
                          data-description="<?php echo htmlspecialchars($row['description'] ?? '', ENT_QUOTES); ?>">
                    <i class="bi bi-pencil"></i></button>
                  <form method="POST" action="admin_mcourses.php" class="d-inline" onsubmit="return confirm('Delete this course?');">
                    <input type="hidden" name="action" value="delete_course">
                    <input type="hidden" name="course_id" value="<?php echo (int)$row['course_id']; ?>">
                    <button class="btn btn-sm btn-outline-danger" title="Delete"><i class="bi bi-trash"></i></button>
                  </form>
                </td>
              </tr>
              <?php endwhile; ?>
            <?php else: ?>
              <tr><td colspan="5" class="text-center text-muted">No courses found.</td></tr>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>

<!-- Add Course Modal -->
<div class="modal fade" id="addCourseModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title">Add New Course</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <form id="courseForm" method="POST" action="admin_mcourses.php">
          <input type="hidden" name="action" value="add_course">
          <div class="mb-3">
            <label class="form-label">Course Name</label>
            <input type="text" class="form-control" name="courseName" required>
          </div>
          <div class="mb-3">
            <label class="form-label">Institute</label>
            <select class="form-select" name="courseInstitute" required>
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
            <label class="form-label">Description</label>
            <textarea class="form-control" name="courseDescription" rows="3"></textarea>
          </div>
          <div class="modal-footer">
            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
            <button type="submit" class="btn btn-primary">Save Course</button>
          </div>
        </form>
      </div>
    </div>
  </div>
</div>

<!-- View Course Modal -->
<div class="modal fade" id="viewCourseModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title">Course Details</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body" id="courseDetails">
        <!-- Details will be populated here -->
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
      </div>
    </div>
  </div>
</div>

<!-- Edit Course Modal -->
<div class="modal fade" id="editCourseModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title">Edit Course</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <form id="editCourseForm" method="POST" action="admin_mcourses.php">
          <input type="hidden" name="action" value="update_course">
          <input type="hidden" name="editCourseId" id="editCourseId">
          <div class="mb-3">
            <label class="form-label">Course Name</label>
            <input type="text" class="form-control" name="editCourseName" id="editCourseName" required>
          </div>
          <div class="mb-3">
            <label class="form-label">Institute</label>
            <select class="form-select" name="editCourseInstitute" id="editCourseInstitute" required>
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
            <label class="form-label">Description</label>
            <textarea class="form-control" name="editCourseDescription" id="editCourseDescription" rows="3"></textarea>
          </div>
          <div class="modal-footer">
            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
            <button type="submit" class="btn btn-primary">Update Course</button>
          </div>
        </form>
      </div>
    </div>
  </div>
</div>

<!-- Scripts -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
  // View Course
  document.querySelectorAll('.view-btn').forEach(btn => {
    btn.addEventListener('click', function() {
      const name = this.getAttribute('data-name');
      const institute = this.getAttribute('data-institute');
      const description = this.getAttribute('data-description');
      
      document.getElementById('courseDetails').innerHTML = `
        <p><strong>Course Name:</strong> ${name}</p>
        <p><strong>Institute:</strong> ${institute}</p>
        <p><strong>Description:</strong> ${description || 'N/A'}</p>
      `;
    });
  });
  
  // Edit Course
  document.querySelectorAll('.edit-btn').forEach(btn => {
    btn.addEventListener('click', function() {
      document.getElementById('editCourseId').value = this.getAttribute('data-id');
      document.getElementById('editCourseName').value = this.getAttribute('data-name');
      document.getElementById('editCourseInstitute').value = this.getAttribute('data-institute');
      document.getElementById('editCourseDescription').value = this.getAttribute('data-description');
    });
  });
  
  // Search functionality
  document.getElementById('courseSearch').addEventListener('input', function() {
    const searchTerm = this.value.toLowerCase();
    const rows = document.querySelectorAll('#coursesTableBody tr');
    
    rows.forEach(row => {
      const name = row.getAttribute('data-name')?.toLowerCase() || '';
      const text = row.textContent.toLowerCase();
      
      if (name.includes(searchTerm) || text.includes(searchTerm)) {
        row.style.display = '';
      } else {
        row.style.display = 'none';
      }
    });
  });
});
</script>
</body>
</html>
