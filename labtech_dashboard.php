<?php
require_once __DIR__ . '/includes/session_manager.php';
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

// ✅ Only logged-in lab technician
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'labtech') {
    header("Location: login.php?error=unauthorized");
    exit;
}
$labtechName = $_SESSION['user']['name'] ?? 'Lab Technician';

try {
    $conn = new mysqli('localhost', 'root', '', 'college_db', 3307);
    $conn->set_charset('utf8mb4');

    // Handle Lab Name update
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_lab_id'], $_POST['new_lab'])) {
        $id = (int) $_POST['update_lab_id'];
        $newLab = $conn->real_escape_string($_POST['new_lab']);
        $conn->query("UPDATE od_applications SET lab_name='$newLab' WHERE id=$id");
        header("Location: " . $_SERVER['PHP_SELF'] . "?lab_name=" . urlencode($_GET['lab_name'] ?? ''));
        exit;
    }

    // Filter OD applications by lab if selected
    $labFilter = $_GET['lab_name'] ?? '';
    $labFilterSql = $labFilter ? " AND lab_name='" . $conn->real_escape_string($labFilter) . "'" : '';

    $sql = "SELECT * FROM od_applications 
            WHERE status='HOD Accepted' AND lab_required=1 $labFilterSql
            ORDER BY created_at DESC";
    $result = $conn->query($sql);
    $odApplications = $result->fetch_all(MYSQLI_ASSOC);

    // Fetch team members for each OD
    $teamData = [];
    foreach ($odApplications as $od) {
        $od_id = $od['id'];
        $teamResult = $conn->query("SELECT * FROM od_team_members WHERE od_id=$od_id");
        $teamData[$od_id] = $teamResult->fetch_all(MYSQLI_ASSOC);
    }

} catch (mysqli_sql_exception $e) {
    http_response_code(500);
    die("Database error: " . htmlspecialchars($e->getMessage()));
} finally {
    if (isset($conn) && $conn instanceof mysqli)
        $conn->close();
}

// Predefined Lab List
$labs = ["AI Lab", "IoT Lab", "Network Lab", "Hardware Lab", "Data Science Lab"];
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Lab Technician Dashboard</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <style>
        :root {
            --primary-color: #1e88e5;
            --light-bg: #f4f7f9;
            --dark-text: #2c3e50;
            --white: #ffffff;
        }

        body {
            font-family: 'Inter', sans-serif;
            background-color: var(--light-bg);
            color: var(--dark-text);
            padding-bottom: 60px;
        }

        .container-fluid {
            max-width: 1400px;
        }

        .dashboard-header {
            border-bottom: 2px solid #e0e0e0;
            margin-bottom: 20px;
            padding-bottom: 10px;
        }

        h2 {
            font-weight: 700;
            color: var(--primary-color);
            font-size: 1.5rem;
        }

        /* Table Card Styles */
        .table-card {
            background: #ffffff;
            border-radius: 12px;
            overflow: hidden;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.08);
            border: 1px solid #e9ecef;
        }

        .table thead th {
            text-align: center;
            vertical-align: middle;
            background: var(--primary-color) !important;
            color: #fff;
            font-weight: 600;
            font-size: 0.8rem;
            padding: 10px 8px;
        }

        .table tbody td {
            vertical-align: middle;
            text-align: center;
            padding: 12px 8px;
            font-size: 0.85rem;
        }

        .badge {
            font-size: 0.7rem;
            padding: 0.4em 0.8em;
            border-radius: 50rem;
            font-weight: 600;
            min-width: 80px;
            text-transform: uppercase;
        }

        .badge.bg-accepted {
            background-color: #43a047;
        }

        .filter-form {
            margin-bottom: 15px;
        }

        .btn-change {
            font-size: 0.7rem;
            padding: 0.2rem 0.5rem;
        }

        /* --- PROFILE PILL STYLES --- */
        .profile-expand-wrapper {
            display: flex;
            align-items: center;
            background-color: var(--primary-color);
            color: white;
            height: 42px;
            max-width: 42px;
            border-radius: 50px;
            overflow: hidden;
            cursor: default;
            transition: max-width 0.5s cubic-bezier(0.25, 0.8, 0.25, 1), box-shadow 0.3s ease;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
            user-select: none;
        }

        .profile-expand-wrapper:hover {
            max-width: 350px;
            box-shadow: 0 6px 12px rgba(0, 0, 0, 0.15);
        }

        .profile-initial {
            min-width: 42px;
            height: 100%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 700;
            font-size: 1.2rem;
            text-transform: uppercase;
        }

        .profile-full-name {
            white-space: nowrap;
            padding-right: 20px;
            padding-left: 5px;
            font-size: 0.95rem;
            font-weight: 500;
            opacity: 0;
            transform: translateX(-15px);
            transition: opacity 0.3s ease 0.1s, transform 0.3s ease 0.1s;
        }

        .profile-expand-wrapper:hover .profile-full-name {
            opacity: 1;
            transform: translateX(0);
        }

        /* --- 📱 RESPONSIVE MOBILE VIEW --- */
        @media screen and (max-width: 992px) {

            /* Header Stack */
            .dashboard-header {
                flex-direction: column;
                align-items: flex-start;
                gap: 10px;
            }

            .dashboard-header .d-flex {
                width: 100%;
                justify-content: flex-end;
                gap: 15px;
                margin-top: 10px;
            }

            /* Card Transformation */
            .table-card {
                background: transparent;
                box-shadow: none;
                border: none;
            }

            .table thead {
                display: none;
            }

            .table tbody,
            .table tr,
            .table td {
                display: block;
                width: 100%;
            }

            .table tr {
                margin-bottom: 1.5rem;
                background: #fff;
                border: 1px solid #ddd;
                border-radius: 8px;
                box-shadow: 0 2px 4px rgba(0, 0, 0, 0.05);
                overflow: hidden;
            }

            .table td {
                display: flex;
                justify-content: space-between;
                align-items: center;
                text-align: right;
                padding: 10px 15px;
                position: relative;
                border-bottom: 1px solid #f0f0f0;
                white-space: normal;
                min-height: auto;
            }

            .table td:last-child {
                border-bottom: 0;
            }

            /* Labels via pseudo-element */
            .table td::before {
                content: attr(data-label);
                font-weight: 700;
                text-align: left;
                color: #6c757d;
                font-size: 0.75rem;
                text-transform: uppercase;
                min-width: 110px;
                margin-right: 15px;
            }

            /* Lab Form Mobile Adjustment */
            .table td[data-label="Lab Name"] form {
                width: 100%;
                justify-content: flex-end;
            }

            /* Purpose Field Logic */
            .table td[data-label="Purpose / Event"] {
                flex-direction: column;
                align-items: flex-start;
                text-align: left;
                padding: 15px;
            }

            .table td[data-label="Purpose / Event"]::before {
                margin-bottom: 5px;
            }

            /* Team Button Logic */
            .table td[data-label="Team Members"] {
                justify-content: center;
                padding: 15px;
            }

            .table td[data-label="Team Members"]::before {
                display: none;
            }

            .view-team-btn {
                width: 100%;
            }

            /* ID Header Style */
            .table td[data-label="ID"] {
                background-color: #f8f9fa;
                border-bottom: 1px solid #e9ecef;
                justify-content: flex-start;
                gap: 10px;
                font-weight: bold;
            }

            .table td[data-label="ID"]::before {
                min-width: auto;
                margin-right: 5px;
            }
        }
    </style>
