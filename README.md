# StudentSathi – Institute Management Portal

A web portal for institutes with three role-based dashboards (Admin, Faculty, Student),
built with **HTML, CSS, JavaScript, Bootstrap 5, PHP and MySQL**.

Originally built in 2025; this is the 2026 upgrade of the same project on the same stack.

## What each role can do

| Role | Pages | Abilities |
|---|---|---|
| **Admin** | Dashboard, Institutes, Courses, Students, Faculty, Course Allocation, Analytics, Messages, Activity Log, Settings | Manage all records, allocate faculty and students to courses, post announcements, download a backup, review the activity log |
| **Faculty** | Dashboard, Attendance, Assignments, My Students | Mark attendance, create assignments and grade submissions, see each student's record, **only for courses allocated to them** |
| **Student** | Dashboard, My Attendance, Assignments & Grades | See own attendance (with "classes needed to reach 75%"), submit assignments, see marks and remarks, **only their own data** |

## How to run (XAMPP)

1. Copy this `studentsathi` folder into `C:\xampp\htdocs\`.
2. Start **Apache** and **MySQL** in the XAMPP Control Panel.
3. Create the database and demo data (run inside the folder):
   ```
   C:\xampp\php\php.exe database\setup.php
   ```
4. Open `http://localhost/studentsathi/home.html` and click Login.
5. Demo sign-in details for one admin, one faculty member and one student are written to
   `database/demo_logins.txt` (random passwords, created by the setup script).

The demo data is fictional: 2 institutes, 6 courses, 3 faculty, 24 students, six weeks of attendance and 14 assignments.

## Project structure

```
includes/config.php    database and app settings
includes/auth.php      session, role checks, permission map, CSRF, escaping, activity log
includes/layout.php    shared sidebar/top bar built from the signed-in role
database/schema.sql    13 tables with foreign keys and unique keys
database/setup.php     creates the database and demo data
login.php, register.php, logout.php, account.php
admin_*.php            admin panel
faculty_*.php          faculty portal
student_*.php          student portal
assets/                shared CSS and the CSRF helper script
```

## Security and access control

| Risk | How it is handled |
|---|---|
| Opening a page without signing in | `require_role()` at the top of every page redirects to login |
| A student opening admin or faculty pages | Role check returns **403** and the attempt is written to the activity log |
| Faculty touching another faculty member's course | Ownership check (`faculty_course()`) on every read and write |
| SQL injection | Prepared statements with bound parameters |
| Cross-site scripting | All output escaped with `e()` |
| Cross-site request forgery | CSRF token required on every POST and on delete links |
| Weak password storage | bcrypt (`password_hash`), MD5 removed; new accounts get a random one-time password that must be changed at first sign-in |
| Password guessing | Lock-out after 5 failed attempts in 15 minutes |
| Session theft | HttpOnly + SameSite cookie, new session id at login, 30-minute idle timeout |
| Leaking data in backups | Backup is admin-only, streamed as a download, and leaves out password hashes |

## What changed from the 2025 version

| 2025 | 2026 |
|---|---|
| Only the admin dashboard checked for a login; other admin pages were open | Every page is behind a role check |
| Faculty and Student dashboards were static HTML mock-ups | Working portals backed by the database |
| Login mixed MD5 and bcrypt and redirected to pages that did not exist | bcrypt only, lock-out, redirects to the real dashboard for each role |
| Registration form did not save anything | Working student registration with validation, inside a transaction |
| Deletes through plain links, no CSRF protection | CSRF tokens everywhere |
| Fixed default password `faculty123` for every new faculty member | Random one-time password, forced change at first sign-in |
| Duplicate tables (`student`/`students`, `institute`/`institutes`) | One clean schema with foreign keys |
| No record of who did what | Activity log page for the admin |

## Tests run (December 2026)

- All 22 pages load for the correct role with no PHP warnings.
- Signed-out requests redirect to login; wrong-role requests return 403.
- Faculty cannot open or post to a course that is not theirs (403); students cannot open an assignment outside their courses (403).
- POST requests and delete links without a CSRF token are rejected (419).
- Attendance save ignores students who are not enrolled and unknown status values.
- Marks above the maximum are rejected; graded submissions cannot be edited by the student.
- A `<script>` tag typed into an assignment title is displayed as text, not run.
- Sixth wrong password in a row triggers the lock-out message.

## Added in the second pass (December 2026)

- **Adaptive on every screen size.** Below 992px the sidebar becomes a slide-in menu opened from a menu button; wide tables scroll inside their card; very large screens centre the content. Rules live in `assets/css/responsive.css` and `assets/js/nav.js` and apply to all admin, faculty and student pages. Checked at 360, 768, 1024, 1366 and 1920px with no cut-off content.
- **Early-warning list (Faculty dashboard).** Flags a student when attendance is below 75%, the average score is below 50%, or two or more assignments were missed, and shows the reasons.
- **Printable report card (Student).** `student_report.php` builds a progress report with attendance, marks, grade letters and a remark; "Print / Save as PDF" uses print styles that hide the menu.
- **Admin dashboard uses real figures.** The growth chart and the sign-ins card previously showed hard-coded sample numbers; they now read from the database.
