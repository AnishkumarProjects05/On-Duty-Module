<?php
require_once __DIR__ . '/includes/session_manager.php';
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

if (!isset($_SESSION['role']) || !in_array($_SESSION['role'], ['hod', 'admin'])) {
    header("Location: login.php?error=unauthorized");
    exit;
}

// ✅ Session & Department Setup
if ($_SESSION['role'] === 'hod') {
    $hodDept = $_SESSION['user']['department'];
    $userName = $_SESSION['user']['name'] ?? 'HOD';
} elseif ($_SESSION['role'] === 'admin') {
    $hodDept = $_GET['department'] ?? $_SESSION['department'] ?? '';
    $userName = 'Administrator';
    if (empty($hodDept)) {
        die("⚠️ Department not specified for admin access. Please add ?department=DEPT_NAME to the URL.");
    }
    $_SESSION['department'] = $hodDept;
}

// --- Filter Values ---
$search = $_GET['search'] ?? '';
$monthFilter = $_GET['month'] ?? '';

try {
    $conn = new mysqli('localhost', 'root', '', 'college_db', 3307);
    $conn->set_charset('utf8mb4');

    // ✅ POST HANDLING (Approve/Reject)
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {

        // Case 1: Application-level Action
        if (isset($_POST['od_id']) && !isset($_POST['member_id']) && isset($_POST['action'])) {
            $od_id = (int) $_POST['od_id'];
            $hodAction = $_POST['action']; // 'accept' or 'reject'
            $hodStatus = $hodAction === 'accept' ? "HOD Accepted" : "HOD Rejected";

            $sqlUpdate = "UPDATE od_applications SET status=? WHERE id=?";
            $stmt = $conn->prepare($sqlUpdate);
            $stmt->bind_param("si", $hodStatus, $od_id);
            $stmt->execute();
            $stmt->close();

            // --- Technician Notification Logic ---
            if ($hodAction === 'accept') {
                $stmtApp = $conn->prepare("SELECT od_type, lab_required, department FROM od_applications WHERE id = ?");
                $stmtApp->bind_param("i", $od_id);
                $stmtApp->execute();
                $appDetails = $stmtApp->get_result()->fetch_assoc();
                $stmtApp->close();

                if ($appDetails) {
                    $odType = $appDetails['od_type'];
                    $labRequired = (int) ($appDetails['lab_required'] ?? 0);
                    $appDepartment = $appDetails['department'];

                    if (strtolower($odType) === 'internal' && $labRequired === 1) {
                        // Find Technician
                        $stmtTech = $conn->prepare("SELECT email, name FROM lab_technicians WHERE department = ? LIMIT 1");
                        $stmtTech->bind_param("s", $appDepartment);
                        $stmtTech->execute();
                        $stmtTech->bind_result($techEmail, $techName);
                        $stmtTech->fetch();
                        $stmtTech->close();

                        // Find HOD (Sender)
                        $stmtHod = $conn->prepare("SELECT email, name FROM hods WHERE department = ? LIMIT 1");
                        $stmtHod->bind_param("s", $hodDept);
                        $stmtHod->execute();
                        $stmtHod->bind_result($hodEmail, $hodName);
                        $stmtHod->fetch();
                        $stmtHod->close();

                        if ($techEmail && $hodEmail) {
                            require_once 'phpMailer.php';
                            $subject = "Lab Booking Required for Internal OD (ID: $od_id)";
                            $body = "Dear $techName,<br><br>The HOD has approved an internal OD application (ID: <b>$od_id</b>) that requires lab facilities.<br><br><a href='http://localhost/OD-Module/loginin.php'>Open OD Module</a>";
                            try {
                                sendEmailToHOD($techEmail, $techName, $subject, $body, $hodEmail, $hodName);
                            } catch (Exception $e) {
                                error_log("Mail Error: " . $e->getMessage());
                            }
                        }
                    }
                }
            }
        }

        // Case 2: Individual Team Member Override
        if (isset($_POST['member_id'], $_POST['od_id'], $_POST['action'])) {
            $member_id = (int) $_POST['member_id'];
            $od_id = (int) $_POST['od_id'];
            $hodStatus = $_POST['action'] === 'accept' ? "HOD Accepted" : "HOD Rejected";

            $sqlUpdate = "UPDATE od_team_members SET mentor_status=? WHERE id=?";
            $stmt = $conn->prepare($sqlUpdate);
            $stmt->bind_param("si", $hodStatus, $member_id);
            $stmt->execute();
            $stmt->close();
        }
    }

    // --- FETCH DATA ---
    $searchSql = "";
    $monthSql = "";
    $params = [$hodDept];
    $types = "s";

    if (!empty($search)) {
        $like = "%" . $search . "%";
        $searchSql = " AND (
            o.id LIKE ? OR o.register_no LIKE ? OR o.student_name LIKE ? OR
            o.year LIKE ? OR o.department LIKE ? OR o.section LIKE ? OR
            o.od_type LIKE ? OR o.purpose LIKE ? OR o.college_name LIKE ? OR
            o.event_name LIKE ? OR t.member_name LIKE ? OR t.member_regno LIKE ? OR t.mentor LIKE ?
        )";
        for ($i = 0; $i < 13; $i++) {
            $params[] = $like;
        }
        $types .= str_repeat('s', 13);
    }

    if (!empty($monthFilter)) {
        $monthSql = " AND DATE_FORMAT(o.from_date, '%Y-%m') = ?";
        $params[] = $monthFilter;
        $types .= "s";
    }

    $sql = "SELECT DISTINCT o.*
            FROM od_applications o
            LEFT JOIN od_team_members t ON o.id = t.od_id
            WHERE o.department = ?
              AND NOT (
                (o.status = 'Mentors Rejected') OR 
                EXISTS (SELECT 1 FROM od_team_members t2 WHERE t2.od_id = o.id AND t2.mentor_status = 'Rejected' AND (SELECT COUNT(*) FROM od_team_members t3 WHERE t3.od_id = o.id) = 1)
              )
              AND (
                (o.od_type != 'Internal' AND (o.status = 'Mentors Accepted' OR o.status LIKE 'HOD%'))
                OR
                (o.od_type = 'Internal' AND NOT EXISTS (SELECT 1 FROM od_team_members tm WHERE tm.od_id = o.id AND tm.mentor_status = 'Pending') AND (o.status LIKE 'Mentors%' OR o.status LIKE 'HOD%'))
              )
              $searchSql $monthSql
            ORDER BY o.id DESC";

    $stmt = $conn->prepare($sql);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $applications = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    // Fetch team members
    $teamData = [];
    foreach ($applications as $app) {
        $od_id = $app['id'];
        $sqlTeam = "SELECT * FROM od_team_members WHERE od_id=?";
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
    <title>HOD Dashboard</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <style>
        :root {
            --primary-color: #0d6efd;
            --danger-color: #dc3545;
            --success-color: #198754;
            --secondary-color: #6c757d;
            --light-bg: #f8f9fa;
            --white: #ffffff;
            --dark-text: #212529;
        }

        body {
            background: var(--light-bg);
            font-family: 'Inter', sans-serif;
            color: var(--dark-text);
            padding-bottom: 60px;
            /* Space for mobile scrolling */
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

        /* --- ACTION BUTTON ANIMATIONS --- */
        .action-wrapper {
            position: relative;
            min-width: 150px;
        }

        .initial-buttons,
        .confirm-buttons {
            transition: all 0.2s ease-in-out;
        }

        .btn-confirm-action {
            animation: pulse 1.5s infinite;
        }

        @keyframes pulse {
            0% {
                box-shadow: 0 0 0 0 rgba(13, 110, 253, 0.4);
            }

            70% {
                box-shadow: 0 0 0 6px rgba(13, 110, 253, 0);
            }

            100% {
                box-shadow: 0 0 0 0 rgba(13, 110, 253, 0);
            }
        }

        .btn-confirm-action.btn-danger {
            animation: pulse-red 1.5s infinite;
        }

        @keyframes pulse-red {
            0% {
                box-shadow: 0 0 0 0 rgba(220, 53, 69, 0.4);
            }

            70% {
                box-shadow: 0 0 0 6px rgba(220, 53, 69, 0);
            }

            100% {
                box-shadow: 0 0 0 0 rgba(220, 53, 69, 0);
            }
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

            /* Add Labels via pseudo-element */
            .table td::before {
                content: attr(data-label);
                font-weight: 700;
                text-align: left;
                color: #555;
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

            .table td.detail-group {
                text-align: left;
            }

            /* Action Buttons Logic */
            .table td[data-label="Action"] {
                flex-direction: column;
                align-items: flex-start;
                padding: 15px;
            }

            .table td[data-label="Action"]::before {
                margin-bottom: 10px;
            }

            .action-wrapper {
                width: 100%;
            }

            /* OD ID Header Style */
            .table td[data-label="OD ID"] {
                background-color: #f8f9fa;
                border-bottom: 1px solid #e9ecef;
                justify-content: flex-start;
                gap: 10px;
                font-weight: bold;
            }

            .table td[data-label="OD ID"]::before {
                min-width: auto;
                margin-right: 5px;
            }

            /* Team Button Logic */
            .table td[data-label="Team"] {
                justify-content: center;
            }

            .table td[data-label="Team"]::before {
                display: none;
            }

            .view-team-btn {
                width: 100%;
            }
        }
    </style>
</head>

<body>
    <div class="container-fluid py-4">

        <header
            class="dashboard-header d-flex flex-column flex-md-row justify-content-between align-items-center gap-3">
            <h2 class="mb-0 fs-4"><i class="bi bi-person-video3 me-2"></i> HOD Dashboard <span
                    class="text-primary fs-5">(<?= htmlspecialchars($hodDept) ?>)</span></h2>

            <div class="d-flex align-items-center">
                <div class="profile-expand-wrapper me-3">
                    <div class="profile-initial">
                        <?= htmlspecialchars(substr($userName, 0, 1)) ?>
                    </div>
                    <div class="profile-full-name">
                        <?= htmlspecialchars($userName) ?>
                    </div>
                </div>

                <a href="logout.php" class="btn btn-outline-secondary btn-sm rounded-pill"><i
                        class="bi bi-box-arrow-right me-1"></i> Logout</a>
            </div>
        </header>

        <div class="card mb-4">
            <div class="card-body p-3">
                <form method="GET" action="" class="row g-3 align-items-end">
                    <div class="col-12 col-md-7">
                        <label class="form-label small fw-bold text-muted">Search</label>
                        <input type="text" class="form-control" name="search" placeholder="Search ID, Name, Reg No..."
                            value="<?= htmlspecialchars($search) ?>">
                    </div>
                    <div class="col-6 col-md-3">
                        <label class="form-label small fw-bold text-muted">Month</label>
                        <input type="month" class="form-control" name="month"
                            value="<?= htmlspecialchars($monthFilter) ?>">
                    </div>
                    <div class="col-6 col-md-2 d-flex gap-2">
                        <button type="submit" class="btn btn-primary w-100"><i class="bi bi-funnel-fill me-1"></i>
                            Filter</button>
                        <a href="?<?= $_SESSION['role'] === 'admin' ? 'department=' . urlencode($hodDept) : '' ?>"
                            class="btn btn-outline-secondary w-100"><i class="bi bi-x-lg"></i></a>
                    </div>
                    <?php if ($_SESSION['role'] === 'admin'): ?>
                        <input type="hidden" name="department" value="<?= htmlspecialchars($hodDept) ?>">
                    <?php endif; ?>
                </form>
            </div>
        </div>

        <?php if (empty($applications)): ?>
            <div class="alert alert-warning shadow-sm"><i class="bi bi-search me-2"></i> No applications found.</div>
        <?php else: ?>
            <div class="card table-card">
                <div class="table-responsive-lg">
                    <table class="table table-hover align-middle mb-0">
                        <thead>
                            <tr>
                                <th>OD ID</th>
                                <th>Student</th>
                                <th>Reg No</th>
                                <th>Year</th>
                                <th>Dept</th>
                                <th>OD Type</th>
                                <th>Dates</th>
                                <th>Purpose</th>
                                <th>Status</th>
                                <th>Team</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($applications as $app): ?>
                                <tr>
                                    <td data-label="OD ID"><span class="badge bg-dark"><?= $app['id'] ?></span></td>
                                    <td data-label="Student" class="fw-bold"><?= htmlspecialchars($app['student_name']) ?></td>
                                    <td data-label="Reg No"><?= htmlspecialchars($app['register_no']) ?></td>
                                    <td data-label="Year"><?= htmlspecialchars($app['year']) ?></td>
                                    <td data-label="Department"><?= htmlspecialchars($app['department']) ?></td>
                                    <td data-label="OD Type">
                                        <span
                                            class="badge bg-<?= $app['od_type'] === 'Internal' ? 'info text-dark' : 'primary' ?>">
                                            <?= htmlspecialchars(ucfirst($app['od_type'])) ?>
                                        </span>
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
                                    <td data-label="Purpose" class="detail-group">
                                        <div class="fw-semibold"><?= htmlspecialchars($app['purpose']) ?></div>
                                        <?php if ($app['college_name']): ?>
                                            <div class="small text-muted"><i class="bi bi-building me-1"></i>
                                                <?= htmlspecialchars($app['college_name']) ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td data-label="Status">
                                        <?php
                                        $status = $app['status'];
                                        $badgeClass = str_contains($status, 'Accepted') ? 'success' : (str_contains($status, 'Rejected') ? 'danger' : 'secondary');
                                        ?>
                                        <span class="badge bg-<?= $badgeClass ?>"><?= htmlspecialchars($status) ?></span>
                                    </td>
                                    <td data-label="Team">
                                        <?php if (!empty($teamData[$app['id']])): ?>
                                            <button class="btn btn-outline-primary btn-sm view-team-btn w-100"
                                                data-team='<?= json_encode($teamData[$app['id']], JSON_HEX_APOS | JSON_HEX_QUOT) ?>'
                                                data-bs-toggle="modal" data-bs-target="#teamModal">
                                                <i class="bi bi-people-fill"></i> View
                                            </button>
                                        <?php else: ?>
                                            <span class="text-muted small">Individual</span>
                                        <?php endif; ?>
                                    </td>

                                    <td data-label="Action">
                                        <?php if ($app['status'] === 'Mentors Accepted' || $app['status'] === 'Mentors Reviewed'): ?>
                                            <form method="post" class="action-form w-100">
                                                <input type="hidden" name="od_id" value="<?= $app['id'] ?>">
                                                <input type="hidden" name="action" value="" class="action-input">

                                                <div class="action-wrapper">
                                                    <div class="initial-buttons d-flex flex-column gap-2">
                                                        <button type="button" class="btn btn-success btn-sm w-100 trigger-btn"
                                                            data-action="accept">
                                                            <i class="bi bi-check-lg me-1"></i> Approve
                                                        </button>
                                                        <button type="button"
                                                            class="btn btn-outline-danger btn-sm w-100 trigger-btn"
                                                            data-action="reject">
                                                            <i class="bi bi-x-lg me-1"></i> Reject
                                                        </button>
                                                    </div>

                                                    <div class="confirm-buttons d-none flex-column gap-2">
                                                        <button type="submit" class="btn btn-sm w-100 fw-bold btn-confirm-action">
                                                            Confirm?
                                                        </button>
                                                        <button type="button" class="btn btn-secondary btn-sm w-100 btn-cancel">
                                                            <i class="bi bi-arrow-counterclockwise me-1"></i> Cancel
                                                        </button>
                                                    </div>
                                                </div>
                                            </form>
                                        <?php else: ?>
                                            <i class="bi bi-check-all text-muted fs-5"></i>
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
        <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title"><i class="bi bi-people-fill me-2"></i> Team Details</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body p-0" id="teamModalBody"></div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // ✅ 1. Main Table "Swap & Confirm" Logic
        document.addEventListener('click', e => {
            if (e.target.closest('.trigger-btn')) {
                const btn = e.target.closest('.trigger-btn');
                const form = btn.closest('.action-form');
                const action = btn.dataset.action;

                const initialDiv = form.querySelector('.initial-buttons');
                const confirmDiv = form.querySelector('.confirm-buttons');
                const confirmBtn = form.querySelector('.btn-confirm-action');
                const input = form.querySelector('.action-input');

                input.value = action;

                confirmBtn.className = 'btn btn-sm w-100 fw-bold btn-confirm-action';
                if (action === 'accept') {
                    confirmBtn.classList.add('btn-success');
                    confirmBtn.innerHTML = '<i class="bi bi-check-circle-fill me-1"></i> Confirm Approve';
                } else {
                    confirmBtn.classList.add('btn-danger');
                    confirmBtn.innerHTML = '<i class="bi bi-exclamation-octagon-fill me-1"></i> Confirm Reject';
                }

                initialDiv.classList.add('d-none');
                confirmDiv.classList.remove('d-none');
            }

            if (e.target.closest('.btn-cancel')) {
                const btn = e.target.closest('.btn-cancel');
                const form = btn.closest('.action-form');
                form.querySelector('.confirm-buttons').classList.add('d-none');
                form.querySelector('.initial-buttons').classList.remove('d-none');
            }
        });

        // ✅ 2. Form Submission
        document.addEventListener('submit', e => {
            if (e.target.classList.contains('action-form') || e.target.classList.contains('hod-member-form')) {
                e.preventDefault();
                const formData = new FormData(e.target);
                const postUrl = new URL(window.location.href);

                fetch(postUrl.href, { method: 'POST', body: formData })
                    .then(response => response.text())
                    .then(() => window.location.reload())
                    .catch(err => alert('Error: ' + err));
            }
        });

        // ✅ 3. Modal Population (View Team)
        document.addEventListener('click', e => {
            if (e.target.classList.contains('view-team-btn')) {
                const teamData = JSON.parse(e.target.dataset.team);
                let html = `
                <div class="table-responsive">
                <table class="table table-bordered table-sm text-center table-striped align-middle mb-0">
                    <thead class="table-light sticky-top">
                        <tr><th>Name</th><th>Reg No</th><th>Year</th><th>Dept</th><th>Sec</th><th>Mentor</th><th>Status</th></tr>
                    </thead><tbody>`;

                teamData.forEach(m => {
                    let statusCell = '';
                    if (m.mentor_status === 'Rejected') {
                        statusCell = `
                            <form method="post" class="hod-member-form d-flex flex-column gap-1">
                                <input type="hidden" name="member_id" value="${m.id}">
                                <input type="hidden" name="od_id" value="${m.od_id}">
                                <input type="hidden" name="action" value="">
                                <button type="submit" class="btn btn-success btn-sm" onclick="this.form.action.value='accept'">Accept</button>
                                <button type="submit" class="btn btn-danger btn-sm" onclick="this.form.action.value='reject'">Reject</button>
                            </form>`;
                    } else {
                        let badge = m.mentor_status.includes('Accepted') ? 'success' : (m.mentor_status.includes('Rejected') ? 'danger' : 'secondary');
                        statusCell = `<span class="badge bg-${badge}">${m.mentor_status}</span>`;
                    }
                    html += `<tr><td>${m.member_name}</td><td>${m.member_regno}</td><td>${m.member_year}</td><td>${m.member_department}</td><td>${m.member_section}</td><td>${m.mentor}</td><td>${statusCell}</td></tr>`;
                });
                html += "</tbody></table></div>";
                document.getElementById("teamModalBody").innerHTML = html;
            }
        });
    </script>
</body>

</html>