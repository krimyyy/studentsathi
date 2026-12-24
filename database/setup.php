<?php
/**
 * One-time setup. Run from a terminal, inside the project folder:
 *
 *     C:\xampp\php\php.exe database\setup.php
 *
 * Creates the database, loads schema.sql and fills it with demo data
 * (fictional institutes, courses, faculty, students, attendance, marks,
 * messages, notifications and an activity history).
 * Three demo accounts are created with random passwords, saved to
 * database/demo_logins.txt. Keep that file private.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Run this script from the command line.');
}

require_once __DIR__ . '/../includes/config.php';
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

$root = new mysqli(DB_HOST, DB_USER, DB_PASS);
$root->query('CREATE DATABASE IF NOT EXISTS `' . DB_NAME . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
$root->close();

require_once __DIR__ . '/../includes/auth.php';

echo "Loading schema...\n";
$conn->multi_query(file_get_contents(__DIR__ . '/schema.sql'));
while ($conn->more_results()) {
    $conn->next_result();
}

mt_srand(2026);                       // same demo data every time the script runs
$logins = [];
$userOf = ['student' => [], 'faculty' => []];   // student_id / faculty_id => user_id

function new_user(string $name, string $email, string $role, bool $demo = false, int $daysAgo = 0): int
{
    global $conn, $logins;
    $password = rtrim(strtr(base64_encode(random_bytes(9)), '+/', 'xy'), '=');
    q('INSERT INTO users (full_name, email, password, role, created_at) VALUES (?, ?, ?, ?, NOW() - INTERVAL ? DAY)',
      [$name, $email, password_hash($password, PASSWORD_DEFAULT), $role, $daysAgo]);
    if ($demo) {
        $logins[] = sprintf("%-8s %-30s %s", ucfirst($role), $email, $password);
    }
    return $conn->insert_id;
}

$conn->begin_transaction();

echo "Adding institutes and courses...\n";
$institutes = [
    ['Sardar Patel Institute of Technology', 'Andheri West, Mumbai', '022-5550-0101'],
    ['Narmada College of Science and Commerce', 'Bharuch, Gujarat', '02642-555-0102'],
    ['Sahyadri School of Design', 'Kothrud, Pune', '020-5550-0103'],
];
$instituteIds = [];
foreach ($institutes as $i) {
    q('INSERT INTO institutes (name, address, contact) VALUES (?, ?, ?)', $i);
    $instituteIds[] = $conn->insert_id;
}

// institute, name, code, description, days (1 = Monday), start, end, room
$courses = [
    [0, 'Web Programming',             'WP301', 'HTML, CSS, JavaScript, PHP and MySQL fundamentals.',            '1,3,5', '09:30', '10:30', 'Lab 2'],
    [0, 'Database Management Systems', 'DB302', 'Relational model, SQL, normalisation and transactions.',        '2,4,5', '11:00', '12:00', 'Room 204'],
    [0, 'Data Structures',             'DS201', 'Arrays, linked lists, trees, graphs and algorithm analysis.',   '1,2,4', '14:00', '15:00', 'Room 108'],
    [0, 'Computer Networks',           'CN303', 'OSI model, TCP/IP, routing and network security basics.',       '2,3,5', '12:15', '13:15', 'Room 210'],
    [1, 'Business Statistics',         'BS101', 'Descriptive statistics, probability and hypothesis testing.',   '1,3,5', '10:00', '11:00', 'Hall A'],
    [1, 'Financial Accounting',        'FA102', 'Journal, ledger, trial balance and final accounts.',            '2,4',   '10:00', '11:30', 'Hall B'],
    [1, 'Environmental Science',       'ES104', 'Ecosystems, pollution, resources and sustainability.',          '1,4',   '12:00', '13:00', 'Hall A'],
    [2, 'Typography and Layout',       'TL110', 'Type anatomy, grids, hierarchy and editorial layout.',          '1,3',   '09:00', '10:30', 'Studio 1'],
    [2, 'Interaction Design',          'IX210', 'User flows, wireframes, prototyping and usability testing.',    '2,4,5', '11:00', '12:00', 'Studio 2'],
];
$courseIds = [];
foreach ($courses as [$inst, $name, $code, $desc, $days, $start, $end, $room]) {
    q('INSERT INTO courses (institute_id, course_name, code, description, days, start_time, end_time, room) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
      [$instituteIds[$inst], $name, $code, $desc, $days, $start, $end, $room]);
    $courseIds[] = $conn->insert_id;
}

echo "Adding accounts...\n";
$adminId = new_user('System Admin', 'admin@studentsathi.test', 'admin', true, 200);

$facultyList = [
    ['Dr. Meera Iyer',     'meera.iyer@studentsathi.test',   0, 'Information Technology', 'Associate Professor', [0, 1, 2]],
    ['Prof. Arjun Desai',  'arjun.desai@studentsathi.test',  0, 'Computer Engineering',   'Assistant Professor', [3]],
    ['Dr. Kavita Rao',     'kavita.rao@studentsathi.test',   1, 'Commerce',               'Professor',           [4, 5]],
    ['Prof. Imran Sheikh', 'imran.sheikh@studentsathi.test', 1, 'Science',                'Assistant Professor', [6]],
    ['Ms. Rhea Kamat',     'rhea.kamat@studentsathi.test',   2, 'Communication Design',   'Lecturer',            [7, 8]],
];
$facultyIds = [];
$courseFaculty = [];
foreach ($facultyList as $n => [$name, $email, $inst, $dept, $desig, $teaches]) {
    $uid = new_user($name, $email, 'faculty', $n === 0, 150 - $n * 25);
    q('INSERT INTO faculty (user_id, name, contact, institute_id, department, designation) VALUES (?, ?, ?, ?, ?, ?)',
      [$uid, $name, '98200' . sprintf('%05d', 100 + $n), $instituteIds[$inst], $dept, $desig]);
    $fid = $conn->insert_id;
    $facultyIds[] = $fid;
    $userOf['faculty'][$fid] = $uid;
    foreach ($teaches as $c) {
        q('INSERT INTO faculty_courses (faculty_id, course_id) VALUES (?, ?)', [$fid, $courseIds[$c]]);
        $courseFaculty[$c] = $fid;
    }
}

$names = ['Aarav Mehta', 'Diya Sharma', 'Kabir Nair', 'Ananya Joshi', 'Rohan Kulkarni', 'Ishita Verma', 'Vivaan Reddy',
          'Saanvi Patil', 'Aditya Menon', 'Tanvi Shetty', 'Yash Chauhan', 'Riya Bhatt', 'Dev Malhotra', 'Pooja Pillai',
          'Nikhil Gokhale', 'Sneha Trivedi', 'Harsh Saxena', 'Mitali Banerjee', 'Kunal Thakur', 'Neha Fernandes',
          'Parth Solanki', 'Aisha Khan', 'Manav Kapoor', 'Shruti Dubey', 'Tejas Wagh', 'Zoya Merchant', 'Omkar Jadhav',
          'Lavanya Krishnan', 'Siddharth Rane', 'Fatima Ansari', 'Gaurav Tiwari', 'Hetal Parmar', 'Jay Bhanushali',
          'Keerthi Suresh', 'Rahul Dsouza', 'Nandini Hegde', 'Varun Chopra', 'Avni Doshi', 'Pranav Limaye',
          'Simran Gill', 'Chirag Vora', 'Mahi Sawant'];
$pools = [0 => [0, 1, 2, 3], 1 => [4, 5, 6], 2 => [7, 8]];
$studentIds = [];
$enrolled = [];                        // course index => [student ids]
$rate = [];                            // personal attendance rate
$skill = [];                           // personal score level
foreach ($names as $n => $name) {
    $inst = $n < 22 ? 0 : ($n < 34 ? 1 : 2);      // 22, 12 and 8 students
    $email = strtolower(str_replace(' ', '.', $name)) . '@studentsathi.test';
    $joined = $n === 0 ? 170 : mt_rand(3, 175);
    $uid = new_user($name, $email, 'student', $n === 0, $joined);
    $pool = $pools[$inst];
    q('INSERT INTO student (user_id, full_name, email, phone, enrollment_no, course, institute_id, created_at)
       VALUES (?, ?, ?, ?, ?, ?, ?, NOW() - INTERVAL ? DAY)',
      [$uid, $name, $email, '98190' . sprintf('%05d', 200 + $n), sprintf('SS%d%03d', 2026, $n + 1),
       $courses[$pool[$n % count($pool)]][1], $instituteIds[$inst], $joined]);
    $sid = $conn->insert_id;
    $studentIds[] = $sid;
    $userOf['student'][$sid] = $uid;

    // Institute 1 students take three of four courses; the others take every course of their institute.
    $take = $inst === 0 ? array_values(array_diff($pool, [$pool[$n % 4]])) : $pool;
    if ($n === 0) {
        $take = [0, 1, 2];             // the demo student is in all three of the demo faculty member's courses
    }
    foreach ($take as $c) {
        q('INSERT INTO student_courses (student_id, course_id) VALUES (?, ?)', [$sid, $courseIds[$c]]);
        $enrolled[$c][] = $sid;
    }

    // A realistic spread: most students are regular, a few are struggling.
    $rate[$sid]  = $n % 9 === 4 ? mt_rand(55, 68) : ($n % 5 === 2 ? mt_rand(70, 79) : mt_rand(82, 98));
    $skill[$sid] = $n % 9 === 4 ? mt_rand(38, 52) : ($n % 7 === 3 ? mt_rand(50, 64) : mt_rand(62, 96));
}
$rate[$studentIds[0]] = 84;            // the demo student: decent attendance, good marks
$skill[$studentIds[0]] = 81;

echo "Adding attendance...\n";
$att = $conn->prepare('INSERT INTO attendance (student_id, course_id, date, status, marked_by) VALUES (?, ?, ?, ?, ?)');
$lastClass = [];
for ($d = 70; $d >= 1; $d--) {
    $ts = strtotime("-$d days");
    $weekday = (int) date('N', $ts);
    $date = date('Y-m-d', $ts);
    $week = (int) floor($d / 7);
    $dip = in_array($week, [3, 6], true) ? 9 : 0;        // two weaker weeks so the trend line has a shape
    foreach ($courseIds as $c => $courseId) {
        if (!in_array((string) $weekday, explode(',', $courses[$c][4]), true)) {
            continue;                  // the course does not meet on this weekday
        }
        $lastClass[$c] = $date;
        foreach ($enrolled[$c] ?? [] as $sid) {
            $roll = mt_rand(1, 100);
            $r = $rate[$sid] - $dip;
            $status = $roll <= $r ? 'Present' : ($roll <= $r + 5 ? 'Late' : 'Absent');
            $fid = $courseFaculty[$c];
            $att->bind_param('iissi', $sid, $courseId, $date, $status, $fid);
            $att->execute();
        }
    }
}

echo "Adding assignments, submissions and marks...\n";
// title, max marks, due in days from today (negative = past)
$titles = [
    0 => [['Build a responsive profile page', 20, -48], ['Form validation with JavaScript', 10, -30], ['PHP login with sessions', 20, -12], ['CRUD module with prepared statements', 20, 3], ['Mini project proposal', 10, 12]],
    1 => [['ER diagram for a library system', 10, -44], ['SQL joins practice set', 20, -26], ['Normalise a table to 3NF', 10, -6], ['Transactions and locking worksheet', 20, 6]],
    2 => [['Implement a linked list', 10, -40], ['Stack and queue applications', 10, -22], ['Binary search tree operations', 20, -4], ['Graph traversal problems', 20, 9]],
    3 => [['Subnetting worksheet', 10, -35], ['Packet capture report', 20, -14], ['Routing table exercise', 10, 5]],
    4 => [['Measures of central tendency', 10, -38], ['Probability problem set', 20, -16], ['Hypothesis testing case', 20, 7]],
    5 => [['Journal entries exercise', 10, -33], ['Prepare a trial balance', 20, -10], ['Final accounts of a sole trader', 20, 10]],
    6 => [['Local ecosystem field note', 10, -28], ['Waste audit of your street', 20, 4]],
    7 => [['Type specimen poster', 20, -36], ['Three column magazine spread', 20, -9], ['Grid system study', 10, 8]],
    8 => [['User flow for a ticket booking app', 10, -31], ['Low fidelity wireframes', 20, -7], ['Usability test plan', 20, 11]],
];
$remarks = ['Good work.', 'Well structured answer.', 'Needs more detail in the explanation.', 'Correct approach, minor errors.',
            'Excellent.', 'Please revise the basics before the next one.', 'Clear and complete.', 'Good effort, check the edge cases.'];
$demoStudent = $studentIds[0];
foreach ($titles as $c => $list) {
    foreach ($list as $k => [$title, $max, $dueIn]) {
        $due = date('Y-m-d', strtotime(($dueIn >= 0 ? '+' : '') . $dueIn . ' days'));
        $open = $dueIn >= 0;
        $recent = !$open && $dueIn > -8;                  // closed last week: partly graded, the rest waits for the faculty
        q('INSERT INTO assignments (course_id, title, description, due_date, max_marks, created_by, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)',
          [$courseIds[$c], $title, "Complete the task \"$title\". Explain your approach in a few lines and attach your file if you have one.",
           $due, $max, $courseFaculty[$c], date('Y-m-d H:i:s', strtotime($due . ' -14 days 10:00'))]);
        $aid = $conn->insert_id;

        foreach ($enrolled[$c] ?? [] as $sid) {
            $chance = $open ? 35 : min(97, $rate[$sid] + 8);
            if ($sid === $demoStudent) {
                $chance = $open ? 0 : 100;                // the demo student has every open assignment still to do
            }
            if (mt_rand(1, 100) > $chance) {
                continue;
            }
            $graded = !$open && (!$recent || mt_rand(1, 100) <= 40);
            if ($sid === $demoStudent && $recent) {
                $graded = $c !== 2;
            }
            $percent = max(20, min(100, $skill[$sid] + mt_rand(-14, 14)));
            $marks = $graded ? (int) round($max * $percent / 100) : null;
            $when = $open ? date('Y-m-d H:i:s', strtotime('-' . mt_rand(0, 2) . ' days ' . mt_rand(9, 20) . ':' . mt_rand(10, 59)))
                          : date('Y-m-d H:i:s', strtotime($due . ' -' . mt_rand(0, 3) . ' days ' . mt_rand(9, 21) . ':' . mt_rand(10, 59)));
            q('INSERT INTO submissions (assignment_id, student_id, answer_text, submission_date, marks, remarks, graded_by, graded_at)
               VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
              [$aid, $sid, 'Demo submission for "' . $title . '". The approach and the result are described here.', $when,
               $marks, $graded ? $remarks[mt_rand(0, count($remarks) - 1)] : null, $graded ? $courseFaculty[$c] : null,
               $graded ? date('Y-m-d H:i:s', strtotime($due . ' +' . mt_rand(1, 3) . ' days 16:30')) : null]);

            if ($graded && $dueIn > -15) {
                q('INSERT INTO notifications (user_id, type, title, body, link, is_read, created_at) VALUES (?, "grade", ?, ?, ?, ?, ?)',
                  [$userOf['student'][$sid], 'Marks posted: ' . $title, "You scored $marks out of $max in {$courses[$c][1]}.",
                   'student_assignments.php?id=' . $aid, $sid === $demoStudent ? 0 : 1, date('Y-m-d H:i:s', strtotime($due . ' +2 days 16:30'))]);
            }
        }
        if ($open) {
            foreach ($enrolled[$c] ?? [] as $sid) {
                q('INSERT INTO notifications (user_id, type, title, body, link, created_at) VALUES (?, "assignment", ?, ?, ?, ?)',
                  [$userOf['student'][$sid], 'New assignment: ' . $title, $courses[$c][1] . ', due ' . date('d M', strtotime($due)) . '.',
                   'student_assignments.php?id=' . $aid, date('Y-m-d H:i:s', strtotime($due . ' -14 days 10:00'))]);
            }
        }
    }
}

// Low-attendance notices for students currently below the requirement.
$lowRows = rows('SELECT s.student_id, ROUND(100 * SUM(a.status <> "Absent") / COUNT(*)) AS p FROM student s
                 JOIN attendance a ON a.student_id = s.student_id GROUP BY s.student_id HAVING p < ' . LOW_ATTENDANCE_PERCENT);
foreach ($lowRows as $r) {
    q('INSERT INTO notifications (user_id, type, title, body, link, created_at) VALUES (?, "attendance", "Attendance below the requirement", ?, "student_attendance.php", NOW() - INTERVAL 2 DAY)',
      [$userOf['student'][(int) $r['student_id']], "Your overall attendance is {$r['p']}%. The requirement is " . LOW_ATTENDANCE_PERCENT . '%.']);
}

echo "Adding messages and activity history...\n";
$msg = 'INSERT INTO messages (sender_id, sender_type, receiver_id, receiver_type, subject, message, is_read, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)';
$t = fn(string $rel) => date('Y-m-d H:i:s', strtotime($rel));
foreach ($studentIds as $sid) {
    q($msg, [$adminId, 'admin', $sid, 'student', 'Welcome to StudentSathi', 'Check your attendance and assignment deadlines from your dashboard.', 1, $t('-20 days 09:00')]);
    q($msg, [$adminId, 'admin', $sid, 'student', 'Mid-term schedule', 'Mid-term tests start on the first Monday of next month. The timetable will be shared by your faculty.', 0, $t('-3 days 11:15')]);
}
foreach ($facultyIds as $fid) {
    q($msg, [$adminId, 'admin', $fid, 'faculty', 'Attendance reminder', 'Please mark attendance on the same day as the lecture.', 1, $t('-12 days 08:45')]);
    q($msg, [$adminId, 'admin', $fid, 'faculty', 'Grading deadline', 'Please finish grading last week\'s assignments by Friday.', 0, $t('-2 days 17:05')]);
}
q($msg, [$facultyIds[0], 'faculty', $adminId, 'admin', 'Re: Grading deadline', 'Noted. Two courses are done, Data Structures will be finished tomorrow.', 0, $t('-1 days 10:20')]);
q($msg, [$studentIds[0], 'student', $adminId, 'admin', 'Enrolment query', 'Can I add Computer Networks as a fourth course this term?', 1, $t('-6 days 14:30')]);
q($msg, [$adminId, 'admin', $studentIds[0], 'student', 'Re: Enrolment query', 'Yes. Speak to Prof. Desai first, then I will enrol you.', 1, $t('-6 days 16:10')]);
q($msg, [$studentIds[5], 'student', $adminId, 'admin', 'Wrong phone number', 'The phone number on my profile is an old one. Please update it.', 0, $t('-1 days 19:40')]);

q('INSERT INTO notifications (user_id, type, title, body, link, created_at) VALUES (?, "message", "New message from Dr. Meera Iyer", "Re: Grading deadline", "admin_message.php", NOW() - INTERVAL 1 DAY)', [$adminId]);
q('INSERT INTO notifications (user_id, type, title, body, link, created_at) VALUES (?, "message", "New message from Ishita Verma", "Wrong phone number", "admin_message.php", NOW() - INTERVAL 1 DAY)', [$adminId]);
foreach ($facultyIds as $fid) {
    q('INSERT INTO notifications (user_id, type, title, body, link, created_at) VALUES (?, "message", "Message from the admin office", "Grading deadline", "inbox.php", NOW() - INTERVAL 2 DAY)', [$userOf['faculty'][$fid]]);
    $waiting = (int) scalar('SELECT COUNT(*) FROM submissions s JOIN assignments g ON g.assignment_id = s.assignment_id
                             JOIN faculty_courses fc ON fc.course_id = g.course_id WHERE fc.faculty_id = ? AND s.marks IS NULL AND g.due_date < CURDATE()', [$fid]);
    if ($waiting) {
        q('INSERT INTO notifications (user_id, type, title, body, link, created_at) VALUES (?, "submission", ?, "Closed assignments with submissions that have no marks yet.", "faculty_assignments.php", NOW() - INTERVAL 1 DAY)',
          [$userOf['faculty'][$fid], "$waiting submissions are waiting for marks"]);
    }
}

// Activity history for the last two weeks so the audit timeline and the sign-in chart are not empty.
$log = $conn->prepare('INSERT INTO activity_log (activity, user_type, user_id, ip, timestamp) VALUES (?, ?, ?, ?, ?)');
// Entries are collected first and written in time order, so the newest entry also has the highest id.
$logLines = [];
$addLog = function (string $what, string $type, int $uid, string $when) use (&$logLines) {
    $logLines[] = [$when, $what, $type, $uid];
};
$studentUsers = array_values($userOf['student']);
$facultyUsers = array_values($userOf['faculty']);
for ($d = 14; $d >= 1; $d--) {
    $weekend = (int) date('N', strtotime("-$d days")) > 5;
    $count = $weekend ? mt_rand(2, 5) : mt_rand(9, 18);
    for ($i = 0; $i < $count; $i++) {
        $addLog('Signed in', 'Student', $studentUsers[mt_rand(0, count($studentUsers) - 1)], $t("-$d days " . mt_rand(8, 21) . ':' . mt_rand(10, 59)));
    }
    if (!$weekend) {
        foreach ($facultyUsers as $k => $fu) {
            $addLog('Signed in', 'Faculty', $fu, $t("-$d days 09:" . (10 + $k * 4)));
            $c = array_keys($courseFaculty, $facultyIds[$k])[0];
            $addLog("Marked attendance for {$courses[$c][1]} on " . date('Y-m-d', strtotime("-$d days")) . ' (' . count($enrolled[$c]) . ' students)', 'Faculty', $fu, $t("-$d days 1" . mt_rand(0, 5) . ':' . mt_rand(10, 59)));
        }
        $addLog('Signed in', 'Admin', $adminId, $t("-$d days 08:" . mt_rand(30, 59)));
    }
    if ($d % 4 === 0) {
        $addLog('Graded a submission for "' . $titles[0][2][0] . '"', 'Faculty', $facultyUsers[0], $t("-$d days 16:" . mt_rand(10, 59)));
        $addLog('Submitted "' . $titles[1][2][0] . '"', 'Student', $studentUsers[mt_rand(0, 20)], $t("-$d days 20:" . mt_rand(10, 59)));
    }
}
$addLog('Blocked: tried to open admin_mstudents.php', 'Student', $studentUsers[7], $t('-5 days 13:22'));
$addLog('Blocked: tried to open faculty_attendance.php', 'Student', $studentUsers[12], $t('-2 days 18:03'));
$addLog('Posted an announcement to 42 students: Mid-term schedule', 'Admin', $adminId, $t('-3 days 11:15'));
$addLog('Downloaded a database backup', 'Admin', $adminId, $t('-7 days 18:40'));
sort($logLines);
foreach ($logLines as [$when, $what, $type, $uid]) {
    $ip = '127.0.0.1';
    $log->bind_param('ssiss', $what, $type, $uid, $ip, $when);
    $log->execute();
}
$conn->query('UPDATE users u SET last_login = (SELECT MAX(l.timestamp) FROM activity_log l WHERE l.user_id = u.user_id AND l.activity = "Signed in")');

$conn->commit();

file_put_contents(__DIR__ . '/demo_logins.txt',
    "StudentSathi demo accounts (sign in at login.php)\r\n\r\n" .
    sprintf("%-8s %-30s %s", 'Role', 'Email', 'Password') . "\r\n" . implode("\r\n", $logins) . "\r\n");

echo "\nDone. " . count($studentIds) . " students, " . count($facultyIds) . " faculty, " . count($courseIds) . " courses, "
   . scalar('SELECT COUNT(*) FROM attendance') . " attendance marks, " . scalar('SELECT COUNT(*) FROM assignments') . " assignments.\n";
echo "Demo sign-in details were saved to database/demo_logins.txt\n";
