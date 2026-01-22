<?php
// update_password_tool.php
require_once __DIR__ . '/includes/session_manager.php';
include("connection.php");

if (php_sapi_name() !== 'cli' && !isset($_GET['run'])) {
    echo "<h2>Password Update Tool</h2>";
    echo "<p>Use this to update a user's password to MD5 (e.g. their DOB) for the new login system.</p>";
    echo "<form method='POST'>";
    echo "Role: <select name='role'>
            <option value='students'>Student</option>
            <option value='mentors'>Mentor</option>
            <option value='hods'>HOD</option>
            <option value='principals'>Principal</option>
          </select><br><br>";
    echo "Register No: <input type='text' name='reg_no' required><br><br>";
    echo "New Password (DOB): <input type='text' name='password' required><br><br>";
    echo "<input type='submit' value='Update Password'>";
    echo "</form>";
}

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $table = $_POST['role'];
    $reg_no = $_POST['reg_no'];
    $raw_pass = $_POST['password'];

    // Hash with MD5 as per new requirement
    $new_hash = md5($raw_pass);

    // Default column is 'password' but check if 'register_no' varies
    $stmt = $con->prepare("UPDATE $table SET password = ? WHERE register_no = ?");
    if ($stmt) {
        $stmt->bind_param("ss", $new_hash, $reg_no);
        if ($stmt->execute()) {
            if ($stmt->affected_rows > 0) {
                echo "<h3 style='color:green'>Success! Password for $reg_no in table '$table' updated to MD5 hash.</h3>";
                echo "<p>Hash: $new_hash</p>";
            } else {
                echo "<h3 style='color:orange'>No rows updated. Check if Register No exists in table '$table'.</h3>";
            }
        } else {
            echo "<h3 style='color:red'>Error updating: " . $stmt->error . "</h3>";
        }
        $stmt->close();
    } else {
        echo "Error preparing statement: " . $con->error;
    }
}
?>