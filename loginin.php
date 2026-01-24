<?php
require_once __DIR__ . '/includes/session_manager.php';
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

// --- START SESSION MANAGEMENT ---
// (Kept exact same logic as your original code)
if (isset($_SESSION['role']) && isset($_SESSION['register_no'])) {
    $role = $_SESSION['role'];
    switch ($role) {
        case 'student':
            header("Location: student_dashboard.php");
            break;
        case 'mentor':
            header("Location: mentor_dashboard.php");
            break;
        case 'hod':
        case 'admin':
            header("Location: hod_dashboard.php");
            break;
        case 'ca':
            header("Location: ca_dashboard.php");
            break;
        case 'ja':
            header("Location: ja_dashboard.php");
            break;
        case 'principal':
            header("Location: principal_dashboard.php");
            break;
        case 'labtech':
            header("Location: labtech_dashboard.php");
            break;
        default:
            session_unset();
            session_destroy();
    }
    if (in_array($role, ['student', 'mentor', 'hod', 'admin', 'ca', 'ja', 'principal', 'labtech'])) {
        exit;
    }
}

header("Cache-Control: no-cache, no-store, must-revalidate");
header("Pragma: no-cache");
header("Expires: 0");
// --- END SESSION MANAGEMENT ---

$success = "";
$error = "";

try {
    $conn = new mysqli('localhost', 'root', '', 'college_db', '3307');
    $conn->set_charset('utf8mb4');

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $role = $_POST['role'];
        $register_no = trim($_POST['register_no']);
        $password = trim($_POST['password']);

        $tables = [
            "student" => "students",
            "mentor" => "mentors",
            "ca" => "cas",
            "ja" => "jas",
            "hod" => "hods",
            "principal" => "principals",
            "labtech" => "lab_technicians",
            "admin" => "admin_users"
        ];

        if (!isset($tables[$role])) {
            $error = "❌ Invalid role selected!";
        } else {
            $table = $tables[$role];
            $stmt = $conn->prepare("SELECT * FROM $table WHERE register_no = ?");
            $stmt->bind_param("s", $register_no);
            $stmt->execute();
            $result = $stmt->get_result();

            if ($result->num_rows === 1) {
                $user = $result->fetch_assoc();
                if (md5($password) === $user['password']) {
                    $_SESSION['user'] = $user;
                    $_SESSION['role'] = $role;
                    $_SESSION['register_no'] = $user['register_no'];
                    if (isset($user['name']))
                        $_SESSION['name'] = $user['name'];
                    if (isset($user['department']))
                        $_SESSION['department'] = $user['department'];

                    switch ($role) {
                        case 'student':
                            header("Location: student_dashboard.php");
                            break;
                        case 'mentor':
                            header("Location: mentor_dashboard.php");
                            break;
                        case 'hod':
                            header("Location: hod_dashboard.php");
                            break;
                        case 'ca':
                            header("Location: ca_dashboard.php");
                            break;
                        case 'ja':
                            header("Location: ja_dashboard.php");
                            break;
                        case 'principal':
                            header("Location: principal_dashboard.php");
                            break;
                        case 'labtech':
                            header("Location: labtech_dashboard.php");
                            break;
                        case 'admin':
                            header("Location: hod_dashboard.php");
                            break;
                        default:
                            header("Location: loginin.php?error=invalid_role");
                    }
                    exit;
                } else {
                    $error = "❌ Invalid password!";
                }
            } else {
                $error = "❌ ID/Register Number not found!";
            }
        }
    }
} catch (Exception $e) {
    $error = "❌ Error at exception: " . $e->getMessage();
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login Page</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        /* Responsive Background & Layout */
        body {
            background: linear-gradient(135deg, #2c3e50, #4ca1af);
            min-height: 100vh;
            display: flex;
            flex-direction: column;
            justify-content: center;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }

        /* Container adjustment for very small screens */
        .main-container {
            width: 100%;
            padding: 20px;
        }

        .card {
            border-radius: 20px;
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.2);
            border: none;
            background-color: rgba(255, 255, 255, 0.95);
            /* Slight transparency */
        }

        .btn-primary {
            border-radius: 50px;
            padding: 12px 20px;
            font-weight: 600;
            letter-spacing: 0.5px;
            transition: all 0.3s ease;
        }

        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(0, 123, 255, 0.4);
        }

        .footer {
            text-align: center;
            color: rgba(255, 255, 255, 0.8);
            margin-top: 30px;
            font-size: 0.9rem;
        }

        /* Heading responsiveness */
        .page-title {
            font-weight: 700;
            text-shadow: 0 2px 4px rgba(0, 0, 0, 0.2);
        }

        @media (max-width: 576px) {
            .page-title {
                font-size: 1.5rem;
                /* Smaller font on mobile */
            }

            .card {
                padding: 1.5rem !important;
                /* Reduce padding on mobile */
            }
        }
    </style>
