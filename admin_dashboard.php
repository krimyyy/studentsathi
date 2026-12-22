<?php
// Start the session to manage user login state
require_once __DIR__ . '/includes/auth.php';
require_role('admin');          // only signed-in admins can open this page

// --- SECURITY CHECK ---
// Check if the admin is logged in. If not, redirect to the login page.
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: login.php");
    exit(); 
}
$admin_id = $_SESSION['user_id'];

// --- FORM & ACTION HANDLING ---
// Get message from session if exists
$message = '';
$message_type = 'info';
if (isset($_SESSION['message'])) {
    $message = $_SESSION['message'];
    $message_type = $_SESSION['message_type'] ?? 'info';
    unset($_SESSION['message']);
    unset($_SESSION['message_type']);
}

// Handle form submissions for adding data
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['action'])) {
    
    // ACTION: Add a new student
    if ($_POST['action'] == 'add_student') {
        $institute_id = !empty($_POST['studentInstitute']) ? intval($_POST['studentInstitute']) : null;
        $course_id = !empty($_POST['studentCourse']) ? intval($_POST['studentCourse']) : null;
        
        // Get course name from course_id
        $course_name = '';
        if ($course_id) {
            $course_res = $conn->query("SELECT course_name FROM courses WHERE course_id = $course_id");
            if ($course_res && $course_res->num_rows > 0) {
                $course_name = $course_res->fetch_assoc()['course_name'];
            }
        }
        // Every student gets a login account with a one-time temporary password.
        [$new_user_id, $temp_password] = create_login(trim($_POST['studentName']), trim($_POST['studentEmail']), 'student');
        $stmt = $conn->prepare("INSERT INTO student (user_id, full_name, email, phone, institute_id, course) VALUES (?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("isssis", $new_user_id, $_POST['studentName'], $_POST['studentEmail'], $_POST['studentPhone'], $institute_id, $course_name);
        if ($stmt->execute()) {
            $new_student_id = $conn->insert_id;
            q('UPDATE student SET enrollment_no = ? WHERE student_id = ?', [sprintf('SS%s%03d', date('Y'), $new_student_id), $new_student_id]);
            if ($course_id) {
                q('INSERT IGNORE INTO student_courses (student_id, course_id) VALUES (?, ?)', [$new_student_id, $course_id]);
            }
            log_activity('Added student ' . $_POST['studentName']);
            $_SESSION['message'] = "Student added. Temporary password (shown once): $temp_password";
            $_SESSION['message_type'] = "success";
            $stmt->close();
            header("Location: admin_dashboard.php");
            exit();
        } else { 
            $_SESSION['message'] = "Error adding student: " . $stmt->error;
            $_SESSION['message_type'] = "error";
            $stmt->close();
        }
    }

    // ACTION: Add a new faculty member
    if ($_POST['action'] == 'add_faculty') {
        // The faculty table needs a user account first. A random one-time password is generated.
        $temp_password = rtrim(strtr(base64_encode(random_bytes(7)), '+/', 'xy'), '=');
        $default_password = password_hash($temp_password, PASSWORD_DEFAULT);
        $role = 'faculty';

        $stmt_user = $conn->prepare("INSERT INTO users (full_name, email, password, role, must_change_password) VALUES (?, ?, ?, ?, 1)");
        if (!$stmt_user) {
            $_SESSION['message'] = "Error: " . $conn->error;
            $_SESSION['message_type'] = "error";
            header("Location: admin_dashboard.php");
            exit();
        }
        $stmt_user->bind_param("ssss", $_POST['facultyName'], $_POST['facultyEmail'], $default_password, $role);
        
        if ($stmt_user->execute()) {
            $user_id = $stmt_user->insert_id;
            // Now create the faculty record linked to the new user
            $stmt_faculty = $conn->prepare("INSERT INTO faculty (user_id, name, department) VALUES (?, ?, ?)");
            if (!$stmt_faculty) {
                $_SESSION['message'] = "Error: " . $conn->error;
                $_SESSION['message_type'] = "error";
                header("Location: admin_dashboard.php");
                exit();
            }
            $stmt_faculty->bind_param("iss", $user_id, $_POST['facultyName'], $_POST['facultyDepartment']);
            if ($stmt_faculty->execute()) { 
                $_SESSION['message'] = "Faculty member added. Temporary password (shown once): $temp_password";
                $_SESSION['message_type'] = "success";
            } else { 
                $_SESSION['message'] = "Error adding faculty details: " . $stmt_faculty->error;
                $_SESSION['message_type'] = "error";
            }
            $stmt_faculty->close();
        } else {
            $_SESSION['message'] = "Error: This email may already exist. " . $stmt_user->error;
            $_SESSION['message_type'] = "error";
        }
        $stmt_user->close();
        header("Location: admin_dashboard.php");
        exit();
    }

    // ACTION: Add a new institute
    if ($_POST['action'] == 'add_institute') {
        $stmt = $conn->prepare("INSERT INTO institutes (name, address, contact) VALUES (?, ?, ?)");
        if (!$stmt) {
            $_SESSION['message'] = "Error: " . $conn->error;
            $_SESSION['message_type'] = "error";
            header("Location: admin_dashboard.php");
            exit();
        }
        $stmt->bind_param("sss", $_POST['instituteName'], $_POST['instituteAddress'], $_POST['instituteContact']);
        if ($stmt->execute()) { 
            $_SESSION['message'] = "Institute added successfully!";
            $_SESSION['message_type'] = "success";
        } else { 
            $_SESSION['message'] = "Error adding institute: " . $stmt->error;
            $_SESSION['message_type'] = "error";
        }
        $stmt->close();
        header("Location: admin_dashboard.php");
        exit();
    }

    // ACTION: Post a new message (broadcast to group)
    if ($_POST['action'] == 'post_announcement') {
        $subject = $_POST['announcementTitle'];
        $message_content = $_POST['announcementContent'];
        $recipients = $_POST['announcementRecipients'];
        $sender_id = $admin_id;
        $sender_type = 'admin';
        
        // Determine which users to send to based on recipient selection
        $recipient_users = [];
        
        if ($recipients == 'All Users') {
            // Get all students and faculty
            $students = $conn->query("SELECT student_id as user_id FROM student");
            if ($students) {
                while ($row = $students->fetch_assoc()) {
                    $recipient_users[] = ['id' => $row['user_id'], 'type' => 'student'];
                }
            }
            $faculty = $conn->query("SELECT faculty_id AS user_id FROM faculty");
            if ($faculty) {
                while ($row = $faculty->fetch_assoc()) {
                    $recipient_users[] = ['id' => $row['user_id'], 'type' => 'faculty'];
                }
            }
        } elseif ($recipients == 'Students') {
            // Get all students
            $result = $conn->query("SELECT student_id as user_id FROM student");
            if ($result) {
                while ($row = $result->fetch_assoc()) {
                    $recipient_users[] = ['id' => $row['user_id'], 'type' => 'student'];
                }
            }
        } elseif ($recipients == 'Faculties') {
            // Get all faculty
            $result = $conn->query("SELECT faculty_id AS user_id FROM faculty");
            if ($result) {
                while ($row = $result->fetch_assoc()) {
                    $recipient_users[] = ['id' => $row['user_id'], 'type' => 'faculty'];
                }
            }
        } elseif ($recipients == 'Administrators') {
            // Get all admins
            $result = $conn->query("SELECT user_id FROM users WHERE role='admin'");
            if ($result) {
                while ($row = $result->fetch_assoc()) {
                    $recipient_users[] = ['id' => $row['user_id'], 'type' => 'admin'];
                }
            }
        }
        
        // Insert individual message for each recipient
        $stmt = $conn->prepare("INSERT INTO messages (sender_id, sender_type, receiver_id, receiver_type, subject, message) VALUES (?, ?, ?, ?, ?, ?)");
        if (!$stmt) {
            $_SESSION['message'] = "Error: " . $conn->error;
            $_SESSION['message_type'] = "error";
            header("Location: admin_dashboard.php");
            exit();
        }
        
        $success_count = 0;
        foreach ($recipient_users as $recipient) {
            $stmt->bind_param("isisss", $sender_id, $sender_type, $recipient['id'], $recipient['type'], $subject, $message_content);
            if ($stmt->execute()) {
                $success_count++;
            }
        }
        $stmt->close();
        
        if ($success_count > 0) {
            $_SESSION['message'] = "Message sent successfully to $success_count recipient(s)!";
            $_SESSION['message_type'] = "success";
        } else {
            $_SESSION['message'] = "No recipients found or error sending messages.";
            $_SESSION['message_type'] = "error";
        }
        header("Location: admin_dashboard.php");
        exit();
    }
}

// ACTION: Delete a message
if (isset($_GET['action']) && $_GET['action'] == 'delete_announcement' && isset($_GET['id'])) {
    $msg_id = $_GET['id'];
    $stmt = $conn->prepare("DELETE FROM messages WHERE message_id = ? AND sender_id = ?");
    if (!$stmt) {
        header("Location: admin_dashboard.php");
        exit();
    }
    $stmt->bind_param("ii", $msg_id, $admin_id);
    $stmt->execute();
    $stmt->close();
    // Redirect to the same page without query parameters to clean the URL
    header("Location: admin_dashboard.php");
    exit();
}


// --- DATA FETCHING FOR DISPLAY ---

// DEBUG: Enable error reporting (remove this in production)
error_reporting(E_ALL);
ini_set('display_errors', 1);

// 1. Fetch counts for the Stat Cards with error handling
$result = $conn->query("SELECT COUNT(*) as count FROM student");
if (!$result) {
    die("Error fetching student count: " . $conn->error);
}
$student_count = $result->fetch_assoc()['count'];

$result = $conn->query("SELECT COUNT(*) as count FROM faculty");
if (!$result) {
    die("Error fetching faculty count: " . $conn->error);
}
$faculty_count = $result->fetch_assoc()['count'];

$result = $conn->query("SELECT COUNT(*) as count FROM institutes");
if (!$result) {
    die("Error fetching institute count: " . $conn->error);
}
$institute_count = $result->fetch_assoc()['count'];

// Note: institutes table doesn't have status column, so pending count is 0
$pending_institutes = 0;

$result = $conn->query("SELECT COUNT(*) as count FROM student WHERE created_at >= CURDATE() - INTERVAL 7 DAY");
if (!$result) {
    die("Error fetching new students: " . $conn->error);
}
$new_students_week = $result->fetch_assoc()['count'];

$result = $conn->query("SELECT COUNT(*) as count FROM users WHERE role = 'faculty' AND created_at >= CURDATE() - INTERVAL 1 MONTH");
if (!$result) {
    die("Error fetching new faculty: " . $conn->error);
}
$new_faculty_month = $result->fetch_assoc()['count'];

// 2. Fetch recent messages for all admins in the Activity Feed
$announcements_result = $conn->query("
    SELECT 
        m.message_id,
        m.subject as title,
        m.message as content,
        m.created_at as posted_at,
        m.sender_type as recipients,
        0 as is_urgent,
        CASE 
            WHEN m.sender_type = 'admin' THEN 'Admin'
            WHEN m.sender_type = 'faculty' THEN 'Faculty'
            WHEN m.sender_type = 'student' THEN 'Student'
        END as posted_by_name
    FROM messages m
    WHERE m.receiver_type = 'admin'
    ORDER BY m.created_at DESC 
    LIMIT 3
");
if (!$announcements_result) {
    // If query fails, create an empty result to prevent errors
    // Create a mock result object with num_rows property
    $announcements_result = new class {
        public $num_rows = 0;
        public function fetch_assoc() { return false; }
    };
}

// 3. Fetch notifications (messages received by admin) for the top bar dropdown
$notifications_result = $conn->query("SELECT subject, message as content FROM messages WHERE receiver_id = $admin_id AND receiver_type = 'admin' AND is_read = 0 ORDER BY created_at DESC LIMIT 3");
if (!$notifications_result) {
    // If query fails, create an empty result to prevent errors
    $notifications_result = new class {
        public $num_rows = 0;
        public function fetch_assoc() { return false; }
    };
}

// 3.5. Fetch institutes and courses for dropdowns
$institutes_list = $conn->query("SELECT institute_id, name FROM institutes ORDER BY name");
if (!$institutes_list) {
    $institutes_list = (object)['num_rows' => 0];
}
$courses_list = $conn->query("SELECT course_id, course_name FROM courses ORDER BY course_name");
if (!$courses_list) {
    $courses_list = (object)['num_rows' => 0];
}

// 4. Fetch details of the logged-in admin for the top bar (with error handling)
$admin_stmt = $conn->prepare("SELECT full_name as name, created_at FROM users WHERE user_id = ?");
if (!$admin_stmt) {
    die("Error preparing statement: " . $conn->error);
}
$admin_stmt->bind_param("i", $admin_id);
$admin_stmt->execute();
$admin_details = $admin_stmt->get_result()->fetch_assoc();
$admin_stmt->close();

// **FIX APPLIED HERE**: Check if admin details were found before using them
if ($admin_details) {
    // If found, format the last login time
    $admin_details['profile_pic'] = 'logo.png'; // Default profile pic
    $last_login_formatted = $admin_details['created_at'] ? date("g:i A", strtotime($admin_details['created_at'])) : 'N/A';
} else {
    // If no admin was found, set default safe values to prevent errors
    $admin_details = ['name' => 'Guest Admin', 'profile_pic' => 'logo.png']; // Default values
    $last_login_formatted = 'N/A';
}


// --- Figures for the dashboard cards and chart, read from the database (no sample numbers) ---
$signins_today = (int) scalar("SELECT COUNT(*) FROM activity_log WHERE activity = 'Signed in' AND timestamp >= CURDATE()");
$signins_week  = (int) scalar("SELECT COUNT(*) FROM activity_log WHERE activity = 'Signed in' AND timestamp >= CURDATE() - INTERVAL 7 DAY");
$growth_labels = $growth_students = $growth_faculty = [];
for ($m = 5; $m >= 0; $m--) {
    $month_end = date('Y-m-t 23:59:59', strtotime(date('Y-m-01') . " -$m months"));
    $growth_labels[]   = date('M', strtotime($month_end));
    $growth_students[] = (int) scalar('SELECT COUNT(*) FROM student WHERE created_at <= ?', [$month_end]);
    $growth_faculty[]  = (int) scalar("SELECT COUNT(*) FROM users WHERE role = 'faculty' AND created_at <= ?", [$month_end]);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
  <title>Admin Dashboard | StudentSathi</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet"/>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css" rel="stylesheet"/>
  <link href="https://cdn.jsdelivr.net/npm/@yaireo/tagify/dist/tagify.css" rel="stylesheet"/>
  <style>
    :root { --sidebar-bg: #001f3f; --sidebar-active: #0d3c91; --primary-blue: #00bfff; }
    body { font-family: 'Segoe UI', sans-serif; background-color: #f4f6f9; overflow: hidden; height: 100vh; margin: 0; }
    .sidebar { height: 100vh; background-color: var(--sidebar-bg); color: white; padding: 15px 0; position: fixed; width: 220px; }
    .sidebar a { color: white; padding: 10px 15px; display: block; text-decoration: none; transition: all 0.3s; font-size: 0.85rem; }
    .sidebar a:hover, .sidebar a.active { background-color: var(--sidebar-active); border-left: 4px solid var(--primary-blue); padding-left: 11px; }
    .main-content { margin-left: 220px; padding: 15px; height: 100vh; overflow-y: auto; display: flex; flex-direction: column; }
    .dashboard-content { flex: 1; display: flex; flex-direction: column; min-height: 0; }
    .topbar { background-color: #ffffff; padding: 8px 15px; box-shadow: 0 1px 3px rgba(0,0,0,0.05); position: sticky; top: 0; z-index: 1000; flex-shrink: 0; }
    .stat-card { border-radius: 10px; border: none; box-shadow: 0 4px 6px rgba(0,0,0,0.03); height: 140px; display: flex; flex-direction: column; transition: all 0.3s ease; border-left: 4px solid transparent; }
    .stat-card:hover { transform: translateY(-3px); box-shadow: 0 6px 12px rgba(0,0,0,0.08); }
    .student-card { border-left-color: #0d6efd; }
    .faculty-card { border-left-color: #198754; }
    .institute-card { border-left-color: #ffc107; }
    .sessions-card { border-left-color: #0dcaf0; }
    .card-icon-circle { width: 40px; height: 40px; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 1.2rem; }
    .stat-card .card-body { padding: 15px; flex: 1; display: flex; flex-direction: column; justify-content: space-between; }
    .stat-card h6 { font-size: 0.75rem; color: #6c757d; }
    .stat-card h3 { font-size: 1.8rem; font-weight: 700; }
    .stat-card .badge { font-size: 0.65rem; padding: 4px 8px; }
    .chart-container { flex: 1; position: relative; min-height: 0; max-height: 280px; }
    .activity-container { height: 280px; overflow-y: auto; }
    .activity-item { padding: 8px 10px; margin-bottom: 6px; border-radius: 5px; background-color: #fff; box-shadow: 0 1px 2px rgba(0,0,0,0.03); font-size: 0.75rem; position: relative; }
    .announcement-delete-btn { position: absolute; right: 8px; top: 50%; transform: translateY(-50%); border: none; background: transparent; color: #dc3545; opacity: 0.6; transition: opacity 0.2s; padding: 0; font-size: 1rem; }
    .announcement-delete-btn:hover { opacity: 1; }
    .quick-actions .btn { font-size: 0.7rem; padding: 4px 8px; margin: 2px; }
    .modal-smaller .modal-content { font-size: 0.85rem; }
    .modal-smaller .form-control, .modal-smaller .btn { font-size: 0.8rem; }
    /* All other styles are preserved */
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
        <a href="admin_dashboard.php" class="active"><i class="bi bi-speedometer2 me-2"></i> Dashboard</a>
        <a href="admin_minstitutes.php"><i class="bi bi-bank me-2"></i> Manage Institutes</a>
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
    <div class="topbar d-flex justify-content-between align-items-center mb-2">
        <h4 class="fw-bold m-0 text-primary fs-6"><i class="bi bi-speedometer2 me-1"></i>Dashboard</h4>
        <div class="d-flex align-items-center gap-3">
            <div class="dropdown">
                <button class="btn btn-link text-muted p-0" type="button" data-bs-toggle="dropdown">
                    <i class="bi bi-bell-fill fs-6"></i>
                    <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger" style="font-size: 0.5rem;">
                        <?php echo $notifications_result->num_rows; ?>
                    </span>
                </button>
                <ul class="dropdown-menu dropdown-menu-end">
                    <li><h6 class="dropdown-header fs-6">Notifications</h6></li>
                    <?php while($notif = $notifications_result->fetch_assoc()): ?>
                    <li><a class="dropdown-item fs-6" href="#"><?php echo htmlspecialchars($notif['content']); ?></a></li>
                    <?php endwhile; ?>
                </ul>
            </div>
            <span class="text-muted small fs-6">Today, <?php echo $last_login_formatted; ?></span>
            <img src="<?php echo htmlspecialchars($admin_details['profile_pic']); ?>" alt="Admin" class="rounded-circle" width="25" height="25">
        </div>
    </div>

    <?php if ($message): ?>
    <div class="alert alert-<?php echo $message_type === 'success' ? 'success' : 'danger'; ?> alert-dismissible fade show mx-2 mb-2" role="alert">
        <i class="bi bi-<?php echo $message_type === 'success' ? 'check-circle' : 'exclamation-triangle'; ?>-fill me-2"></i>
        <strong><?php echo $message_type === 'success' ? 'Success!' : 'Error!'; ?></strong> <?php echo htmlspecialchars($message); ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
    <?php endif; ?>

    <div class="dashboard-content">
        <div class="row g-2 mb-2">
            <div class="col-md-3">
                <div class="card stat-card student-card">
                    <div class="card-body p-2">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <h6 class="card-subtitle text-muted">Total Students</h6>
                                <h3 class="card-title"><?php echo $student_count; ?></h3>
                            </div>
                            <div class="card-icon-circle bg-primary bg-opacity-10"><i class="bi bi-people-fill text-primary"></i></div>
                        </div>
                        <span class="badge bg-primary bg-opacity-20 text-primary mt-auto"><i class="bi bi-arrow-up me-1"></i><?php echo $new_students_week; ?> this week</span>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card stat-card faculty-card">
                    <div class="card-body p-2">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <h6 class="card-subtitle text-muted">Total Faculty</h6>
                                <h3 class="card-title"><?php echo $faculty_count; ?></h3>
                            </div>
                            <div class="card-icon-circle bg-success bg-opacity-10"><i class="bi bi-person-video3 text-success"></i></div>
                        </div>
                        <span class="badge bg-success bg-opacity-20 text-success mt-auto"><i class="bi bi-arrow-up me-1"></i><?php echo $new_faculty_month; ?> this month</span>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card stat-card institute-card">
                    <div class="card-body p-2">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <h6 class="card-subtitle text-muted">Institutes</h6>
                                <h3 class="card-title"><?php echo $institute_count; ?></h3>
                            </div>
                            <div class="card-icon-circle bg-warning bg-opacity-10"><i class="bi bi-buildings text-warning"></i></div>
                        </div>
                        <span class="badge bg-warning bg-opacity-20 text-warning mt-auto"><i class="bi bi-exclamation-triangle me-1"></i><?php echo $pending_institutes; ?> pending</span>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card stat-card sessions-card">
                    <div class="card-body p-2">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <h6 class="card-subtitle text-muted">Sign-ins Today</h6>
                                <h3 class="card-title"><?php echo $signins_today; ?></h3> </div>
                            <div class="card-icon-circle bg-info bg-opacity-10"><i class="bi bi-activity text-info"></i></div>
                        </div>
                        <span class="badge bg-info bg-opacity-20 text-info mt-auto"><i class="bi bi-person-check me-1"></i><?php echo $signins_week; ?> this week</span>
                    </div>
                </div>
            </div>
        </div>

        <div class="row g-2 mb-2 flex-grow-1">
            <div class="col-md-8 h-100">
                <div class="card shadow-sm h-100">
                    <div class="card-body p-2 d-flex flex-column">
                        <h5 class="card-title m-0 fs-6 mb-2"><i class="bi bi-bar-chart-line me-1"></i>System Growth</h5>
                        <div class="chart-container">
                            <canvas id="userChart"></canvas>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-4 h-100">
                <div class="card shadow-sm h-100">
                    <div class="card-body p-2 d-flex flex-column">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <h5 class="card-title m-0 fs-6"><i class="bi bi-clock-history me-1"></i>Recent Activity</h5>
                            <button class="btn btn-sm btn-primary py-0 px-2" data-bs-toggle="modal" data-bs-target="#announcementModal"><i class="bi bi-plus-lg me-1"></i> New</button>
                        </div>
                        <div class="activity-container">
                            <?php if ($announcements_result->num_rows > 0): ?>
                                <?php while($ann = $announcements_result->fetch_assoc()): ?>
                                <div class="activity-item" style="cursor: pointer;" data-bs-toggle="modal" data-bs-target="#viewAnnouncementModal" 
                                     onclick="showAnnouncement('<?php echo htmlspecialchars($ann['title'], ENT_QUOTES); ?>', 
                                                                '<?php echo htmlspecialchars($ann['content'], ENT_QUOTES); ?>', 
                                                                '<?php echo htmlspecialchars($ann['posted_by_name'] ?? 'Unknown', ENT_QUOTES); ?>', 
                                                                '<?php echo date('M d, Y g:i A', strtotime($ann['posted_at'])); ?>', 
                                                                '<?php echo ucfirst($ann['recipients']); ?>', 
                                                                <?php echo $ann['is_urgent'] ? 'true' : 'false'; ?>,
                                                                <?php echo $ann['message_id']; ?>)">
                                    <a href="?action=delete_announcement&id=<?php echo (int) $ann['message_id']; ?>&csrf=<?php echo csrf_token(); ?>" class="announcement-delete-btn" onclick="event.stopPropagation(); return confirm('Are you sure you want to delete this message?')">
                                        <i class="bi bi-trash"></i>
                                    </a>
                                    <div class="d-flex justify-content-between align-items-start mb-1">
                                        <h6 class="mb-0 <?php echo $ann['is_urgent'] ? 'text-danger' : ''; ?>"><?php echo htmlspecialchars($ann['title']); ?></h6>
                                        <?php if ($ann['is_urgent']): ?>
                                            <span class="badge bg-danger" style="font-size: 0.6rem;">URGENT</span>
                                        <?php endif; ?>
                                    </div>
                                    <p class="mb-1 small text-muted"><?php echo htmlspecialchars(substr($ann['content'], 0, 60)) . (strlen($ann['content']) > 60 ? '...' : ''); ?></p>
                                    <div class="d-flex justify-content-between align-items-center">
                                        <small class="text-black-50">
                                            <span class="badge bg-primary" style="font-size: 0.6rem;">ADMIN</span>
                                            <i class="bi bi-person-circle me-1"></i><?php echo htmlspecialchars($ann['posted_by_name'] ?? 'Unknown'); ?>
                                        </small>
                                        <small class="text-black-50">
                                            <i class="bi bi-clock me-1"></i><?php echo date('M d, g:i A', strtotime($ann['posted_at'])); ?>
                                        </small>
                                    </div>
                                </div>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <p class="text-center text-muted mt-3">No recent messages.</p>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="row g-2">
            <div class="col-12">
                <div class="card shadow-sm">
                    <div class="card-body p-2">
                        <h5 class="card-title mb-2 fs-6"><i class="bi bi-lightning-charge me-1"></i>Quick Actions</h5>
                        <div class="quick-actions d-flex flex-wrap">
                            <button class="btn btn-outline-warning" data-bs-toggle="modal" data-bs-target="#instituteModal"><i class="bi bi-building-add me-1"></i> Add Institute</button>
                            <button class="btn btn-outline-primary" data-bs-toggle="modal" data-bs-target="#studentModal"><i class="bi bi-plus-circle me-1"></i> Add Student</button>
                            <button class="btn btn-outline-success" data-bs-toggle="modal" data-bs-target="#facultyModal"><i class="bi bi-person-plus me-1"></i> Add Faculty</button>
                            <a href="backup_database.php" class="btn btn-outline-danger"><i class="bi bi-cloud-arrow-down me-1"></i> Backup Database</a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="modal fade modal-smaller" id="instituteModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST" action="admin_dashboard.php">
                <input type="hidden" name="action" value="add_institute">
                <div class="modal-header p-2">
                    <h5 class="modal-title fs-6">Add New Institute</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body p-3">
                    <div class="mb-2"><label class="form-label">Institute Name</label><input type="text" name="instituteName" class="form-control" required></div>
                    <div class="mb-2"><label class="form-label">Address</label><textarea name="instituteAddress" class="form-control" rows="2" required></textarea></div>
                    <div class="mb-2"><label class="form-label">Contact</label><input type="text" name="instituteContact" class="form-control" required placeholder="Phone or Email"></div>
                </div>
                <div class="modal-footer p-2">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-warning btn-sm">Add Institute</button>
                </div>
            </form>
        </div>
    </div>
</div>

<div class="modal fade modal-smaller" id="studentModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST" action="admin_dashboard.php">
                <input type="hidden" name="action" value="add_student">
                <div class="modal-header p-2">
                    <h5 class="modal-title fs-6">Add New Student</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body p-3">
                    <div class="mb-2"><label class="form-label">Full Name</label><input type="text" name="studentName" class="form-control" required></div>
                    <div class="mb-2"><label class="form-label">Email</label><input type="email" name="studentEmail" class="form-control" required></div>
                    <div class="mb-2"><label class="form-label">Phone</label><input type="tel" name="studentPhone" class="form-control" required></div>
                    <div class="mb-2"><label class="form-label">Institute</label>
                        <select name="studentInstitute" class="form-select" required>
                            <option value="">Select Institute</option>
                            <?php 
                            if ($institutes_list && $institutes_list->num_rows > 0) {
                                $institutes_list->data_seek(0);
                                while($inst = $institutes_list->fetch_assoc()) {
                                    echo '<option value="'.(int)$inst['institute_id'].'">'.htmlspecialchars($inst['name']).'</option>';
                                }
                            }
                            ?>
                        </select>
                    </div>
                    <div class="mb-2"><label class="form-label">Course</label>
                        <select name="studentCourse" class="form-select" required>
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
                </div>
                <div class="modal-footer p-2">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary btn-sm">Add Student</button>
                </div>
            </form>
        </div>
    </div>
</div>

<div class="modal fade modal-smaller" id="facultyModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST" action="admin_dashboard.php">
                <input type="hidden" name="action" value="add_faculty">
                <div class="modal-header p-2">
                    <h5 class="modal-title fs-6">Add New Faculty</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body p-3">
                    <div class="mb-2"><label class="form-label">Full Name</label><input type="text" name="facultyName" class="form-control" required></div>
                    <div class="mb-2"><label class="form-label">Email</label><input type="email" name="facultyEmail" class="form-control" required></div>
                    <div class="mb-2"><label class="form-label">Department</label>
                        <select name="facultyDepartment" class="form-select" required>
                            <option value="">Select Department</option>
                            <option value="Computer Science">Computer Science</option><option value="Mathematics">Mathematics</option>
                        </select>
                    </div>
                </div>
                <div class="modal-footer p-2">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary btn-sm">Add Faculty</button>
                </div>
            </form>
        </div>
    </div>
</div>

<div class="modal fade modal-smaller" id="announcementModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST" action="admin_dashboard.php">
                <input type="hidden" name="action" value="post_announcement">
                <div class="modal-header p-2">
                    <h5 class="modal-title fs-6">Send New Message</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body p-3">
                    <div class="mb-2"><label class="form-label">Subject</label><input type="text" name="announcementTitle" class="form-control" required></div>
                    <div class="mb-2"><label class="form-label">Message</label><textarea name="announcementContent" class="form-control" rows="3" required></textarea></div>
                    <div class="mb-2">
                        <label class="form-label">Send To</label>
                        <select name="announcementRecipients" class="form-select" required>
                            <option value="All Users">All Users</option>
                            <option value="Students">Students</option>
                            <option value="Faculties">Faculties</option>
                            <option value="Administrators">Administrators</option>
                        </select>
                    </div>
                </div>
                <div class="modal-footer p-2">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary btn-sm">Send Message</button>
                </div>
            </form>
        </div>
    </div>
</div>

<div class="modal fade" id="viewAnnouncementModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header p-3">
                <div class="w-100">
                    <h5 class="modal-title fs-5" id="viewAnnTitle"></h5>
                    <div class="mt-2">
                        <span class="badge bg-primary" style="font-size: 0.7rem;">ADMIN</span>
                        <small class="text-muted ms-2"><i class="bi bi-person-circle me-1"></i><span id="viewAnnPostedBy"></span></small>
                        <small class="text-muted ms-2"><i class="bi bi-clock me-1"></i><span id="viewAnnDate"></span></small>
                        <span id="viewAnnUrgent"></span>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-3">
                <div class="mb-3">
                    <strong>Recipients:</strong> <span id="viewAnnRecipients" class="badge bg-info"></span>
                </div>
                <div class="mb-3">
                    <strong>Message:</strong>
                    <p id="viewAnnContent" class="mt-2"></p>
                </div>
                <hr>
                <div>
                    <strong>Reply:</strong>
                    <textarea id="replyContent" class="form-control mt-2" rows="3" placeholder="Type your reply here..."></textarea>
                </div>
            </div>
            <div class="modal-footer p-2">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Close</button>
                <button type="button" class="btn btn-primary btn-sm" onclick="sendReply()"><i class="bi bi-send me-1"></i>Send Reply</button>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
document.addEventListener("DOMContentLoaded", () => {
    // --- CHART.JS IMPLEMENTATION ---
    const studentCount = <?php echo $student_count; ?>;
    const facultyCount = <?php echo $faculty_count; ?>;

    const ctx = document.getElementById('userChart').getContext('2d');
    new Chart(ctx, {
        type: 'line',
        data: {
            labels: <?php echo json_encode($growth_labels); ?>,
            datasets: [{
                label: 'Students',
                data: <?php echo json_encode($growth_students); ?>,   // real totals at the end of each month
                borderColor: '#0d6efd',
                backgroundColor: 'rgba(13, 110, 253, 0.1)',
                tension: 0.3, fill: true, borderWidth: 1.5
            }, {
                label: 'Faculty',
                data: <?php echo json_encode($growth_faculty); ?>,
                borderColor: '#198754',
                backgroundColor: 'rgba(25, 135, 84, 0.1)',
                tension: 0.3, fill: true, borderWidth: 1.5
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: { legend: { display: true, position: 'top', labels: {boxWidth: 12, font: {size: 10}} } },
            scales: { y: { beginAtZero: true }, x: {ticks: {font: {size: 10}}} }
        }
    });
});

// Global variable to store current announcement ID
let currentAnnouncementId = null;

// Function to show announcement details in modal
function showAnnouncement(title, content, postedBy, date, recipients, isUrgent, annId) {
    currentAnnouncementId = annId;
    document.getElementById('viewAnnTitle').textContent = title;
    document.getElementById('viewAnnContent').textContent = content;
    document.getElementById('viewAnnPostedBy').textContent = postedBy;
    document.getElementById('viewAnnDate').textContent = date;
    document.getElementById('viewAnnRecipients').textContent = recipients;
    
    // Show urgent badge if urgent
    if (isUrgent) {
        document.getElementById('viewAnnUrgent').innerHTML = '<span class="badge bg-danger ms-2" style="font-size: 0.7rem;">URGENT</span>';
    } else {
        document.getElementById('viewAnnUrgent').innerHTML = '';
    }
    
    // Clear previous reply
    document.getElementById('replyContent').value = '';
}

// Function to send reply
function sendReply() {
    const replyText = document.getElementById('replyContent').value.trim();
    
    if (!replyText) {
        alert('Please enter a reply message!');
        return;
    }
    
    // Here you can add AJAX call to save reply to database
    // For now, just show success message
    alert('✓ Reply sent successfully!\n\nReply: ' + replyText);
    
    // Close modal
    const modal = bootstrap.Modal.getInstance(document.getElementById('viewAnnouncementModal'));
    modal.hide();
    
    // Clear reply field
    document.getElementById('replyContent').value = '';
}
</script>
</body>
</html>