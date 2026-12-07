<?php
include('includes/dbconnect.php');
session_start();

if (!isset($_SESSION['user_id']) || $_SESSION['user_id'] === '' || ($_SESSION['user_type'] != 1 && $_SESSION['user_type'] != 2)) {
    header('Location: index.php');
    exit;
}

$id = isset($_GET['id']) ? intval($_GET['id']) : 0;
if ($id <= 0) {
    header('Location: invoices_create.php');
    exit;
}

$result = mysqli_query($connection, "SELECT * FROM enrolment_form_new WHERE id = $id LIMIT 1");
if (!$result || mysqli_num_rows($result) === 0) {
    header('Location: invoices_create.php');
    exit;
}
$r          = mysqli_fetch_assoc($result);
$enquiry_id = $r['enquiry_id'] ?? '';

$student_enrol_id = null;
$student_user_id  = null;
if ($enquiry_id !== '') {
    $enq_esc = mysqli_real_escape_string($connection, $enquiry_id);
    $enq_res = mysqli_query($connection,
        "SELECT st_id, student_user_id FROM student_enquiry WHERE st_enquiry_id = '$enq_esc' LIMIT 1"
    );
    if ($enq_res && mysqli_num_rows($enq_res) > 0) {
        $enq_row          = mysqli_fetch_assoc($enq_res);
        $student_enrol_id = $enq_row['st_id'];
        $student_user_id  = $enq_row['student_user_id'];
    }
}

function val($v, $fallback = '—') {
    return (isset($v) && $v !== '' && $v !== null) ? htmlspecialchars($v) : $fallback;
}

$gender_map = [1 => 'Male', 2 => 'Female', 3 => 'Other'];

