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
        .btn-toggle-status { cursor:pointer; }
        .btn-toggle-status:hover { filter:brightness(.95); box-shadow:0 0 0 2px rgba(64,81,137,.15); }        .dataTables_paginate .page-link { color:#405189 !important; }
        .dataTables_paginate .page-item.disabled .page-link { color:#878a99 !important; }
        .dataTables_paginate .page-item.active .page-link { background:#405189 !important; border-color:#405189 !important; color:#fff !important; }
        .fee-input { width:110px; text-align:right; }
        .fee-input.saved  { border-color:#22c55e !important; background:#f0fdf4; }
        .fee-input.error  { border-color:#ef4444 !important; background:#fef2f2; }
        /* Action column: single ⋮ menu button (same as Enrolment List) */
        .course-actions .course-menu-btn { width:2.125rem; height:2.125rem; padding:0; display:inline-flex; align-items:center; justify-content:center; border-radius:50%; border-color:transparent; background:transparent; }
        .course-actions .course-menu-btn:hover,
        .course-actions .course-menu-btn.show { background:var(--bs-secondary-bg, #e9ecef); }
        .course-actions .course-menu-btn i.ti { font-size:1.2rem; line-height:1; }
        .course-menu { min-width:11rem; font-size:.875rem; z-index:1060; }
        .course-menu .dropdown-item { display:flex; align-items:center; padding:.45rem 1rem; }
        .course-menu .dropdown-item i.ti { font-size:1rem; }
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
                                                <th class="text-center" style="width:64px">Action</th>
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
                                                    <button type="button" class="badge border-0 px-2 py-1 btn-toggle-status <?php echo $is_active ? 'badge-active' : 'badge-inactive'; ?>"
                                                        data-course-id="<?php echo (int)$c['course_id']; ?>"
                                                        data-active="<?php echo $is_active ? '1' : '0'; ?>"
                                                        title="Click to <?php echo $is_active ? 'deactivate' : 'activate'; ?>"><?php echo $is_active ? 'Active' : 'Inactive'; ?></button>
                                                </td>
                                                <td class="text-center">
                                                    <!-- Action column: single ⋮ menu (same as Enrolment List). Fixed popper strategy so the menu is not clipped by .table-responsive -->
                                                    <div class="dropdown course-actions">
                                                        <button type="button" class="btn btn-sm btn-light course-menu-btn" data-bs-toggle="dropdown" data-bs-popper-config='{"strategy":"fixed"}' aria-expanded="false" title="Actions" aria-label="Actions for course <?php echo (int)$c['course_id']; ?>"><i class="ti ti-dots-vertical"></i></button>
                                                        <ul class="dropdown-menu dropdown-menu-end shadow-sm course-menu">
                                                            <li><button type="button" class="dropdown-item btn-edit-course"
                                                                data-course-id="<?php echo (int)$c['course_id']; ?>"
                                                                data-course-title="<?php echo htmlspecialchars($c['course_sname']); ?>"
                                                                data-course-code="<?php echo htmlspecialchars($c['course_name']); ?>"><i class="ti ti-edit me-2"></i>Edit</button></li>
                                                        </ul>
                                                    </div>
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

<!-- Change Course Status Modal -->
<div class="modal fade" id="statusCourseModal" tabindex="-1" aria-labelledby="statusCourseModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="statusCourseModalLabel"><i class="ti ti-toggle-right me-2"></i><span id="status_course_title">Change Status</span></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p class="mb-2">Course</p>
                <p class="fw-semibold mb-3" id="status_course_name"></p>
                <p class="mb-0">Status will change from <span id="status_course_from"></span> to <span id="status_course_to"></span>.</p>
                <div class="alert alert-warning small mt-3 mb-0" id="status_course_warning" style="display:none;">
                    <i class="ti ti-alert-triangle me-1"></i>Inactive courses are hidden from enquiry, enrolment and invoice course lists.
                </div>
                <div id="status_course_msg" class="small mt-3"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary" id="status_course_save"></button>
            </div>
        </div>
    </div>
</div>

<!-- Edit Course Modal -->
<div class="modal fade" id="editCourseModal" tabindex="-1" aria-labelledby="editCourseModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" id="editCourseForm" novalidate>
            <div class="modal-header">
                <h5 class="modal-title" id="editCourseModalLabel"><i class="ti ti-edit me-2"></i>Edit Course</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="edit_course_id">
                <div class="mb-3">
                    <label for="edit_course_title" class="form-label">Course Name <span class="text-danger">*</span></label>
                    <input type="text" class="form-control" id="edit_course_title" maxlength="255" required>
                    <div class="invalid-feedback">Course name is required.</div>
                </div>
                <div class="mb-0">
                    <label for="edit_course_code" class="form-label">Course Code <span class="text-danger">*</span></label>
                    <input type="text" class="form-control" id="edit_course_code" maxlength="255" required>
                    <div class="invalid-feedback">Course code is required.</div>
                </div>
                <div id="edit_course_status" class="small mt-3"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary" id="edit_course_save"><i class="ti ti-device-floppy me-1"></i>Save Changes</button>
            </div>
        </form>
    </div>
</div>

<?php include('includes/footer_includes.php'); ?>
<script>
$(document).ready(function(){
    var courseTable = $('#courseTable').DataTable({
        pageLength: 25,
        order: [[1, 'asc']],
        columnDefs: [
            { orderable: false, targets: [0, 3, 5] }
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

    // ── Toggle Active / Inactive ──────────────────────────────────────────────
    var statusModal = new bootstrap.Modal(document.getElementById('statusCourseModal'));
    var $statusBtn  = null;
    var statusToActive = false;
    var badgeHtml = function(active){
        return '<span class="badge px-2 py-1 ' + (active ? 'badge-active">Active' : 'badge-inactive">Inactive') + '</span>';
    };

    $(document).on('click', '.btn-toggle-status', function(){
        $statusBtn     = $(this);
        statusToActive = $statusBtn.attr('data-active') !== '1';
        var label      = statusToActive ? 'Activate' : 'Deactivate';

        $('#status_course_title').text(label + ' Course');
        $('#status_course_name').text($statusBtn.closest('tr').find('td').eq(1).text().trim());
        $('#status_course_from').html(badgeHtml(!statusToActive));
        $('#status_course_to').html(badgeHtml(statusToActive));
        $('#status_course_warning').toggle(!statusToActive);
        $('#status_course_msg').html('');
        $('#status_course_save')
            .removeClass('btn-primary btn-danger btn-success')
            .addClass(statusToActive ? 'btn-success' : 'btn-danger')
            .prop('disabled', false)
            .html('<i class="ti ti-' + (statusToActive ? 'circle-check' : 'circle-x') + ' me-1"></i>' + label);
        statusModal.show();
    });

    $('#status_course_save').on('click', function(){
        var $btn       = $statusBtn;
        var makeActive = statusToActive;
        if (!$btn) return;

        $('#status_course_save').prop('disabled', true);
        $('#status_course_msg').html('<span class="text-muted">Saving…</span>');
        $.ajax({
            url: 'save_course_status.php',
            type: 'POST',
            data: { course_id: $btn.data('course-id'), active: makeActive ? 1 : 0 },
            dataType: 'json',
            success: function(res) {
                if (res.success) {
                    var $new = $('<button type="button" class="badge border-0 px-2 py-1 btn-toggle-status">')
                        .addClass(res.active ? 'badge-active' : 'badge-inactive')
                        .attr('data-course-id', $btn.data('course-id'))
                        .attr('data-active', res.active ? '1' : '0')
                        .attr('title', 'Click to ' + (res.active ? 'deactivate' : 'activate'))
                        .text(res.active ? 'Active' : 'Inactive');
                    // Update through DataTables so sorting/search use the new status
                    courseTable.cell($btn.closest('td')).data($new.prop('outerHTML'));
                    courseTable.draw(false);
                    statusModal.hide();
                } else {
                    $('#status_course_save').prop('disabled', false);
                    $('#status_course_msg').html($('<span class="text-danger">').text('Status update failed: ' + (res.message || 'Unknown error')));
                }
            },
            error: function(xhr) {
                $('#status_course_save').prop('disabled', false);
                $('#status_course_msg').html($('<span class="text-danger">').text('Request failed (' + xhr.status + ').'));
            }
        });
    });

    // ── Edit course name / code ───────────────────────────────────────────────
    var editModal = new bootstrap.Modal(document.getElementById('editCourseModal'));
    var $editRow  = null;
    var $editBtn  = null;

    $(document).on('click', '.btn-edit-course', function(){
        $editBtn = $(this);
        $editRow = $editBtn.closest('tr');
        $('#edit_course_id').val($editBtn.data('course-id'));
        $('#edit_course_title').val($editBtn.attr('data-course-title')).removeClass('is-invalid');
        $('#edit_course_code').val($editBtn.attr('data-course-code')).removeClass('is-invalid');
        $('#edit_course_status').html('');
        $('#edit_course_save').prop('disabled', false);
        editModal.show();
    });

    $('#editCourseModal').on('shown.bs.modal', function(){
        $('#edit_course_title').trigger('focus');
    });

    $('#editCourseForm').on('submit', function(e){
        e.preventDefault();
        var title = $.trim($('#edit_course_title').val());
        var code  = $.trim($('#edit_course_code').val());
        $('#edit_course_title').toggleClass('is-invalid', title === '');
        $('#edit_course_code').toggleClass('is-invalid', code === '');
        if (title === '' || code === '') return;

        $('#edit_course_save').prop('disabled', true);
        $('#edit_course_status').html('<span class="text-muted">Saving…</span>');

        $.ajax({
            url: 'save_course_details.php',
            type: 'POST',
            data: { course_id: $('#edit_course_id').val(), course_title: title, course_code: code },
            dataType: 'json',
            success: function(res) {
                if (res.success) {
                    // Update the row in place (cells: 1 = Course Name, 2 = Course Code)
                    courseTable.cell($editRow, 1).data($('<strong>').text(title).prop('outerHTML'));
                    courseTable.cell($editRow, 2).data($('<div>').text(code).html());
                    $editBtn.attr('data-course-title', title).attr('data-course-code', code);
                    courseTable.draw(false);
                    editModal.hide();
                } else {
                    $('#edit_course_save').prop('disabled', false);
                    $('#edit_course_status').html($('<span class="text-danger">').text(res.message || 'Save failed.'));
                }
            },
            error: function(xhr) {
                $('#edit_course_save').prop('disabled', false);
                $('#edit_course_status').html($('<span class="text-danger">').text('Request failed (' + xhr.status + ').'));
            }
        });
    });
});
</script>
</body>
</html>
