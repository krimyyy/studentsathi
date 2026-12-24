-- StudentSathi : database schema (2026, next-level version)
-- Loaded by database/setup.php, or import in phpMyAdmin into a database named studentsathi.
--
-- Changes from the 2025 schema:
--   * duplicate tables removed (student/students, institute/institutes, admin/users)
--   * every student now has a login account (student.user_id)
--   * attendance, assignments and submissions have unique keys and marks
--   * login_attempts and activity_log added for security auditing
--   * courses carry a short code and a weekly timetable (days, time, room)
--   * submissions can carry one attached file (stored under a random name)
--   * notifications table backs the notification centre

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS notifications, activity_log, login_attempts, messages, submissions, assignments, attendance,
                     student_courses, faculty_courses, student, faculty, courses, institutes, users;
SET FOREIGN_KEY_CHECKS = 1;

-- One row per person who can sign in. The role decides which portal they see.
CREATE TABLE users (
  user_id              INT AUTO_INCREMENT PRIMARY KEY,
  full_name            VARCHAR(100) NOT NULL DEFAULT '',
  email                VARCHAR(100) NOT NULL UNIQUE,
  password             VARCHAR(255) NOT NULL,                 -- bcrypt hash
  role                 ENUM('admin','faculty','student') NOT NULL,
  profile_image        VARCHAR(255) NULL,
  notification_prefs   TEXT NULL,
  system_settings      TEXT NULL,
  must_change_password TINYINT(1) NOT NULL DEFAULT 0,
  last_login           DATETIME NULL,
  created_at           DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE institutes (
  institute_id INT AUTO_INCREMENT PRIMARY KEY,
  name         VARCHAR(150) NOT NULL,
  address      VARCHAR(255) NULL,
  contact      VARCHAR(100) NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE courses (
  course_id    INT AUTO_INCREMENT PRIMARY KEY,
  institute_id INT NULL,
  course_name  VARCHAR(150) NOT NULL,
  code         VARCHAR(12) NULL,                 -- short code shown in tables, e.g. WP301
  description  TEXT NULL,
  days         VARCHAR(20) NULL,                 -- weekdays the class meets, 1 = Monday: "1,3,5"
  start_time   TIME NULL,
  end_time     TIME NULL,
  room         VARCHAR(30) NULL,
  CONSTRAINT fk_course_institute FOREIGN KEY (institute_id) REFERENCES institutes(institute_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE faculty (
  faculty_id   INT AUTO_INCREMENT PRIMARY KEY,
  user_id      INT NOT NULL UNIQUE,
  name         VARCHAR(255) NOT NULL DEFAULT '',
  contact      VARCHAR(20) NULL,
  institute_id INT NULL,
  department   VARCHAR(100) NULL,
  designation  VARCHAR(100) NULL,
  CONSTRAINT fk_faculty_user      FOREIGN KEY (user_id)      REFERENCES users(user_id)           ON DELETE CASCADE,
  CONSTRAINT fk_faculty_institute FOREIGN KEY (institute_id) REFERENCES institutes(institute_id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE student (
  student_id    INT AUTO_INCREMENT PRIMARY KEY,
  user_id       INT NULL UNIQUE,                 -- login account
  full_name     VARCHAR(100) NULL,
  email         VARCHAR(100) NULL,
  phone         VARCHAR(15) NULL,
  enrollment_no VARCHAR(30) NULL UNIQUE,
  course        VARCHAR(150) NULL,               -- main programme (text, as used by the admin pages)
  institute_id  INT NULL,
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_student_user      FOREIGN KEY (user_id)      REFERENCES users(user_id)           ON DELETE SET NULL,
  CONSTRAINT fk_student_institute FOREIGN KEY (institute_id) REFERENCES institutes(institute_id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Who teaches which course / who studies which course (many-to-many)
CREATE TABLE faculty_courses (
  faculty_course_id INT AUTO_INCREMENT PRIMARY KEY,
  faculty_id INT NOT NULL,
  course_id  INT NOT NULL,
  UNIQUE KEY uq_faculty_course (faculty_id, course_id),
  CONSTRAINT fk_fc_faculty FOREIGN KEY (faculty_id) REFERENCES faculty(faculty_id) ON DELETE CASCADE,
  CONSTRAINT fk_fc_course  FOREIGN KEY (course_id)  REFERENCES courses(course_id)  ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE student_courses (
  student_course_id INT AUTO_INCREMENT PRIMARY KEY,
  student_id INT NOT NULL,
  course_id  INT NOT NULL,
  UNIQUE KEY uq_student_course (student_id, course_id),
  CONSTRAINT fk_sc_student FOREIGN KEY (student_id) REFERENCES student(student_id) ON DELETE CASCADE,
  CONSTRAINT fk_sc_course  FOREIGN KEY (course_id)  REFERENCES courses(course_id)  ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Academic records
CREATE TABLE attendance (
  attendance_id INT AUTO_INCREMENT PRIMARY KEY,
  student_id INT NOT NULL,
  course_id  INT NOT NULL,
  date       DATE NOT NULL,
  status     ENUM('Present','Absent','Late') NOT NULL DEFAULT 'Present',
  marked_by  INT NULL,
  UNIQUE KEY uq_attendance (student_id, course_id, date),     -- one mark per student, course and day
  INDEX idx_att_course_date (course_id, date),
  CONSTRAINT fk_att_student FOREIGN KEY (student_id) REFERENCES student(student_id) ON DELETE CASCADE,
  CONSTRAINT fk_att_course  FOREIGN KEY (course_id)  REFERENCES courses(course_id)  ON DELETE CASCADE,
  CONSTRAINT fk_att_faculty FOREIGN KEY (marked_by)  REFERENCES faculty(faculty_id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE assignments (
  assignment_id INT AUTO_INCREMENT PRIMARY KEY,
  course_id   INT NOT NULL,
  title       VARCHAR(255) NOT NULL,
  description TEXT NULL,
  due_date    DATE NOT NULL,
  max_marks   SMALLINT NOT NULL DEFAULT 10,
  created_by  INT NULL,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_asg_course  FOREIGN KEY (course_id)  REFERENCES courses(course_id)  ON DELETE CASCADE,
  CONSTRAINT fk_asg_faculty FOREIGN KEY (created_by) REFERENCES faculty(faculty_id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE submissions (
  submission_id   INT AUTO_INCREMENT PRIMARY KEY,
  assignment_id   INT NOT NULL,
  student_id      INT NOT NULL,
  answer_text     TEXT NULL,
  file_path       VARCHAR(255) NULL,              -- random name inside uploads/submissions (never served directly)
  file_name       VARCHAR(255) NULL,              -- original name, shown to the user
  submission_date DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  marks           SMALLINT NULL,                  -- NULL until graded
  remarks         VARCHAR(500) NULL,
  graded_by       INT NULL,
  graded_at       DATETIME NULL,
  UNIQUE KEY uq_submission (assignment_id, student_id),
  CONSTRAINT fk_sub_assignment FOREIGN KEY (assignment_id) REFERENCES assignments(assignment_id) ON DELETE CASCADE,
  CONSTRAINT fk_sub_student    FOREIGN KEY (student_id)    REFERENCES student(student_id)        ON DELETE CASCADE,
  CONSTRAINT fk_sub_faculty    FOREIGN KEY (graded_by)     REFERENCES faculty(faculty_id)        ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Messages and announcements (an announcement is one message per recipient)
CREATE TABLE messages (
  message_id    INT AUTO_INCREMENT PRIMARY KEY,
  sender_id     INT NOT NULL,
  sender_type   ENUM('admin','student','faculty') NOT NULL,
  receiver_id   INT NOT NULL,
  receiver_type ENUM('admin','student','faculty') NOT NULL,
  subject       VARCHAR(255) NULL,
  message       TEXT NOT NULL,
  is_read       TINYINT(1) NOT NULL DEFAULT 0,
  created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_msg_receiver (receiver_type, receiver_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Notification centre: one row per person per event (new assignment, grade posted, low attendance, message)
CREATE TABLE notifications (
  notification_id INT AUTO_INCREMENT PRIMARY KEY,
  user_id    INT NOT NULL,
  type       ENUM('assignment','grade','attendance','message','submission','system') NOT NULL DEFAULT 'system',
  title      VARCHAR(160) NOT NULL,
  body       VARCHAR(400) NULL,
  link       VARCHAR(255) NULL,
  is_read    TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_notif_user (user_id, is_read, created_at),
  CONSTRAINT fk_notif_user FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Security
CREATE TABLE login_attempts (
  attempt_id   INT AUTO_INCREMENT PRIMARY KEY,
  ip           VARCHAR(45) NOT NULL,
  email        VARCHAR(100) NOT NULL,
  attempted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_attempts (ip, email, attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE activity_log (
  log_id    INT AUTO_INCREMENT PRIMARY KEY,
  activity  TEXT NULL,
  user_type ENUM('Student','Faculty','Admin') NULL,
  user_id   INT NULL,
  ip        VARCHAR(45) NOT NULL DEFAULT '',
  timestamp DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_log_time (timestamp),
  INDEX idx_log_type (user_type, timestamp)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
