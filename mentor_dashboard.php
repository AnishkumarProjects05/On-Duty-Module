<?php
// Mentor Dashboard
require_once __DIR__ . '/includes/session_manager.php';
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'mentor') {
    header("Location: login.php?error=unauthorized");
    exit;
}
$mentorName = $_SESSION['user']['name'];

// --- Get filter values from URL ---
$searchFilter = $_GET['search'] ?? '';
$odTypeFilter = $_GET['od_type'] ?? '';
$monthFilter = $_GET['month'] ?? '';

try {
    $conn = new mysqli('localhost', 'root', '', 'college_db', 3307);
    $conn->set_charset('utf8mb4');

    // --- HANDLE ACCEPT / REJECT ACTIONS ---
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'], $_POST['member_id'])) {
        $member_id = (int) $_POST['member_id'];
        $status = ($_POST['action'] === 'accept') ? "Accepted" : "Rejected";

        // 1. Update the specific team member's status
        $sqlResp = "UPDATE od_team_members SET mentor_status=? WHERE id=? AND mentor=?";
        $stmt = $conn->prepare($sqlResp);
        $stmt->bind_param("sis", $status, $member_id, $mentorName);
        $stmt->execute();
        $stmt->close();

        // 2. Fetch OD ID to check the whole team
        $stmt = $conn->prepare("SELECT od_id FROM od_team_members WHERE id=?");
        $stmt->bind_param("i", $member_id);
        $stmt->execute();
        $result = $stmt->get_result()->fetch_assoc();
        $od_id = $result['od_id'];
        $stmt->close();

        // 3. Check statuses of ALL mentors/members for this OD
        $sqlCheck = "SELECT mentor_status FROM od_team_members WHERE od_id=?";
        $stmt = $conn->prepare($sqlCheck);
        $stmt->bind_param("i", $od_id);
        $stmt->execute();
        $results = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        $anyRejected = false;
        $anyPending = false;
        $allAccepted = true;

        foreach ($results as $r) {
            $s = $r['mentor_status'];
            if ($s === "Rejected") {
                $anyRejected = true;
            }
            if ($s === "Pending" || $s === null) {
                $anyPending = true;
                $allAccepted = false;
            }
            if ($s !== "Accepted") {
                $allAccepted = false;
            }
        }

        // 4. Determine Final Application Status Logic
        if ($anyRejected) {
            $finalStatus = "Mentors Rejected";
        } elseif ($anyPending) {
            $finalStatus = "Pending";
        } else {
            $finalStatus = "Mentors Accepted";
        }

        // Update the main application status
        $sqlUpdate = "UPDATE od_applications SET status=? WHERE id=?";
        $stmt = $conn->prepare($sqlUpdate);
        $stmt->bind_param("si", $finalStatus, $od_id);
        $stmt->execute();
        $stmt->close();

        // --- HOD Notification Logic ---
        if ($finalStatus === 'Mentors Accepted') {
            // Get HOD Email
            $stmt = $conn->prepare(
                "SELECT hods.email, hods.name FROM hods 
                 JOIN od_applications ON od_applications.department = hods.department 
                 WHERE od_applications.id = ? LIMIT 1"
            );
            $stmt->bind_param("i", $od_id);
            $stmt->execute();
            $stmt->bind_result($hodEmail, $hodName);
            $stmt->fetch();
            $stmt->close();

            // Get Mentor Email
            $stmtMentor = $conn->prepare("SELECT mentor_email FROM mentors WHERE name = ?");
            $stmtMentor->bind_param("s", $mentorName);
            $stmtMentor->execute();
            $stmtMentor->bind_result($mentorEmail);
            $stmtMentor->fetch();
            $stmtMentor->close();

            if ($hodEmail && $mentorEmail) {
                require_once 'phpMailer.php';
                $subject = "OD Application Approved by All Mentors (ID: $od_id)";
                $body = "Dear HOD,<br><br>The OD application (ID: <strong>$od_id</strong>) has been <strong>ACCEPTED</strong> by all required mentors.<br>It is now pending your final approval.<br><br>Regards,<br>OD Management System";
                file_put_contents('mail_debug.log', date('[Y-m-d H:i:s] ') . "Sending HOD Notification: OD $od_id strictly approved by all mentors.\n", FILE_APPEND);
                sendEmailToHOD($hodEmail, $hodName, $subject, $body, $mentorEmail, $mentorName);
            }
        }
    }

    // --- FETCH DATA FOR DASHBOARD ---
    $sql = "SELECT t.*, o.od_type, o.od_date, o.from_date, o.to_date, o.from_time, o.to_time, o.purpose, o.college_name, o.event_name, o.status AS od_status
            FROM od_team_members t
            LEFT JOIN od_applications o ON o.id = t.od_id
            WHERE t.mentor = ?";

    $params = [$mentorName];
    $types = "s";

    if (!empty($searchFilter)) {
        $sql .= " AND (t.member_name LIKE ? OR t.member_regno LIKE ?)";
        $searchTerm = "%{$searchFilter}%";
        $params[] = $searchTerm;
        $params[] = $searchTerm;
        $types .= "ss";
    }

    if (!empty($odTypeFilter)) {
        $sql .= " AND o.od_type = ?";
        $params[] = $odTypeFilter;
        $types .= "s";
    }

    if (!empty($monthFilter)) {
        $sql .= " AND DATE_FORMAT(o.from_date, '%Y-%m') = ?";
        $params[] = $monthFilter;
        $types .= "s";
    }

    $sql .= " ORDER BY t.od_id DESC, t.id ASC";

    $stmt = $conn->prepare($sql);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $teamMembers = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    // Fetch all team members grouped by OD for the modal
    $teamByOD = [];
    $sqlAllTeams = "SELECT * FROM od_team_members ORDER BY od_id ASC, id ASC";
    $resultAllTeams = $conn->query($sqlAllTeams);
    while ($row = $resultAllTeams->fetch_assoc()) {
        $teamByOD[$row['od_id']][] = $row;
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
    <title>Mentor OD Review Dashboard</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <style>
        :root {
            --primary-color: #1e88e5;
            --light-bg: #f4f7f9;
            --dark-text: #2c3e50;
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

        /* Filter Bar */
        .filter-bar {
            background: #fff;
            padding: 15px 20px;
            border-radius: 10px;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.06);
            margin-bottom: 20px;
        }

        /* Table Styles */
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

        /* Badges & Buttons */
        .badge {
            font-size: 0.7rem;
            padding: 0.4em 0.8em;
            border-radius: 50rem;
            font-weight: 600;
            min-width: 80px;
            text-transform: uppercase;
        }

        .badge.bg-pending {
            background-color: #ffb300 !important;
            color: #333 !important;
        }

        .badge.bg-accepted {
            background-color: #43a047 !important;
        }

        .badge.bg-rejected {
            background-color: #e53935 !important;
        }

        .badge.bg-reviewed {
            background-color: #03a9f4 !important;
        }

        .badge.bg-secondary {
            background-color: #b0bec5 !important;
        }

        .btn-action {
            font-size: 0.75rem;
            padding: 0.3rem 0.7rem;
            border-radius: 50rem;
            font-weight: 600;
            min-width: 80px;
            transition: all 0.2s;
        }

        .view-more-btn {
            font-size: 0.8rem;
            color: #1e88e5;
            background: none;
            border: none;
            cursor: pointer;
            text-decoration: underline;
        }

        .table-mentor-row {
            background-color: #e6f7ff !important;
            font-weight: 600;
            border-left: 3px solid var(--primary-color);
        }

        /* --- PROFILE PILL STYLES (NEW) --- */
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
            /* No margin right here to keep it tight with logout if needed, controlled by parent gap */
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

        /* --- RESPONSIVE MOBILE VIEW (Fixed Alignment) --- */
        @media (max-width: 991px) {

            /* Header Stack - FIXED ALIGNMENT */
            .dashboard-header {
                flex-direction: column;
                align-items: flex-start;
                gap: 10px;
            }

            /* Changed justify-content to flex-end and added gap to keep profile and logout together */
            .dashboard-header .d-flex {
                width: 100%;
                justify-content: flex-end;
                gap: 15px;
                margin-top: 10px;
            }

            .table-card {
                background: transparent;
                box-shadow: none;
                border: none;
            }

            .table thead {
                display: none;
            }

            .table,
            .table tbody,
            .table tr,
            .table td {
                display: block;
                width: 100%;
            }

            .table tr {
                background: #fff;
                margin-bottom: 20px;
                border-radius: 12px;
                box-shadow: 0 4px 10px rgba(0, 0, 0, 0.05);
                border: 1px solid #dee2e6;
                padding: 15px;
                position: relative;
            }

            .table td {
                display: flex;
                justify-content: space-between;
                align-items: center;
                text-align: right;
                padding: 10px 0;
                border-bottom: 1px solid #f0f0f0;
                min-height: auto;
            }

            .table td::before {
                content: attr(data-label);
                font-weight: 700;
                color: #6c757d;
                font-size: 0.75rem;
                text-transform: uppercase;
                text-align: left;
                min-width: 120px;
                margin-right: 15px;
            }

            .table td[data-label="Purpose"] {
                flex-direction: column;
                align-items: flex-start;
                text-align: left;
            }

            .table td[data-label="Purpose"]::before {
                margin-bottom: 5px;
            }

            .detail-group {
                text-align: left !important;
                width: 100%;
            }

            .table td[data-label="Action"] {
                flex-direction: column;
                align-items: flex-start;
                border-bottom: none;
            }

            .table td[data-label="Action"]::before {
                margin-bottom: 8px;
            }

            .action-form {
                width: 100%;
                justify-content: flex-start !important;
                gap: 10px;
            }

            .table td:last-child {
                border-top: 1px solid #eee;
                margin-top: 10px;
                padding-top: 15px;
                padding-bottom: 0;
                border-bottom: none;
                display: block;
            }

            .table td:last-child::before {
                display: none;
            }

            .table td[data-label="OD ID"] {
                background-color: #f8f9fa;
                margin: -15px -15px 10px -15px;
                padding: 10px 15px;
                border-bottom: 1px solid #e9ecef;
                border-radius: 12px 12px 0 0;
                justify-content: flex-start;
                gap: 10px;
            }

            .table td[data-label="OD ID"]::before {
                min-width: auto;
                margin-right: 5px;
            }
        }
    </style>
</head>

<body>
    <div class="container-fluid py-4">
        <header class="dashboard-header d-flex justify-content-between align-items-center mb-4 pt-3">
            <h2 class="mb-0"><i class="bi bi-speedometer2 me-2"></i>Mentor Review</h2>
            <div class="d-flex align-items-center">
                <div class="profile-expand-wrapper">
                    <div class="profile-initial">
                        <?= htmlspecialchars(substr($mentorName, 0, 1)) ?>
                    </div>
                    <div class="profile-full-name">
                        <?= htmlspecialchars($mentorName) ?>
                    </div>
                </div>

                <a href="logout.php" class="btn btn-outline-secondary btn-sm rounded-pill"><i
                        class="bi bi-box-arrow-right"></i> Logout</a>
            </div>
        </header>

        <div class="filter-bar">
            <form method="GET" action="" class="row g-3 align-items-end">
                <div class="col-12 col-md-4">
                    <label for="search" class="form-label fw-semibold small mb-1">Search by Name / Reg No</label>
                    <input type="text" class="form-control form-control-sm" id="search" name="search"
                        placeholder="Search..." value="<?= htmlspecialchars($searchFilter) ?>">
                </div>
                <div class="col-6 col-md-2">
                    <label for="od_type" class="form-label fw-semibold small mb-1">Type</label>
                    <select class="form-select form-select-sm" id="od_type" name="od_type">
                        <option value="">All</option>
                        <option value="internal" <?= $odTypeFilter === 'internal' ? 'selected' : '' ?>>Internal</option>
                        <option value="external" <?= $odTypeFilter === 'external' ? 'selected' : '' ?>>External</option>
                    </select>
                </div>
                <div class="col-6 col-md-3">
                    <label for="month" class="form-label fw-semibold small mb-1">Month</label>
                    <input type="month" class="form-control form-control-sm" id="month" name="month"
                        value="<?= htmlspecialchars($monthFilter) ?>">
                </div>
                <div class="col-12 col-md-3 d-flex gap-2">
                    <button type="submit" class="btn btn-primary btn-sm flex-grow-1"><i
                            class="bi bi-funnel-fill me-1"></i> Filter</button>
                    <a href="?" class="btn btn-outline-secondary btn-sm flex-grow-1"><i class="bi bi-x-lg me-1"></i>
                        Clear</a>
                </div>
            </form>
        </div>

        <?php if (empty($teamMembers)): ?>
            <div class="alert alert-info text-center shadow-sm rounded-3 py-4">
                <i class="bi bi-info-circle me-2"></i>
                <?php if (!empty($searchFilter) || !empty($odTypeFilter) || !empty($monthFilter)): ?>
                    No OD applications match your current filter criteria.
                <?php else: ?>
                    No OD applications are currently assigned to you for review.
                <?php endif; ?>
            </div>
        <?php else: ?>
            <div class="table-card">
                <div class="table-responsive-lg">
                    <table class="table table-hover align-middle mb-0">
                        <thead>
                            <tr>
                                <th>OD ID</th>
                                <th>Student Name</th>
                                <th>Register No</th>
                                <th>Year/Dept/Sec</th>
                                <th>OD Type</th>
                                <th>Dates & Time</th>
                                <th>Purpose / Event</th>
                                <th>Mentor Status</th>
                                <th>Action</th>
                                <th>Team</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($teamMembers as $member): ?>
                                <tr>
                                    <td data-label="OD ID"><span
                                            class="badge bg-secondary"><?= htmlspecialchars($member['od_id']) ?></span></td>

                                    <td data-label="Student Name"><span
                                            class="fw-bold text-dark"><?= htmlspecialchars($member['member_name']) ?></span>
                                    </td>

                                    <td data-label="Register No"><?= htmlspecialchars($member['member_regno']) ?></td>

                                    <td data-label="Class"><?= htmlspecialchars($member['member_year']) ?> /
                                        <?= htmlspecialchars($member['member_department']) ?> /
                                        <?= htmlspecialchars($member['member_section']) ?></td>

                                    <td data-label="Type"><span
                                            class="badge bg-info text-dark"><?= htmlspecialchars(ucfirst($member['od_type'])) ?></span>
                                    </td>

                                    <td data-label="Date/Time" class="small">
                                        <?php
                                        if ($member['od_type'] === 'internal') {
                                            if (!empty($member['from_time']) && !empty($member['to_time'])) {
                                                echo htmlspecialchars($member['from_date']) . "<br>" . date("h:i A", strtotime($member['from_time'])) . " - " . date("h:i A", strtotime($member['to_time']));
                                            } elseif (!empty($member['from_date']))
                                                echo htmlspecialchars($member['from_date']);
                                        } else {
                                            if (!empty($member['from_date']) && !empty($member['to_date']))
                                                echo htmlspecialchars($member['from_date']) . " to " . htmlspecialchars($member['to_date']);
                                        }
                                        ?>
                                    </td>

                                    <td data-label="Purpose" class="detail-group">
                                        <span class="fw-semibold text-truncate d-block"
                                            style="max-width: 150px; margin-left: auto;">
                                            <?= htmlspecialchars(mb_strimwidth($member['purpose'], 0, 40, '...')) ?>
                                        </span>
                                        <?php if ($member['college_name']): ?>
                                            <span class="small text-muted d-block">@
                                                <?= htmlspecialchars($member['college_name']) ?></span>
                                        <?php else: ?>
                                            <span class="small text-muted d-block">Internal</span>
                                        <?php endif; ?>
                                        <button type="button" class="view-more-btn p-0" data-bs-toggle="modal"
                                            data-bs-target="#purposeModal"
                                            data-purpose="<?= htmlspecialchars($member['purpose']) ?>"
                                            data-event="<?= htmlspecialchars($member['event_name'] ?? '') ?>"
                                            data-college="<?= htmlspecialchars($member['college_name'] ?? '') ?>">View
                                            Details</button>
                                    </td>

                                    <td data-label="Status">
                                        <?php
                                        $mentorStatus = $member['mentor_status'] ?? $member['od_status'];
                                        $badgeClass = match ($mentorStatus) {
                                            'Accepted', 'Mentors Accepted' => 'bg-accepted',
                                            'Rejected', 'Mentors Rejected' => 'bg-rejected',
                                            'Mentors Reviewed' => 'bg-reviewed',
                                            default => 'bg-pending'
                                        };
                                        ?>
                                        <span class="badge <?= $badgeClass ?>"><?= htmlspecialchars($mentorStatus) ?></span>
                                    </td>

                                    <td data-label="Action">
                                        <?php if ($member['mentor_status'] === 'Pending'): ?>
                                            <form method="post"
                                                class="d-flex gap-2 action-form justify-content-center justify-content-lg-start"
                                                data-memberid="<?= $member['id'] ?>">
                                                <input type="hidden" name="member_id" value="<?= $member['id'] ?>">
                                                <input type="hidden" name="action" value="">
                                                <button type="button"
                                                    class="btn btn-outline-success btn-sm btn-action btn-accept flex-fill">Accept</button>
                                                <button type="button"
                                                    class="btn btn-outline-danger btn-sm btn-action btn-reject flex-fill">Reject</button>
                                                <button type="submit"
                                                    class="btn btn-primary btn-sm btn-action btn-confirm d-none flex-fill">Confirm</button>
                                            </form>
                                        <?php else: ?>
                                            <span class="text-muted small fst-italic">Completed</span>
                                        <?php endif; ?>
                                    </td>

                                    <td data-label="Team">
                                        <button type="button"
                                            class="btn btn-outline-primary btn-sm btn-action view-team-btn w-100"
                                            data-team='<?= json_encode($teamByOD[$member['od_id']] ?? [], JSON_HEX_APOS | JSON_HEX_QUOT) ?>'
                                            data-mentor="<?= htmlspecialchars($mentorName) ?>" data-bs-toggle="modal"
                                            data-bs-target="#teamModal">
                                            <i class="bi bi-people-fill me-1"></i> View Team
                                        </button>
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
                <div class="modal-header">
                    <h5 class="modal-title" id="teamModalLabel"><i class="bi bi-people-fill me-2"></i> Team Status</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"
                        aria-label="Close"></button>
                </div>
                <div class="modal-body p-0" id="teamModalBody"></div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="purposeModal" tabindex="-1" aria-labelledby="purposeModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-md modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="purposeModalLabel"><i class="bi bi-info-circle me-2"></i> Details</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"
                        aria-label="Close"></button>
                </div>
                <div class="modal-body" id="purposeModalBody"></div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        document.querySelectorAll('.action-form').forEach(form => {
            const btnAccept = form.querySelector('.btn-accept');
            const btnReject = form.querySelector('.btn-reject');
            const btnConfirm = form.querySelector('.btn-confirm');
            const hiddenAction = form.querySelector('input[name="action"]');

            const setActionStyle = (targetButton, action) => {
                form.querySelectorAll('.btn-action').forEach(btn => {
                    btn.classList.remove('btn-primary', 'btn-danger');
                    if (btn.classList.contains('btn-outline-success')) btn.classList.add('btn-outline-success');
                    if (btn.classList.contains('btn-outline-danger')) btn.classList.add('btn-outline-danger');
                });
                if (action === 'accept') {
                    targetButton.classList.remove('btn-outline-success');
                    targetButton.classList.add('btn-primary');
                } else if (action === 'reject') {
                    targetButton.classList.remove('btn-outline-danger');
                    targetButton.classList.add('btn-danger');
                }
                btnConfirm.classList.remove('d-none');
            };

            btnAccept.addEventListener('click', () => { hiddenAction.value = 'accept'; setActionStyle(btnAccept, 'accept'); });
            btnReject.addEventListener('click', () => { hiddenAction.value = 'reject'; setActionStyle(btnReject, 'reject'); });

            form.addEventListener('submit', (e) => {
                e.preventDefault();
                const formData = new FormData(form);
                form.querySelectorAll('button').forEach(btn => btn.disabled = true);
                btnConfirm.innerHTML = `<span class="spinner-border spinner-border-sm"></span>`;
                const currentUrl = new URL(window.location.href);
                fetch(currentUrl.pathname + currentUrl.search, { method: 'POST', body: formData })
                    .then(res => res.text()).then(() => window.location.reload())
                    .catch(error => { alert('Error.'); window.location.reload(); });
            });
        });

        document.querySelectorAll('.view-team-btn').forEach(btn => {
            btn.addEventListener('click', () => {
                const teamData = JSON.parse(btn.dataset.team);
                const currentMentor = btn.dataset.mentor;
                let tableHtml = `<div class="table-responsive"><table class="table table-striped table-hover align-middle text-center table-sm mb-0"><thead class="table-light"><tr><th>Name</th><th>Reg No</th><th>Mentor</th><th>Status</th></tr></thead><tbody>`;
                teamData.forEach(member => {
                    const highlight = (member.mentor === currentMentor) ? "table-mentor-row" : "";
                    let badgeClass = 'bg-pending';
                    let st = (member.mentor_status ?? "Pending").toLowerCase();
                    if (st.includes('accepted')) badgeClass = 'bg-accepted';
                    else if (st.includes('rejected')) badgeClass = 'bg-rejected';

                    tableHtml += `<tr class="${highlight}"><td><span class="text-dark fw-semibold">${member.member_name}</span></td><td>${member.member_regno}</td><td>${member.mentor}</td><td><span class="badge ${badgeClass}">${member.mentor_status ?? "Pending"}</span></td></tr>`;
                });
                tableHtml += "</tbody></table></div>";
                document.getElementById("teamModalBody").innerHTML = tableHtml;
            });
        });

        document.querySelectorAll('.view-more-btn').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var purpose = btn.getAttribute('data-purpose');
                var event = btn.getAttribute('data-event');
                var college = btn.getAttribute('data-college');
                document.getElementById('purposeModalBody').innerHTML = `<div class="mb-3"><strong>Purpose:</strong><div class="text-dark border p-2 rounded bg-light" style="white-space: pre-wrap;">${purpose ? purpose : '—'}</div></div><div class="mb-2"><strong>Event Name:</strong> <span class="text-dark">${event ? event : '—'}</span></div><div><strong>College Name:</strong> <span class="text-dark">${college ? college : '—'}</span></div>`;
            });
        });
    </script>
</body>

</html>