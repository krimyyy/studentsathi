<?php
require_once __DIR__ . '/includes/auth.php';
require_role('admin');          // only signed-in admins can open this page

// Assume admin is logged in with user_id = 1
$admin_id = current_user_id();

// Handle form submissions
$success_message = '';
$error_message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action'])) {
        
        // Update Profile
        if ($_POST['action'] === 'update_profile') {
            $full_name = $_POST['full_name'];
            $email = $_POST['email'];
            $phone = $_POST['phone'];
            
            // Handle profile image upload
            $profile_image = null;
            if (isset($_FILES['profile_image']) && $_FILES['profile_image']['error'] === 0) {
                $allowed = ['jpg', 'jpeg', 'png', 'gif'];
                $filename = $_FILES['profile_image']['name'];
                $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
                
                // Check the real file content as well as the extension, and limit the size to 2 MB.
                $is_image = @getimagesize($_FILES['profile_image']['tmp_name']) !== false;
                if (in_array($ext, $allowed) && $is_image && $_FILES['profile_image']['size'] <= 2 * 1024 * 1024) {
                    $new_filename = 'admin_' . $admin_id . '_' . bin2hex(random_bytes(6)) . '.' . $ext;
                    $upload_path = 'uploads/profiles/' . $new_filename;
                    
                    // Create directory if it doesn't exist
                    if (!file_exists('uploads/profiles')) {
                        mkdir('uploads/profiles', 0777, true);
                    }
                    
                    if (move_uploaded_file($_FILES['profile_image']['tmp_name'], $upload_path)) {
                        $profile_image = $upload_path;
                    }
                }
            }
            
            // Update database
            if ($profile_image) {
                $stmt = $conn->prepare("UPDATE users SET email = ?, profile_image = ? WHERE user_id = ?");
                $stmt->bind_param("ssi", $email, $profile_image, $admin_id);
            } else {
                $stmt = $conn->prepare("UPDATE users SET email = ? WHERE user_id = ?");
                $stmt->bind_param("si", $email, $admin_id);
            }
            
            if ($stmt->execute()) {
                $success_message = 'Profile updated successfully!';
            } else {
                $error_message = 'Error updating profile.';
            }
        }
        
        // Change Password
        if ($_POST['action'] === 'change_password') {
            $current_password = $_POST['current_password'];
            $new_password = $_POST['new_password'];
            $confirm_password = $_POST['confirm_password'];
            
            if ($new_password !== $confirm_password) {
                $error_message = 'New passwords do not match!';
            } elseif (strlen($new_password) < 6) {
                $error_message = 'Password must be at least 6 characters!';
            } else {
                // Get current password from DB
                $result = q("SELECT password FROM users WHERE user_id = ?", [$admin_id]);
                $user = $result->fetch_assoc();
                
                if (password_verify($current_password, $user['password'])) {
                    $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
                    $stmt = $conn->prepare("UPDATE users SET password = ? WHERE user_id = ?");
                    $stmt->bind_param("si", $hashed_password, $admin_id);
                    
                    if ($stmt->execute()) {
                        $success_message = 'Password changed successfully!';
                    } else {
                        $error_message = 'Error changing password.';
                    }
                } else {
                    $error_message = 'Current password is incorrect!';
                }
            }
        }
        
        // Save Notification Preferences
        if ($_POST['action'] === 'save_notifications') {
            $prefs = [
                'email_new_students' => isset($_POST['email_new_students']) ? 1 : 0,
                'email_faculty_requests' => isset($_POST['email_faculty_requests']) ? 1 : 0,
                'email_institute_approvals' => isset($_POST['email_institute_approvals']) ? 1 : 0,
                'email_system_alerts' => isset($_POST['email_system_alerts']) ? 1 : 0,
                'app_messages' => isset($_POST['app_messages']) ? 1 : 0,
                'app_activity' => isset($_POST['app_activity']) ? 1 : 0,
                'app_updates' => isset($_POST['app_updates']) ? 1 : 0
            ];
            
            $prefs_json = json_encode($prefs);
            $stmt = $conn->prepare("UPDATE users SET notification_prefs = ? WHERE user_id = ?");
            $stmt->bind_param("si", $prefs_json, $admin_id);
            
            if ($stmt->execute()) {
                $success_message = 'Notification preferences saved!';
            } else {
                $error_message = 'Error saving preferences.';
            }
        }
        
        // Save System Settings
        if ($_POST['action'] === 'save_system_settings') {
            $settings = [
                'system_name' => $_POST['system_name'],
                'timezone' => $_POST['timezone'],
                'date_format' => $_POST['date_format'],
                'records_per_page' => $_POST['records_per_page']
            ];
            
            $settings_json = json_encode($settings);
            $stmt = $conn->prepare("UPDATE users SET system_settings = ? WHERE user_id = ?");
            $stmt->bind_param("si", $settings_json, $admin_id);
            
            if ($stmt->execute()) {
                $success_message = 'System settings saved!';
            } else {
                $error_message = 'Error saving settings.';
            }
        }
        
        // Create Backup: streamed straight to the admin's browser as a download.
        // (The old version ran mysqldump and left the .sql file in a public folder.)
        if ($_POST['action'] === 'create_backup') {
            redirect('backup_database.php');
        }
    }
}

