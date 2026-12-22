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
    
    // Add Student
    if ($action === 'add_student') {
        $name = trim($_POST['studentName'] ?? '');
        $email = trim($_POST['studentEmail'] ?? '');
        $phone = trim($_POST['studentPhone'] ?? '');
        $institute_id = !empty($_POST['studentInstitute']) ? intval($_POST['studentInstitute']) : null;
        $course_id = !empty($_POST['studentCourse']) ? intval($_POST['studentCourse']) : null;
        
        if ($name && $email && $institute_id) {
            // Get course name from course_id
            $course_name = '';
            if ($course_id) {
                $course_res = $conn->query("SELECT course_name FROM courses WHERE course_id = $course_id");
                if ($course_res && $course_res->num_rows > 0) {
                    $course_name = $course_res->fetch_assoc()['course_name'];
                }
            }
            
            // Every student gets a login account with a one-time temporary password.
            [$new_user_id, $temp_password] = create_login($name, $email, 'student');
            $stmt = $conn->prepare("INSERT INTO student (user_id, full_name, email, phone, institute_id, course) VALUES (?, ?, ?, ?, ?, ?)");
            $stmt->bind_param('isssis', $new_user_id, $name, $email, $phone, $institute_id, $course_name);
            if ($stmt->execute()) {
                // Enrol the student in the selected course so attendance and assignments work straight away.
                $new_student_id = $conn->insert_id;
                q('UPDATE student SET enrollment_no = ? WHERE student_id = ?', [sprintf('SS%s%03d', date('Y'), $new_student_id), $new_student_id]);
                if ($course_id) {
                    q('INSERT IGNORE INTO student_courses (student_id, course_id) VALUES (?, ?)', [$new_student_id, $course_id]);
                }
                log_activity('Added student ' . $name);
                $_SESSION['flash'] = 'Student added. Email: ' . $email . ' | Temporary password (shown once): ' . $temp_password;
            } else {
                $_SESSION['flash'] = 'Error: ' . $stmt->error;
            }
            $stmt->close();
            header('Location: admin_mstudents.php');
            exit;
        } else {
            $_SESSION['flash'] = 'Please fill all required fields';
        }
    }
    
    // Update Student
    if ($action === 'update_student') {
        $sid = intval($_POST['editStudentId'] ?? 0);
        $name = trim($_POST['editStudentName'] ?? '');
        $email = trim($_POST['editStudentEmail'] ?? '');
        $phone = trim($_POST['editStudentPhone'] ?? '');
        $institute_id = !empty($_POST['editStudentInstitute']) ? intval($_POST['editStudentInstitute']) : null;
        $course_id = !empty($_POST['editStudentCourse']) ? intval($_POST['editStudentCourse']) : null;
        
        if ($sid && $name && $email && $institute_id) {
            // Get course name from course_id
            $course_name = '';
            if ($course_id) {
                $course_res = $conn->query("SELECT course_name FROM courses WHERE course_id = $course_id");
                if ($course_res && $course_res->num_rows > 0) {
                    $course_name = $course_res->fetch_assoc()['course_name'];
                }
            }
            
            $stmt = $conn->prepare("UPDATE student SET full_name=?, email=?, phone=?, institute_id=?, course=? WHERE student_id=?");
            $stmt->bind_param('sssisi', $name, $email, $phone, $institute_id, $course_name, $sid);
            if ($stmt->execute()) {
                $_SESSION['flash'] = 'Student updated successfully!';
            } else {
                $_SESSION['flash'] = 'Error: ' . $stmt->error;
            }
            $stmt->close();
            header('Location: admin_mstudents.php');
            exit;
        } else {
            $_SESSION['flash'] = 'Please fill all required fields';
        }
    }
    
    // Delete Student
    if ($action === 'delete_student') {
        $sid = intval($_POST['student_id'] ?? 0);
        if ($sid) {
            // Remove the login account too, so a deleted student can no longer sign in.
            q('DELETE u FROM users u JOIN student s ON s.user_id = u.user_id WHERE s.student_id = ?', [$sid]);
            log_activity('Deleted student #' . $sid);
            $stmt = $conn->prepare("DELETE FROM student WHERE student_id=?");
            $stmt->bind_param('i', $sid);
            if ($stmt->execute()) {
                $_SESSION['flash'] = 'Student deleted successfully';
            } else {
                $_SESSION['flash'] = 'Error: ' . $stmt->error;
            }
            $stmt->close();
            header('Location: admin_mstudents.php');
            exit;
        }
    }
}