</head>

<body>
    <div class="container main-container">
        <div class="row justify-content-center align-items-center h-100">
            <div class="col-12 col-md-8 col-lg-5 col-xl-4">

                <div class="text-center mb-4">
                    <img src="https://www.ritrjpm.ac.in/images/rit-logo-wide-1.png" class="img-fluid mb-3"
                        alt="College Logo" style="max-height: 80px; width: auto;">
                    <h3 class="text-white page-title">On-Duty Management System</h3>
                </div>

                <?php if (isset($_GET['msg']) && $_GET['msg'] === 'loggedout'): ?>
                    <div class="alert alert-success text-center shadow-sm rounded-4">
                        ✅ Logged out successfully.
                    </div>
                <?php endif; ?>

                <div class="card p-4 p-md-5">
                    <h3 class="text-center text-primary mb-4 fw-bold">Login</h3>

                    <?php if (!empty($success))
                        echo "<div class='alert alert-success'>$success</div>"; ?>
                    <?php if (!empty($error))
                        echo "<div class='alert alert-danger'>$error</div>"; ?>

                    <form method="POST">
                        <div class="mb-3">
                            <label class="form-label fw-bold text-secondary">Role</label>
                            <select class="form-select form-select-lg fs-6" name="role" id="roleSelect" required>
                                <option value="" disabled selected>-- Select Role --</option>
                                <option value="student">Student</option>
                                <option value="mentor">Mentor</option>
                                <option value="ca">Class Advisor</option>
                                <option value="ja">Junior Assistant</option>
                                <option value="hod">HOD</option>
                                <option value="principal">Principal</option>
                                <option value="labtech">Lab Technician</option>
                                <option value="admin">Admin</option>
                            </select>
                        </div>

                        <div class="mb-3">
                            <label class="form-label fw-bold text-secondary" id="dynamic-label">Register Number</label>
                            <input type="text" name="register_no" id="dynamic-input"
                                class="form-control form-control-lg fs-6" placeholder="Enter ID" required>
                        </div>

                        <div class="mb-4">
                            <label class="form-label fw-bold text-secondary">Password (DOB)</label>
                            <input type="date" name="password" class="form-control form-control-lg fs-6" required>
                        </div>

                        <div class="d-grid">
                            <button type="submit" class="btn btn-primary btn-lg fs-6">Login</button>
                        </div>
                    </form>
                </div>

                <div class="footer">
                    <h6>💻 Developed by Computer Science Engineering Student 💻</h6>
                </div>
            </div>
        </div>
    </div>

    <script>
        // --- LOGIC TO CHANGE LABEL BASED ON ROLE ---
        const roleSelect = document.getElementById('roleSelect');
        const dynamicLabel = document.getElementById('dynamic-label');
        const dynamicInput = document.getElementById('dynamic-input');

        // Mapping roles to their display labels
        const roleLabels = {
            'student': 'Register Number',
            'mentor': 'Mentor ID',
            'hod': 'HOD ID',
            'ja': 'JA ID',
            'ca': 'Class Advisor ID',
            'labtech': 'Lab Technician ID',
            'principal': 'Principal ID',
            'admin': 'Admin ID'
        };

        roleSelect.addEventListener('change', function () {
            const selectedRole = this.value;
            if (roleLabels[selectedRole]) {
                dynamicLabel.textContent = roleLabels[selectedRole];
                dynamicInput.placeholder = 'Enter ' + roleLabels[selectedRole];
            }
        });

        // --- EXISTING FORM SUBMISSION VALIDATION ---
        document.querySelector('form').addEventListener('submit', function (e) {
            const role = roleSelect.value;
            const registerNo = dynamicInput.value;
            const existingError = document.getElementById('client-error-msg');

            if (existingError) {
                existingError.remove();
            }

            if (role === 'student') {
                const regex = /^9536\d{2}104\d{3}$/;
                if (!regex.test(registerNo)) {
                    e.preventDefault();
                    const errorDiv = document.createElement('div');
                    errorDiv.id = 'client-error-msg';
                    errorDiv.className = 'alert alert-danger';
                    errorDiv.innerText = 'Invalid Register Number format (Format: 9536xx104xxx)';
                    document.querySelector('form').insertAdjacentElement('beforebegin', errorDiv);
                    document.querySelector('.card').scrollIntoView({ behavior: 'smooth' });
                }
            }
        });
    </script>
</body>

</html>