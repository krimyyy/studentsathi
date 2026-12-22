<?php
require_once __DIR__ . '/includes/auth.php';
require_role('admin');          // only signed-in admins can open this page

// Fetch total students
$total_students_result = $conn->query("SELECT COUNT(*) as count FROM student");
$total_students = $total_students_result->fetch_assoc()['count'];

// Fetch total faculty
$total_faculty_result = $conn->query("SELECT COUNT(*) as count FROM faculty");
$total_faculty = $total_faculty_result->fetch_assoc()['count'];

// Fetch total institutes
$total_institutes_result = $conn->query("SELECT COUNT(*) as count FROM institutes");
$total_institutes = $total_institutes_result->fetch_assoc()['count'];

// Fetch total courses
$total_courses_result = $conn->query("SELECT COUNT(*) as count FROM courses");
$total_courses = $total_courses_result->fetch_assoc()['count'];

// Fetch students per institute for chart
$students_per_institute = $conn->query(
    "SELECT i.name, COUNT(s.student_id) as count 
     FROM institutes i 
     LEFT JOIN student s ON i.institute_id = s.institute_id 
     GROUP BY i.institute_id, i.name 
     ORDER BY count DESC 
     LIMIT 5"
);

// Fetch students per course for chart
$students_per_course = $conn->query(
    "SELECT c.course_name, COUNT(s.student_id) as count 
     FROM courses c 
     LEFT JOIN student s ON c.course_name = s.course 
     GROUP BY c.course_id, c.course_name 
     ORDER BY count DESC 
     LIMIT 5"
);

// Prepare data for JavaScript
$institute_labels = [];
$institute_data = [];
while ($row = $students_per_institute->fetch_assoc()) {
    $institute_labels[] = $row['name'];
    $institute_data[] = (int)$row['count'];
}

$course_labels = [];
$course_data = [];
while ($row = $students_per_course->fetch_assoc()) {
    $course_labels[] = $row['course_name'];
    $course_data[] = (int)$row['count'];
}

