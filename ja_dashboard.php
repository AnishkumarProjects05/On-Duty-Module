<?php
// --- NEW: CSV EXPORT LOGIC ---
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    require_once __DIR__ . '/includes/session_manager.php';

    // 1. Authentication Check
    if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'ja') {
        http_response_code(403);
        die("Unauthorized Access");
    }

    // 2. Get Filter Values
    $search = $_GET['search'] ?? '';
    $monthFilter = $_GET['month'] ?? '';

    // 3. Database Fetch
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    $conn = null;
    $applications = [];
    $teamData = [];

    try {
        $conn = new mysqli('localhost', 'root', '', 'college_db', 3307);
        $conn->set_charset('utf8mb4');

        $searchSql = "";
        $monthSql = "";
        $params = [];
        $types = "";

        if (!empty($search)) {
            $like = "%" . $search . "%";
            $searchSql = " AND (
                o.id LIKE ? OR o.register_no LIKE ? OR o.student_name LIKE ? OR
                o.year LIKE ? OR o.department LIKE ? OR o.section LIKE ? OR
                o.od_type LIKE ? OR o.purpose LIKE ? OR o.college_name LIKE ? OR
                o.event_name LIKE ? OR t.member_name LIKE ? OR t.member_regno LIKE ?
            )";
            array_push($params, $like, $like, $like, $like, $like, $like, $like, $like, $like, $like, $like, $like);
            $types .= str_repeat('s', 12);
        }

        if (!empty($monthFilter)) {
            $monthSql = " AND DATE_FORMAT(o.from_date, '%Y-%m') = ?";
            $params[] = $monthFilter;
            $types .= "s";
        }

        $sql = "SELECT DISTINCT o.*
                FROM od_applications o
                LEFT JOIN od_team_members t ON o.id = t.od_id
                WHERE 
                    ( (o.od_type = 'internal' AND o.status = 'HOD Accepted')
                      OR
                      (o.od_type = 'external' AND o.status = 'Principal Accepted') )
                    $searchSql
                    $monthSql
                ORDER BY o.id DESC";

        $stmt = $conn->prepare($sql);
        if (!empty($types)) {
            $stmt->bind_param($types, ...$params);
        }
        $stmt->execute();
        $applications = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        // Fetch team members
        foreach ($applications as $app) {
            $od_id = $app['id'];
            $sqlTeam = "SELECT * FROM od_team_members WHERE od_id = ?";
            $stmt = $conn->prepare($sqlTeam);
            $stmt->bind_param("i", $od_id);
            $stmt->execute();
            $teamData[$od_id] = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmt->close();
        }
    } catch (mysqli_sql_exception $e) {
        http_response_code(500);
        die("Database error: " . htmlspecialchars($e->getMessage()));
    } finally {
        if (isset($conn) && $conn instanceof mysqli) {
            $conn->close();
        }
    }

    // 4. Generate CSV
    $filename = "ja_od_export_" . date('Y-m-d') . ".csv";
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');

    $output = fopen('php://output', 'w');

    fputcsv($output, ['ID', 'Register No', 'Student Name', 'Year', 'Department', 'Section', 'OD Type', 'Purpose', 'College Name', 'Event Name', 'Dates', 'Status', 'Bonafide Required', 'Team Members']);

    foreach ($applications as $app) {
        $dates = "-";
        if (!empty($app['from_date']) && !empty($app['to_date'])) {
            $dates = $app['from_date'] . " to " . $app['to_date'];
        } elseif (!empty($app['od_date'])) {
            $dates = $app['od_date'];
        }

        $status = ($app['od_type'] === 'internal') ? 'HOD Accepted' : 'Principal Accepted';
        $bonafide = ($app['request_bonafide'] == 1) ? 'Yes' : 'No';

        $teamList = $teamData[$app['id']] ?? [];
        $teamString = "Individual";
        if (!empty($teamList)) {
            $teamString = implode('; ', array_map(fn($m) => "{$m['member_name']} [{$m['member_regno']}]", $teamList));
        }

        fputcsv($output, [
            $app['id'],
            $app['register_no'],
            $app['student_name'],
            $app['year'],
            $app['department'],
            $app['section'],
            ucfirst($app['od_type']),
            $app['purpose'],
            $app['college_name'] ?? 'N/A',
            $app['event_name'] ?? 'N/A',
            $dates,
            $status,
            $bonafide,
            $teamString
        ]);
    }
    fclose($output);
    exit;
}
// --- END: CSV EXPORT LOGIC ---

