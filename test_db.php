<?php
$host = "127.0.0.1";
$user = "root";
$pass = "";
$db = "college_db";
$port = 3307;

echo "Attempting connection to $host:$port...\n";

$con = new mysqli($host, $user, $pass, $db, $port);

if ($con->connect_error) {
    echo "Connection failed: " . $con->connect_error . "\n";
} else {
    echo "Connection successful!\n";
    $con->close();
}
?>