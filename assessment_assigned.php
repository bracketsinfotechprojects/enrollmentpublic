<?php
include('includes/dbconnect.php');

session_start();
if(!isset($_SESSION['user_id']) || $_SESSION['user_id'] === ''){
    header('Location: student_login.php');
    exit;
}

$user_type = @$_SESSION['user_type'];
// Allow admin (1) and staff (2) to access
if($user_type !== 1 && $user_type !== 2){
    header("Location: dashboard.php");
    exit;
}

$assessment_id = isset($_GET['id']) ? intval($_GET['id']) : 0;

$assessment = null;
if($assessment_id > 0){
    $res = mysqli_query($connection, "SELECT * FROM assessment WHERE assessment_id = $assessment_id LIMIT 1");
    if($res && mysqli_num_rows($res) > 0){
        $assessment = mysqli_fetch_assoc($res);
    } else {
        header("Location: assessment_list.php");
        exit;
    }
}

$where_clause = $assessment_id > 0 ? "WHERE aa.assessment_id = $assessment_id" : "WHERE 1=1";
$params = [];
$param_types = "";

$date_from   = isset($_GET['date_from']) ? trim($_GET['date_from']) : '';
$date_to     = isset($_GET['date_to'])   ? trim($_GET['date_to'])   : '';
$date_single = isset($_GET['date'])      ? trim($_GET['date'])      : '';

if($date_single !== '' && $date_from === '' && $date_to === ''){
    $where_clause .= " AND DATE(aa.assigned_date) = ?";
    $params[] = $date_single;
    $param_types .= 's';
} else {
    if($date_from !== ''){
        $where_clause .= " AND DATE(aa.assigned_date) >= ?";
        $params[] = $date_from;
        $param_types .= 's';
    }
    if($date_to !== ''){
        $where_clause .= " AND DATE(aa.assigned_date) <= ?";
        $params[] = $date_to;
        $param_types .= 's';
    }
}
$has_date_filters = ($date_from !== '' || $date_to !== '' || $date_single !== '');

$search_query = isset($_GET['search']) ? trim($_GET['search']) : '';
if($search_query !== ''){
    $search_like = "%$search_query%";
    $where_clause .= " AND (se.st_name LIKE ? OR se.st_surname LIKE ? OR se.st_email LIKE ? OR cd.st_enquiry_id LIKE ?)";
    $params = array_merge($params, array_fill(0, 4, $search_like));
    $param_types .= str_repeat('s', 4);
}

$assignments = array();
$query = "SELECT
            aa.id,
            aa.assessment_id,
            aa.student_enrol_id,
            aa.assigned_date,
            aa.attempt_count,
            aa.assign_status,
            a.assessment_name,
            a.assessment_unique_id,
            a.duration,
            a.marks as assessment_total_marks,
            a.passing_marks,
            COALESCE(se.st_name, '') as st_given_name,
            COALESCE(se.st_surname, '') as st_surname,
            COALESCE(cd.st_enquiry_id, '') as st_unique_id,
            COALESCE(se.st_email, '') as st_email
          FROM assessment_assignments aa
          INNER JOIN assessment a ON aa.assessment_id = a.assessment_id
          LEFT JOIN counseling_details cd ON cd.student_user_id = aa.student_enrol_id
          LEFT JOIN student_enquiry se ON se.st_enquiry_id = cd.st_enquiry_id
          $where_clause
          AND aa.assign_status = 'active'
          AND NOT EXISTS (
              SELECT 1 FROM assessment_submissions s
              WHERE s.assessment_id = aa.assessment_id
                AND s.student_enrol_id = aa.student_enrol_id
          )
          ORDER BY aa.assigned_date DESC";

if($param_types){
    $stmt = mysqli_prepare($connection, $query);
    mysqli_stmt_bind_param($stmt, $param_types, ...$params);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
} else {
    $result = mysqli_query($connection, $query);
}

if($result && mysqli_num_rows($result) > 0){
    while($row = mysqli_fetch_assoc($result)){
        $assignments[] = $row;
    }
}

