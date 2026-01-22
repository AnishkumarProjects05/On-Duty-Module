<?php
require_once 'connection.php';

echo "Database connection successful.<br>";

$sql = "SELECT * FROM mentors LIMIT 5";
$result = $con->query($sql);

if ($result) {
    if ($result->num_rows > 0) {
        echo "<h3>Mentors Table Sample Data:</h3>";
        echo "<table border='1'><tr>";
        while ($field = $result->fetch_field()) {
            echo "<th>" . $field->name . "</th>";
        }
        echo "</tr>";
        while ($row = $result->fetch_assoc()) {
            echo "<tr>";
            foreach ($row as $value) {
                echo "<td>" . $value . "</td>";
            }
            echo "</tr>";
        }
        echo "</table>";
    } else {
        echo "No mentors found.";
    }
} else {
    echo "Error executing query: " . $con->error;
}

$con->close();
?>