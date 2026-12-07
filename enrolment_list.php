<?php
include('includes/dbconnect.php');
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['user_id'] === '') {
    header('Location: index.php');
    exit;
}
if (@$_SESSION['user_type'] != 1 && @$_SESSION['user_type'] != 2) {
    header('Location: dashboard.php');
    exit;
}

$search        = isset($_GET['search'])    ? trim($_GET['search'])    : '';
$filter_status = isset($_GET['status'])    ? trim($_GET['status'])    : '';
$date_from     = isset($_GET['date_from']) ? trim($_GET['date_from']) : '';
$date_to       = isset($_GET['date_to'])   ? trim($_GET['date_to'])   : '';
$date_single   = isset($_GET['date'])      ? trim($_GET['date'])      : '';

$where = "WHERE 1=1";

if ($search !== '') {
    $s = mysqli_real_escape_string($connection, $search);
    $where .= " AND (office_student_id LIKE '%$s%' OR given_name LIKE '%$s%' OR surname LIKE '%$s%' OR email_address LIKE '%$s%' OR mobile_num LIKE '%$s%' OR enquiry_id LIKE '%$s%')";
}
if ($filter_status !== '') {
    $fs = mysqli_real_escape_string($connection, $filter_status);
    $where .= " AND updated_status = '$fs'";
}
if ($date_single !== '' && $date_from === '' && $date_to === '') {
    $ds = mysqli_real_escape_string($connection, $date_single);
    $where .= " AND DATE(created_at) = '$ds'";
} else {
    if ($date_from !== '') {
        $df = mysqli_real_escape_string($connection, $date_from);
        $where .= " AND DATE(created_at) >= '$df'";
    }
    if ($date_to !== '') {
        $dt = mysqli_real_escape_string($connection, $date_to);
        $where .= " AND DATE(created_at) <= '$dt'";
    }
}

$has_filters = ($search !== '' || $filter_status !== '' || $date_from !== '' || $date_to !== '' || $date_single !== '');

// Auto-add manual_pass_reason column if missing
$col_check = mysqli_query($connection, "SHOW COLUMNS FROM assessment_assignments LIKE 'manual_pass_reason'");
if ($col_check && mysqli_num_rows($col_check) === 0) {
    mysqli_query($connection, "ALTER TABLE assessment_assignments ADD COLUMN manual_pass_reason TEXT DEFAULT NULL");
}

