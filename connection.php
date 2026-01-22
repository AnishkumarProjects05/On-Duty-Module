<?php
$host = "localhost";
$user = "root";
$pass = "";
$db = "college_db";
$port = "3307";

$con = new mysqli($host, $user, $pass, $db, $port);
if ($con->connect_error) {
    die("Connection failed: " . $con->connect_error);
}
?>