// Regular page execution
require_once __DIR__ . '/includes/session_manager.php';

// ✅ Only allow logged-in JA users
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'ja') {
    header("Location: login.php?error=unauthorized");
    exit;
}

$jaName = $_SESSION['user']['name'] ?? 'JA Admin';

// Filter Values
$search = $_GET['search'] ?? '';
$monthFilter = $_GET['month'] ?? '';

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$conn = null;
$applications = [];
$teamData = [];

try {
    $conn = new mysqli('localhost', 'root', '', 'college_db', 3307);
    $conn->set_charset('utf8mb4');

    $searchSql = "";
    $monthSql = "";
    $params = [];
    $types = "";

    if (!empty($search)) {
        $like = "%" . $search . "%";
        $searchSql = " AND (
            o.id LIKE ? OR o.register_no LIKE ? OR o.student_name LIKE ? OR
            o.year LIKE ? OR o.department LIKE ? OR o.section LIKE ? OR
            o.od_type LIKE ? OR o.purpose LIKE ? OR o.college_name LIKE ? OR
            o.event_name LIKE ? OR t.member_name LIKE ? OR t.member_regno LIKE ?
        )";
        for ($i = 0; $i < 12; $i++)
            $params[] = $like;
        $types .= str_repeat('s', 12);
    }

    if (!empty($monthFilter)) {
        $monthSql = " AND DATE_FORMAT(o.from_date, '%Y-%m') = ?";
        $params[] = $monthFilter;
        $types .= "s";
    }

    $sql = "SELECT DISTINCT o.*
            FROM od_applications o
            LEFT JOIN od_team_members t ON o.id = t.od_id
            WHERE 
                ( (o.od_type = 'internal' AND o.status = 'HOD Accepted')
                  OR
                  (o.od_type = 'external' AND o.status = 'Principal Accepted') )
                $searchSql
                $monthSql
            ORDER BY o.id DESC";

    $stmt = $conn->prepare($sql);
    if (!empty($types)) {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    $applications = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    foreach ($applications as $app) {
        $od_id = $app['id'];
        $sqlTeam = "SELECT * FROM od_team_members WHERE od_id = ?";
        $stmt = $conn->prepare($sqlTeam);
        $stmt->bind_param("i", $od_id);
        $stmt->execute();
        $teamData[$od_id] = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
    }
} catch (mysqli_sql_exception $e) {
    http_response_code(500);
    die("Database error: " . htmlspecialchars($e->getMessage()));
} finally {
    if (isset($conn) && $conn instanceof mysqli) {
        $conn->close();
    }
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>JA Dashboard</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <style>
        :root {
            --primary-color: #6f42c1;
            /* JA Theme (Indigo) */
            --light-bg: #f8f9fa;
            --dark-text: #212529;
            --white: #ffffff;
        }

        body {
            background: var(--light-bg);
            font-family: 'Inter', sans-serif;
            color: var(--dark-text);
            padding-bottom: 60px;
        }

        .container-fluid {
            max-width: 1600px;
        }

        .dashboard-header {
            border-bottom: 1px solid #dee2e6;
            padding-bottom: 1rem;
            margin-bottom: 1.5rem;
        }

        .card {
            border: none;
            border-radius: 0.75rem;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.05);
        }

        /* --- DESKTOP TABLE STYLES --- */
        .table th,
        .table td {
            text-align: center;
            vertical-align: middle;
            padding: 0.75rem 0.5rem;
            white-space: nowrap;
        }

        .table thead th {
            background: var(--primary-color);
            color: var(--white);
            font-size: 0.75rem;
            text-transform: uppercase;
            font-weight: 600;
        }

        .table td.detail-group {
            text-align: left;
            white-space: normal;
            min-width: 200px;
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

            /* Purpose Field Logic */
            .table td[data-label="Purpose"] {
                flex-direction: column;
                align-items: flex-start;
                text-align: left;
                padding: 15px;
            }

            .table td[data-label="Purpose"]::before {
                margin-bottom: 5px;
            }

            /* Team Button Logic */
            .table td[data-label="Team"] {
                justify-content: center;
                padding: 15px;
            }

            .table td[data-label="Team"]::before {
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
            <h2 class="mb-0 fs-4 fw-bold" style="color: var(--primary-color);"><i
                    class="bi bi-person-workspace me-2"></i> JA Dashboard</h2>

            <div class="d-flex align-items-center">
                <div class="profile-expand-wrapper me-3">
                    <div class="profile-initial">
                        <?= htmlspecialchars(substr($jaName, 0, 1)) ?>
                    </div>
                    <div class="profile-full-name">
                        <?= htmlspecialchars($jaName) ?>
                    </div>
                </div>

                <a href="logout.php" class="btn btn-outline-secondary btn-sm rounded-pill"><i
                        class="bi bi-box-arrow-right me-1"></i> Logout</a>
            </div>
        </header>

        <div class="card mb-4 filter-bar-card">
            <div class="card-body p-3">
                <form method="GET" action="" class="row g-3 align-items-end" id="filterForm">
                    <div class="col-12 col-md-5">
                        <label for="search" class="form-label small fw-bold text-muted">Search</label>
                        <input type="text" class="form-control" id="search" name="search"
                            placeholder="Enter Name, Reg No..." value="<?= htmlspecialchars($search) ?>">
                    </div>
                    <div class="col-6 col-md-3">
                        <label for="month" class="form-label small fw-bold text-muted">Month</label>
                        <input type="month" class="form-control" id="month" name="month"
                            value="<?= htmlspecialchars($monthFilter) ?>">
                    </div>

                    <input type="hidden" name="export" id="exportValue" value="">

                    <div class="col-6 col-md-4 d-flex gap-2">
                        <button type="submit" id="filterBtn" class="btn btn-primary w-100"><i
                                class="bi bi-funnel-fill me-1"></i> Filter</button>
                        <a href="?" class="btn btn-outline-secondary w-100"><i class="bi bi-x-lg"></i></a>
                        <?php if (!empty($applications)): ?>
                            <button type="submit" id="downloadBtn" class="btn btn-success w-100"><i
                                    class="bi bi-download me-1"></i> CSV</button>
                        <?php endif; ?>
                    </div>
                </form>
            </div>
        </div>

        <?php if (empty($applications)): ?>
            <div class="alert alert-warning shadow-sm"><i class="bi bi-search me-2"></i> No applications found.</div>
        <?php else: ?>
            <div class="card table-card">
                <div class="table-responsive-lg">
                    <table id="odTable" class="table table-hover align-middle mb-0">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Register No</th>
                                <th>Name</th>
                                <th>Year</th>
                                <th>Dept</th>
                                <th>Section</th>
                                <th>OD Type</th>
                                <th>Purpose</th>
                                <th>Dates</th>
                                <th>Status</th>
                                <th>Bonafide</th>
                                <th>Team</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($applications as $app): ?>
                                <tr>
                                    <td data-label="ID"><span class="badge bg-dark"><?= htmlspecialchars($app['id']) ?></span>
                                    </td>
                                    <td data-label="Register No"><?= htmlspecialchars($app['register_no']) ?></td>
                                    <td data-label="Name" class="fw-bold"><?= htmlspecialchars($app['student_name']) ?></td>
                                    <td data-label="Year"><?= htmlspecialchars($app['year']) ?></td>
                                    <td data-label="Dept"><?= htmlspecialchars($app['department']) ?></td>
                                    <td data-label="Section"><?= htmlspecialchars($app['section']) ?></td>
                                    <td data-label="OD Type">
                                        <span class="badge bg-<?= $app['od_type'] === 'Internal' ? 'secondary' : 'primary' ?>">
                                            <?= htmlspecialchars(ucfirst($app['od_type'])) ?>
                                        </span>
                                    </td>
                                    <td data-label="Purpose" class="detail-group">
                                        <div class="fw-semibold"><?= htmlspecialchars($app['purpose']) ?></div>
                                        <?php if ($app['college_name']): ?>
                                            <div class="small text-muted"><i class="bi bi-building me-1"></i>
                                                <?= htmlspecialchars($app['college_name']) ?>
                                                (<?= htmlspecialchars($app['event_name']) ?>)</div>
                                        <?php endif; ?>
                                    </td>
                                    <td data-label="Dates" class="small">
                                        <?php
                                        if (!empty($app['from_date']) && !empty($app['to_date'])) {
                                            echo htmlspecialchars($app['from_date']) . "<br class='d-none d-lg-block'> to <br class='d-none d-lg-block'>" . htmlspecialchars($app['to_date']);
                                        } else {
                                            echo htmlspecialchars($app['od_date']);
                                        }
                                        ?>
                                    </td>
                                    <td data-label="Status">
                                        <?php if ($app['od_type'] === 'internal'): ?>
                                            <span class="badge bg-success">HOD Accepted</span>
                                        <?php else: ?>
                                            <span class="badge bg-primary">Principal Accepted</span>
                                        <?php endif; ?>
                                    </td>
                                    <td data-label="Bonafide">
                                        <?php if ($app['request_bonafide'] == 1): ?>
                                            <span class="badge bg-info text-dark">Required</span>
                                        <?php else: ?>
                                            <span class="badge bg-secondary">No</span>
                                        <?php endif; ?>
                                    </td>
                                    <td data-label="Team">
                                        <?php $teamList = $teamData[$app['id']] ?? []; ?>
                                        <?php if (!empty($teamList)): ?>
                                            <button type="button" class="btn btn-outline-primary btn-sm view-team-btn w-100"
                                                data-team='<?= json_encode(array_values($teamList), JSON_HEX_APOS | JSON_HEX_QUOT) ?>'
                                                data-bs-toggle="modal" data-bs-target="#teamModal">
                                                <i class="bi bi-people-fill"></i> View
                                            </button>
                                        <?php else: ?>
                                            <span class="text-muted small">Individual</span>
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

    <div class="modal fade" id="teamModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header" style="background-color: var(--primary-color);">
                    <h5 class="modal-title text-white"><i class="bi bi-people-fill me-2"></i> Team Members</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body p-0" id="teamModalBody"></div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        document.querySelectorAll('.view-team-btn').forEach(btn => {
            btn.addEventListener('click', () => {
                const teamData = JSON.parse(btn.dataset.team);
                let tableHtml = `
                <div class="table-responsive">
                <table class="table table-bordered table-sm align-middle text-center table-striped mb-0">
                    <thead class="table-light">
                        <tr><th>Name</th><th>Reg No</th><th>Year</th><th>Dept</th><th>Sec</th><th>Mentor Status</th></tr>
                    </thead><tbody>`;

                teamData.forEach(member => {
                    let badgeClass = "bg-secondary";
                    const status = (member.mentor_status || "").toLowerCase();
                    if (status.includes("accepted")) badgeClass = "bg-success";
                    else if (status.includes("rejected")) badgeClass = "bg-danger";
                    else if (status === "pending") badgeClass = "bg-warning text-dark";

                    tableHtml += `<tr>
                        <td class="fw-semibold">${member.member_name}</td>
                        <td>${member.member_regno}</td>
                        <td>${member.member_year}</td>
                        <td>${member.member_department}</td>
                        <td>${member.member_section}</td>
                        <td><span class="badge ${badgeClass}">${member.mentor_status || "-"}</span></td>
                    </tr>`;
                });
                tableHtml += "</tbody></table></div>";
                document.getElementById("teamModalBody").innerHTML = tableHtml;
            });
        });

        // Export Logic
        const filterForm = document.getElementById('filterForm');
        if (filterForm) {
            const exportValueInput = document.getElementById('exportValue');
            const filterBtn = document.getElementById('filterBtn');
            if (filterBtn) {
                filterBtn.addEventListener('click', () => { exportValueInput.value = ''; });
            }
            const downloadBtn = document.getElementById('downloadBtn');
            if (downloadBtn) {
                downloadBtn.addEventListener('click', () => { exportValueInput.value = 'csv'; });
            }
        }
    </script>
</body>

</html>