// Fetch institutes and courses for dropdowns
$institutes = $conn->query("SELECT institute_id, name FROM institutes ORDER BY name");
if (!$institutes) {
    die("Error fetching institutes: " . $conn->error);
}
$courses_list = $conn->query("SELECT course_id, course_name FROM courses ORDER BY course_name");
if (!$courses_list) {
    die("Error fetching courses: " . $conn->error);
}

// Fetch students with institute info and course_id
$students = $conn->query(
  "SELECT s.student_id, s.full_name, s.email, s.phone, s.institute_id, i.name AS institute_name, s.course,
          c.course_id
   FROM student s
   LEFT JOIN institutes i ON s.institute_id = i.institute_id
   LEFT JOIN courses c ON s.course = c.course_name
   ORDER BY s.student_id ASC"
);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
  <title>Manage Students | StudentSathi</title>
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
    <a href="admin_mstudents.php" class="active"><i class="bi bi-people-fill me-2"></i> Manage Students</a>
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
  <!-- Topbar with User Info -->
  <div class="topbar d-flex justify-content-between align-items-center mb-3">
    <div class="d-flex align-items-center gap-2">
      <h4 class="fw-bold m-0 text-primary fs-6">
        <i class="bi bi-people-fill me-1"></i>Manage Students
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

  <!-- Student Management Content -->
  <div class="card shadow-sm mb-3">
    <div class="card-body">
      <div class="d-flex justify-content-between align-items-center mb-3">
        <h5 class="card-title mb-0 fs-6">Student Records</h5>
        <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#addStudentModal">
          <i class="bi bi-plus-lg me-1"></i> Add Student
        </button>
      </div>
      
      <div class="row mb-3">
        <div class="col-md-6">
          <div class="input-group input-group-sm">
            <span class="input-group-text"><i class="bi bi-search"></i></span>
            <input type="text" class="form-control form-control-sm" id="studentSearch" placeholder="Search students...">
          </div>
        </div>
        <div class="col-md-6">
          <select class="form-select form-select-sm" id="sortBy">
            <option selected value="">Sort by</option>
            <option value="name-asc">Name (A-Z)</option>
            <option value="name-desc">Name (Z-A)</option>
            <option value="recent">Recently Added</option>
          </select>
        </div>
      </div>
      
      <div class="table-responsive">
        <table class="table table-hover" id="studentsTable">
          <thead>
            <tr>
              <th scope="col">ID</th>
              <th scope="col">Name</th>
              <th scope="col">Email</th>
              <th scope="col">Institute</th>
              <th scope="col">Course</th>
              <th scope="col">Actions</th>
            </tr>
          </thead>
          <tbody id="studentsTableBody">
            <?php if ($students && $students->num_rows > 0): ?>
              <?php while($row = $students->fetch_assoc()): ?>
              <tr data-id="<?php echo (int)$row['student_id']; ?>" data-name="<?php echo htmlspecialchars($row['full_name']); ?>">
                <td><?php echo (int)$row['student_id']; ?></td>
                <td>
                  <div class="d-flex align-items-center">
                    <img src="logo.png" alt="Student" class="rounded-circle me-2" width="30" height="30">
                    <span><?php echo htmlspecialchars($row['full_name']); ?></span>
                  </div>
                </td>
                <td><?php echo htmlspecialchars($row['email']); ?></td>
                <td><?php echo htmlspecialchars($row['institute_name'] ?? 'N/A'); ?></td>
                <td><?php echo htmlspecialchars($row['course'] ?? 'N/A'); ?></td>
                <td>
                  <button class="btn btn-sm btn-outline-primary view-btn" title="View" 
                          data-bs-toggle="modal" data-bs-target="#viewStudentModal"
                          data-id="<?php echo (int)$row['student_id']; ?>"
                          data-name="<?php echo htmlspecialchars($row['full_name'], ENT_QUOTES); ?>"
                          data-email="<?php echo htmlspecialchars($row['email'], ENT_QUOTES); ?>"
                          data-phone="<?php echo htmlspecialchars($row['phone'] ?? '', ENT_QUOTES); ?>"
                          data-institute="<?php echo htmlspecialchars($row['institute_name'] ?? '', ENT_QUOTES); ?>"
                          data-course="<?php echo htmlspecialchars($row['course'] ?? '', ENT_QUOTES); ?>">
                    <i class="bi bi-eye"></i></button>
                  <button class="btn btn-sm btn-outline-secondary edit-btn" title="Edit" 
                          data-bs-toggle="modal" data-bs-target="#editStudentModal"
                          data-id="<?php echo (int)$row['student_id']; ?>"
                          data-name="<?php echo htmlspecialchars($row['full_name'], ENT_QUOTES); ?>"
                          data-email="<?php echo htmlspecialchars($row['email'], ENT_QUOTES); ?>"
                          data-phone="<?php echo htmlspecialchars($row['phone'] ?? '', ENT_QUOTES); ?>"
                          data-institute="<?php echo (int)$row['institute_id']; ?>"
                          data-course-id="<?php echo (int)($row['course_id'] ?? 0); ?>"
                          data-course="<?php echo htmlspecialchars($row['course'] ?? '', ENT_QUOTES); ?>">
                    <i class="bi bi-pencil"></i></button>
                  <form method="POST" action="admin_mstudents.php" class="d-inline" onsubmit="return confirm('Delete this student?');">
                    <input type="hidden" name="action" value="delete_student">
                    <input type="hidden" name="student_id" value="<?php echo (int)$row['student_id']; ?>">
                    <button class="btn btn-sm btn-outline-danger" title="Delete"><i class="bi bi-trash"></i></button>
                  </form>
                </td>
              </tr>
              <?php endwhile; ?>
            <?php else: ?>
              <tr><td colspan="6" class="text-center text-muted">No students found.</td></tr>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
      
      <nav aria-label="Page navigation">
        <ul class="pagination pagination-sm justify-content-end">
          <li class="page-item disabled">
            <a class="page-link" href="#" tabindex="-1" aria-disabled="true">Previous</a>
          </li>
          <li class="page-item active"><a class="page-link" href="#">1</a></li>
          <li class="page-item"><a class="page-link" href="#">2</a></li>
          <li class="page-item"><a class="page-link" href="#">3</a></li>
          <li class="page-item">
            <a class="page-link" href="#">Next</a>
          </li>
        </ul>
      </nav>
    </div>
  </div>