</head>

<body>
    <div class="container-fluid py-4">

        <header
            class="dashboard-header d-flex flex-column flex-md-row justify-content-between align-items-center gap-3">
            <h2 class="mb-0 fs-4"><i class="bi bi-speedometer2 me-2"></i>Lab Technician Dashboard</h2>

            <div class="d-flex align-items-center">
                <div class="profile-expand-wrapper me-3">
                    <div class="profile-initial">
                        <?= htmlspecialchars(substr($labtechName, 0, 1)) ?>
                    </div>
                    <div class="profile-full-name">
                        <?= htmlspecialchars($labtechName) ?>
                    </div>
                </div>

                <a href="logout.php" class="btn btn-outline-secondary btn-sm rounded-pill"><i
                        class="bi bi-box-arrow-right me-1"></i> Logout</a>
            </div>
        </header>

        <div class="card mb-4 border-0 shadow-sm">
            <div class="card-body p-3">
                <form method="get" class="d-flex flex-wrap align-items-center gap-2">
                    <label for="lab_name" class="fw-semibold small text-muted">Filter by Lab:</label>
                    <select name="lab_name" id="lab_name" class="form-select form-select-sm w-auto">
                        <option value="">Select Lab</option>
                        <?php foreach ($labs as $lab): ?>
                            <option value="<?= htmlspecialchars($lab) ?>" <?= ($lab === $labFilter) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($lab) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <button type="submit" class="btn btn-primary btn-sm">Filter</button>
                    <?php if ($labFilter): ?>
                        <a href="labtech_dashboard.php" class="btn btn-outline-secondary btn-sm">Reset</a>
                    <?php endif; ?>
                </form>
            </div>
        </div>

        <?php if (empty($odApplications)): ?>
            <div class="alert alert-info text-center shadow-sm rounded-3 py-4">
                <i class="bi bi-info-circle me-2"></i> No OD applications found requiring lab allocation.
            </div>
        <?php else: ?>
            <div class="card table-card">
                <div class="table-responsive-lg">
                    <table class="table table-hover align-middle mb-0">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Register No</th>
                                <th>Student Name</th>
                                <th>Year/Dept/Sec</th>
                                <th>OD Type</th>
                                <th>OD Dates & Time</th>
                                <th>Purpose / Event</th>
                                <th>Lab Name</th>
                                <th>System Required</th>
                                <th>Status</th>
                                <th>Team Members</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($odApplications as $od): ?>
                                <tr>
                                    <td data-label="ID"><?= htmlspecialchars($od['id']) ?></td>

                                    <td data-label="Register No"><?= htmlspecialchars($od['register_no']) ?></td>

                                    <td data-label="Student Name" class="fw-bold"><?= htmlspecialchars($od['student_name']) ?>
                                    </td>

                                    <td data-label="Class">
                                        <?= htmlspecialchars($od['year']) ?>/<?= htmlspecialchars($od['department']) ?>/<?= htmlspecialchars($od['section']) ?>
                                    </td>

                                    <td data-label="OD Type">
                                        <span
                                            class="badge bg-info text-dark"><?= htmlspecialchars(ucfirst($od['od_type'])) ?></span>
                                    </td>

                                    <td data-label="Dates" class="small">
                                        <?php
                                        if ($od['od_type'] === 'internal') {
                                            echo htmlspecialchars($od['od_date']);
                                            if (!empty($od['from_time']) && !empty($od['to_time'])) {
                                                echo "<br>" . date("h:i A", strtotime($od['from_time'])) . " → " . date("h:i A", strtotime($od['to_time']));
                                            }
                                        } else {
                                            echo htmlspecialchars($od['from_date']) . " → " . htmlspecialchars($od['to_date']);
                                        }
                                        ?>
                                    </td>

                                    <td data-label="Purpose / Event">
                                        <span class="fw-semibold text-truncate d-block" style="max-width: 150px;">
                                            <?= htmlspecialchars(mb_strimwidth($od['purpose'], 0, 40, '...')) ?>
                                        </span>
                                        <?php if (!empty($od['college_name'])): ?>
                                            <span class="small text-muted">@ <?= htmlspecialchars($od['college_name']) ?></span>
                                        <?php else: ?>
                                            <span class="small text-muted">Internal</span>
                                        <?php endif; ?>
                                    </td>

                                    <td data-label="Lab Name">
                                        <form method="post" class="d-flex align-items-center gap-1">
                                            <input type="hidden" name="update_lab_id" value="<?= $od['id'] ?>">
                                            <select name="new_lab" class="form-select form-select-sm w-auto">
                                                <?php foreach ($labs as $lab): ?>
                                                    <option value="<?= htmlspecialchars($lab) ?>" <?= ($lab === $od['lab_name']) ? 'selected' : '' ?>><?= htmlspecialchars($lab) ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                            <button type="submit" class="btn btn-success btn-change">Change</button>
                                        </form>
                                    </td>

                                    <td data-label="Sys Req"><?= $od['system_required'] ? 'Yes' : 'No' ?></td>

                                    <td data-label="Status"><span
                                            class="badge bg-accepted"><?= htmlspecialchars($od['status']) ?></span></td>

                                    <td data-label="Team Members">
                                        <?php if (!empty($teamData[$od['id']])): ?>
                                            <button class="btn btn-outline-primary btn-sm view-team-btn w-100"
                                                data-team='<?= json_encode($teamData[$od['id']], JSON_HEX_APOS | JSON_HEX_QUOT) ?>'
                                                data-bs-toggle="modal" data-bs-target="#teamModal">
                                                <i class="bi bi-people-fill me-1"></i> View Team
                                            </button>
                                        <?php else: ?>
                                            <span class="text-muted small">No team</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <div class="modal fade" id="teamModal" tabindex="-1" aria-labelledby="teamModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title" id="teamModalLabel">Team Members</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"
                        aria-label="Close"></button>
                </div>
                <div class="modal-body p-0">
                    <div class="table-responsive">
                        <table class="table table-bordered mb-0 align-middle text-center">
                            <thead class="table-light">
                                <tr>
                                    <th>Name</th>
                                    <th>Reg No</th>
                                    <th>Mentor</th>
                                    <th>Mentor Status</th>
                                </tr>
                            </thead>
                            <tbody id="teamModalBody"></tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        const teamModalBody = document.getElementById('teamModalBody');
        document.querySelectorAll('.view-team-btn').forEach(btn => {
            btn.addEventListener('click', () => {
                const team = JSON.parse(btn.getAttribute('data-team'));
                teamModalBody.innerHTML = '';
                team.forEach(member => {
                    const row = document.createElement('tr');
                    row.innerHTML = `
                        <td class="fw-semibold">${member.member_name}</td>
                        <td>${member.member_regno}</td>
                        <td>${member.mentor}</td>
                        <td><span class="badge bg-secondary">${member.mentor_status || 'Pending'}</span></td>`;
                    teamModalBody.appendChild(row);
                });
            });
        });
    </script>
</body>

</html>