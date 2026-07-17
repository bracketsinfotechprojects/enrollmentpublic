<?php include('includes/dbconnect.php'); ?>
<?php
session_start();
if(@$_SESSION['user_type'] == ''){
    header('Location: index.php');
    exit;
}

// Auto-add course_fee column if it doesn't exist
$fee_col = mysqli_query($connection, "SHOW COLUMNS FROM courses LIKE 'course_fee'");
if ($fee_col && mysqli_num_rows($fee_col) === 0) {
    mysqli_query($connection, "ALTER TABLE courses ADD COLUMN course_fee DECIMAL(10,2) DEFAULT 0.00 AFTER course_name");
}

$courses = mysqli_query($connection, "SELECT * FROM courses ORDER BY course_sname ASC");
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8" />
    <title>Course List – National College Australia</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="shortcut icon" href="assets/images/favicon.ico">
    <?php include('includes/app_includes.php'); ?>
    <style>
        .badge-active   { background:#d1fae5; color:#065f46; font-weight:600; }
        .badge-inactive { background:#fee2e2; color:#991b1b; font-weight:600; }
        .dataTables_paginate .page-link { color:#405189 !important; }
        .dataTables_paginate .page-item.disabled .page-link { color:#878a99 !important; }
        .dataTables_paginate .page-item.active .page-link { background:#405189 !important; border-color:#405189 !important; color:#fff !important; }
        .fee-input { width:110px; text-align:right; }
        .fee-input.saved  { border-color:#22c55e !important; background:#f0fdf4; }
        .fee-input.error  { border-color:#ef4444 !important; background:#fef2f2; }
    </style>
</head>
<body data-topbar="colored">
<div class="main-wrapper">
    <?php include('includes/header.php'); ?>
    <?php include('includes/sidebar.php'); ?>

    <div class="page-wrapper">
        <div class="content pb-0">
            <div class="container-fluid">

                <!-- Page Title -->
                <div class="row">
                    <div class="col-12">
                        <div class="page-title-box d-sm-flex align-items-center justify-content-between">
                            <h4 class="mb-sm-0">Course List</h4>
                            <div class="page-title-right">
                                <ol class="breadcrumb m-0">
                                    <li class="breadcrumb-item"><a href="dashboard.php">Dashboard</a></li>
                                    <li class="breadcrumb-item">Course Forms</li>
                                    <li class="breadcrumb-item active">Course List</li>
                                </ol>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Table Card -->
                <div class="row">
                    <div class="col-12">
                        <div class="card">
                            <div class="card-header d-flex align-items-center justify-content-between">
                                <h5 class="card-title mb-0">All Courses</h5>
                                <span class="badge bg-primary">
                                    <?php
                                    $count = mysqli_num_rows($courses);
                                    echo $count . ' Course' . ($count !== 1 ? 's' : '');
                                    mysqli_data_seek($courses, 0);
                                    ?>
                                </span>
                            </div>
                            <div class="card-body">
                                <div class="table-responsive">
                                    <table id="courseTable" class="table table-bordered table-hover align-middle" style="width:100%">
                                        <thead class="table-light">
                                            <tr>
                                                <th>#</th>
                                                <th>Course Name</th>
                                                <th>Course Code</th>
                                                <th>Fees (AUD)</th>
                                                <th>Status</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php
                                            $i = 1;
                                            while ($c = mysqli_fetch_assoc($courses)):
                                                $is_active = ($c['course_status'] != 1);
                                            ?>
                                            <tr>
                                                <td><?php echo $i++; ?></td>
                                                <td><strong><?php echo htmlspecialchars($c['course_sname']); ?></strong></td>
                                                <td><?php echo htmlspecialchars($c['course_name']); ?></td>
                                                <td>
                                                    <div class="input-group input-group-sm" style="width:175px;">
                                                        <span class="input-group-text">$</span>
                                                        <input type="number" class="form-control form-control-sm fee-input"
                                                               data-course-id="<?php echo (int)$c['course_id']; ?>"
                                                               value="<?php echo number_format(floatval($c['course_fee'] ?? 0), 2, '.', ''); ?>"
                                                               step="0.01" min="0" placeholder="0.00">
                                                        <button class="btn btn-outline-primary btn-save-fee" type="button" title="Save fee">
                                                            <i class="ti ti-device-floppy"></i>
                                                        </button>
                                                    </div>
                                                </td>
                                                <td>
                                                    <?php if($is_active): ?>
                                                    <span class="badge badge-active px-2 py-1">Active</span>
                                                    <?php else: ?>
                                                    <span class="badge badge-inactive px-2 py-1">Inactive</span>
                                                    <?php endif; ?>
                                                </td>
                                            </tr>
                                            <?php endwhile; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

            </div>
        </div>
        <?php include('includes/footer.php'); ?>
    </div>
</div>

<?php include('includes/footer_includes.php'); ?>
<script>
$(document).ready(function(){
    $('#courseTable').DataTable({
        pageLength: 25,
        order: [[1, 'asc']],
        columnDefs: [
            { orderable: false, targets: [0, 3] }
        ],
        language: {
            search: 'Search courses:',
            lengthMenu: 'Show _MENU_ courses',
            info: 'Showing _START_ to _END_ of _TOTAL_ courses'
        }
    });

    function saveFee($inp) {
        var courseId   = $inp.data('course-id');
        var $row       = $inp.closest('tr');
        var courseName = $row.find('td').eq(1).text().trim();
        var fee        = parseFloat($inp.val());
        if (isNaN(fee) || fee < 0) fee = 0;

        if (!confirm('Are you sure you want to update the fee for\n"' + courseName + '"\nto $' + fee.toFixed(2) + '?')) {
            return;
        }

        $inp.prop('disabled', true).removeClass('saved error');

        $.ajax({
            url: 'save_course_fee.php',
            type: 'POST',
            data: { course_id: courseId, course_fee: fee.toFixed(2) },
            dataType: 'json',
            success: function(res) {
                console.log('save_course_fee response:', res);
                $inp.prop('disabled', false);
                if (res.success) {
                    $inp.addClass('saved');
                    setTimeout(function(){ $inp.removeClass('saved'); }, 1500);
                } else {
                    $inp.addClass('error');
                    alert('Save failed: ' + (res.message || 'Unknown error'));
                }
            },
            error: function(xhr) {
                console.log('save_course_fee error:', xhr.status, xhr.responseText);
                $inp.prop('disabled', false).addClass('error');
                alert('Request failed (' + xhr.status + '): ' + xhr.responseText.substring(0, 200));
            }
        });
    }

    // Save on Enter key
    $(document).on('keydown', '.fee-input', function(e){
        if (e.key === 'Enter') {
            e.preventDefault();
            saveFee($(this));
        }
    });

    // Save on Save button click
    $(document).on('click', '.btn-save-fee', function(){
        var $inp = $(this).closest('.input-group').find('.fee-input');
        saveFee($inp);
    });
});
</script>
</body>
</html>