$result = mysqli_query($connection, "SELECT * FROM enrolment_form_new $where ORDER BY created_at DESC");
$rows   = [];
if ($result) {
    while ($row = mysqli_fetch_assoc($result)) $rows[] = $row;
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Enrolment List – National College Australia</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="shortcut icon" href="assets/images/favicon.ico">
    <?php include('includes/app_includes.php'); ?>
    <style>
        /* Course: theme sets nowrap on every .table td — let long titles wrap inside this column only; row grows to fit */
        .enrolment-list-table tbody tr td{ vertical-align: middle; }
        .enrolment-list-table tbody tr td.col-enrol-course{
            white-space: normal;
            overflow-wrap: break-word;
            word-break: normal;
            min-width: 220px;
        }
        /* Action column: single ⋮ menu button (same as View Enquiries) */
        .enrol-actions .enrol-menu-btn{
            width: 2.125rem;
            height: 2.125rem;
            padding: 0;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            border-radius: 50%;
            border-color: transparent;
            background: transparent;
        }
        .enrol-actions .enrol-menu-btn:hover,
        .enrol-actions .enrol-menu-btn.show{
            background: var(--bs-secondary-bg, #e9ecef);
        }
        .enrol-actions .enrol-menu-btn i.ti{
            font-size: 1.2rem;
            line-height: 1;
        }
        .enrol-menu{
            min-width: 11rem;
            font-size: 0.875rem;
            z-index: 1060;
        }
        .enrol-menu .dropdown-item{
            display: flex;
            align-items: center;
            padding: 0.45rem 1rem;
        }
        .enrol-menu .dropdown-item i.ti{ font-size: 1rem; }
        #enrolment_table_paginate .page-item.previous .page-link,
        #enrolment_table_paginate .page-item.next .page-link {
            width: auto !important;
            min-width: 38px;
            padding: 0 14px;
            border-radius: 999px !important;
        }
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
                            <h4 class="mb-sm-0">Enrolment List</h4>
                            <div class="page-title-right">
                                <ol class="breadcrumb m-0">
                                    <li class="breadcrumb-item"><a href="dashboard.php">Dashboard</a></li>
                                    <li class="breadcrumb-item active">Enrolment List</li>
                                </ol>
                            </div>
                        </div>
                    </div>
                </div>

                <?php if (isset($_GET['export_empty'])): ?>
                <div class="alert alert-warning alert-dismissible fade show" role="alert">
                    <i class="ti ti-alert-triangle me-1"></i>
                    There are no enrolment records to export<?php echo $has_filters ? ' for the applied filters' : ''; ?>.
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
                <?php endif; ?>

                <!-- Filters -->
                <div class="row mb-3">
                    <div class="col-12">
                        <div class="card">
                            <div class="card-body py-2">
                                <form method="GET" id="filterForm">
                                    <div class="d-flex gap-2 align-items-end flex-wrap">

                                        <!-- Search -->
                                        <div style="min-width:220px;flex:1 1 220px;">
                                            <label class="form-label form-label-sm mb-1 text-muted">Search</label>
                                            <input type="text" name="search" class="form-control form-control-sm"
                                                   placeholder="Name, ID, email, mobile…"
                                                   value="<?php echo htmlspecialchars($search); ?>">
                                        </div>

                                        <!-- Status -->
                                        <div style="min-width:160px;flex:0 0 160px;">
                                            <label class="form-label form-label-sm mb-1 text-muted">Status</label>
                                            <select name="status" class="form-select form-select-sm">
                                                <option value="">All Statuses</option>
                                                <option value="pending"       <?php echo $filter_status==='pending'       ?'selected':''; ?>>Pending</option>
                                                <option value="raise_query"   <?php echo $filter_status==='raise_query'   ?'selected':''; ?>>Query Raised</option>
                                                <option value="resolve_query" <?php echo $filter_status==='resolve_query' ?'selected':''; ?>>Query Resolved</option>
                                                <option value="completed"     <?php echo $filter_status==='completed'     ?'selected':''; ?>>Completed</option>
                                                <option value="cancelled"     <?php echo $filter_status==='cancelled'     ?'selected':''; ?>>Cancelled</option>
                                            </select>
                                        </div>

                                        <!-- Single Date -->
                                        <div style="min-width:150px;flex:0 0 150px;">
                                            <label class="form-label form-label-sm mb-1 text-muted">Date</label>
                                            <input type="date" name="date" class="form-control form-control-sm"
                                                   value="<?php echo htmlspecialchars($date_single); ?>"
                                                   title="Filter by exact date">
                                        </div>

                                        <!-- Date From -->
                                        <div style="min-width:150px;flex:0 0 150px;">
                                            <label class="form-label form-label-sm mb-1 text-muted">Date From</label>
                                            <input type="date" name="date_from" class="form-control form-control-sm"
                                                   value="<?php echo htmlspecialchars($date_from); ?>">
                                        </div>

                                        <!-- Date To -->
                                        <div style="min-width:150px;flex:0 0 150px;">
                                            <label class="form-label form-label-sm mb-1 text-muted">Date To</label>
                                            <input type="date" name="date_to" class="form-control form-control-sm"
                                                   value="<?php echo htmlspecialchars($date_to); ?>">
                                        </div>

                                        <!-- Actions -->
                                        <div class="d-flex gap-2 align-items-end" style="flex-shrink:0;">
                                            <button type="submit" class="btn btn-primary btn-sm">
                                                <i class="ti ti-filter me-1"></i>Apply
                                            </button>
                                            <?php if ($has_filters): ?>
                                            <a href="enrolment_list.php" class="btn btn-outline-secondary btn-sm">
                                                <i class="ti ti-x me-1"></i>Clear
                                            </a>
                                            <?php endif; ?>
                                             <?php $export_query = $_GET; unset($export_query['export_empty']); ?>
                                             <a href="enrolment_export_excel.php?<?php echo htmlspecialchars(http_build_query($export_query)); ?>" class="btn btn-outline-success btn-sm"
                                                <?php if (count($rows) === 0): ?>onclick="alert('There are no enrolment records to export<?php echo $has_filters ? ' for the applied filters' : ''; ?>.'); return false;"<?php endif; ?>>
                                                 <i class="ti ti-file-spreadsheet me-1"></i>Export Excel
                                             </a>
                                             <a href="latest_enrolment.php" class="btn btn-success btn-sm">
                                                 <i class="ti ti-plus me-1"></i>New Enrolment
                                             </a>
                                        </div>

                                    </div>
                                    <?php if ($has_filters): ?>
                                    <div class="mt-2 d-flex gap-2 flex-wrap">
                                        <?php if ($search !== ''): ?>
                                        <span class="badge bg-primary">Search: <?php echo htmlspecialchars($search); ?></span>
                                        <?php endif; ?>
                                        <?php if ($filter_status !== ''): ?>
                                        <?php $slabels=['pending'=>'Pending','raise_query'=>'Query Raised','resolve_query'=>'Query Resolved','completed'=>'Completed']; ?>
                                        <span class="badge bg-info text-dark">Status: <?php echo $slabels[$filter_status] ?? $filter_status; ?></span>
                                        <?php endif; ?>
                                        <?php if ($date_single !== ''): ?>
                                        <span class="badge bg-secondary">Date: <?php echo date('d/m/Y', strtotime($date_single)); ?></span>
                                        <?php endif; ?>
                                        <?php if ($date_from !== ''): ?>
                                        <span class="badge bg-secondary">From: <?php echo date('d/m/Y', strtotime($date_from)); ?></span>
                                        <?php endif; ?>
                                        <?php if ($date_to !== ''): ?>
                                        <span class="badge bg-secondary">To: <?php echo date('d/m/Y', strtotime($date_to)); ?></span>
                                        <?php endif; ?>
                                    </div>
                                    <?php endif; ?>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Table -->
                <div class="row">
                    <div class="col-12">
                        <div class="card">
                            <div class="card-body">
                                <div class="table-responsive">
                                    <table id="enrolment_table" class="table table-hover table-striped mb-0 enrolment-list-table" style="width:100%">
                                        <thead class="table-light">
                                            <tr>
                                                <th>#</th>
                                                <th>Status</th>
                                                <th>Student ID</th>
                                                <th>Name</th>
                                                <th>Email / Mobile</th>
                                                <th>Course</th>
                                                <th>Submitted By</th>
                                                <th>Date</th>
                                                <th class="text-center" style="width:64px">Action</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php if (count($rows) > 0): ?>
                                            <?php foreach ($rows as $i => $r):
                                                $courses_arr = json_decode($r['courses'] ?? '[]', true);
                                                $course_label = '';
                                                if (!empty($courses_arr)) {
                                                    $cids = array_map('intval', $courses_arr);
                                                    $in   = implode(',', $cids);
                                                    $cr   = mysqli_query($connection, "SELECT course_name, course_sname FROM courses WHERE course_id IN ($in)");
                                                    $names = [];
                                                    while ($c = mysqli_fetch_assoc($cr)) {
                                                        $code = trim((string)($c['course_name'] ?? ''));
                                                        $name = trim((string)($c['course_sname'] ?? ''));
                                                        $names[] = ($code !== '' && strtolower($code) !== 'null') ? ($code . ' ' . $name) : $name;
                                                    }
                                                    $course_label = implode(', ', $names);
                                                }

                                                $is_manual_pass   = false;
                                                $manual_pass_reason = '';
                                                if (!empty($r['student_user_id'])) {
                                                    $sid = intval($r['student_user_id']);
                                                    $mp  = mysqli_query($connection, "SELECT manual_pass_reason FROM assessment_assignments WHERE student_enrol_id = $sid AND passing_status = 'manual_pass' LIMIT 1");
                                                    if ($mp && mysqli_num_rows($mp) > 0) {
                                                        $is_manual_pass     = true;
                                                        $mp_row             = mysqli_fetch_assoc($mp);
                                                        $manual_pass_reason = $mp_row['manual_pass_reason'] ?? '';
                                                    }
                                                }
                                            ?>
                                            <tr>
                                                <td><?php echo $i + 1; ?></td>
                                                <td>
                                                    <?php
                                                    $us = $r['updated_status'] ?? '';
                                                    if ($us === 'completed'): ?>
                                                    <span class="badge bg-success">Completed</span>
                                                    <?php elseif ($us === 'resolve_query'): ?>
                                                    <span class="badge bg-primary">Query Resolved</span>
                                                    <?php elseif ($us === 'raise_query'): ?>
                                                    <span class="badge bg-danger">Query Raised</span>
                                                    <?php elseif ($us === 'pending'): ?>
                                                    <span class="badge bg-warning text-dark">Pending</span>
                                                    <?php elseif ($us === 'cancelled'): ?>
                                                    <span class="badge bg-danger">Cancelled</span>
                                                    <?php else: ?>
                                                    <span class="badge bg-secondary">—</span>
                                                     <?php endif; ?>
                                                </td>
                                                <td><span class="badge bg-primary"><?php echo htmlspecialchars($r['office_student_id'] ?: '—'); ?></span></td>
                                                <td>
                                                    <?php echo htmlspecialchars(trim($r['given_name'] . ' ' . $r['surname']) ?: '—'); ?>
                                                    <?php if ($r['enquiry_id']): ?>
                                                    <br><small class="text-muted">Enquiry: <?php echo htmlspecialchars($r['enquiry_id']); ?></small>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <?php echo htmlspecialchars($r['email_address'] ?: '—'); ?>
                                                    <?php if ($r['mobile_num']): ?>
                                                    <br><small class="text-muted"><?php echo htmlspecialchars($r['mobile_num']); ?></small>
                                                    <?php endif; ?>
                                                </td>
                                                <td class="col-enrol-course"><small><?php echo htmlspecialchars($course_label ?: '—'); ?></small></td>
                                                <td>
                                                    <small>
                                                        <?php echo htmlspecialchars($r['username'] ?: '—'); ?>
                                                        <br><span class="badge bg-secondary"><?php echo htmlspecialchars($r['user_type']); ?></span>
                                                    </small>
                                                </td>
                                                <td><small><?php echo date('d/m/Y', strtotime($r['created_at'])); ?></small></td>
                                                <td class="text-center">
                                                    <!-- Action column: single ⋮ menu (same as View Enquiries). Fixed popper strategy so the menu is not clipped by .table-responsive -->
                                                    <div class="dropdown enrol-actions">
                                                        <button type="button" class="btn btn-sm btn-light enrol-menu-btn" data-bs-toggle="dropdown" data-bs-popper-config='{"strategy":"fixed"}' aria-expanded="false" title="Actions" aria-label="Actions for enrolment <?php echo (int) $r['id']; ?>"><i class="ti ti-dots-vertical"></i></button>
                                                        <ul class="dropdown-menu dropdown-menu-end shadow-sm enrol-menu">
                                                            <li><a class="dropdown-item" href="enrolment_view.php?id=<?php echo (int) $r['id']; ?>"><i class="ti ti-eye me-2"></i>View</a></li>
                                                            <?php if ($is_manual_pass): ?>
                                                            <li><button type="button" class="dropdown-item btn-manual-pass"
                                                                data-reason="<?php echo htmlspecialchars($manual_pass_reason ?: 'No reason provided.'); ?>"
                                                                data-student="<?php echo htmlspecialchars(trim($r['given_name'] . ' ' . $r['surname'])); ?>"><i class="ti ti-rosette-discount-check me-2"></i>Manual Pass</button></li>
                                                            <?php endif; ?>
                                                            <?php if ((int)@$_SESSION['user_type'] === 1 && $us !== 'cancelled' && ($r['status'] ?? '') !== 'cancelled'): ?>
                                                            <li><hr class="dropdown-divider"></li>
                                                            <li><a class="dropdown-item text-danger" href="enrolment_cancel.php?id=<?php echo (int) $r['id']; ?>" onclick="return confirm('Are you sure you want to cancel this enrolment?')"><i class="ti ti-x me-2"></i>Cancel Enrolment</a></li>
                                                            <?php endif; ?>
                                                            <?php if (($us === 'cancelled' || ($r['status'] ?? '') === 'cancelled') && (@$_SESSION['user_type'] == 1 || @$_SESSION['user_type'] == 2)): ?>
                                                            <li><hr class="dropdown-divider"></li>
                                                            <li><a class="dropdown-item text-success" href="enrolment_reactivate.php?id=<?php echo (int) $r['id']; ?>" onclick="return confirm('Reactivate / Reaccept this cancelled enrolment for admission?')"><i class="ti ti-rotate-clockwise me-2"></i>Reactivate / Reaccept</a></li>
                                                            <?php endif; ?>
                                                        </ul>
                                                    </div>
                                                </td>
                                            </tr>
                                            <?php endforeach; ?>
                                            <?php endif; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

            </div>
        </div>
    </div>
</div>

<div class="rightbar-overlay"></div>

<!-- Manual Pass Reason Modal -->
<div class="modal fade" id="manualPassModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header bg-success text-white">
                <h5 class="modal-title"><i class="ti ti-rosette-discount-check me-2"></i> Manual Pass</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p class="mb-1 text-muted small">Student</p>
                <p class="fw-semibold mb-3" id="mp-student-name"></p>
                <p class="mb-1 text-muted small">Reason for Manual Pass</p>
                <div id="mp-reason" class="p-3 bg-light rounded" style="white-space:pre-wrap;"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<?php include('includes/footer_includes.php'); ?>
<script>
$(document).ready(function() {
    $('#enrolment_table').DataTable({
        pageLength: 10,
        lengthMenu: [10, 20, 50],
        paging: true,
        info: true,
        ordering: true,
        searching: false,
        order: [],
        columnDefs: [
            { orderable: false, targets: [0, 8] }
        ],
        language: {
            emptyTable: 'No enrolments found<?php echo $has_filters ? ' matching the applied filters' : ''; ?>.',
            zeroRecords: 'No enrolments found<?php echo $has_filters ? ' matching the applied filters' : ''; ?>.',
            paginate: {
                previous: 'Previous',
                next: 'Next'
            }
        },
        drawCallback: function() {
            $('.dataTables_paginate > .pagination').addClass('pagination-rounded');
            var pages = this.api().page.info().pages;
            $(this.api().table().container()).find('.paginate_button.previous, .paginate_button.next').toggle(pages > 1);
        }
    });
});
$(document).on('click', '.btn-manual-pass', function(){
    $('#mp-student-name').text($(this).data('student') || '—');
    $('#mp-reason').text($(this).data('reason') || 'No reason provided.');
    new bootstrap.Modal(document.getElementById('manualPassModal')).show();
});
</script>
</body>
</html>
