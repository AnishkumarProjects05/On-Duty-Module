<?php
require_once 'connection.php';

header('Content-Type: application/json');

$sql = "SELECT year, department, section, name FROM mentors LIMIT 10";
$result = $con->query($sql);

$data = [];
if ($result) {
    while ($row = $result->fetch_assoc()) {
        $data[] = $row;
    }
} else {
    $data = ["error" => $con->error];
}

echo json_encode($data, JSON_PRETTY_PRINT);
$con->close();
?>