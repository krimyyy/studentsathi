# StudentSathi: Institute Management Portal

A web portal for institutes with three role-based portals (Admin, Faculty, Student) behind one sign-in.
Built with **HTML, CSS, plain JavaScript, Bootstrap 5, PHP and MySQL**. No framework, no build step.

First built in 2025. This folder is the 2026 rebuild on the same stack: one design system for every page,
dark and light themes, and a set of features that go beyond plain forms and tables.

## What each role can do

| Role | Pages | What they do there |
|---|---|---|
| **Admin** | Dashboard, Analytics, Institutes, Courses, Students, Faculty, Course Allocation, Messages, Notifications, Activity Log, Settings | Manage every record, import students from CSV, allocate faculty and students to courses, post announcements, chat with faculty and students, watch the early-warning list, review the activity log, download a backup |
| **Faculty** | Dashboard, Attendance, Assignments, My Students, Messages, Notifications | Mark attendance, create assignments, grade submissions, see each student's record. **Only for courses allocated to them.** |
| **Student** | Dashboard, My Attendance, Assignments and Grades, Report Card, Messages, Notifications | See attendance and how many classes are needed to reach 75%, submit work with an attachment, read marks and remarks, print a report card. **Only their own data.** |

Everyone has a My Account page (profile photo, password change, own recent activity).

## Features worth opening first

1. **Command palette.** Press `Ctrl K` on any portal page. It searches pages, students, faculty, courses and assignments, limited to what the signed-in role may see.
2. **Keyboard attendance sheet.** Faculty mark a class with `P`, `L`, `A` and the arrow keys, with live counts and `Ctrl S` to save. Students who drop below 75% get a notification, at most once a week.
3. **Early-warning list.** Students are flagged per course from attendance, average score and missing submissions, with the reasons shown. Admin can export it as CSV.
4. **Analytics.** Attendance trend, grade spread, course comparison and submission rate, filtered by institute, course and period. Charts are hand-written SVG (`assets/js/charts.js`), no chart library.
5. **CSV import with a review step.** Upload a file, see which rows are valid and which are not (with the reason for each), then confirm. One-time passwords can be downloaded once.
6. **Grading in place.** Marks and remarks save in the background row by row; the class average and grade spread update without a reload.
7. **Notification centre.** Bell menu and a full page. New marks, new assignments, announcements, messages and blocked access attempts all land there.
8. **Messages.** Admin has a conversation view with background refresh; faculty and students have a thread with the admin office. Announcements can go to students, faculty or everyone, per institute.
9. **Student attendance heatmap and assignment calendar**, plus a printable report card with a print layout.
10. **Activity log** with search, filters by role, kind and date, a 14-day chart and CSV export.
11. **Dark and light themes**, collapsible sidebar, phone layout with a drawer menu and tables that turn into cards.

## How to run (XAMPP)

1. Copy this `studentsathi` folder into `C:\xampp\htdocs\`.
2. Start **Apache** and **MySQL** in the XAMPP Control Panel.
3. Create the database and the demo data (run inside the folder):
   ```
   C:\xampp\php\php.exe database\setup.php
   ```
   The script rebuilds every table in the `studentsathi` database, so only run it when you want a fresh start.
4. Open `http://localhost/studentsathi/home.html` and choose Sign in.
5. Sign-in details for one admin, one faculty member and one student are written to
   `database/demo_logins.txt`. The passwords are random and change every time the setup script runs.

Without Apache you can also use PHP's built-in server: `C:\xampp\php\php.exe -S 127.0.0.1:8080` inside the folder.
Database settings are in `includes/config.php` and can be overridden with the environment variables
`SS_DB_HOST`, `SS_DB_USER`, `SS_DB_PASS` and `SS_DB_NAME`.

The demo data is fictional: 3 institutes, 9 courses, 5 faculty, 42 students, about 3,200 attendance marks,
30 assignments with submissions and marks, announcements, messages and an activity history.

## Project structure