// Get admin info
$admin_result = $conn->query("SELECT * FROM users WHERE user_id = $admin_id");
$admin = $admin_result->fetch_assoc();

// Get notification preferences
$notification_prefs = json_decode($admin['notification_prefs'] ?? '{}', true);

// Get system settings
$system_settings = json_decode($admin['system_settings'] ?? '{}', true);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
  <title>Settings | StudentSathi</title>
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
    
    /* Settings tabs */
    .settings-tabs .nav-link {
      padding: 10px 15px;
      color: #495057;
      border-radius: 0;
      border: none;
      border-left: 3px solid transparent;
    }
    .settings-tabs .nav-link.active {
      color: #0d6efd;
      background-color: #f8f9fa;
      border-left: 3px solid #0d6efd;
    }
    .settings-tabs .nav-link:hover:not(.active) {
      background-color: #f8f9fa;
    }
    
    /* Settings card */
    .settings-card {
      border: none;
      border-radius: 8px;
      box-shadow: 0 2px 4px rgba(0,0,0,0.05);
    }
    .settings-card .card-header {
      background-color: white;
      border-bottom: 1px solid #e9ecef;
    }
    
    /* Avatar upload */
    .avatar-upload {
      position: relative;
      width: 120px;
      margin: 0 auto;
    }
    .avatar-upload .avatar-preview {
      width: 120px;
      height: 120px;
      border-radius: 50%;
      border: 3px solid #e9ecef;
      overflow: hidden;
    }
    .avatar-upload .btn-upload {
      position: absolute;
      right: 10px;
      bottom: 10px;
      width: 32px;
      height: 32px;
      border-radius: 50%;
      background-color: #0d6efd;
      color: white;
      display: flex;
      align-items: center;
      justify-content: center;
      border: none;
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
    <a href="admin_mfaculty.php"><i class="bi bi-person-video3 me-2"></i> Manage Faculty</a>
    <a href="admin_allocation.php"><i class="bi bi-diagram-3 me-2"></i> Course Allocation</a>
    <a href="admin_activity.php"><i class="bi bi-shield-check me-2"></i> Activity Log</a>
    <a href="admin_analytics.php"><i class="bi bi-bar-chart-fill me-2"></i> Analytics</a>
    <a href="admin_message.php"><i class="bi bi-envelope-fill me-2"></i> Messages</a>
    <a href="admin_settings.php" class="active"><i class="bi bi-gear-fill me-2"></i> Settings</a>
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
        <i class="bi bi-gear-fill me-1"></i>Settings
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

  <!-- Success/Error Messages -->
  <?php if ($success_message): ?>
  <div class="alert alert-success alert-dismissible fade show" role="alert">
    <i class="bi bi-check-circle me-2"></i><?php echo e($success_message); ?>
    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
  </div>
  <?php endif; ?>
  
  <?php if ($error_message): ?>
  <div class="alert alert-danger alert-dismissible fade show" role="alert">
    <i class="bi bi-exclamation-triangle me-2"></i><?php echo e($error_message); ?>
    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
  </div>
  <?php endif; ?>

  <!-- Settings Content -->
  <div class="row">
    <div class="col-md-3">
      <div class="card settings-card mb-3">
        <div class="list-group list-group-flush settings-tabs">
          <a href="#profile" class="list-group-item list-group-item-action nav-link active" data-bs-toggle="tab">
            <i class="bi bi-person-fill me-2"></i>Profile
          </a>
          <a href="#security" class="list-group-item list-group-item-action nav-link" data-bs-toggle="tab">
            <i class="bi bi-shield-lock me-2"></i>Security
          </a>
          <a href="#notifications" class="list-group-item list-group-item-action nav-link" data-bs-toggle="tab">
            <i class="bi bi-bell-fill me-2"></i>Notifications
          </a>
          <a href="#system" class="list-group-item list-group-item-action nav-link" data-bs-toggle="tab">
            <i class="bi bi-gear-wide-connected me-2"></i>System Settings
          </a>
          <a href="#backup" class="list-group-item list-group-item-action nav-link" data-bs-toggle="tab">
            <i class="bi bi-cloud-arrow-up me-2"></i>Backup & Restore
          </a>
        </div>
      </div>
    </div>
    
    <div class="col-md-9">
      <div class="tab-content">
        <!-- Profile Tab -->
        <div class="tab-pane fade show active" id="profile">
          <div class="card settings-card mb-3">
            <div class="card-header">
              <h5 class="mb-0">Profile Settings</h5>
            </div>
            <div class="card-body">
              <form method="POST" action="" enctype="multipart/form-data">
                <input type="hidden" name="action" value="update_profile">
                <div class="row mb-4">
                  <div class="col-md-4 text-center">
                    <div class="avatar-upload">
                      <div class="avatar-preview">
                        <img src="<?php echo !empty($admin['profile_image']) ? htmlspecialchars($admin['profile_image']) : 'logo.png'; ?>" alt="Avatar" class="img-fluid" id="profilePreview">
                      </div>
                      <button type="button" class="btn-upload" onclick="document.getElementById('profileImageInput').click()">
                        <i class="bi bi-camera"></i>
                      </button>
                      <input type="file" name="profile_image" id="profileImageInput" accept="image/*" style="display: none;">
                    </div>
                    <small class="text-muted">JPG, PNG, GIF (Max 2MB)</small>
                  </div>
                  <div class="col-md-8">
                    <div class="mb-3">
                      <label for="fullName" class="form-label">Full Name</label>
                      <input type="text" class="form-control" name="full_name" id="fullName" value="Admin User" required>
                    </div>
                    <div class="mb-3">
                      <label for="email" class="form-label">Email</label>
                      <input type="email" class="form-control" name="email" id="email" value="<?php echo htmlspecialchars($admin['email']); ?>" required>
                    </div>
                    <div class="mb-3">
                      <label for="phone" class="form-label">Phone</label>
                      <input type="tel" class="form-control" name="phone" id="phone" value="+91 9876543210">
                    </div>
                  </div>
                </div>
                <div class="text-end">
                  <button type="submit" class="btn btn-primary">Save Changes</button>
                </div>
              </form>
            </div>
          </div>
        </div>
        
        <!-- Security Tab -->
        <div class="tab-pane fade" id="security">
          <div class="card settings-card mb-3">
            <div class="card-header">
              <h5 class="mb-0">Password & Security</h5>
            </div>
            <div class="card-body">
              <form method="POST" action="">
                <input type="hidden" name="action" value="change_password">
                <div class="mb-3">
                  <label for="currentPassword" class="form-label">Current Password</label>
                  <input type="password" class="form-control" name="current_password" id="currentPassword" required>
                </div>
                <div class="mb-3">
                  <label for="newPassword" class="form-label">New Password</label>
                  <input type="password" class="form-control" name="new_password" id="newPassword" required minlength="6">
                  <small class="text-muted">Minimum 6 characters</small>
                </div>
                <div class="mb-3">
                  <label for="confirmPassword" class="form-label">Confirm New Password</label>
                  <input type="password" class="form-control" name="confirm_password" id="confirmPassword" required>
                </div>
                <div class="text-end">
                  <button type="submit" class="btn btn-primary">Change Password</button>
                </div>
              </form>
            </div>
          </div>
        </div>
        
        <!-- Notifications Tab -->
        <div class="tab-pane fade" id="notifications">
          <div class="card settings-card mb-3">
            <div class="card-header">
              <h5 class="mb-0">Notification Preferences</h5>
            </div>
            <div class="card-body">
              <form method="POST" action="">
                <input type="hidden" name="action" value="save_notifications">
                <h6 class="mb-3">Email Notifications</h6>
                <div class="mb-3">
                  <div class="form-check">
                    <input class="form-check-input" type="checkbox" name="email_new_students" id="emailNewStudents" <?php echo ($notification_prefs['email_new_students'] ?? 1) ? 'checked' : ''; ?>>
                    <label class="form-check-label" for="emailNewStudents">
                      New student registrations
                    </label>
                  </div>
                </div>
                <div class="mb-3">
                  <div class="form-check">
                    <input class="form-check-input" type="checkbox" name="email_faculty_requests" id="emailFacultyRequests" <?php echo ($notification_prefs['email_faculty_requests'] ?? 1) ? 'checked' : ''; ?>>
                    <label class="form-check-label" for="emailFacultyRequests">
                      Faculty account requests
                    </label>
                  </div>
                </div>
                <div class="mb-3">
                  <div class="form-check">
                    <input class="form-check-input" type="checkbox" name="email_institute_approvals" id="emailInstituteApprovals" <?php echo ($notification_prefs['email_institute_approvals'] ?? 0) ? 'checked' : ''; ?>>
                    <label class="form-check-label" for="emailInstituteApprovals">
                      Institute approval requests
                    </label>
                  </div>
                </div>
                <div class="mb-3">
                  <div class="form-check">
                    <input class="form-check-input" type="checkbox" name="email_system_alerts" id="emailSystemAlerts" <?php echo ($notification_prefs['email_system_alerts'] ?? 1) ? 'checked' : ''; ?>>
                    <label class="form-check-label" for="emailSystemAlerts">
                      System alerts and maintenance
                    </label>
                  </div>
                </div>
                
                <hr class="my-4">
                
                <h6 class="mb-3">In-App Notifications</h6>
                <div class="mb-3">
                  <div class="form-check">
                    <input class="form-check-input" type="checkbox" name="app_messages" id="appMessages" <?php echo ($notification_prefs['app_messages'] ?? 1) ? 'checked' : ''; ?>>
                    <label class="form-check-label" for="appMessages">
                      New messages
                    </label>
                  </div>
                </div>
                <div class="mb-3">
                  <div class="form-check">
                    <input class="form-check-input" type="checkbox" name="app_activity" id="appActivity" <?php echo ($notification_prefs['app_activity'] ?? 1) ? 'checked' : ''; ?>>
                    <label class="form-check-label" for="appActivity">
                      Recent activity
                    </label>
                  </div>
                </div>
                <div class="mb-3">
                  <div class="form-check">
                    <input class="form-check-input" type="checkbox" name="app_updates" id="appUpdates" <?php echo ($notification_prefs['app_updates'] ?? 0) ? 'checked' : ''; ?>>
                    <label class="form-check-label" for="appUpdates">
                      System updates
                    </label>
                  </div>
                </div>
                
                <div class="text-end mt-4">
                  <button type="submit" class="btn btn-primary">Save Preferences</button>
                </div>
              </form>
            </div>
          </div>
        </div>
        
        <!-- System Settings Tab -->
        <div class="tab-pane fade" id="system">
          <div class="card settings-card mb-3">
            <div class="card-header">
              <h5 class="mb-0">System Configuration</h5>
            </div>
            <div class="card-body">
              <form method="POST" action="">
                <input type="hidden" name="action" value="save_system_settings">
                <div class="mb-3">
                  <label for="systemName" class="form-label">System Name</label>
                  <input type="text" class="form-control" name="system_name" id="systemName" value="<?php echo htmlspecialchars($system_settings['system_name'] ?? 'StudentSathi'); ?>">
                </div>
                <div class="mb-3">
                  <label for="timezone" class="form-label">Timezone</label>
                  <select class="form-select" name="timezone" id="timezone">
                    <option value="UTC+05:30" <?php echo ($system_settings['timezone'] ?? 'UTC+05:30') == 'UTC+05:30' ? 'selected' : ''; ?>>(UTC+05:30) Chennai, Kolkata, Mumbai, New Delhi</option>
                    <option value="UTC+06:00" <?php echo ($system_settings['timezone'] ?? '') == 'UTC+06:00' ? 'selected' : ''; ?>>(UTC+06:00) Astana, Dhaka</option>
                    <option value="UTC+05:00" <?php echo ($system_settings['timezone'] ?? '') == 'UTC+05:00' ? 'selected' : ''; ?>>(UTC+05:00) Islamabad, Karachi</option>
                  </select>
                </div>
                <div class="mb-3">
                  <label for="dateFormat" class="form-label">Date Format</label>
                  <select class="form-select" name="date_format" id="dateFormat">
                    <option value="DD/MM/YYYY" <?php echo ($system_settings['date_format'] ?? 'DD/MM/YYYY') == 'DD/MM/YYYY' ? 'selected' : ''; ?>>DD/MM/YYYY (15/07/2023)</option>
                    <option value="MM/DD/YYYY" <?php echo ($system_settings['date_format'] ?? '') == 'MM/DD/YYYY' ? 'selected' : ''; ?>>MM/DD/YYYY (07/15/2023)</option>
                    <option value="YYYY-MM-DD" <?php echo ($system_settings['date_format'] ?? '') == 'YYYY-MM-DD' ? 'selected' : ''; ?>>YYYY-MM-DD (2023-07-15)</option>
                  </select>
                </div>
                <div class="mb-3">
                  <label for="recordsPerPage" class="form-label">Records Per Page</label>
                  <select class="form-select" name="records_per_page" id="recordsPerPage">
                    <option value="10" <?php echo ($system_settings['records_per_page'] ?? 25) == 10 ? 'selected' : ''; ?>>10</option>
                    <option value="25" <?php echo ($system_settings['records_per_page'] ?? 25) == 25 ? 'selected' : ''; ?>>25</option>
                    <option value="50" <?php echo ($system_settings['records_per_page'] ?? 25) == 50 ? 'selected' : ''; ?>>50</option>
                    <option value="100" <?php echo ($system_settings['records_per_page'] ?? 25) == 100 ? 'selected' : ''; ?>>100</option>
                  </select>
                </div>
                <div class="text-end">
                  <button type="submit" class="btn btn-primary">Save Configuration</button>
                </div>
              </form>
            </div>
          </div>
        </div>
        
<!-- Backup & Restore Tab -->
<div class="tab-pane fade" id="backup">
  <div class="card settings-card mb-3">
    <div class="card-header">
      <h5 class="mb-0">Database Backup</h5>
    </div>
    <div class="card-body">
      <?php
      $backup_dir = 'backups/';
      $latest_backup = '';
      if (file_exists($backup_dir)) {
          $files = glob($backup_dir . '*.sql');
          if ($files) {
              $latest_backup = max($files);
              $latest_backup_time = date('Y-m-d H:i:s', filemtime($latest_backup));
          }
      }
      ?>
      <?php if ($latest_backup): ?>
      <div class="alert alert-info">
        <i class="bi bi-info-circle me-2"></i>Last backup: <?php echo $latest_backup_time; ?>
        <br><small>File: <?php echo basename($latest_backup); ?></small>
      </div>
      <?php else: ?>
      <div class="alert alert-warning">
        <i class="bi bi-exclamation-triangle me-2"></i>No backups found. Create your first backup now.
      </div>
      <?php endif; ?>
      <p>Create a complete backup of your system data including students, faculty, courses, and settings.</p>
      <form method="POST" action="">
        <input type="hidden" name="action" value="create_backup">
        <button type="submit" class="btn btn-primary">
          <i class="bi bi-cloud-arrow-up me-1"></i>Create Backup Now
        </button>
      </form>
      
      <?php if ($latest_backup): ?>
      <hr class="my-3">
      <h6>Download Latest Backup</h6>
      <a href="<?php echo $latest_backup; ?>" download class="btn btn-outline-primary btn-sm">
        <i class="bi bi-download me-1"></i>Download <?php echo basename($latest_backup); ?>
      </a>
      <?php endif; ?>
    </div>
  </div>
  
  <div class="card settings-card mb-3">
    <div class="card-header">
      <h5 class="mb-0">Restore Database</h5>
    </div>
    <div class="card-body">
      <div class="alert alert-warning">
        <i class="bi bi-exclamation-triangle me-2"></i><strong>Warning:</strong> Restoring will overwrite all current data. This action cannot be undone!
      </div>
      <p class="text-muted">To restore from a backup:</p>
      <ol class="text-muted small">
        <li>Download a backup file from above</li>
        <li>Go to phpMyAdmin</li>
        <li>Select the database 'sms_db'</li>
        <li>Click on 'Import' tab</li>
        <li>Choose the backup file and click 'Go'</li>
      </ol>
      <a href="http://localhost/phpmyadmin" target="_blank" class="btn btn-outline-secondary">
        <i class="bi bi-box-arrow-up-right me-1"></i>Open phpMyAdmin
      </a>
    </div>
  </div>
</div>
      </div>
    </div>
  </div>
</div>

<!-- Scripts -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
  // Logout functionality
  (document.getElementById('logoutBtn') || document.createElement('button')).addEventListener('click', () => {
    if (confirm("Are you sure you want to logout?")) {
      localStorage.setItem('lastLogin', new Date().toISOString());
      window.location.href = "admin_login.html";
    }
  });
  
  // Update last login time
  const lastLogin = localStorage.getItem('lastLogin') || new Date().toISOString();
  const options = { 
    hour: '2-digit', 
    minute: '2-digit'
  };
  const formattedDate = new Date(lastLogin).toLocaleTimeString('en-US', options);
  document.getElementById('lastLogin').textContent = `Today, ${formattedDate}`;

  // Handle profile image preview
  document.getElementById('profileImageInput').addEventListener('change', function(e) {
    const file = e.target.files[0];
    if (file) {
      const reader = new FileReader();
      reader.onload = function(e) {
        document.getElementById('profilePreview').src = e.target.result;
      };
      reader.readAsDataURL(file);
    }
  });
</script>
</body>
</html>