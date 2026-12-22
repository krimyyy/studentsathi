<?php
require_once __DIR__ . '/includes/auth.php';
require_role('admin');          // only signed-in admins can open this page

// Assume admin is logged in with user_id = 1 (you should get this from session)
$admin_id = current_user_id();
$admin_type = 'admin';

// Handle AJAX requests
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    header('Content-Type: application/json');
    
    if ($_POST['action'] === 'send_message') {
        $receiver_id = (int)$_POST['receiver_id'];
        $receiver_type = $_POST['receiver_type'];
        $subject = $_POST['subject'] ?? '';
        $message = $_POST['message'];
        
        $stmt = $conn->prepare("INSERT INTO messages (sender_id, sender_type, receiver_id, receiver_type, subject, message) VALUES (?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("isisss", $admin_id, $admin_type, $receiver_id, $receiver_type, $subject, $message);
        
        if ($stmt->execute()) {
            echo json_encode(['success' => true, 'message_id' => $stmt->insert_id]);
        } else {
            echo json_encode(['success' => false, 'error' => $conn->error]);
        }
        exit;
    }
    
    if ($_POST['action'] === 'get_messages') {
        $conversation_user_id = (int)$_POST['user_id'];
        $conversation_user_type = $_POST['user_type'];
        
        $stmt = $conn->prepare("
            SELECT message_id, sender_id, sender_type, receiver_id, receiver_type, subject, message, is_read, created_at
            FROM messages
            WHERE (sender_id = ? AND sender_type = ? AND receiver_id = ? AND receiver_type = ?)
               OR (sender_id = ? AND sender_type = ? AND receiver_id = ? AND receiver_type = ?)
            ORDER BY created_at ASC
        ");
        $stmt->bind_param("isisisis", 
            $admin_id, $admin_type, $conversation_user_id, $conversation_user_type,
            $conversation_user_id, $conversation_user_type, $admin_id, $admin_type
        );
        $stmt->execute();
        $result = $stmt->get_result();
        
        $messages = [];
        while ($row = $result->fetch_assoc()) {
            $messages[] = $row;
        }
        
        // Mark messages as read
        $update_stmt = $conn->prepare("UPDATE messages SET is_read = 1 WHERE receiver_id = ? AND receiver_type = ? AND sender_id = ? AND sender_type = ?");
        $update_stmt->bind_param("isis", $admin_id, $admin_type, $conversation_user_id, $conversation_user_type);
        $update_stmt->execute();
        
        echo json_encode(['success' => true, 'messages' => $messages]);
        exit;
    }
    
    if ($_POST['action'] === 'get_users') {
        $user_type = $_POST['user_type'];
        $users = [];
        
        if ($user_type === 'student') {
            $result = $conn->query("SELECT student_id as id, full_name as name, email FROM student ORDER BY full_name");
            if ($result) {
                while ($row = $result->fetch_assoc()) {
                    $users[] = $row;
                }
            }
        } elseif ($user_type === 'faculty') {
            $result = $conn->query("SELECT f.faculty_id as id, f.name, u.email FROM faculty f JOIN users u ON f.user_id = u.user_id ORDER BY f.name");
            if ($result) {
                while ($row = $result->fetch_assoc()) {
                    $users[] = $row;
                }
            }
        }
        
        echo json_encode(['success' => true, 'users' => $users, 'count' => count($users)]);
        exit;
    }
}

// Get all unique conversations with admin
$conversations_query = "
    SELECT DISTINCT
        CASE 
            WHEN sender_id = $admin_id THEN receiver_id
            ELSE sender_id
        END as user_id,
        CASE 
            WHEN sender_id = $admin_id THEN receiver_type
            ELSE sender_type
        END as user_type
    FROM messages
    WHERE (sender_id = $admin_id AND sender_type = '$admin_type')
       OR (receiver_id = $admin_id AND receiver_type = '$admin_type')
";

$conversations_result = $conn->query($conversations_query);
$conversations = [];
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
  <title>Messages | StudentSathi</title>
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
    
    /* Message styles */
    .message-container {
      display: flex;
      height: calc(100vh - 150px);
      border: 1px solid #dee2e6;
      border-radius: 8px;
      overflow: hidden;
    }
    .conversation-list {
      width: 300px;
      border-right: 1px solid #dee2e6;
      overflow-y: auto;
      position: relative;
    }
    .conversation-header {
      padding: 10px 15px;
      border-bottom: 1px solid #dee2e6;
      display: flex;
      justify-content: space-between;
      align-items: center;
      background-color: #f8f9fa;
      position: sticky;
      top: 0;
      z-index: 100;
    }
    .search-container {
      padding: 10px 15px;
      border-bottom: 1px solid #dee2e6;
      background-color: #f8f9fa;
      display: none; /* Initially hidden */
    }
    .conversation-item {
      padding: 12px 15px;
      border-bottom: 1px solid #dee2e6;
      cursor: pointer;
      transition: background-color 0.2s;
    }
    .conversation-item:hover {
      background-color: #f8f9fa;
    }
    .conversation-item.active {
      background-color: #e9f5ff;
    }
    .conversation-item.unread {
      background-color: #f8f9fa;
      font-weight: 500;
    }
    .conversation-item.hidden {
      display: none;
    }
    .conversation-avatar {
      width: 40px;
      height: 40px;
      border-radius: 50%;
      margin-right: 10px;
    }
    .conversation-content {
      flex: 1;
    }
    .conversation-time {
      font-size: 0.7rem;
      color: #6c757d;
    }
    .conversation-preview {
      font-size: 0.8rem;
      color: #6c757d;
      white-space: nowrap;
      overflow: hidden;
      text-overflow: ellipsis;
    }
    .message-area {
      flex: 1;
      display: flex;
      flex-direction: column;
    }
    .message-header {
      padding: 15px;
      border-bottom: 1px solid #dee2e6;
    }
    .message-body {
      flex: 1;
      padding: 15px;
      overflow-y: auto;
      background-color: #f8f9fa;
    }
    .message-footer {
      padding: 15px;
      border-top: 1px solid #dee2e6;
    }
    .message-bubble {
      max-width: 70%;
      padding: 10px 15px;
      border-radius: 18px;
      margin-bottom: 10px;
      font-size: 0.85rem;
    }
    .message-bubble.sent {
      background-color: #0d6efd;
      color: white;
      margin-left: auto;
    }
    .message-bubble.received {
      background-color: white;
      color: #212529;
      margin-right: auto;
      border: 1px solid #dee2e6;
    }
    .message-time {
      font-size: 0.7rem;
      color: #6c757d;
      margin-top: 5px;
      text-align: right;
    }
    .empty-message-state {
      display: flex;
      flex-direction: column;
      align-items: center;
      justify-content: center;
      height: 100%;
      color: #6c757d;
    }
    .empty-message-state i {
      font-size: 3rem;
      margin-bottom: 1rem;
    }
    .no-results {
      padding: 20px;
      text-align: center;
      color: #6c757d;
      display: none;
    }
    
    /* New message button */
    .new-message-btn {
      position: absolute;
      bottom: 20px;
      right: 20px;
      width: 50px;
      height: 50px;
      border-radius: 50%;
      display: flex;
      align-items: center;
      justify-content: center;
      box-shadow: 0 2px 5px rgba(0,0,0,0.2);
      z-index: 100;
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
      .message-container {
        flex-direction: column;
        height: auto;
      }
      .conversation-list {
        width: 100%;
        border-right: none;
        border-bottom: 1px solid #dee2e6;
      }
      .new-message-btn {
        bottom: 10px;
        right: 10px;
        width: 40px;
        height: 40px;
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
    <a href="admin_message.php" class="active"><i class="bi bi-envelope-fill me-2"></i> Messages</a>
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
        <i class="bi bi-envelope-fill me-1"></i>Messages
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

  <!-- Messages Content -->
  <div class="card shadow-sm">
    <div class="card-body p-0">
      <div class="message-container">
        <!-- Conversation List -->
        <div class="conversation-list" id="conversationList">
          <div class="conversation-header">
            <h6 class="mb-0">Conversations</h6>
            <button class="btn btn-sm btn-outline-secondary" id="searchToggleButton">
              <i class="bi bi-search"></i>
            </button>
          </div>
          <div class="search-container" id="searchContainer">
            <div class="input-group mb-3">
              <input type="text" class="form-control" id="searchInput" placeholder="Search conversations...">
              <button class="btn btn-outline-secondary" type="button" id="clearSearchButton">
                <i class="bi bi-x"></i>
              </button>
            </div>
          </div>
          <div class="no-results" id="noResultsMessage">
            <i class="bi bi-search fs-4"></i>
            <p class="mt-2">No conversations found</p>
          </div>
          
          <?php
          if ($conversations_result && $conversations_result->num_rows > 0) {
              while ($conv = $conversations_result->fetch_assoc()) {
                  $user_id = $conv['user_id'];
                  $user_type = $conv['user_type'];
                  
                  // Get user name and last message
                  $user_name = 'Unknown User';
                  if ($user_type === 'student') {
                      $user_result = $conn->query("SELECT full_name FROM student WHERE student_id = $user_id");
                      if ($user_result && $user_result->num_rows > 0) {
                          $user_name = $user_result->fetch_assoc()['full_name'];
                      }
                  } elseif ($user_type === 'faculty') {
                      $user_result = $conn->query("SELECT name FROM faculty WHERE faculty_id = $user_id");
                      if ($user_result && $user_result->num_rows > 0) {
                          $user_name = $user_result->fetch_assoc()['name'];
                      }
                  }
                  
                  // Get last message
                  $last_msg_query = "SELECT message, created_at, is_read, sender_type FROM messages 
                                     WHERE ((sender_id = $user_id AND sender_type = '$user_type' AND receiver_id = $admin_id AND receiver_type = '$admin_type')
                                        OR (receiver_id = $user_id AND receiver_type = '$user_type' AND sender_id = $admin_id AND sender_type = '$admin_type'))
                                     ORDER BY created_at DESC LIMIT 1";
                  $last_msg_result = $conn->query($last_msg_query);
                  $last_msg = $last_msg_result->fetch_assoc();
                  
                  // Skip if no messages
                  if (!$last_msg) continue;
                  
                  // Check if unread
                  $unread_query = "SELECT COUNT(*) as count FROM messages 
                                   WHERE sender_id = $user_id AND sender_type = '$user_type' 
                                   AND receiver_id = $admin_id AND receiver_type = '$admin_type' AND is_read = 0";
                  $unread_result = $conn->query($unread_query);
                  $unread_count = $unread_result->fetch_assoc()['count'];
                  $unread_class = $unread_count > 0 ? 'unread' : '';
                  
                  // Format time
                  $time_diff = time() - strtotime($last_msg['created_at']);
                  if ($time_diff < 3600) {
                      $time_str = floor($time_diff / 60) . ' min ago';
                  } elseif ($time_diff < 86400) {
                      $time_str = date('g:i A', strtotime($last_msg['created_at']));
                  } else {
                      $time_str = date('M j', strtotime($last_msg['created_at']));
                  }
                  
                  $preview = substr($last_msg['message'], 0, 50);
                  if (strlen($last_msg['message']) > 50) $preview .= '...';
          ?>
          <div class="conversation-item <?php echo $unread_class; ?>" 
               data-user-id="<?php echo $user_id; ?>" 
               data-user-type="<?php echo $user_type; ?>"
               data-user-name="<?php echo htmlspecialchars($user_name); ?>"
               data-search-text="<?php echo strtolower($user_name . ' ' . $user_type); ?>">
            <div class="d-flex">
              <img src="logo.png" alt="User" class="conversation-avatar">
              <div class="conversation-content">
                <div class="d-flex justify-content-between">
                  <h6 class="mb-0"><?php echo htmlspecialchars($user_name); ?></h6>
                  <small class="conversation-time"><?php echo $time_str; ?></small>
                </div>
                <p class="conversation-preview mb-0"><?php echo htmlspecialchars($preview); ?></p>
              </div>
            </div>
          </div>
          <?php
              }
          } else {
              echo '<div class="text-center p-4 text-muted">No conversations yet. Click + to start messaging!</div>';
          }
          ?>
        </div>
        
        <!-- Message Area -->
        <div class="message-area" id="messageArea">
          <div class="empty-message-state">
            <i class="bi bi-chat-square-text"></i>
            <h5>Select a conversation</h5>
            <p class="text-muted">Choose a chat from the list to start messaging</p>
          </div>
        </div>
      </div>
    </div>
  </div>
  
  <!-- New Message Button -->
  <button class="btn btn-primary new-message-btn" data-bs-toggle="modal" data-bs-target="#newMessageModal">
    <i class="bi bi-plus-lg fs-5"></i>
  </button>
</div>

<!-- New Message Modal -->
<div class="modal fade" id="newMessageModal" tabindex="-1" aria-labelledby="newMessageModalLabel" aria-hidden="true">
  <div class="modal-dialog">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title" id="newMessageModalLabel">New Message</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <form id="newMessageForm">
          <div class="mb-3">
            <label for="recipientType" class="form-label">Recipient Type</label>
            <select class="form-select" id="recipientType">
              <option value="">Select recipient type</option>
              <option value="student">Student</option>
              <option value="faculty">Faculty</option>
            </select>
          </div>
          <div class="mb-3">
            <label for="recipientSelect" class="form-label">Recipient</label>
            <select class="form-select" id="recipientSelect">
              <option value="">Select a recipient</option>
            </select>
          </div>
          <div class="mb-3">
            <label for="messageSubject" class="form-label">Subject</label>
            <input type="text" class="form-control" id="messageSubject" placeholder="Subject (optional)">
          </div>
          <div class="mb-3">
            <label for="messageContent" class="form-label">Message</label>
            <textarea class="form-control" id="messageContent" rows="5" placeholder="Type your message here..."></textarea>
          </div>
        </form>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
        <button type="button" class="btn btn-primary" id="sendNewMessage">Send Message</button>
      </div>
    </div>
  </div>
</div>

<!-- Scripts -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
  // Current active conversation
  let activeUserId = null;
  let activeUserType = null;
  let activeUserName = null;

  // Update last login time
  const lastLogin = localStorage.getItem('lastLogin') || new Date().toISOString();
  const options = { hour: '2-digit', minute: '2-digit' };
  const formattedDate = new Date(lastLogin).toLocaleTimeString('en-US', options);
  document.getElementById('lastLogin').textContent = `Today, ${formattedDate}`;

  // Handle conversation item clicks
  document.querySelectorAll('.conversation-item').forEach(item => {
    item.addEventListener('click', function() {
      document.querySelectorAll('.conversation-item').forEach(i => i.classList.remove('active'));
      this.classList.add('active');
      this.classList.remove('unread');
      
      activeUserId = this.getAttribute('data-user-id');
      activeUserType = this.getAttribute('data-user-type');
      activeUserName = this.getAttribute('data-user-name');
      
      loadConversation(activeUserId, activeUserType, activeUserName);
    });
  });

  // Load conversation messages
  function loadConversation(userId, userType, userName) {
    fetch('admin_message.php', {
      method: 'POST',
      headers: {'Content-Type': 'application/x-www-form-urlencoded'},
      body: `action=get_messages&user_id=${userId}&user_type=${userType}`
    })
    .then(res => res.json())
    .then(data => {
      if (data.success) {
        displayMessages(data.messages, userName, userType);
      }
    });
  }

  // Display messages in chat area
  function displayMessages(messages, userName, userType) {
    const messageArea = document.getElementById('messageArea');
    let messagesHTML = '';
    
    messages.forEach(msg => {
      const isSent = (msg.sender_type === 'admin');
      const time = new Date(msg.created_at).toLocaleTimeString('en-US', {hour: '2-digit', minute: '2-digit'});
      messagesHTML += `
        <div class="message-bubble ${isSent ? 'sent' : 'received'}">
          ${msg.message}
          <div class="message-time">${time}</div>
        </div>
      `;
    });
    
    messageArea.innerHTML = `
      <div class="message-header">
        <div class="d-flex align-items-center">
          <img src="logo.png" alt="User" class="rounded-circle me-2" width="40" height="40">
          <div>
            <h6 class="mb-0">${userName}</h6>
            <small class="text-muted">${userType.charAt(0).toUpperCase() + userType.slice(1)}</small>
          </div>
        </div>
      </div>
      <div class="message-body" id="messageBody">${messagesHTML}</div>
      <div class="message-footer">
        <div class="input-group">
          <input type="text" class="form-control" id="messageInput" placeholder="Type your message...">
          <button class="btn btn-primary" id="sendButton" type="button"><i class="bi bi-send"></i></button>
        </div>
      </div>
    `;
    
    document.getElementById('messageBody').scrollTop = document.getElementById('messageBody').scrollHeight;
    document.getElementById('sendButton').addEventListener('click', sendMessage);
    document.getElementById('messageInput').addEventListener('keypress', e => {
      if (e.key === 'Enter') sendMessage();
    });
  }

  // Send message
  function sendMessage() {
    const input = document.getElementById('messageInput');
    const message = input.value.trim();
    
    if (!message || !activeUserId) return;
    
    fetch('admin_message.php', {
      method: 'POST',
      headers: {'Content-Type': 'application/x-www-form-urlencoded'},
      body: `action=send_message&receiver_id=${activeUserId}&receiver_type=${activeUserType}&message=${encodeURIComponent(message)}`
    })
    .then(res => res.json())
    .then(data => {
      if (data.success) {
        input.value = '';
        loadConversation(activeUserId, activeUserType, activeUserName);
      }
    });
  }

  // Load users when recipient type changes
  document.getElementById('recipientType').addEventListener('change', function() {
    const userType = this.value;
    const select = document.getElementById('recipientSelect');
    
    if (!userType) {
      select.innerHTML = '<option value="">Select a recipient</option>';
      return;
    }
    
    select.innerHTML = '<option value="">Loading...</option>';
    console.log('Loading users for type:', userType);
    
    fetch('admin_message.php', {
      method: 'POST',
      headers: {'Content-Type': 'application/x-www-form-urlencoded'},
      body: `action=get_users&user_type=${userType}`
    })
    .then(res => res.json())
    .then(data => {
      console.log('Users loaded:', data);
      if (data.success && data.users.length > 0) {
        select.innerHTML = '<option value="">Select a recipient</option>';
        data.users.forEach(user => {
          select.innerHTML += `<option value="${user.id}">${user.name}</option>`;
        });
      } else {
        select.innerHTML = '<option value="">No users found</option>';
      }
    })
    .catch(err => {
      console.error('Error loading users:', err);
      select.innerHTML = '<option value="">Error loading users</option>';
    });
  });

  // Send new message
  document.getElementById('sendNewMessage').addEventListener('click', function() {
    const receiverId = document.getElementById('recipientSelect').value;
    const receiverType = document.getElementById('recipientType').value;
    const subject = document.getElementById('messageSubject').value;
    const message = document.getElementById('messageContent').value;
    
    if (!receiverId || !message) {
      alert('Please select a recipient and enter a message');
      return;
    }
    
    fetch('admin_message.php', {
      method: 'POST',
      headers: {'Content-Type': 'application/x-www-form-urlencoded'},
      body: `action=send_message&receiver_id=${receiverId}&receiver_type=${receiverType}&subject=${encodeURIComponent(subject)}&message=${encodeURIComponent(message)}`
    })
    .then(res => res.json())
    .then(data => {
      if (data.success) {
        alert('Message sent successfully!');
        bootstrap.Modal.getInstance(document.getElementById('newMessageModal')).hide();
        document.getElementById('newMessageForm').reset();
        location.reload();
      }
    });
  });

  // Search functionality
  document.getElementById('searchToggleButton').addEventListener('click', function() {
    const container = document.getElementById('searchContainer');
    container.style.display = container.style.display === 'block' ? 'none' : 'block';
    if (container.style.display === 'block') document.getElementById('searchInput').focus();
  });

  document.getElementById('searchInput').addEventListener('input', function() {
    const term = this.value.toLowerCase();
    document.querySelectorAll('.conversation-item').forEach(item => {
      const text = item.getAttribute('data-search-text');
      item.style.display = text.includes(term) ? '' : 'none';
    });
  });

  document.getElementById('clearSearchButton').addEventListener('click', function() {
    document.getElementById('searchInput').value = '';
    document.querySelectorAll('.conversation-item').forEach(item => item.style.display = '');
  });
</script>
</body>
</html>
