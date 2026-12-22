<?php
/**
 * One-time setup. Run from a terminal, inside the project folder:
 *
 *     C:\xampp\php\php.exe database\setup.php
 *
 * Creates the database, loads schema.sql and fills it with demo data
 * (fictional institutes, courses, faculty, students, attendance and marks).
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

mt_srand(2025);                       // same demo data every time the script runs
$logins = [];

function new_user(string $name, string $email, string $role, bool $demo = false): int
{
    global $conn, $logins;
    $password = rtrim(strtr(base64_encode(random_bytes(9)), '+/', 'xy'), '=');
    q('INSERT INTO users (full_name, email, password, role) VALUES (?, ?, ?, ?)',
      [$name, $email, password_hash($password, PASSWORD_DEFAULT), $role]);
    if ($demo) {
        $logins[] = sprintf("%-8s %-28s %s", ucfirst($role), $email, $password);
    }
    return $conn->insert_id;
}

echo "Adding institutes and courses...\n";
$institutes = [
    ['Sardar Patel Institute of Technology', 'Andheri West, Mumbai', '022-5550-0101'],
    ['Narmada College of Science and Commerce', 'Bharuch, Gujarat', '02642-555-0102'],
];
$instituteIds = [];
foreach ($institutes as $i) {
    q('INSERT INTO institutes (name, address, contact) VALUES (?, ?, ?)', $i);
    $instituteIds[] = $conn->insert_id;
}

$courses = [
    [0, 'Web Programming', 'HTML, CSS, JavaScript, PHP and MySQL fundamentals.'],
    [0, 'Database Management Systems', 'Relational model, SQL, normalisation and transactions.'],
    [0, 'Data Structures', 'Arrays, linked lists, trees, graphs and algorithm analysis.'],
    [0, 'Computer Networks', 'OSI model, TCP/IP, routing and network security basics.'],
    [1, 'Business Statistics', 'Descriptive statistics, probability and hypothesis testing.'],
    [1, 'Financial Accounting', 'Journal, ledger, trial balance and final accounts.'],
];
$courseIds = [];
foreach ($courses as [$inst, $name, $desc]) {
    q('INSERT INTO courses (institute_id, course_name, description) VALUES (?, ?, ?)', [$instituteIds[$inst], $name, $desc]);
    $courseIds[] = $conn->insert_id;
}

echo "Adding accounts...\n";
new_user('System Admin', 'admin@studentsathi.test', 'admin', true);

$facultyList = [
    ['Dr. Meera Iyer',     'meera.iyer@studentsathi.test',  0, 'Information Technology', 'Associate Professor', [0, 1]],
    ['Prof. Arjun Desai',  'arjun.desai@studentsathi.test', 0, 'Computer Engineering',   'Assistant Professor', [2, 3]],
    ['Dr. Kavita Rao',     'kavita.rao@studentsathi.test',  1, 'Commerce',               'Professor',           [4, 5]],
];
$facultyIds = [];
$courseFaculty = [];
foreach ($facultyList as $n => [$name, $email, $inst, $dept, $desig, $teaches]) {
    $uid = new_user($name, $email, 'faculty', $n === 0);
    q('INSERT INTO faculty (user_id, name, contact, institute_id, department, designation) VALUES (?, ?, ?, ?, ?, ?)',
      [$uid, $name, '98200' . sprintf('%05d', 100 + $n), $instituteIds[$inst], $dept, $desig]);
    $fid = $conn->insert_id;
    $facultyIds[] = $fid;
    foreach ($teaches as $c) {
        q('INSERT INTO faculty_courses (faculty_id, course_id) VALUES (?, ?)', [$fid, $courseIds[$c]]);
        $courseFaculty[$c] = $fid;
    }
}

$names = ['Aarav Mehta', 'Diya Sharma', 'Kabir Nair', 'Ananya Joshi', 'Rohan Kulkarni', 'Ishita Verma', 'Vivaan Reddy',
          'Saanvi Patil', 'Aditya Menon', 'Tanvi Shetty', 'Yash Chauhan', 'Riya Bhatt', 'Dev Malhotra', 'Pooja Pillai',
          'Nikhil Gokhale', 'Sneha Trivedi', 'Harsh Saxena', 'Mitali Banerjee', 'Kunal Thakur', 'Neha Fernandes',
          'Parth Solanki', 'Aisha Khan', 'Manav Kapoor', 'Shruti Dubey'];
$studentIds = [];
$enrolled = [];                        // course index => [student ids]
foreach ($names as $n => $name) {
    $inst = $n < 16 ? 0 : 1;           // 16 students at the first institute, 8 at the second
    $email = strtolower(str_replace(' ', '.', $name)) . '@studentsathi.test';
    $uid = new_user($name, $email, 'student', $n === 0);
    $pool = $inst === 0 ? [0, 1, 2, 3] : [4, 5];
    q('INSERT INTO student (user_id, full_name, email, phone, enrollment_no, course, institute_id, created_at)
       VALUES (?, ?, ?, ?, ?, ?, ?, NOW() - INTERVAL ? DAY)',
      [$uid, $name, $email, '98190' . sprintf('%05d', 200 + $n), sprintf('SS%d%03d', 2025, $n + 1),
       $courses[$pool[0]][1], $instituteIds[$inst], mt_rand(1, 120)]);
    $sid = $conn->insert_id;
    $studentIds[] = $sid;

    // Institute 1 students take three of four courses; institute 2 students take both.
    $take = $inst === 0 ? array_values(array_diff($pool, [$pool[$n % 4]])) : $pool;
    if ($n === 0) {
        $take = [0, 1, 2];             // the demo student is in both of the demo faculty member's courses
    }
    foreach ($take as $c) {
        q('INSERT INTO student_courses (student_id, course_id) VALUES (?, ?)', [$sid, $courseIds[$c]]);
        $enrolled[$c][] = $sid;
    }
}

echo "Adding attendance, assignments and marks...\n";
// Each student gets a personal attendance rate so the reports show a realistic spread.
$rate = [];
foreach ($studentIds as $sid) {
    $rate[$sid] = mt_rand(58, 98);
}
$att = $conn->prepare('INSERT INTO attendance (student_id, course_id, date, status, marked_by) VALUES (?, ?, ?, ?, ?)');
for ($d = 42; $d >= 1; $d--) {
    $ts = strtotime("-$d days");
    $weekday = (int) date('N', $ts);
    if ($weekday > 5) {
        continue;                      // no classes on weekends
    }
    $date = date('Y-m-d', $ts);
    foreach ($courseIds as $c => $courseId) {
        if (($weekday + $c) % 2 === 0) {
            continue;                  // each course meets on alternate days
        }
        foreach ($enrolled[$c] ?? [] as $sid) {
            $roll = mt_rand(1, 100);
            $status = $roll <= $rate[$sid] ? 'Present' : ($roll <= $rate[$sid] + 6 ? 'Late' : 'Absent');
            $fid = $courseFaculty[$c];
            $att->bind_param('iissi', $sid, $courseId, $date, $status, $fid);
            $att->execute();
        }
    }
}

$titles = [
    0 => [['Build a responsive profile page', 20], ['Form validation with JavaScript', 10], ['PHP login with sessions', 20]],
    1 => [['ER diagram for a library system', 10], ['SQL joins practice set', 20], ['Normalise a table to 3NF', 10]],
    2 => [['Implement a linked list', 10], ['Binary search tree operations', 20]],
    3 => [['Subnetting worksheet', 10], ['Packet capture report', 20]],
    4 => [['Measures of central tendency', 10], ['Probability problem set', 20]],
    5 => [['Journal entries exercise', 10], ['Prepare a trial balance', 20]],
];
$remarks = ['Good work.', 'Well structured answer.', 'Needs more detail in the explanation.', 'Correct approach, minor errors.',
            'Excellent.', 'Please revise the basics and resubmit next time.'];
foreach ($titles as $c => $list) {
    foreach ($list as $k => [$title, $max]) {
        // Older assignments are past due and graded; the last one in each course is still open.
        $isLast = $k === count($list) - 1;
        $due = $isLast ? date('Y-m-d', strtotime('+' . (5 + $c) . ' days')) : date('Y-m-d', strtotime('-' . (30 - $k * 12) . ' days'));
        q('INSERT INTO assignments (course_id, title, description, due_date, max_marks, created_by) VALUES (?, ?, ?, ?, ?, ?)',
          [$courseIds[$c], $title, "Complete the task \"$title\" and submit your answer before the due date.", $due, $max, $courseFaculty[$c]]);
        $aid = $conn->insert_id;

        foreach ($enrolled[$c] ?? [] as $sid) {
            $submits = mt_rand(1, 100) <= ($isLast ? 45 : 88);
            if (!$submits) {
                continue;
            }
            $graded = !$isLast;
            $marks = $graded ? (int) round($max * mt_rand(45, 100) / 100) : null;
            q('INSERT INTO submissions (assignment_id, student_id, answer_text, submission_date, marks, remarks, graded_by, graded_at)
               VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
              [$aid, $sid, 'Demo submission text for "' . $title . '".',
               date('Y-m-d H:i:s', strtotime($due . ' -' . mt_rand(0, 3) . ' days 18:00')),
               $marks, $graded ? $remarks[mt_rand(0, 5)] : null, $graded ? $courseFaculty[$c] : null,
               $graded ? date('Y-m-d H:i:s', strtotime($due . ' +2 days')) : null]);
        }
    }
}

// A welcome announcement for everyone
foreach ($studentIds as $sid) {
    q('INSERT INTO messages (sender_id, sender_type, receiver_id, receiver_type, subject, message)
       VALUES (1, "admin", ?, "student", "Welcome to StudentSathi", "Check your attendance and assignment deadlines from your dashboard.")', [$sid]);
}
foreach ($facultyIds as $fid) {
    q('INSERT INTO messages (sender_id, sender_type, receiver_id, receiver_type, subject, message)
       VALUES (1, "admin", ?, "faculty", "Attendance reminder", "Please mark attendance on the same day as the lecture.")', [$fid]);
}

file_put_contents(__DIR__ . '/demo_logins.txt',
    "StudentSathi demo accounts (http://localhost/studentsathi/login.php)\r\n\r\n" .
    sprintf("%-8s %-28s %s", 'Role', 'Email', 'Password') . "\r\n" . implode("\r\n", $logins) . "\r\n");

echo "\nDone. " . count($studentIds) . " students, " . count($facultyIds) . " faculty, " . count($courseIds) . " courses.\n";
echo "Demo sign-in details were saved to database/demo_logins.txt\n";
