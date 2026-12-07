<?php
include('includes/dbconnect.php');
session_start();

// Check authentication - Admin only
if (!isset($_SESSION['user_id']) || $_SESSION['user_id'] === '' || ($_SESSION['user_type'] != 1 && $_SESSION['user_type'] != 2)) {
    header('Location: student_login.php');
    exit;
}

$filter_status = isset($_GET['status'])    ? trim($_GET['status'])    : '';
$date_from     = isset($_GET['date_from']) ? trim($_GET['date_from']) : '';
$date_to       = isset($_GET['date_to'])   ? trim($_GET['date_to'])   : '';
$date_single   = isset($_GET['date'])      ? trim($_GET['date'])      : '';

$has_filters = ($filter_status !== '' || $date_from !== '' || $date_to !== '' || $date_single !== '');
?>
<!doctype html>
<html lang="en">
    <head>
        <meta charset="utf-8" />
        <title>Invoice List – Admin</title>
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <meta content="Premium Multipurpose Admin & Dashboard Template" name="description" />
        <meta content="Themesdesign" name="author" />
        <?php include('includes/app_includes.php'); ?>
        <style>
            /* Action column: single ⋮ menu button (same as Enrolment List) */
            .inv-actions .inv-menu-btn { width: 2.125rem; height: 2.125rem; padding: 0; display: inline-flex; align-items: center; justify-content: center; border-radius: 50%; border-color: transparent; background: transparent; }
            .inv-actions .inv-menu-btn:hover,
            .inv-actions .inv-menu-btn.show { background: var(--bs-secondary-bg, #e9ecef); }
            .inv-actions .inv-menu-btn i.ti { font-size: 1.2rem; line-height: 1; }
            .inv-menu { min-width: 11rem; font-size: 0.875rem; z-index: 1060; }
            .inv-menu .dropdown-item { display: flex; align-items: center; padding: 0.45rem 1rem; }
            .inv-menu .dropdown-item i.ti { font-size: 1rem; }
            #datatable_invoices_paginate .page-item.previous .page-link,
            #datatable_invoices_paginate .page-item.next .page-link {
                width: auto !important;
                min-width: 38px;
                padding: 0 14px;
                border-radius: 999px !important;
            }
        </style>
    </head>

    <body data-topbar="colored">

        <!-- Begin page -->
        <div class="main-wrapper">
            <?php include('includes/header.php'); ?>
            <?php include('includes/sidebar.php'); ?>

            <div class="page-wrapper">
                <div class="content">
                    <div class="container-fluid">

                        <!-- start page title -->
                        <div class="row">
                            <div class="col-12">
                                <div class="page-title-box d-sm-flex align-items-center justify-content-between">
                                    <h4 class="mb-sm-0">Invoice List</h4>

                                    <div class="page-title-right">
                                        <ol class="breadcrumb m-0">
                                            <li class="breadcrumb-item"><a href="dashboard.php">Dashboard</a></li>
                                            <li class="breadcrumb-item"><a href="invoices_create.php">Invoices</a></li>
                                            <li class="breadcrumb-item active">Invoice List</li>
                                        </ol>
                                    </div>

                                </div>
                            </div>
                        </div>
                        <!-- end page title -->

                        <!-- Filters -->
                        <div class="row mb-3">
                            <div class="col-12">
                                <div class="card">
                                    <div class="card-body py-2">
                                        <form method="GET" id="filterForm">
                                            <div class="d-flex gap-2 align-items-end flex-wrap">

                                                <!-- Status -->
                                                <div style="min-width:160px;flex:0 0 160px;">
                                                    <label class="form-label form-label-sm mb-1 text-muted">Status</label>
                                                    <select name="status" class="form-select form-select-sm">
                                                        <option value="">All Statuses</option>
                                                        <option value="pending" <?php echo $filter_status==='pending' ? 'selected' : ''; ?>>Pending</option>
                                                        <option value="paid"    <?php echo $filter_status==='paid'    ? 'selected' : ''; ?>>Paid</option>
                                                        <option value="overdue" <?php echo $filter_status==='overdue' ? 'selected' : ''; ?>>Overdue</option>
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
                                                    <a href="invoices_list.php" class="btn btn-outline-secondary btn-sm">
                                                        <i class="ti ti-x me-1"></i>Clear
                                                    </a>
                                                    <?php endif; ?>
                                                </div>

                                            </div>
                                            <?php if ($has_filters): ?>
                                            <div class="mt-2 d-flex gap-2 flex-wrap">
                                                <?php if ($filter_status !== ''): ?>
                                                <?php $slabels = ['pending'=>'Pending','paid'=>'Paid','overdue'=>'Overdue']; ?>
                                                <span class="badge bg-info text-dark">Status: <?php echo $slabels[$filter_status] ?? ucfirst($filter_status); ?></span>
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

                        <div class="row">
                            <div class="col-12">
                                <div class="card">
                                    <div class="card-header d-flex justify-content-between align-items-center">
                                        <h5 class="card-title mb-0">All Invoices</h5>
                                        <a href="invoices_create.php" class="btn btn-primary btn-sm">
                                            <i class="mdi mdi-plus"></i> Create New Invoice
                                        </a>
                                    </div>
                                    <div class="card-body">
                                        <table id="datatable_invoices" class="table table-striped table-bordered nowrap" style="border-collapse: collapse; border-spacing: 0; width: 100%;">
                                            <thead>
                                                <tr>
                                                    <th>Invoice #</th>
                                                    <th>Student Name</th>
                                                    <th>Student ID</th>
                                                    <th>Email</th>
                                                    <th>Mobile No.</th>
                                                    <th>Course</th>
                                                    <th>Total Amount</th>
                                                    <th>Tax</th>
                                                    <th>Status</th>
                                                    <th>Created Date</th>
                                                    <th class="text-center" style="width:64px">Actions</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>
                        </div>

                    </div> <!-- container-fluid -->
                </div> <!-- content -->
            </div> <!-- page-wrapper -->
        </div> <!-- main-wrapper -->

        <!-- Right bar overlay-->
        <div class="rightbar-overlay"></div>
        <?php include('includes/footer_includes.php'); ?>

        <script>
            $(document).ready(function () {
                $('#datatable_invoices').DataTable({
                    lengthMenu: [5, 10, 20, 50],
                    language: {
                        paginate: {
                            previous: 'Previous',
                            next: 'Next'
                        }
                    },
                    drawCallback: function() {
                        $(".dataTables_paginate > .pagination").addClass("pagination-rounded");
                        var pages = this.api().page.info().pages;
                        $(this.api().table().container()).find('.paginate_button.previous, .paginate_button.next').toggle(pages > 1);
                    },
                    scrollX: true,
                    order: [[9, 'desc']], // Created Date, newest first
                    ajax: {
                        url: 'includes/datacontrol.php',
                        data: {
                            name: 'invoices_list',
                            status: <?php echo json_encode($filter_status); ?>,
                            date: <?php echo json_encode($date_single); ?>,
                            date_from: <?php echo json_encode($date_from); ?>,
                            date_to: <?php echo json_encode($date_to); ?>
                        },
                        type: 'GET',
                        dataSrc: 'data'
                    },
                    columns: [
                        {data: 'invoice_number'},
                        {data: 'student_name'},
                        {data: 'student_id'},
                        {data: 'email_address'},
                        {data: 'mobile_num'},
                        {data: 'course'},
                        {data: 'total_due', render: function(data) { return '$' + parseFloat(data || 0).toFixed(2); }},
                        {data: 'total_gst', render: function(data) { return '$' + parseFloat(data || 0).toFixed(2); }},
                        {
                            data: 'status',
                            render: function(data) {
                                // Bootstrap 5 badge classes (badge-* is Bootstrap 4 and renders uncoloured)
                                const map = {paid: 'bg-success', pending: 'bg-warning text-dark', overdue: 'bg-danger'};
                                const badge = map[data] || 'bg-secondary';
                                return '<span class="badge ' + badge + '">' + (data ? data.charAt(0).toUpperCase() + data.slice(1) : '—') + '</span>';
                            }
                        },
                        {
                            // Display formatted date; sort on the real DB timestamp
                            data: 'created_at',
                            render: function(data, type, row) {
                                return (type === 'sort' || type === 'type') ? (row.created_ts || 0) : data;
                            }
                        },
                        {
                            // Action column: single ⋮ menu (same as Enrolment List). Fixed popper strategy so the menu is not clipped by the scrollX wrapper
                            data: null,
                            orderable: false,
                            className: 'text-center',
                            render: function(data, type, row) {
                                const id = parseInt(row.id, 10);
                                return `<div class="dropdown inv-actions">
                                            <button type="button" class="btn btn-sm btn-light inv-menu-btn" data-bs-toggle="dropdown" data-bs-popper-config='{"strategy":"fixed"}' aria-expanded="false" title="Actions" aria-label="Actions for invoice ${id}"><i class="ti ti-dots-vertical"></i></button>
                                            <ul class="dropdown-menu dropdown-menu-end shadow-sm inv-menu">
                                                <li><a class="dropdown-item" href="invoice_view.php?id=${id}"><i class="ti ti-eye me-2"></i>View</a></li>
                                                <li><hr class="dropdown-divider"></li>
                                                <li><button type="button" class="dropdown-item text-danger" onclick="deleteInvoice(${id})"><i class="ti ti-trash me-2"></i>Delete</button></li>
                                            </ul>
                                        </div>`;
                            }
                        }
                    ]
                });
            });

            function deleteInvoice(invoiceId) {
                if (confirm('Are you sure you want to delete this invoice?')) {
                    alert('Delete invoice functionality to be implemented. Invoice ID: ' + invoiceId);
                }
            }
        </script>
    </body>
</html>
