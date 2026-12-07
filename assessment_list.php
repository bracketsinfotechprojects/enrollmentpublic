<?php
include('includes/dbconnect.php');
session_start();

if(@$_SESSION['user_type']!='' && @$_SESSION['user_type']!=1){
    header('Location: index.php');
    exit;
}

$search     = trim($_GET['q'] ?? '');
$search_esc = mysqli_real_escape_string($connection, $search);
$where      = $search_esc !== '' ? "WHERE assessment_name LIKE '%$search_esc%' OR assessment_unique_id LIKE '%$search_esc%'" : '';

$res = mysqli_query($connection,
    "SELECT * FROM `assessment` $where ORDER BY created_date DESC"
);

$assessments = [];
if ($res) {
    while ($row = mysqli_fetch_assoc($res)) {
        $assessments[] = $row;
    }
}
$total = count($assessments);

$status_labels = [0 => 'Draft', 1 => 'Active', 2 => 'Inactive'];
$status_badges = [0 => 'badge-draft', 1 => 'badge-active', 2 => 'badge-inactive'];

function fmt_duration(int $min): string {
    if (!$min) return '—';
    if ($min < 60) return $min . ' min';
    $h = floor($min / 60); $m = $min % 60;
    return $h . 'h' . ($m ? ' ' . $m . 'm' : '');
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Assessment</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="shortcut icon" href="assets/images/favicon.ico">
    <?php include('includes/app_includes.php'); ?>
    <style>
        /* NCA teal palette — light card, dark text */
        .forms-card {
            background: #ffffff;
            border-radius: 10px;
            overflow: hidden;
            box-shadow: 0 2px 16px rgba(58,152,152,.12);
            border: 1px solid #b8dcdc;
        }
        .forms-card-header {
            background: #f0fafa;
            padding: 18px 24px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 12px;
            border-bottom: 1px solid #c8e4e4;
        }
        .forms-title { color:#0d2e2e; font-size:1.25rem; font-weight:700; margin:0; }
        .forms-title span { font-size:.9rem; font-weight:400; color:#3A9898; margin-left:6px; }
        .forms-search-wrap { display:flex; align-items:center; gap:10px; }
        .forms-search {
            background:#fff; border:1px solid #b8dcdc; color:#1a3535;
            border-radius:8px; padding:8px 16px; font-size:.875rem; width:240px; outline:none;
        }
        .forms-search::placeholder { color:#8abcbc; }
        .forms-search:focus { border-color:#3A9898; box-shadow:0 0 0 2px rgba(58,152,152,.15); }
        .btn-search {
            background:#f0fafa; border:1px solid #b8dcdc; color:#2C7878;
            border-radius:8px; padding:8px 14px; cursor:pointer;
        }
        .btn-search:hover { background:#e0f0f0; color:#0d2e2e; }
        .btn-new-form {
            background:#3A9898; color:#fff; border:none; border-radius:8px;
            padding:8px 20px; font-weight:600; font-size:.875rem; cursor:pointer;
            text-decoration:none; display:inline-flex; align-items:center; gap:6px;
        }
        .btn-new-form:hover { background:#2C7878; color:#fff; }

        .forms-table { width:100%; border-collapse:collapse; }
        .forms-table thead tr { background:#3A9898; border-bottom:none; }
        .forms-table thead th {
            color:#ffffff; font-size:.72rem; font-weight:700;
            text-transform:uppercase; letter-spacing:.6px; padding:12px 16px;
        }
        .forms-table tbody tr { border-bottom:1px solid #daf0f0; transition:background .12s; }
        .forms-table tbody tr:last-child { border-bottom:none; }
        .forms-table tbody tr:hover { background:#f0fafa; }
        .forms-table tbody td { padding:12px 16px; color:#1a3535; font-size:.875rem; vertical-align:middle; }

        .assess-name { font-weight:700; color:#0d2e2e; font-size:.92rem; }
        .assess-desc { color:#5a9898; font-size:.78rem; margin-top:2px; }
        .uid-badge {
            background:#e8f6f6; color:#1a5050; border-radius:5px;
            padding:2px 8px; font-size:.75rem; font-family:monospace;
            border: 1px solid #b8dcdc;
        }

        .badge-draft    { background:#fef3cd; color:#92600a; border-radius:20px; padding:3px 12px; font-size:.75rem; font-weight:600; display:inline-flex; align-items:center; gap:5px; }
        .badge-active   { background:#d1fae5; color:#065f46; border-radius:20px; padding:3px 12px; font-size:.75rem; font-weight:600; display:inline-flex; align-items:center; gap:5px; }
        .badge-inactive { background:#f0fafa; color:#5a8888; border-radius:20px; padding:3px 12px; font-size:.75rem; font-weight:600; display:inline-flex; align-items:center; gap:5px; }
        .badge-dot { width:6px; height:6px; border-radius:50%; display:inline-block; }
        .badge-draft    .badge-dot { background:#f59e0b; }
        .badge-active   .badge-dot { background:#10b981; }
        .badge-inactive .badge-dot { background:#5a8888; }

        /* Action column: single ⋮ menu button (same as Enrolment List) */
        .assess-actions .assess-menu-btn {
            width:2.125rem; height:2.125rem; padding:0;
            display:inline-flex; align-items:center; justify-content:center;
            border-radius:50%; border-color:transparent; background:transparent;
        }
        .assess-actions .assess-menu-btn:hover,
        .assess-actions .assess-menu-btn.show { background:var(--bs-secondary-bg, #e9ecef); }
        .assess-actions .assess-menu-btn i.ti { font-size:1.2rem; line-height:1; }
        .assess-menu { min-width:11rem; font-size:.875rem; z-index:1060; }
        .assess-menu .dropdown-item { display:flex; align-items:center; padding:.45rem 1rem; }
        .assess-menu .dropdown-item i.ti { font-size:1rem; }

        .empty-row td { text-align:center; color:#8abcbc; padding:48px 16px !important; font-size:.9rem; }
        .meta-val { color:#2C7878; }
    </style>
</head>
<body data-topbar="colored">
<div class="main-wrapper">
    <?php include('includes/header.php'); ?>
    <?php include('includes/sidebar.php'); ?>

    <div class="page-wrapper">
        <div class="content">
            <div class="container-fluid">

                <div class="row mb-3">
                    <div class="col-12">
                        <div class="page-title-box d-sm-flex align-items-center justify-content-between">
                            <h4 class="mb-sm-0">Assessment</h4>
                            <ol class="breadcrumb m-0">
                                <li class="breadcrumb-item"><a href="dashboard.php">Dashboard</a></li>
                                <li class="breadcrumb-item active">Assessment</li>
                            </ol>
                        </div>
                    </div>
                </div>

                <?php if (!empty($_GET['created'])): ?>
                <div class="alert alert-success alert-dismissible fade show mb-3" role="alert">
                    Assessment created successfully.
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
                <?php elseif (!empty($_GET['updated'])): ?>
                <div class="alert alert-success alert-dismissible fade show mb-3" role="alert">
                    Assessment updated successfully.
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
                <?php endif; ?>

                <div class="forms-card">
                    <div class="forms-card-header">
                        <h5 class="forms-title">
                            Assessments <span>(<?php echo $total; ?>)</span>
                        </h5>
                        <div class="forms-search-wrap">
                            <form method="GET" style="display:flex;gap:8px;align-items:center;">
                                <input type="text" name="q" class="forms-search"
                                       placeholder="Search assessments…"
                                       value="<?php echo htmlspecialchars($search); ?>">
                                <button type="submit" class="btn-search">
                                    <i class="ti ti-search"></i>
                                </button>
                            </form>
                            <a href="assessment_form_create.php" class="btn-new-form">
                                <i class="ti ti-plus"></i> New Assessment
                            </a>
                        </div>
                    </div>

                    <table class="forms-table">
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>Assessment Name</th>
                                <th>Unique ID</th>
                                <th>Marks / Passing</th>
                                <th>Duration</th>
                                <th>Status</th>
                                <th>Created</th>
                                <th style="text-align:center;width:64px;">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php if (empty($assessments)): ?>
                            <tr class="empty-row">
                                <td colspan="8">
                                    <i class="ti ti-clipboard-list" style="font-size:2rem;display:block;margin-bottom:8px;color:#b8dcdc;"></i>
                                    <?php echo $search ? 'No assessments matched your search.' : 'No assessments yet. Create your first one.'; ?>
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($assessments as $i => $a):
                                $sid    = intval($a['status']);
                                $blabel = $status_labels[$sid] ?? 'Draft';
                                $bcls   = $status_badges[$sid]  ?? 'badge-draft';
                            ?>
                            <tr>
                                <td class="meta-val"><?php echo $i + 1; ?></td>
                                <td>
                                    <div class="assess-name"><?php echo htmlspecialchars($a['assessment_name']); ?></div>
                                    <?php if (!empty($a['description'])): ?>
                                    <div class="assess-desc"><?php echo htmlspecialchars(mb_strimwidth($a['description'], 0, 60, '…')); ?></div>
                                    <?php endif; ?>
                                </td>
                                <td><span class="uid-badge"><?php echo htmlspecialchars($a['assessment_unique_id']); ?></span></td>
                                <td class="meta-val">
                                    <?php echo $a['marks'] ?: '—'; ?>
                                    <?php if ($a['passing_marks']): ?> / <span style="color:#22c55e"><?php echo $a['passing_marks']; ?></span><?php endif; ?>
                                </td>
                                <td class="meta-val"><?php echo fmt_duration($a['duration']); ?></td>
                                <td>
                                    <span class="<?php echo $bcls; ?>">
                                        <span class="badge-dot"></span>
                                        <?php echo $blabel; ?>
                                    </span>
                                </td>
                                <td class="meta-val" style="font-size:.8rem;">
                                    <?php echo date('d M Y', strtotime($a['created_date'])); ?>
                                </td>
                                <td style="text-align:center;">
                                    <!-- Action column: single ⋮ menu (same as Enrolment List). Fixed popper strategy so the menu is not clipped by .forms-card -->
                                    <div class="dropdown assess-actions">
                                        <button type="button" class="btn btn-sm btn-light assess-menu-btn" data-bs-toggle="dropdown" data-bs-popper-config='{"strategy":"fixed"}' aria-expanded="false" title="Actions" aria-label="Actions for assessment <?php echo intval($a['assessment_id']); ?>"><i class="ti ti-dots-vertical"></i></button>
                                        <ul class="dropdown-menu dropdown-menu-end shadow-sm assess-menu">
                                            <li><a class="dropdown-item" href="assessment_edit.php?id=<?php echo intval($a['assessment_id']); ?>"><i class="ti ti-pencil me-2"></i>Edit</a></li>
                                            <li><a class="dropdown-item" href="add_question.php?id=<?php echo intval($a['assessment_id']); ?>"><i class="ti ti-circle-plus me-2"></i>Add Question</a></li>
                                            <?php if(intval($a['status']) === 0): ?>
                                            <li><button type="button" class="dropdown-item"
                                                onclick="activateAssessment(<?php echo intval($a['assessment_id']); ?>, '<?php echo htmlspecialchars(addslashes($a['assessment_name'])); ?>')"><i class="ti ti-bolt me-2"></i>Activate</button></li>
                                            <?php endif; ?>
                                            <?php if(intval($a['status']) === 1): ?>
                                            <li><a class="dropdown-item" href="assign_student.php?id=<?php echo intval($a['assessment_id']); ?>"><i class="ti ti-user-plus me-2"></i>Assign</a></li>
                                            <?php endif; ?>
                                            <li><hr class="dropdown-divider"></li>
                                            <li><button type="button" class="dropdown-item text-danger"
                                                onclick="deleteAssessment(<?php echo intval($a['assessment_id']); ?>, '<?php echo htmlspecialchars(addslashes($a['assessment_name'])); ?>')"><i class="ti ti-trash me-2"></i>Delete</button></li>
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

<div class="rightbar-overlay"></div>
<?php include('includes/footer_includes.php'); ?>
<script>
function activateAssessment(id, name) {
    if (!confirm('Activate "' + name + '"? All other assessments will be set to Draft.')) return;
    fetch('assessment_new_action.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: 'action=activate_assessment&assessment_id=' + id
    })
    .then(r => r.json())
    .then(data => {
        if (data.success) { location.reload(); }
        else { alert(data.message || 'Failed to activate.'); }
    })
    .catch(() => alert('Request failed.'));
}
function deleteAssessment(id, name) {
    if (!confirm('Delete assessment "' + name + '"? This cannot be undone.')) return;
    fetch('assessment_new_action.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: 'action=delete_assessment&assessment_id=' + id
    })
    .then(r => r.json())
    .then(data => {
        if (data.success) { location.reload(); }
        else { alert(data.message || 'Failed to delete.'); }
    })
    .catch(() => alert('Request failed.'));
}
</script>
</body>
</html>