</div>

<!-- Add Student Modal -->
<div class="modal fade" id="addStudentModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title">Add New Student</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <form id="studentForm" method="POST" action="admin_mstudents.php">
          <input type="hidden" name="action" value="add_student">
          <div class="mb-3">
            <label class="form-label">Full Name</label>
            <input type="text" class="form-control" name="studentName" required>
          </div>
          <div class="mb-3">
            <label class="form-label">Email</label>
            <input type="email" class="form-control" name="studentEmail" required>
          </div>
          <div class="mb-3">
            <label class="form-label">Phone</label>
            <input type="tel" class="form-control" name="studentPhone">
          </div>
          <div class="mb-3">
            <label class="form-label">Institute</label>
            <select class="form-select" name="studentInstitute" required>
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
            <label class="form-label">Course</label>
            <select class="form-select" name="studentCourse" required>
              <option value="">Select Course</option>
              <?php 
              if ($courses_list && $courses_list->num_rows > 0) {
                  $courses_list->data_seek(0);
                  while($course = $courses_list->fetch_assoc()) {
                      echo '<option value="'.(int)$course['course_id'].'">'.htmlspecialchars($course['course_name']).'</option>';
                  }
              }
              ?>
            </select>
          </div>
          <div class="modal-footer">
            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
            <button type="submit" class="btn btn-primary">Save Student</button>
          </div>
        </form>
      </div>
    </div>
  </div>
</div>

<!-- View Student Modal -->
<div class="modal fade" id="viewStudentModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title">Student Details</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body" id="studentDetails">
        <!-- Details will be populated here -->
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
      </div>
    </div>
  </div>
</div>