// Add fallback data if arrays are empty
if (empty($institute_labels)) {
    $institute_labels = ['No Data'];
    $institute_data = [0];
}
if (empty($course_labels)) {
    $course_labels = ['No Data'];
    $course_data = [0];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
  <title>Analytics | StudentSathi</title>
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
    
    /* Chart containers */
    .chart-container {
      height: 300px;
      position: relative;
    }
    
    /* Stats cards */
    .stat-card {
      border-radius: 8px;
      padding: 15px;
      background-color: white;
      box-shadow: 0 2px 4px rgba(0,0,0,0.05);
    }
    .stat-card h5 {
      font-size: 0.8rem;
      color: #6c757d;
      margin-bottom: 0.5rem;
    }
    .stat-card h3 {
      font-size: 1.5rem;
      font-weight: 700;
    }
    .stat-card .change {
      font-size: 0.7rem;
    }
    .stat-card .change.positive {
      color: #198754;
    }
    .stat-card .change.negative {
      color: #dc3545;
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
      .chart-container {
        height: 250px;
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
    <a href="admin_analytics.php" class="active"><i class="bi bi-bar-chart-fill me-2"></i> Analytics</a>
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
        <i class="bi bi-bar-chart-fill me-1"></i>Analytics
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

  <!-- Analytics Content -->
  <div class="row mb-3">
    <div class="col-md-3">
      <div class="stat-card">
        <h5>Total Students</h5>
        <h3><?php echo number_format($total_students); ?></h3>
        <span class="text-muted small">Registered students</span>
      </div>
    </div>
    <div class="col-md-3">
      <div class="stat-card">
        <h5>Total Faculty</h5>
        <h3><?php echo number_format($total_faculty); ?></h3>
        <span class="text-muted small">Faculty members</span>
      </div>
    </div>
    <div class="col-md-3">
      <div class="stat-card">
        <h5>Total Courses</h5>
        <h3><?php echo number_format($total_courses); ?></h3>
        <span class="text-muted small">Available courses</span>
      </div>
    </div>
    <div class="col-md-3">
      <div class="stat-card">
        <h5>Total Institutes</h5>
        <h3><?php echo number_format($total_institutes); ?></h3>
        <span class="text-muted small">Partner institutes</span>
      </div>
    </div>
  </div>
  
  <div class="row mb-3">
    <div class="col-md-8">
      <div class="card shadow-sm h-100">
        <div class="card-body">
          <div class="d-flex justify-content-between align-items-center mb-3">
            <h5 class="card-title mb-0 fs-6">User Growth</h5>
            <div class="btn-group btn-group-sm">
              <button class="btn btn-outline-secondary active">Monthly</button>
              <button class="btn btn-outline-secondary">Quarterly</button>
              <button class="btn btn-outline-secondary">Yearly</button>
            </div>
          </div>
          <div class="chart-container">
            <canvas id="growthChart"></canvas>
          </div>
        </div>
      </div>
    </div>
    <div class="col-md-4">
      <div class="card shadow-sm h-100">
        <div class="card-body">
          <h5 class="card-title mb-3 fs-6">User Distribution</h5>
          <div class="chart-container">
            <canvas id="distributionChart"></canvas>
          </div>
        </div>
      </div>
    </div>
  </div>
  
  <div class="row">
    <div class="col-md-6">
      <div class="card shadow-sm h-100">
        <div class="card-body">
          <h5 class="card-title mb-3 fs-6">Top Courses</h5>
          <div class="chart-container">
            <canvas id="coursesChart"></canvas>
          </div>
        </div>
      </div>
    </div>
    <div class="col-md-6">
      <div class="card shadow-sm h-100">
        <div class="card-body">
          <h5 class="card-title mb-3 fs-6">Institute Distribution</h5>
          <div class="chart-container">
            <canvas id="institutesChart"></canvas>
          </div>
        </div>
      </div>
    </div>
  </div>
</div>

<!-- Scripts -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
<script>
  console.log('Chart.js loaded:', typeof Chart !== 'undefined');
  console.log('PHP Data:', {
    students: <?php echo $total_students; ?>,
    faculty: <?php echo $total_faculty; ?>,
    institutes: <?php echo $total_institutes; ?>,
    courses: <?php echo $total_courses; ?>,
    courseLabels: <?php echo json_encode($course_labels); ?>,
    courseData: <?php echo json_encode($course_data); ?>,
    instituteLabels: <?php echo json_encode($institute_labels); ?>,
    instituteData: <?php echo json_encode($institute_data); ?>
  });

  // Update last login time
  const lastLogin = localStorage.getItem('lastLogin') || new Date().toISOString();
  const options = { 
    hour: '2-digit', 
    minute: '2-digit'
  };
  const formattedDate = new Date(lastLogin).toLocaleTimeString('en-US', options);
  document.getElementById('lastLogin').textContent = `Today, ${formattedDate}`;

  // Initialize charts
  document.addEventListener('DOMContentLoaded', function() {
    console.log('DOM loaded, initializing charts...');
    // Chart data for different time periods
    const chartData = {
      monthly: {
        labels: ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun'],
        students: [850, 920, 1005, 1100, 1180, 1245],
        faculty: [32, 35, 38, 40, 41, 42]
      },
      quarterly: {
        labels: ['Q1 2022', 'Q2 2022', 'Q3 2022', 'Q4 2022', 'Q1 2023', 'Q2 2023'],
        students: [650, 850, 950, 1100, 1050, 1245],
        faculty: [25, 30, 35, 38, 40, 42]
      },
      yearly: {
        labels: ['2018', '2019', '2020', '2021', '2022', '2023'],
        students: [200, 350, 500, 700, 950, 1245],
        faculty: [10, 15, 20, 25, 35, 42]
      }
    };

    // User Growth Chart
    const growthCtx = document.getElementById('growthChart').getContext('2d');
    const growthChart = new Chart(growthCtx, {
      type: 'line',
      data: {
        labels: chartData.monthly.labels,
        datasets: [
          {
            label: 'Students',
            data: chartData.monthly.students,
            borderColor: '#0d6efd',
            backgroundColor: 'rgba(13, 110, 253, 0.1)',
            tension: 0.3,
            fill: true
          },
          {
            label: 'Faculty',
            data: chartData.monthly.faculty,
            borderColor: '#198754',
            backgroundColor: 'rgba(25, 135, 84, 0.1)',
            tension: 0.3,
            fill: true
          }
        ]
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
          legend: {
            position: 'top',
          }
        }
      }
    });

    // User Distribution Chart
    const distributionCtx = document.getElementById('distributionChart').getContext('2d');
    const distributionChart = new Chart(distributionCtx, {
      type: 'doughnut',
      data: {
        labels: ['Students', 'Faculty', 'Institutes', 'Courses'],
        datasets: [{
          data: [<?php echo $total_students; ?>, <?php echo $total_faculty; ?>, <?php echo $total_institutes; ?>, <?php echo $total_courses; ?>],
          backgroundColor: [
            '#0d6efd',
            '#198754',
            '#ffc107',
            '#dc3545'
          ],
          borderWidth: 1
        }]
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
          legend: {
            position: 'bottom',
          }
        }
      }
    });

    // Top Courses Chart
    const coursesCtx = document.getElementById('coursesChart').getContext('2d');
    const coursesChart = new Chart(coursesCtx, {
      type: 'bar',
      data: {
        labels: <?php echo json_encode($course_labels); ?>,
        datasets: [{
          label: 'Students Enrolled',
          data: <?php echo json_encode($course_data); ?>,
          backgroundColor: [
            'rgba(13, 110, 253, 0.7)',
            'rgba(25, 135, 84, 0.7)',
            'rgba(220, 53, 69, 0.7)',
            'rgba(255, 193, 7, 0.7)',
            'rgba(108, 117, 125, 0.7)'
          ],
          borderColor: [
            'rgba(13, 110, 253, 1)',
            'rgba(25, 135, 84, 1)',
            'rgba(220, 53, 69, 1)',
            'rgba(255, 193, 7, 1)',
            'rgba(108, 117, 125, 1)'
          ],
          borderWidth: 1
        }]
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
          legend: {
            display: false
          }
        },
        scales: {
          y: {
            beginAtZero: true,
            ticks: {
              stepSize: 1
            }
          }
        }
      }
    });

    // Institute Distribution Chart
    const institutesCtx = document.getElementById('institutesChart').getContext('2d');
    const institutesChart = new Chart(institutesCtx, {
      type: 'polarArea',
      data: {
        labels: <?php echo json_encode($institute_labels); ?>,
        datasets: [{
          data: <?php echo json_encode($institute_data); ?>,
          backgroundColor: [
            'rgba(13, 110, 253, 0.7)',
            'rgba(25, 135, 84, 0.7)',
            'rgba(220, 53, 69, 0.7)',
            'rgba(255, 193, 7, 0.7)',
            'rgba(108, 117, 125, 0.7)'
          ],
          borderWidth: 1
        }]
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
          legend: {
            position: 'right',
          }
        },
        scales: {
          r: {
            beginAtZero: true,
            ticks: {
              stepSize: 1
            }
          }
        }
      }
    });

    // Time period buttons functionality
    const timePeriodButtons = document.querySelectorAll('.btn-group-sm button');
    timePeriodButtons.forEach(button => {
      button.addEventListener('click', function() {
        // Remove active class from all buttons
        timePeriodButtons.forEach(btn => btn.classList.remove('active'));
        // Add active class to clicked button
        this.classList.add('active');
        
        // Get the time period from the button text
        const period = this.textContent.toLowerCase();
        
        // Update the chart data based on the selected period
        growthChart.data.labels = chartData[period].labels;
        growthChart.data.datasets[0].data = chartData[period].students;
        growthChart.data.datasets[1].data = chartData[period].faculty;
        growthChart.update();
      });
    });
  });
</script>
</body>
</html>