```
home.html                 landing page (static, with a preview built from the portal's own components)
login.php, register.php, logout.php, account.php
admin_*.php               admin portal
faculty_*.php             faculty portal
student_*.php             student portal
inbox.php                 faculty and student thread with the admin office
notifications.php         notification centre for every role
download.php              serves a submission attachment after an access check
admin_export.php          CSV exports (students, early warning, activity, import files)
backup_database.php       admin-only backup download

api/                      JSON endpoints used by the pages (search, notifications, students,
                          grade, messages, activity, analytics)
includes/config.php       database and app settings
includes/auth.php         session, role checks, permission map, CSRF, escaping, activity log, notifications
includes/layout.php       shared shell (sidebar, top bar) and the UI helpers every page uses
includes/data.php         shared queries (early warning, trends, grading)
assets/css/app.css        the design system: tokens, components, both themes, print styles
assets/js/app.js          theme, sidebar, command palette, toasts, tables, confirm dialog
assets/js/charts.js       SVG line, bar, stacked bar, donut and sparkline charts
assets/js/*.js            one small file per interactive page
database/schema.sql       14 tables with foreign keys and unique keys
database/setup.php        creates the database and the demo data
uploads/                  profile photos and submission attachments (scripts are blocked here)
```

## Database

14 tables: `users`, `institutes`, `courses`, `faculty`, `student`, `faculty_courses`, `student_courses`,
`attendance`, `assignments`, `submissions`, `messages`, `notifications`, `activity_log`, `login_attempts`.

Changes in this version:

| Table | Change |
|---|---|
| `notifications` | New. One row per notification per user, with a type, a link and a read flag. |
| `courses` | New columns `code`, `days`, `start_time`, `end_time`, `room` (the weekly timetable). |
| `submissions` | New columns `file_path`, `file_name` (optional attachment). |
| `activity_log` | New index for filtering by kind. |

`database/schema.sql` is the single source: `setup.php` loads it and then inserts the demo data.

## Security and access control

| Risk | How it is handled |
|---|---|
| Opening a page without signing in | `require_role()` at the top of every page redirects to sign-in. JSON endpoints answer 401. |
| A student opening admin or faculty pages or endpoints | Role check answers **403**, the attempt is written to the activity log and admins are notified |
| Faculty touching another faculty member's course | Ownership check (`faculty_course()`) on every read and write |
| A student opening another student's work or file | Queries are tied to the signed-in student; attachments are served only through `download.php` after an access check |
| SQL injection | Prepared statements with bound parameters everywhere |
| Cross-site scripting | Output escaped with `e()` in PHP and `SS.esc()` in JavaScript |
| Cross-site request forgery | CSRF token required on every POST, including the JSON endpoints and the backup |
| Weak password storage | bcrypt (`password_hash`). Accounts created by an admin get a random one-time password that must be changed at first sign-in. |
| Password guessing | Lock-out after 5 failed attempts in 15 minutes |
| Session theft | HttpOnly and SameSite cookie, new session id at sign-in, 30-minute idle timeout |
| Unsafe uploads | Extension allow-list, content type checked against the extension, 5 MB limit, random file names, scripts blocked in `uploads/` |
| Spreadsheet formula injection | Cells that start with `=`, `+`, `-` or `@` are neutralised in every CSV export |
| Leaking data in backups | Backup is admin-only, POST-only, streamed as a download and leaves out password hashes |

## Tests run (December 2026)

Run against a freshly seeded database on a local PHP server.

- Setup script works from an empty database. All PHP files pass `php -l`, all JavaScript files pass `node --check`.
- Every page and JSON endpoint returns 200 for its own role with no PHP warnings.
- Signed-out requests redirect to sign-in (401 for JSON). A student gets 403 on every admin and faculty page and endpoint, including with a valid CSRF token. Faculty get 403 on admin and student pages.
- Faculty cannot open, mark attendance for or grade a course that is not theirs (403). A student cannot open or submit to an assignment outside their courses (403) or download another student's file (404).
- POST without a token, or with a wrong token, is rejected (419).
- Create, edit and delete of students, faculty, courses and institutes; enrol and unenrol; assign faculty; CSV import with valid and invalid rows; announcements; messages both ways; settings; backup.
- Attendance save ignores students who are not enrolled. Marks above the maximum are rejected. A graded submission cannot be changed by the student. A PHP file, or PHP content renamed to `.txt` or `.png`, is refused as an upload.
- Registration, lock-out after five wrong passwords, password change, and the forced password change for admin-created accounts.
- Pages checked in a browser at 1440, 375 and 360 pixels wide with no horizontal overflow and no console errors. Light theme checked on the landing page, a dashboard, analytics and the report card.

## Known limits

- The portal has no email sending. Notifications and messages stay inside the portal, and a forgotten password is reset by the admin from the Students or Faculty page.
- Messages are between the admin office and one faculty member or student. There is no faculty-to-student chat.
- The landing page preview uses fixed sample data so it works without signing in. Every number inside the portal comes from the database.
