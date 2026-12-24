<?php
// Database and application settings, kept in one place.

define('DB_HOST', getenv('SS_DB_HOST') ?: 'localhost');
define('DB_USER', getenv('SS_DB_USER') ?: 'root');     // XAMPP default
define('DB_PASS', getenv('SS_DB_PASS') ?: '');         // XAMPP default (empty)
define('DB_NAME', getenv('SS_DB_NAME') ?: 'studentsathi');

define('APP_NAME', 'StudentSathi');
define('SESSION_TIMEOUT', 1800);        // sign out after 30 minutes without activity
define('MAX_LOGIN_ATTEMPTS', 5);
define('LOGIN_LOCK_MINUTES', 15);
define('LOW_ATTENDANCE_PERCENT', 75);   // students below this are flagged
define('APP_TIMEZONE', getenv('SS_TIMEZONE') ?: 'Asia/Kolkata');
define('MAX_UPLOAD_BYTES', 5 * 1024 * 1024);   // assignment attachments
define('ROWS_PER_PAGE', 10);

date_default_timezone_set(APP_TIMEZONE);
