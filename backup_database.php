<?php
require_once __DIR__ . '/includes/auth.php';
require_role('admin');
require_permission('backup.download');
log_activity('Downloaded a database backup');

// Set headers for CSV download
$filename = "sms_backup_" . date('Y-m-d_H-i-s') . ".csv";
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename=' . $filename);

// Create output stream
$output = fopen('php://output', 'w');

// Add BOM for UTF-8 (helps with Excel)
fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));

// Get all tables in the database
$tables_query = "SHOW TABLES";
$tables_result = $conn->query($tables_query);

if ($tables_result) {
    while ($table_row = $tables_result->fetch_array()) {
        $table_name = $table_row[0];
        
        // Add table name as header
        fputcsv($output, ["=== TABLE: $table_name ==="]);
        fputcsv($output, []); // Empty line
        
        // Get table data
        // Password hashes and security tables are never exported.
        if (in_array($table_name, ['login_attempts'], true)) {
            continue;
        }
        $data_query = $table_name === 'users'
            ? "SELECT user_id, full_name, email, role, last_login, created_at FROM users"
            : "SELECT * FROM `$table_name`";
        $data_result = $conn->query($data_query);
        
        if ($data_result && $data_result->num_rows > 0) {
            // Get column names
            $fields = $data_result->fetch_fields();
            $headers = [];
            foreach ($fields as $field) {
                $headers[] = $field->name;
            }
            
            // Write column headers
            fputcsv($output, $headers);
            
            // Write data rows
            while ($row = $data_result->fetch_assoc()) {
                fputcsv($output, $row);
            }
        } else {
            fputcsv($output, ["No data in this table"]);
        }
        
        // Add empty lines between tables
        fputcsv($output, []);
        fputcsv($output, []);
    }
}

// Add backup info at the end
fputcsv($output, []);
fputcsv($output, ["=== BACKUP INFORMATION ==="]);
fputcsv($output, ["Backup Date", date('Y-m-d H:i:s')]);
fputcsv($output, ["Database", DB_NAME]);
fputcsv($output, ["Backed up by", "Admin ID: " . current_user_id()]);

fclose($output);
$conn->close();
exit();
?>