// Courses
$courses_arr = json_decode($r['courses'] ?? '[]', true) ?: [];
$course_rows = [];
if (!empty($courses_arr)) {
    $in = implode(',', array_map('intval', $courses_arr));
    $cr = mysqli_query($connection, "SELECT course_id, course_sname, course_name, IFNULL(course_fee,0) AS course_fee FROM courses WHERE course_id IN ($in)");
    while ($c = mysqli_fetch_assoc($cr)) $course_rows[] = $c;
}
$is_multi_course = count($course_rows) > 1;
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Create Invoice – <?php echo val($r['given_name'] . ' ' . $r['surname']); ?></title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="shortcut icon" href="assets/images/favicon.ico">
    <?php include('includes/app_includes.php'); ?>
    <style>
        .section-header {
            background-color: #d4edda;
            font-weight: 700;
            font-size: 0.92rem;
            padding: 7px 12px;
            border: 1px solid #aed4b5;
            margin-bottom: 0;
        }
        .section-body {
            border: 1px solid #aed4b5;
            border-top: none;
            padding: 14px 16px;
            margin-bottom: 18px;
            background: #fff;
        }
        .field-label { font-size: 0.78rem; color: #6c757d; font-weight: 600; text-transform: uppercase; letter-spacing: .4px; margin-bottom: 2px; }
        .field-value { font-size: 0.92rem; color: #212529; }
        #btn-create-invoice:disabled {
            opacity: 0.6;
            cursor: not-allowed;
            pointer-events: auto;
        }
    </style>
</head>
<body data-topbar="colored">
<div class="main-wrapper">
    <?php include('includes/header.php'); ?>
    <?php include('includes/sidebar.php'); ?>

    <div class="page-wrapper">
        <div class="content">
            <div class="container-fluid">

                <!-- Page title -->
                <div class="row">
                    <div class="col-12">
                        <div class="page-title-box d-sm-flex align-items-center justify-content-between">
                            <h4 class="mb-sm-0">Create Invoice</h4>
                            <div class="page-title-right d-flex gap-2 align-items-center">
                                <a href="invoices_create.php" class="btn btn-outline-secondary btn-sm">
                                    <i class="mdi mdi-arrow-left me-1"></i>Back to List
                                </a>
                                <ol class="breadcrumb m-0 ms-2">
                                    <li class="breadcrumb-item"><a href="dashboard.php">Dashboard</a></li>
                                    <li class="breadcrumb-item"><a href="invoices_create.php">Invoices</a></li>
                                    <li class="breadcrumb-item active">Create</li>
                                </ol>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Student header card -->
                <div class="card mb-3">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-start flex-wrap gap-2">
                            <div>
                                <h5 class="fw-bold mb-1"><?php echo val(trim($r['given_name'] . ' ' . $r['surname'])); ?></h5>
                                <p class="mb-1 text-muted">
                                    <strong>Student ID:</strong>
                                    <span class="badge bg-primary fs-12"><?php echo val($r['office_student_id']); ?></span>
                                </p>
                                <p class="mb-0 text-muted" style="font-size:0.82rem;">
                                    Enrolled on <?php echo date('d M Y', strtotime($r['created_at'])); ?>
                                    &nbsp;<span class="badge bg-success">Complete</span>
                                </p>
                            </div>
                            <img src="assets/images/logo-dark.webp" alt="NCA" height="50" onerror="this.style.display='none'">
                        </div>
                    </div>
                </div>

                <div class="row">
                    <!-- Left: student + course details -->
                    <div class="col-lg-12">

                        <!-- STUDENT BASIC DETAILS -->
                        <div class="section-header">STUDENT DETAILS</div>
                        <div class="section-body">
                            <div class="row g-3">
                                <div class="col-md-4">
                                    <div class="field-label">First Name</div>
                                    <div class="field-value"><?php echo val($r['given_name']); ?></div>
                                </div>
                                <div class="col-md-4">
                                    <div class="field-label">Last Name</div>
                                    <div class="field-value"><?php echo val($r['surname']); ?></div>
                                </div>
                                <div class="col-md-4">
                                    <div class="field-label">Student ID</div>
                                    <div class="field-value"><?php echo val($r['office_student_id']); ?></div>
                                </div>
                                <div class="col-md-4">
                                    <div class="field-label">Date of Birth</div>
                                    <div class="field-value"><?php echo $r['dob'] ? date('d/m/Y', strtotime($r['dob'])) : '—'; ?></div>
                                </div>
                                <div class="col-md-4">
                                    <div class="field-label">Gender</div>
                                    <div class="field-value"><?php echo val($gender_map[$r['gender_check']] ?? '—'); ?></div>
                                </div>
                                <div class="col-md-4">
                                    <div class="field-label">USI</div>
                                    <div class="field-value"><?php echo val($r['usi_id']); ?></div>
                                </div>
                                <div class="col-md-4">
                                    <div class="field-label">Email</div>
                                    <div class="field-value"><?php echo val($r['email_address']); ?></div>
                                </div>
                                <div class="col-md-4">
                                    <div class="field-label">Mobile</div>
                                    <div class="field-value"><?php echo val($r['mobile_num']); ?></div>
                                </div>
                                <div class="col-md-6">
                                    <div class="field-label">Address</div>
                                    <div class="field-value">
                                        <?php
                                        $addr = array_filter([
                                            $r['street_details'],
                                            $r['sub_urb'],
                                            $r['stu_state'],
                                            $r['post_code'],
                                        ]);
                                        echo $addr ? htmlspecialchars(implode(', ', $addr)) : '—';
                                        ?>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- COURSE DETAILS -->
                        <div class="section-header">COURSE DETAILS</div>
                        <div class="section-body">
                            <?php if (!empty($course_rows)): ?>
                            <div class="table-responsive">
                                <table class="table table-bordered table-sm align-middle mb-0">
                                    <thead class="table-light">
                                        <tr>
                                            <th>#</th>
                                            <th>Course Code</th>
                                            <th>Course Name</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($course_rows as $i => $c): ?>
                                        <tr>
                                            <td><?php echo $i + 1; ?></td>
                                            <td><?php echo htmlspecialchars($c['course_name']); ?></td>
                                            <td><?php echo htmlspecialchars($c['course_sname']); ?></td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                            <?php else: ?>
                            <p class="text-muted mb-0">No courses found for this enrolment.</p>
                            <?php endif; ?>
                            <div class="row g-3 mt-2">
                                <div class="col-md-4">
                                    <div class="field-label">Mode of Delivery</div>
                                    <div class="field-value"><?php echo val($r['mode_delivery']); ?></div>
                                </div>
                                <div class="col-md-4">
                                    <div class="field-label">RTO</div>
                                    <div class="field-value"><?php echo val($r['rto_name']); ?></div>
                                </div>
                                <div class="col-md-4">
                                    <div class="field-label">Branch</div>
                                    <div class="field-value"><?php echo val($r['branch_name']); ?></div>
                                </div>
                            </div>
                        </div>

                    </div>

                    <!-- Course Fee -->
                    <div class="col-12">
                        <div class="card">
                            <div class="card-body">
                                <div class="row align-items-center g-3">
                                    <div class="col-md-4">
                                        <label class="form-label fw-semibold" for="payment_mode">Payment Mode <span class="text-danger">*</span></label>
                                        <select id="payment_mode" class="form-select" onchange="onPaymentModeChange()" required>
                                            <option value="" selected disabled>Choose Payment Mode</option>
                                            <option value="one_time">One-Time Payment</option>
                                            <option value="installment">Installment Payment</option>
                                        </select>
                                        <div class="invalid-feedback mode-err">Please choose a payment mode.</div>
                                        <div class="form-text text-muted">Select payment schedule mode</div>
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label fw-semibold" for="course_fee_display">Course Fee (AUD) <span class="text-danger">*</span></label>
                                        <div class="input-group">
                                            <span class="input-group-text">$</span>
                                            <input type="number" id="course_fee_display" class="form-control"
                                                   value="<?php
                                                       $total_fee = array_sum(array_column($course_rows, 'course_fee'));
                                                       echo number_format($total_fee, 2, '.', '');
                                                   ?>"
                                                   step="0.01" min="0" required placeholder="0.00">
                                        </div>
                                        <div class="form-text text-muted">Total course fee (editable)</div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Installments form -->
                    <div class="col-12">
                        <div class="card">
                            <div class="card-body">
                                <div class="d-flex justify-content-between align-items-center mb-3">
                                    <h5 class="card-title mb-0" id="section-invoice-title">Invoice Installments</h5>
                                    <button type="button" id="btn-add-installment" class="btn btn-outline-primary btn-sm" onclick="addRow()">
                                        <i class="mdi mdi-plus me-1"></i>Add Installment
                                    </button>
                                </div>

                                <form id="invoice-form">
                                    <input type="hidden"  name="enrolment_id"    value="<?php echo $r['id']; ?>">
                                    <input type="hidden" name="student_user_id" value="<?php echo htmlspecialchars($student_user_id ?? ''); ?>">

                                    <div class="table-responsive">
                                        <table class="table table-bordered align-middle mb-0" id="installment-table">
                                            <thead class="table-light">
                                                <tr>
                                                    <th style="min-width:160px">Payment Type <span class="text-danger">*</span></th>
                                                    <?php if ($is_multi_course): ?>
                                                    <th style="min-width:160px">Course <span class="text-danger">*</span></th>
                                                    <?php endif; ?>
                                                    <th style="min-width:130px">Invoice Type <span class="text-danger">*</span></th>
                                                    <th style="min-width:120px">Funding Type <span class="text-danger">*</span></th>
                                                    <th style="min-width:100px">Currency <span class="text-danger">*</span></th>
                                                    <th style="min-width:120px">Amount <span class="text-danger">*</span></th>
                                                    <th style="min-width:110px">Tax Amount</th>
                                                    <th style="min-width:130px">Issue Date <span class="text-danger">*</span></th>
                                                    <th style="min-width:130px">Due Date <span class="text-danger">*</span></th>
                                                    <th style="min-width:160px">Additional Note</th>
                                                    <th style="width:46px" class="col-action"></th>
                                                </tr>
                                            </thead>
                                            <tbody id="installment-body">
                                                <!-- rows injected by JS -->
                                            </tbody>
                                            <tfoot>
                                                <tr class="table-light fw-semibold">
                                                    <td colspan="<?php echo $is_multi_course ? 5 : 4; ?>" class="text-end">Totals</td>
                                                    <td id="total-amount">$0.00</td>
                                                    <td id="total-gst">$0.00</td>
                                                    <td colspan="4"></td>
                                                </tr>
                                            </tfoot>
                                        </table>
                                        <div id="installment-limit-info" class="text-muted mt-1" style="font-size:0.8rem;">
                                            <i class="ti ti-info-circle me-1"></i>Maximum amount per installment (excl. tax): <strong>$1,500.00</strong>
                                        </div>
                                        <div id="fee-match-msg" class="mt-2"></div>
                                    </div>

                                    <div class="mt-3 d-flex justify-content-end">
                                        <button type="button" id="btn-create-invoice" class="btn btn-primary px-4" onclick="submitInvoice()" disabled>
                                            <i class="mdi mdi-file-document-outline me-1"></i> Create Invoice
                                        </button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>

            </div> <!-- container-fluid -->
        </div> <!-- content -->
    </div> <!-- page-wrapper -->
</div> <!-- main-wrapper -->

<div class="rightbar-overlay"></div>
<?php include('includes/footer_includes.php'); ?>

<script>
const COURSES = <?php echo json_encode(array_map(function($c) {
    return ['id' => $c['course_id'], 'label' => $c['course_name'] . '-' . $c['course_sname']];
}, $course_rows)); ?>;
const IS_MULTI_COURSE = <?php echo $is_multi_course ? 'true' : 'false'; ?>;

const INVOICE_TYPES  = ['Course Fee', 'Tuition Fee', 'Registration Fee', 'RPL/CT Application Fee', 'Material Fee', 'Re-assessment Fee', 'RPL', 'Other'];
const FUNDING_TYPES  = ['Fee-for-Service', 'Government Funded', 'Apprenticeship/Traineeship', 'International Student', 'VET Student Loan', 'Employer Funded', 'Other'];
const CURRENCIES     = ['AUD $', 'AUD', 'USD', 'GBP', 'EUR', 'NZD'];

let rowCount = 0;
const INSTALLMENT_LIMIT = 1500;
const MAX_ROWS_ONE_TIME = 2; // Maximum allowable rows in One-Time Payment mode
let previousPaymentMode = '';

function updateRemoveButtons() {
    const rows = document.querySelectorAll('#installment-body tr');
    rows.forEach(tr => {
        const btn = tr.querySelector('.btn-remove-row');
        if (btn) {
            btn.style.display = (rows.length <= 1) ? 'none' : '';
        }
    });
}

function updateAddButton() {
    const btnAdd = document.getElementById('btn-add-installment');
    if (!btnAdd) return;
    const mode = document.getElementById('payment_mode') ? document.getElementById('payment_mode').value : '';
    const rows = document.querySelectorAll('#installment-body tr');

    if (!mode) {
        btnAdd.disabled = true;
        btnAdd.title = 'Choose a payment mode first';
    } else if (mode === 'one_time') {
        if (rows.length >= MAX_ROWS_ONE_TIME) {
            btnAdd.disabled = true;
            btnAdd.title = 'Maximum ' + MAX_ROWS_ONE_TIME + ' rows for One-Time Payment';
        } else {
            btnAdd.disabled = false;
            btnAdd.title = '';
        }
    } else {
        btnAdd.disabled = false;
        btnAdd.title = '';
    }
}

function onPaymentModeChange() {
    const select = document.getElementById('payment_mode');
    const mode = select ? select.value : '';
    const btnAdd = document.getElementById('btn-add-installment');
    const limitInfo = document.getElementById('installment-limit-info');
    const sectionTitle = document.getElementById('section-invoice-title');
    const tbody = document.getElementById('installment-body');
    const feeInput = document.getElementById('course_fee_display');
    const courseFee = parseFloat(feeInput ? feeInput.value : 0) || 0;

    if (mode && select) {
        select.classList.remove('is-invalid');
    }

    if (mode === 'one_time') {
        while (tbody.querySelectorAll('tr').length > MAX_ROWS_ONE_TIME) {
            tbody.lastElementChild.remove();
        }
        if (tbody.querySelectorAll('tr').length === 0) {
            addRow();
        }

        if (btnAdd) btnAdd.style.display = '';
        if (limitInfo) limitInfo.style.display = 'none';
        if (sectionTitle) sectionTitle.textContent = 'Invoice Payment';

        tbody.querySelectorAll('.amount-input').forEach(amtInput => {
            amtInput.removeAttribute('max');
            amtInput.classList.remove('is-invalid');
            const err = amtInput.parentElement.querySelector('.amt-limit-err');
            if (err) err.remove();
        });

        const firstRow = tbody.querySelector('tr');
        if (firstRow) {
            const amtInput = firstRow.querySelector('.amount-input');
            if (amtInput && (amtInput.value.trim() === '' || parseFloat(amtInput.value) === 0) && courseFee > 0) {
                amtInput.value = courseFee.toFixed(2);
            }
        }
    } else if (mode === 'installment') {
        if (btnAdd) btnAdd.style.display = '';
        if (limitInfo) limitInfo.style.display = '';
        if (sectionTitle) sectionTitle.textContent = 'Invoice Installments';

        tbody.querySelectorAll('.amount-input').forEach(amtInput => {
            amtInput.setAttribute('max', '1500');
        });

        // Reset Payment Type to Initial Payment and lock it when switching to Installment Payment
        const firstRow = tbody.querySelector('tr');
        if (firstRow) {
            firstRow.dataset.unlocked = 'false';
            firstRow.dataset.manual = 'false';
            const ptInput = firstRow.querySelector('.payment-type-input');
            if (ptInput) {
                ptInput.setAttribute('readonly', 'readonly');
                ptInput.value = 'Initial Payment';
            }
            const lockBtn = firstRow.querySelector('.btn-toggle-lock');
            if (lockBtn) {
                lockBtn.title = 'Unlock to edit';
                lockBtn.classList.remove('btn-secondary');
                lockBtn.classList.add('btn-outline-secondary');
                const icon = lockBtn.querySelector('i');
                if (icon) icon.className = 'ti ti-lock';
            }
        }
    } else {
        if (btnAdd) btnAdd.style.display = '';
        if (limitInfo) limitInfo.style.display = '';
        if (sectionTitle) sectionTitle.textContent = 'Invoice Installments';
    }

    if (mode) {
        previousPaymentMode = mode;
    }
    renumberAutomaticRows();
    updateRemoveButtons();
    updateAddButton();
    recalcTotals();
}

function renumberAutomaticRows() {
    const rows = Array.from(document.querySelectorAll('#installment-body tr'));
    if (rows.length === 0) return;
    const mode = document.getElementById('payment_mode') ? document.getElementById('payment_mode').value : 'installment';

    if (mode === 'one_time') {
        const tr = rows[0];
        if (tr.dataset.manual !== 'true') {
            const inp = tr.querySelector('.payment-type-input');
            if (inp) inp.value = 'One-Time Payment';
        }
        return;
    }

    // 1. Gather all values currently used by manual rows (normalized: trimmed & lowercase)
    const usedValues = new Set();
    rows.forEach(tr => {
        if (tr.dataset.manual === 'true') {
            const inp = tr.querySelector('.payment-type-input');
            const val = inp ? inp.value.trim().toLowerCase() : '';
            if (val) usedValues.add(val);
        }
    });

    // 2. Assign the next free canonical value to automatic rows
    rows.forEach((tr, pos) => {
        if (tr.dataset.manual !== 'true') {
            const inp = tr.querySelector('.payment-type-input');
            let assignedVal = '';

            // Row 1 (pos 0) gets "Initial Payment" if not already used by a manual row
            if (pos === 0 && !usedValues.has('initial payment')) {
                assignedVal = 'Initial Payment';
            } else {
                // For any other row (or if "initial payment" was taken), find next free "Instalment: k"
                let k = 1;
                while (usedValues.has(`instalment: ${k}`)) {
                    k++;
                }
                assignedVal = `Instalment: ${k}`;
            }

            if (inp) {
                inp.value = assignedVal;
            }
            usedValues.add(assignedVal.trim().toLowerCase());
        }
    });
}

function toggleLock(idx) {
    const tr = document.getElementById(`row-${idx}`);
    if (!tr) return;
    const isUnlocked = (tr.dataset.unlocked === 'true');
    const inp = tr.querySelector('.payment-type-input');
    const btn = tr.querySelector('.btn-toggle-lock');
    const icon = btn ? btn.querySelector('i') : null;
    const mode = document.getElementById('payment_mode') ? document.getElementById('payment_mode').value : 'installment';

    if (!isUnlocked) {
        tr.dataset.unlocked = 'true';
        tr.dataset.manual = 'true';
        if (inp) {
            inp.removeAttribute('readonly');
            inp.focus();
        }
        if (icon) {
            icon.className = 'ti ti-lock-open';
        }
        if (btn) {
            btn.title = 'Lock';
            btn.classList.remove('btn-outline-secondary');
            btn.classList.add('btn-secondary');
        }
    } else {
        tr.dataset.unlocked = 'false';
        if (inp) {
            inp.setAttribute('readonly', 'readonly');
            if (!inp.value.trim()) {
                if (mode === 'one_time') {
                    inp.value = 'One-Time Payment';
                } else {
                    const rows = Array.from(document.querySelectorAll('#installment-body tr'));
                    const pos = rows.indexOf(tr);
                    inp.value = (pos === 0) ? 'Initial Payment' : ('Instalment: ' + pos);
                }
            }
        }
        if (icon) {
            icon.className = 'ti ti-lock';
        }
        if (btn) {
            btn.title = 'Unlock to edit';
            btn.classList.remove('btn-secondary');
            btn.classList.add('btn-outline-secondary');
        }
    }
}

function addRow() {
    const mode = document.getElementById('payment_mode') ? document.getElementById('payment_mode').value : '';
    const currentRows = document.querySelectorAll('#installment-body tr').length;
    if (!mode && currentRows >= 1) return;
    if (mode === 'one_time' && currentRows >= MAX_ROWS_ONE_TIME) return;

    const idx = rowCount++;
    const tbody = document.getElementById('installment-body');
    const tr = document.createElement('tr');
    tr.id = `row-${idx}`;
    tr.dataset.manual = 'false';
    tr.dataset.unlocked = 'false';

    let courseCellHtml = '';
    if (IS_MULTI_COURSE) {
        let courseOpts = `<option value="">Select</option>`;
        COURSES.forEach(c => courseOpts += `<option value="${c.id}">${c.label}</option>`);
        courseCellHtml = `<td><select class="form-control form-control-sm" name="installments[${idx}][course_id]" required>${courseOpts}</select></td>`;
    } else {
        const defaultCourseId = COURSES.length > 0 ? COURSES[0].id : '';
        courseCellHtml = `<input type="hidden" name="installments[${idx}][course_id]" value="${defaultCourseId}">`;
    }

    let typeOpts = `<option value="">Select</option>` + INVOICE_TYPES.map(t => `<option>${t}</option>`).join('');
    let fundOpts = `<option value="">Select</option>` + FUNDING_TYPES.map(t => `<option>${t}</option>`).join('');
    let currOpts = CURRENCIES.map((c, i) => `<option${i===0?' selected':''}>${c}</option>`).join('');
    const maxAttr = (mode === 'one_time') ? '' : 'max="1500"';

    tr.innerHTML = `
        <td>
            <div class="input-group input-group-sm">
                <input type="text" class="form-control form-control-sm payment-type-input" maxlength="60" readonly required placeholder="Payment Type" oninput="this.closest('tr').dataset.manual='true'">
                <button type="button" class="btn btn-outline-secondary btn-sm btn-toggle-lock" onclick="toggleLock(${idx})" title="Unlock to edit" style="padding:0 8px;">
                    <i class="ti ti-lock"></i>
                </button>
            </div>
            ${!IS_MULTI_COURSE ? courseCellHtml : ''}
        </td>
        ${IS_MULTI_COURSE ? courseCellHtml : ''}
        <td><select class="form-control form-control-sm" name="installments[${idx}][invoice_type]" required>${typeOpts}</select></td>
        <td><select class="form-control form-control-sm" name="installments[${idx}][funding_type]" required>${fundOpts}</select></td>
        <td><select class="form-control form-control-sm" name="installments[${idx}][currency]">${currOpts}</select></td>
        <td><input type="number" class="form-control form-control-sm amount-input" name="installments[${idx}][amount]" placeholder="0.00" step="0.01" min="0" ${maxAttr} required oninput="recalcTotals()"></td>
        <td><input type="number" class="form-control form-control-sm gst-input"    name="installments[${idx}][gst_amount]" placeholder="0.00" step="0.01" min="0" oninput="recalcTotals()"></td>
        <td><input type="date"   class="form-control form-control-sm" name="installments[${idx}][issue_date]" required></td>
        <td><input type="date"   class="form-control form-control-sm" name="installments[${idx}][due_date]"   required></td>
        <td><textarea class="form-control form-control-sm" name="installments[${idx}][additional_note]" rows="2" placeholder="Optional note…" style="resize:vertical;min-height:58px;"></textarea></td>
        <td class="text-center">
            <button type="button" class="btn btn-sm btn-outline-danger btn-remove-row" onclick="removeRow(${idx})" title="Remove">
                <i class="ti ti-trash"></i>
            </button>
        </td>`;

    tbody.appendChild(tr);
    renumberAutomaticRows();
    updateRemoveButtons();
    updateAddButton();
    recalcTotals();
}

function removeRow(idx) {
    const rowsBefore = document.querySelectorAll('#installment-body tr');
    if (rowsBefore.length <= 1) return;

    const tr = document.getElementById(`row-${idx}`);
    if (tr) tr.remove();
    const rows = document.querySelectorAll('#installment-body tr');
    if (rows.length === 0) {
        rowCount = 0;
        addRow();
    } else {
        renumberAutomaticRows();
        updateRemoveButtons();
        updateAddButton();
        recalcTotals();
    }
}

function recalcTotals() {
    const mode = document.getElementById('payment_mode') ? document.getElementById('payment_mode').value : '';
    const isOneTime = (mode === 'one_time');

    let sumAmt = 0, sumGst = 0;
    let hasInvalidAmount = false;
    const amountInputs = document.querySelectorAll('.amount-input');
    if (amountInputs.length === 0) {
        hasInvalidAmount = true;
    }

    amountInputs.forEach(el => {
        const valStr = el.value.trim();
        const val = parseFloat(valStr);
        if (valStr === '' || isNaN(val) || val <= 0) {
            hasInvalidAmount = true;
        } else {
            sumAmt += val;
        }

        // $1,500 limit is enforced ONLY in installment mode
        if (!isOneTime && val > INSTALLMENT_LIMIT) {
            hasInvalidAmount = true;
            el.classList.add('is-invalid');
            let err = el.parentElement.querySelector('.amt-limit-err');
            if (!err) {
                err = document.createElement('div');
                err.className = 'invalid-feedback amt-limit-err';
                err.textContent = 'Max $1,500.00 per installment.';
                el.parentElement.appendChild(err);
            }
        } else {
            el.classList.remove('is-invalid');
            const err = el.parentElement.querySelector('.amt-limit-err');
            if (err) err.remove();
        }
    });

    document.querySelectorAll('.gst-input').forEach(el => sumGst += parseFloat(el.value) || 0);

    document.getElementById('total-amount').textContent = '$' + sumAmt.toFixed(2);
    document.getElementById('total-gst').textContent    = '$' + sumGst.toFixed(2);

    // Dynamic Course Fee Validation: Compare total amount against course fee
    const feeInput  = document.getElementById('course_fee_display');
    const courseFee = parseFloat(feeInput ? feeInput.value : 0) || 0;
    const feeMsg    = document.getElementById('fee-match-msg');
    const sumCents  = Math.round(sumAmt * 100);
    const feeCents  = Math.round(courseFee * 100);
    const label     = isOneTime ? 'Payment amount' : 'Total installments';

    if (courseFee > 0) {
        const diff = Math.abs(sumAmt - courseFee);
        if (diff < 0.005) {
            feeMsg.className = 'mt-2 text-success fw-semibold';
            feeMsg.textContent = isOneTime
                ? '✓ Payment amount matches the course fee ($' + courseFee.toFixed(2) + ').'
                : '✓ Total installments match the course fee ($' + courseFee.toFixed(2) + ').';
        } else if (sumAmt < courseFee) {
            feeMsg.className = 'mt-2 text-warning fw-semibold';
            feeMsg.textContent = '⚠ ' + label + ' $' + sumAmt.toFixed(2) + ' is less than the course fee $' + courseFee.toFixed(2) + ' (remaining: $' + (courseFee - sumAmt).toFixed(2) + ').';
        } else {
            feeMsg.className = 'mt-2 text-danger fw-semibold';
            feeMsg.textContent = '✗ ' + label + ' $' + sumAmt.toFixed(2) + ' exceeds the course fee $' + courseFee.toFixed(2) + ' (over by: $' + (sumAmt - courseFee).toFixed(2) + ').';
        }
    } else {
        feeMsg.className = 'mt-2 text-danger fw-semibold';
        feeMsg.textContent = 'Please enter a valid course fee.';
    }

    // Check all required visible inputs in the table
    let allRequiredFilled = true;
    document.querySelectorAll('#installment-body [required]').forEach(el => {
        if (!el.value || !el.value.trim()) {
            allRequiredFilled = false;
        }
    });

    const isMatch = (mode !== '') && (amountInputs.length > 0) && !hasInvalidAmount && (courseFee > 0) && (sumCents === feeCents);
    const btn = document.getElementById('btn-create-invoice');
    if (btn) {
        btn.disabled = !(isMatch && allRequiredFilled);
    }
}

function submitInvoice() {
    const btn = document.getElementById('btn-create-invoice');
    if (btn && btn.disabled) {
        return;
    }

    const selectMode = document.getElementById('payment_mode');
    const mode = selectMode ? selectMode.value : '';
    if (!mode) {
        if (selectMode) {
            selectMode.classList.add('is-invalid');
            selectMode.focus();
        }
        return;
    }
    const isOneTime = (mode === 'one_time');

    const tbody = document.getElementById('installment-body');
    const rows  = tbody.querySelectorAll('tr');
    if (rows.length === 0) {
        alert(isOneTime ? 'Please enter payment details.' : 'Please add at least one installment.');
        return;
    }

    if (!isOneTime) {
        let limitExceeded = false;
        tbody.querySelectorAll('.amount-input').forEach(el => {
            if ((parseFloat(el.value) || 0) > INSTALLMENT_LIMIT) limitExceeded = true;
        });
        if (limitExceeded) {
            alert('One or more installment amounts exceed $1,500.00. Please correct them before submitting.');
            return;
        }
    }

    const courseFee  = parseFloat(document.getElementById('course_fee_display').value) || 0;
    const feeCents   = Math.round(courseFee * 100);
    let sumAmt = 0;
    tbody.querySelectorAll('.amount-input').forEach(el => sumAmt += parseFloat(el.value) || 0);
    const sumCents   = Math.round(sumAmt * 100);

    if (courseFee <= 0 || sumCents !== feeCents) {
        const label = isOneTime ? 'Payment amount' : 'Total installments';
        alert(label + ' ($' + sumAmt.toFixed(2) + ') must equal the course fee ($' + courseFee.toFixed(2) + ').');
        return;
    }

    let valid = true;
    tbody.querySelectorAll('[required]').forEach(el => {
        if (!el.value.trim()) { el.classList.add('is-invalid'); valid = false; }
        else el.classList.remove('is-invalid');
    });
    if (!valid) { alert('Please fill in all required fields.'); return; }

    // Collect installments into a plain array
    const installments = [];
    rows.forEach((tr, pos) => {
        const get = name => (tr.querySelector(`[name*="${name}"]`) || {}).value || '';

        // Payment type: plain text from input, fallback to default, max 60 chars
        const inp = tr.querySelector('.payment-type-input');
        let paymentType = inp ? inp.value.trim() : '';
        if (!paymentType) {
            if (isOneTime) {
                paymentType = 'One-Time Payment';
            } else {
                paymentType = (pos === 0) ? 'Initial Payment' : ('Instalment: ' + pos);
            }
        }
        paymentType = paymentType.substring(0, 60);

        // Course ID: from selector (if multi-course) or hidden input / default course
        let courseId = '';
        const courseEl = tr.querySelector('[name*="course_id"]');
        if (courseEl) {
            courseId = courseEl.value;
        } else if (COURSES.length > 0) {
            courseId = COURSES[0].id;
        }

        installments.push({
            course_id:       courseId,
            payment_type:    paymentType,
            invoice_type:    get('invoice_type'),
            funding_type:    get('funding_type'),
            currency:        get('currency'),
            amount:          get('amount'),
            gst_amount:      get('gst_amount'),
            issue_date:      get('issue_date'),
            due_date:        get('due_date'),
            additional_note: (tr.querySelector(`[name*="additional_note"]`) || {}).value || '',
        });
    });

    const data = new FormData();
    data.append('enrolment_id',      document.querySelector('[name="enrolment_id"]').value);
    data.append('student_user_id',   document.querySelector('[name="student_user_id"]').value);
    data.append('payment_mode',      mode);
    data.append('course_fee',        courseFee);
    data.append('installments_json', JSON.stringify(installments));

    btn.disabled = true;

    fetch('invoice_save.php', { method: 'POST', body: data })
        .then(r => r.text())
        .then(text => {
            let res;
            try { res = JSON.parse(text); } catch(e) {
                console.error('Server response:', text);
                alert('Server error:\n' + text.substring(0, 300));
                btn.disabled = false;
                return;
            }
            if (res.success) {
                window.location.href = 'invoice_view.php?id=' + res.invoice_id;
            } else {
                alert('Error: ' + (res.message || 'Could not create invoice.'));
                btn.disabled = false;
            }
        })
        .catch(err => {
            alert('Request failed: ' + err.message);
            btn.disabled = false;
        });
}

// Prevent Enter key submitting or triggering form submission when button is disabled
const invoiceForm = document.getElementById('invoice-form');
if (invoiceForm) {
    invoiceForm.addEventListener('submit', function(e) {
        e.preventDefault();
        const btn = document.getElementById('btn-create-invoice');
        if (!btn || btn.disabled) return false;
        submitInvoice();
    });
    invoiceForm.addEventListener('keydown', function(e) {
        if (e.key === 'Enter') {
            const btn = document.getElementById('btn-create-invoice');
            if (!btn || btn.disabled) {
                e.preventDefault();
                return false;
            }
        }
    });
}

// Re-check on input/change/paste across installment inputs & course fee
const instTbody = document.getElementById('installment-body');
if (instTbody) {
    instTbody.addEventListener('input', recalcTotals);
    instTbody.addEventListener('change', recalcTotals);
    instTbody.addEventListener('paste', () => setTimeout(recalcTotals, 0));
}
const feeInput = document.getElementById('course_fee_display');
if (feeInput) {
    feeInput.addEventListener('input', recalcTotals);
    feeInput.addEventListener('change', recalcTotals);
}

// Start with one row & evaluate initial state
addRow();
onPaymentModeChange();
document.addEventListener('DOMContentLoaded', recalcTotals);
</script>
</body>
</html>