$all_assessments = [];
$assessments_query = "SELECT assessment_id, assessment_unique_id, assessment_name FROM assessment WHERE status = 0 ORDER BY assessment_name";
$assessments_result = mysqli_query($connection, $assessments_query);
if($assessments_result){
    while($row = mysqli_fetch_assoc($assessments_result)){
        $all_assessments[] = $row;
    }
}

$total_pending = count($assignments);
?>
<!doctype html>
<html lang="en">

    <head>
        <meta charset="utf-8" />
        <title><?php echo $assessment ? 'Assigned: ' . htmlspecialchars($assessment['assessment_name']) : 'Assigned Assessments'; ?></title>
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <meta content="Premium Multipurpose Admin & Dashboard Template" name="description" />
        <meta content="Themesdesign" name="author" />
        <link rel="shortcut icon" href="assets/images/favicon.ico">
        <?php include('includes/app_includes.php'); ?>
        <style>
            .result-card { transition: transform 0.2s, box-shadow 0.2s; border-left: 4px solid transparent; }
            .result-card:hover { transform: translateY(-2px); box-shadow: 0 4px 12px rgba(0,0,0,0.1); }
            .status-pending { border-left-color: #0dcaf0; }
            .filter-section { background-color: #f8f9fa; padding: 1rem; border-radius: 8px; margin-bottom: 1.5rem; }
            .table-hover tbody tr:hover { background-color: rgba(0,0,0,0.02); }
        </style>
    </head>

    <body data-topbar="colored">

        <div class="main-wrapper">
            <?php include('includes/header.php'); ?>
            <?php include('includes/sidebar.php'); ?>

            <div class="page-wrapper">
                <div class="content pb-0">
                    <div class="container-fluid">

                        <div class="row">
                            <div class="col-12">
                                <div class="page-title-box d-sm-flex align-items-center justify-content-between">
                                    <h4 class="mb-sm-0">
                                        <?php if($assessment): ?>
                                        Assigned: <?php echo htmlspecialchars($assessment['assessment_name']); ?>
                                        <?php else: ?>
                                        Assigned Assessments (Pending / Not Attempted)
                                        <?php endif; ?>
                                    </h4>
                                    <div class="page-title-right">
                                        <ol class="breadcrumb m-0">
                                            <li class="breadcrumb-item"><a href="dashboard.php">Dashboard</a></li>
                                            <?php if($assessment): ?>
                                            <li class="breadcrumb-item"><a href="assessment_list.php">Assessments</a></li>
                                            <li class="breadcrumb-item active">Assigned</li>
                                            <?php else: ?>
                                            <li class="breadcrumb-item active">Assigned Assessments</li>
                                            <?php endif; ?>
                                        </ol>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Filter Section -->
                        <div class="filter-section">
                            <form method="GET" class="row g-3 align-items-end">
                                <?php if($assessment): ?>
                                <input type="hidden" name="id" value="<?php echo $assessment_id; ?>">
                                <?php endif; ?>
                                <div class="col-md-4">
                                    <label class="form-label">Search Student</label>
                                    <input type="text" name="search" class="form-control" placeholder="Search by name, ID or email..." value="<?php echo htmlspecialchars($search_query); ?>">
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label">Filter by Assessment</label>
                                    <select name="id" class="form-select" onchange="this.form.submit()">
                                        <option value="">All Assessments</option>
                                        <?php foreach($all_assessments as $asm): ?>
                                        <option value="<?php echo $asm['assessment_id']; ?>" <?php echo $assessment_id == $asm['assessment_id'] ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($asm['assessment_unique_id'] ?: 'ID-'.$asm['assessment_id']); ?> -
                                            <?php echo htmlspecialchars($asm['assessment_name']); ?>
                                        </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-2">
                                    <label class="form-label">Date</label>
                                    <input type="date" name="date" class="form-control" value="<?php echo htmlspecialchars($date_single); ?>" title="Filter by exact assigned date">
                                </div>
                                <div class="col-md-2">
                                    <label class="form-label">Date From</label>
                                    <input type="date" name="date_from" class="form-control" value="<?php echo htmlspecialchars($date_from); ?>">
                                </div>
                                <div class="col-md-2">
                                    <label class="form-label">Date To</label>
                                    <input type="date" name="date_to" class="form-control" value="<?php echo htmlspecialchars($date_to); ?>">
                                </div>
                                <div class="col-md-3">
                                    <button type="submit" class="btn btn-primary">
                                        <i class="ti ti-search me-1"></i>Filter
                                    </button>
                                    <?php if($assessment_id || $search_query !== '' || $has_date_filters): ?>
                                    <a href="assessment_assigned.php" class="btn btn-outline-secondary">
                                        <i class="ti ti-x me-1"></i>Clear
                                    </a>
                                    <?php endif; ?>
                                </div>
                            </form>
                        </div>

                        <?php if($total_pending > 0): ?>
                        <!-- Statistics Card -->
                        <div class="row mb-4">
                            <div class="col-md-3">
                                <div class="card stats-card border-info">
                                    <div class="card-body">
                                        <div class="d-flex align-items-center">
                                            <div class="flex-shrink-0 bg-info bg-opacity-10 rounded p-3 me-3">
                                                <i class="ti ti-clock text-info fs-4"></i>
                                            </div>
                                            <div>
                                                <h6 class="text-muted mb-1">Pending / Not Attempted</h6>
                                                <h4 class="mb-0"><?php echo $total_pending; ?></h4>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Assigned Table -->
                        <div class="row">
                            <div class="col-12">
                                <div class="card">
                                    <div class="card-body">
                                        <div class="table-responsive">
                                            <table class="table table-hover table-striped">
                                                <thead>
                                                    <tr>
                                                        <?php if(!$assessment): ?>
                                                        <th>Assessment</th>
                                                        <?php endif; ?>
                                                        <th>Student</th>
                                                        <th>Student ID</th>
                                                        <th class="text-center">Attempt</th>
                                                        <th class="text-center">Assigned Date</th>
                                                        <th class="text-center">Status</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    <?php foreach($assignments as $row):
                                                        $studentName = trim(($row['st_given_name'] ?? '') . ' ' . ($row['st_surname'] ?? '')) ?: 'N/A';
                                                        $studentId = $row['st_unique_id'] ?: 'N/A';
                                                        $assignedAt = !empty($row['assigned_date']) ? date('d/m/Y h:i A', strtotime($row['assigned_date'])) : 'N/A';
                                                    ?>
                                                    <tr class="status-pending">
                                                        <?php if(!$assessment): ?>
                                                        <td>
                                                            <strong><?php echo htmlspecialchars($row['assessment_name']); ?></strong>
                                                            <br><small class="text-muted"><?php echo htmlspecialchars($row['assessment_unique_id'] ?? 'N/A'); ?></small>
                                                        </td>
                                                        <?php endif; ?>
                                                        <td>
                                                            <?php echo htmlspecialchars($studentName); ?>
                                                            <br><small class="text-muted"><?php echo htmlspecialchars($row['st_email'] ?? 'N/A'); ?></small>
                                                        </td>
                                                        <td><?php echo htmlspecialchars($studentId); ?></td>
                                                        <td class="text-center"><?php echo intval($row['attempt_count']); ?></td>
                                                        <td class="text-center"><?php echo $assignedAt; ?></td>
                                                        <td class="text-center"><span class="badge bg-info">Not Attempted</span></td>
                                                    </tr>
                                                    <?php endforeach; ?>
                                                </tbody>
                                            </table>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <?php else: ?>
                        <div class="row">
                            <div class="col-12">
                                <div class="text-center py-5">
                                    <i class="ti ti-clipboard-off fs-1 text-muted mb-3"></i>
                                    <h5>No Pending Assignments Found</h5>
                                    <p class="text-muted">
                                        <?php if($assessment): ?>
                                        All students assigned to this assessment have either attempted or completed it.
                                        <?php else: ?>
                                        There are no assigned assessments awaiting attempt right now.
                                        <?php endif; ?>
                                    </p>
                                </div>
                            </div>
                        </div>
                        <?php endif; ?>

                    </div>
                </div>
            </div>
        </div>

        <div class="rightbar-overlay"></div>
        <?php include('includes/footer_includes.php'); ?>
    </body>
</html>