<!-- Edit Student Modal -->
<div class="modal fade" id="editStudentModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title">Edit Student</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <form id="editStudentForm" method="POST" action="admin_mstudents.php">
          <input type="hidden" name="action" value="update_student">
          <input type="hidden" name="editStudentId" id="editStudentId">
          <div class="mb-3">
            <label class="form-label">Full Name</label>
            <input type="text" class="form-control" name="editStudentName" id="editStudentName" required>
          </div>
          <div class="mb-3">
            <label class="form-label">Email</label>
            <input type="email" class="form-control" name="editStudentEmail" id="editStudentEmail" required>
          </div>
          <div class="mb-3">
            <label class="form-label">Phone</label>
            <input type="tel" class="form-control" name="editStudentPhone" id="editStudentPhone">
          </div>
          <div class="mb-3">
            <label class="form-label">Institute</label>
            <select class="form-select" name="editStudentInstitute" id="editStudentInstitute" required>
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
            <label class="form-label">Course</label>
            <select class="form-select" name="editStudentCourse" id="editStudentCourse" required>
              <option value="">Select Course</option>
              <?php 
              if ($courses_list && $courses_list->num_rows > 0) {
                  $courses_list->data_seek(0);
                  while($course = $courses_list->fetch_assoc()) {
                      echo '<option value="'.(int)$course['course_id'].'">'.htmlspecialchars($course['course_name']).'</option>';
                  }
              }
              ?>
            </select>
          </div>
          <div class="modal-footer">
            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
            <button type="submit" class="btn btn-primary">Update Student</button>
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
  
  // View Student - populate modal with data
  document.querySelectorAll('.view-btn').forEach(btn => {
    btn.addEventListener('click', function() {
      const name = this.getAttribute('data-name');
      const email = this.getAttribute('data-email');
      const phone = this.getAttribute('data-phone');
      const institute = this.getAttribute('data-institute');
      const course = this.getAttribute('data-course');
      const id = this.getAttribute('data-id');
      
      document.getElementById('studentDetails').innerHTML = `
        <div class="text-center mb-3">
          <img src="logo.png" alt="Student" class="rounded-circle" width="100" height="100">
        </div>
        <p><strong>ID:</strong> ${id}</p>
        <p><strong>Name:</strong> ${name}</p>
        <p><strong>Email:</strong> ${email}</p>
        <p><strong>Phone:</strong> ${phone || 'N/A'}</p>
        <p><strong>Institute:</strong> ${institute}</p>
        <p><strong>Course:</strong> ${course}</p>
      `;
    });
  });
  
  // Edit Student - populate form with data
  document.querySelectorAll('.edit-btn').forEach(btn => {
    btn.addEventListener('click', function() {
      const studentId = this.getAttribute('data-id');
      const studentName = this.getAttribute('data-name');
      const studentEmail = this.getAttribute('data-email');
      const studentPhone = this.getAttribute('data-phone');
      const instituteId = this.getAttribute('data-institute');
      const courseId = this.getAttribute('data-course-id');
      
      console.log('Edit clicked:', {studentId, studentName, studentEmail, studentPhone, instituteId, courseId});
      
      document.getElementById('editStudentId').value = studentId;
      document.getElementById('editStudentName').value = studentName;
      document.getElementById('editStudentEmail').value = studentEmail;
      document.getElementById('editStudentPhone').value = studentPhone;
      document.getElementById('editStudentInstitute').value = instituteId;
      document.getElementById('editStudentCourse').value = courseId;
    });
  });
  
  
  // Search functionality
  document.getElementById('studentSearch').addEventListener('input', function() {
    const searchTerm = this.value.toLowerCase();
    const rows = document.querySelectorAll('#studentsTableBody tr[data-id]');
    
    rows.forEach(row => {
      const nameEl = row.cells[1].querySelector('span');
      if (!nameEl) return; // Skip if no name element
      
      const name = nameEl.textContent.toLowerCase();
      const email = row.cells[2].textContent.toLowerCase();
      const institute = row.cells[3].textContent.toLowerCase();
      const course = row.cells[4].textContent.toLowerCase();
      
      if (name.includes(searchTerm) || email.includes(searchTerm) || 
          institute.includes(searchTerm) || course.includes(searchTerm)) {
        row.style.display = '';
      } else {
        row.style.display = 'none';
      }
    });
  });
  
  // Sort functionality
  document.getElementById('sortBy').addEventListener('change', function() {
    const sortBy = this.value;
    const tbody = document.getElementById('studentsTableBody');
    const rows = Array.from(tbody.querySelectorAll('tr[data-id]'));
    
    if (!sortBy || rows.length === 0) return;
    
    rows.sort((a, b) => {
      const aNameEl = a.cells[1].querySelector('span');
      const bNameEl = b.cells[1].querySelector('span');
      
      if (!aNameEl || !bNameEl) return 0;
      
      const aValue = aNameEl.textContent;
      const bValue = bNameEl.textContent;
      
      if (sortBy === 'name-asc') {
        return aValue.localeCompare(bValue);
      } else if (sortBy === 'name-desc') {
        return bValue.localeCompare(aValue);
      } else if (sortBy === 'recent') {
        const aId = parseInt(a.getAttribute('data-id'));
        const bId = parseInt(b.getAttribute('data-id'));
        return bId - aId; // Higher ID = more recent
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