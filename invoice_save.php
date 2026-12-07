<?php
include('includes/dbconnect.php');
session_start();

header('Content-Type: application/json; charset=UTF-8');

// Auth check
if (!isset($_SESSION['user_id']) || $_SESSION['user_id'] === '' || ($_SESSION['user_type'] != 1 && $_SESSION['user_type'] != 2)) {
    echo json_encode(['success' => false, 'message' => 'Unauthorised.']);
    exit;
}

// Auto-create tables if not exists
mysqli_query($connection, "CREATE TABLE IF NOT EXISTS `enrolment_invoices` (
    `id`              INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    `invoice_number`  VARCHAR(30)  NOT NULL UNIQUE,
    `enrolment_id`    INT UNSIGNED NOT NULL,
    `student_user_id` INT UNSIGNED DEFAULT NULL,
    `student_name`    VARCHAR(200) NOT NULL DEFAULT '',
    `student_id`      VARCHAR(50)  NOT NULL DEFAULT '',
    `email_address`   VARCHAR(150) NOT NULL DEFAULT '',
    `status`          ENUM('pending','paid','overdue') NOT NULL DEFAULT 'pending',
    `created_by`      INT UNSIGNED DEFAULT NULL,
    `created_at`      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_enrolment` (`enrolment_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

// Add student_user_id column to existing table if missing
$col_check = mysqli_query($connection, "SHOW COLUMNS FROM `enrolment_invoices` LIKE 'student_user_id'");
if ($col_check && mysqli_num_rows($col_check) === 0) {
    mysqli_query($connection, "ALTER TABLE `enrolment_invoices` ADD COLUMN `student_user_id` INT UNSIGNED DEFAULT NULL AFTER `enrolment_id`");
}

// Add payment_mode column to enrolment_invoices if missing
$col_pm = mysqli_query($connection, "SHOW COLUMNS FROM `enrolment_invoices` LIKE 'payment_mode'");
if ($col_pm && mysqli_num_rows($col_pm) === 0) {
    mysqli_query($connection, "ALTER TABLE `enrolment_invoices` ADD COLUMN `payment_mode` VARCHAR(30) NOT NULL DEFAULT 'installment' AFTER `email_address`");
}

mysqli_query($connection, "CREATE TABLE IF NOT EXISTS `enrolment_invoice_installments` (
    `id`               INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    `invoice_id`       INT UNSIGNED NOT NULL,
    `invoice_number`   VARCHAR(30)  NOT NULL DEFAULT '',
    `invoice_unique_id` VARCHAR(30) NOT NULL DEFAULT '',
    `course_id`      INT UNSIGNED DEFAULT NULL,
    `invoice_type`   VARCHAR(60)  NOT NULL DEFAULT '',
    `funding_type`   VARCHAR(60)  NOT NULL DEFAULT '',
    `currency`       VARCHAR(10)  NOT NULL DEFAULT 'AUD',
    `amount`         DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    `gst_amount`     DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    `issue_date`     DATE DEFAULT NULL,
    `due_date`       DATE DEFAULT NULL,
    `status`         ENUM('pending','paid') NOT NULL DEFAULT 'pending',
    `created_at`     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_invoice` (`invoice_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

// Add payment_type column to existing table if missing
$col_pt = mysqli_query($connection, "SHOW COLUMNS FROM `enrolment_invoice_installments` LIKE 'payment_type'");
if ($col_pt && mysqli_num_rows($col_pt) === 0) {
    mysqli_query($connection, "ALTER TABLE `enrolment_invoice_installments` ADD COLUMN `payment_type` VARCHAR(60) NULL DEFAULT NULL AFTER `invoice_type`");
}

// Add invoice_number column to existing table if missing
$col_inst = mysqli_query($connection, "SHOW COLUMNS FROM `enrolment_invoice_installments` LIKE 'invoice_number'");
if ($col_inst && mysqli_num_rows($col_inst) === 0) {
    mysqli_query($connection, "ALTER TABLE `enrolment_invoice_installments` ADD COLUMN `invoice_number` VARCHAR(30) NOT NULL DEFAULT '' AFTER `invoice_id`");
}

// Add invoice_unique_id column to existing table if missing
$col_uid = mysqli_query($connection, "SHOW COLUMNS FROM `enrolment_invoice_installments` LIKE 'invoice_unique_id'");
if ($col_uid && mysqli_num_rows($col_uid) === 0) {
    mysqli_query($connection, "ALTER TABLE `enrolment_invoice_installments` ADD COLUMN `invoice_unique_id` VARCHAR(30) NOT NULL DEFAULT '' AFTER `invoice_number`");
}

// Add offline payment columns if missing
$offline_cols = [
    'payment_method'  => "VARCHAR(30) DEFAULT NULL",
    'payment_date'    => "DATE DEFAULT NULL",
    'receiver_name'   => "VARCHAR(150) DEFAULT NULL",
    'payment_notes'   => "TEXT DEFAULT NULL",
    'proof_image'     => "VARCHAR(255) DEFAULT NULL",
    'additional_note' => "TEXT DEFAULT NULL",
];
foreach ($offline_cols as $col_name => $col_def) {
    $chk = mysqli_query($connection, "SHOW COLUMNS FROM `enrolment_invoice_installments` LIKE '$col_name'");
    if ($chk && mysqli_num_rows($chk) === 0) {
        mysqli_query($connection, "ALTER TABLE `enrolment_invoice_installments` ADD COLUMN `$col_name` $col_def");
    }
}

const MAX_ROWS_ONE_TIME = 2; // Maximum allowable rows in One-Time Payment mode

$raw_payment_mode = isset($_POST['payment_mode']) ? trim($_POST['payment_mode']) : '';
if ($raw_payment_mode !== 'one_time' && $raw_payment_mode !== 'installment') {
    echo json_encode(['success' => false, 'message' => 'Please choose a payment mode.']);
    exit;
}
$payment_mode = $raw_payment_mode;

$enrolment_id    = isset($_POST['enrolment_id'])    ? intval($_POST['enrolment_id'])    : 0;
$student_user_id = isset($_POST['student_user_id']) ? intval($_POST['student_user_id']) : 0;
$installments    = isset($_POST['installments_json']) ? json_decode($_POST['installments_json'], true) : [];

if ($enrolment_id <= 0) {
    echo json_encode(['success' => false, 'message' => 'Invalid enrolment.']);
    exit;
}
if (empty($installments) || !is_array($installments)) {
    echo json_encode(['success' => false, 'message' => 'No installments provided.']);
    exit;
}
if ($payment_mode === 'one_time' && count($installments) > MAX_ROWS_ONE_TIME) {
    echo json_encode(['success' => false, 'message' => 'Maximum ' . MAX_ROWS_ONE_TIME . ' installments allowed for One-Time Payment.']);
    exit;
}

// Fetch student info
$res = mysqli_query($connection,
    "SELECT given_name, surname, office_student_id, email_address FROM enrolment_form_new WHERE id = $enrolment_id LIMIT 1"
);
$enr = $res ? mysqli_fetch_assoc($res) : null;
if (!$enr) {
    echo json_encode(['success' => false, 'message' => 'Enrolment not found.']);
    exit;
}

$student_name = mysqli_real_escape_string($connection, trim($enr['given_name'] . ' ' . $enr['surname']));
$student_id   = mysqli_real_escape_string($connection, $enr['office_student_id'] ?? '');
$email        = mysqli_real_escape_string($connection, $enr['email_address'] ?? '');
$created_by   = intval($_SESSION['user_id']);
// Insert invoice header with sequential number NCA0001, NCA0002, ...
// Retries if another request grabbed the same number (invoice_number is UNIQUE)
$suid_val   = $student_user_id > 0 ? $student_user_id : 'NULL';
$ok         = false;
$inv_number = '';
for ($attempt = 0; $attempt < 5; $attempt++) {
    $seq_res = mysqli_query($connection,
        "SELECT MAX(CAST(SUBSTRING(invoice_number, 4) AS UNSIGNED)) AS max_seq
         FROM enrolment_invoices WHERE invoice_number REGEXP '^NCA[0-9]+$'"
    );
    $seq_row    = $seq_res ? mysqli_fetch_assoc($seq_res) : null;
    $next_seq   = intval($seq_row['max_seq'] ?? 0) + 1;
    $inv_number = 'NCA' . str_pad($next_seq, 4, '0', STR_PAD_LEFT);

    $ok = mysqli_query($connection,
        "INSERT INTO enrolment_invoices (invoice_number, enrolment_id, student_user_id, student_name, student_id, email_address, payment_mode, created_by)
         VALUES ('$inv_number', $enrolment_id, $suid_val, '$student_name', '$student_id', '$email', '$payment_mode', $created_by)"
    );
    if ($ok || mysqli_errno($connection) != 1062) break;
}
if (!$ok) {
    echo json_encode(['success' => false, 'message' => 'Could not save invoice: ' . mysqli_error($connection)]);
    exit;
}
$invoice_id = (int) mysqli_insert_id($connection);

// Insert installments — numbered from the invoice: NCA0001T1, NCA0001T2, ...
$failed   = 0;
$inst_seq = 0;
foreach ($installments as $inst) {
    $inst_seq++;
    $course_id  = !empty($inst['course_id']) ? intval($inst['course_id']) : 'NULL';
    $inv_type   = mysqli_real_escape_string($connection, trim($inst['invoice_type']  ?? ''));

    // Payment Type: position default if missing, max 60 chars, plain text, trimmed, escaped
    $pos_default  = ($inst_seq === 1) ? 'Initial Payment' : ('Instalment: ' . ($inst_seq - 1));
    $raw_pt       = isset($inst['payment_type']) ? trim($inst['payment_type']) : '';
    if ($raw_pt === '') {
        $raw_pt = $pos_default;
    }
    $payment_type = mysqli_real_escape_string($connection, mb_substr(strip_tags($raw_pt), 0, 60, 'UTF-8'));

    $fund_type  = mysqli_real_escape_string($connection, trim($inst['funding_type']  ?? ''));
    $currency        = mysqli_real_escape_string($connection, trim($inst['currency']        ?? 'AUD'));
    $amount          = round(floatval($inst['amount']      ?? 0), 2);
    $gst             = round(floatval($inst['gst_amount']  ?? 0), 2);
    $issue_date      = !empty($inst['issue_date']) ? "'" . mysqli_real_escape_string($connection, $inst['issue_date']) . "'" : 'NULL';
    $due_date        = !empty($inst['due_date'])   ? "'" . mysqli_real_escape_string($connection, $inst['due_date'])   . "'" : 'NULL';
    $additional_note = mysqli_real_escape_string($connection, trim($inst['additional_note'] ?? ''));
    $installment_uid = $inv_number . 'T' . $inst_seq;

    $q = mysqli_query($connection,
        "INSERT INTO enrolment_invoice_installments
             (invoice_id, invoice_number, invoice_unique_id, course_id, invoice_type, payment_type, funding_type, currency, amount, gst_amount, issue_date, due_date, additional_note)
         VALUES
             ($invoice_id, '$inv_number', '$installment_uid', $course_id, '$inv_type', '$payment_type', '$fund_type', '$currency', $amount, $gst, $issue_date, $due_date, '$additional_note')"
    );
    if (!$q) $failed++;
}

if ($failed > 0) {
    echo json_encode(['success' => false, 'message' => "Invoice header saved but $failed installment(s) failed: " . mysqli_error($connection)]);
    exit;
}

// Notify the student that a new invoice has been issued
if (!empty($enr['email_address'])) {
    require_once(__DIR__ . '/includes/mail_function.php');
    require_once(__DIR__ . '/includes/course_label_helper.php');

    // Fetch the saved installments (with course names) for the email table
    $inst_res = mysqli_query($connection,
        "SELECT eis.invoice_unique_id, eis.invoice_type, eis.funding_type, eis.amount, eis.gst_amount,
                eis.issue_date, eis.due_date, c.course_sname, c.course_name
         FROM enrolment_invoice_installments eis
         LEFT JOIN courses c ON c.course_id = eis.course_id
         WHERE eis.invoice_id = $invoice_id
         ORDER BY eis.id ASC"
    );
    $th = 'style="background:#1a2b4a;color:#ffffff;padding:9px 8px;font-size:12px;text-align:left;border:1px solid #1a2b4a;"';
    $td = 'style="padding:8px;font-size:12px;color:#1e2d45;border:1px solid #dde3ed;vertical-align:top;"';
    $tdr = 'style="padding:8px;font-size:12px;color:#1e2d45;border:1px solid #dde3ed;text-align:right;vertical-align:top;white-space:nowrap;"';
    $rows_html    = '';
    $total_amount = 0;
    $inst_count   = 0;
    while ($inst_res && ($ir = mysqli_fetch_assoc($inst_res))) {
        $inst_count++;
        $ir_amount  = floatval($ir['amount']);
        $ir_gst     = floatval($ir['gst_amount']);
        $ir_total   = $ir_amount + $ir_gst;
        $total_amount += $ir_total;
        $ir_course  = nca_course_label($ir['course_sname'] ?? '', $ir['course_name'] ?? '') ?: '—';
        $ir_type    = trim(($ir['invoice_type'] ?? '') . ($ir['funding_type'] ? ' / ' . $ir['funding_type'] : '')) ?: '—';
        $ir_issue   = $ir['issue_date'] ? date('d M Y', strtotime($ir['issue_date'])) : '—';
        $ir_due     = $ir['due_date']   ? date('d M Y', strtotime($ir['due_date']))   : '—';
        $rows_html .= '<tr>'
            . '<td ' . $td . '>' . $inst_count . '</td>'
            . '<td ' . $td . '>' . htmlspecialchars($ir_course) . '<br><span style="color:#6b7a95;font-size:11px;">' . htmlspecialchars($ir_type) . '</span></td>'
            . '<td ' . $tdr . '>$' . number_format($ir_amount, 2) . '</td>'
            . '<td ' . $tdr . '>$' . number_format($ir_gst, 2) . '</td>'
            . '<td ' . $tdr . '><strong>$' . number_format($ir_total, 2) . '</strong></td>'
            . '<td ' . $td . ' nowrap>' . $ir_issue . '</td>'
            . '<td ' . $td . ' nowrap>' . $ir_due . '</td>'
            . '</tr>';
    }

    $student_display_name = trim($enr['given_name'] . ' ' . $enr['surname']) ?: 'Student';
    $mail_subject = 'New Invoice Issued — ' . $inv_number . ' (' . $inst_count . ' Instalment' . ($inst_count == 1 ? '' : 's') . ')';
    $mail_body = '
<div style="max-width:680px;margin:0 auto;font-family:Arial,sans-serif;color:#1e2d45;">
<p>Dear ' . htmlspecialchars($student_display_name) . ',</p>
<p>A new invoice <strong>' . htmlspecialchars($inv_number) . '</strong> has been issued for your enrolment with <strong>' . $inst_count . '</strong> instalment' . ($inst_count == 1 ? '' : 's') . ', totalling <strong>$' . number_format($total_amount, 2) . ' AUD</strong> (inc. Tax). Your instalment schedule is below:</p>
<table cellpadding="0" cellspacing="0" style="width:100%;border-collapse:collapse;margin:16px 0;">
  <thead><tr>
    <th ' . $th . '>#</th>
    <th ' . $th . '>Course</th>
    <th ' . $th . '>Amount</th>
    <th ' . $th . '>Tax</th>
    <th ' . $th . '>Total</th>
    <th ' . $th . '>Issue Date</th>
    <th ' . $th . '>Due Date</th>
  </tr></thead>
  <tbody>' . $rows_html . '</tbody>
  <tfoot><tr>
    <td colspan="4" style="padding:9px 8px;font-size:12px;font-weight:bold;text-align:right;border:1px solid #dde3ed;background:#f5f7fa;">Total (inc. Tax)</td>
    <td style="padding:9px 8px;font-size:13px;font-weight:bold;color:#059669;text-align:right;border:1px solid #dde3ed;background:#f5f7fa;white-space:nowrap;">$' . number_format($total_amount, 2) . '</td>
    <td colspan="2" style="border:1px solid #dde3ed;background:#f5f7fa;"></td>
  </tr></tfoot>
</table>
<p>A copy of your invoice (<strong>' . htmlspecialchars($inv_number) . '.pdf</strong>) is attached to this email. Please make each payment by its due date. You can view your invoice and pay online from your student portal.</p>
<p style="margin:20px 0;"><a href="' . APP_URL . '/student_login.php" style="display:inline-block;background:#405189;color:#ffffff;padding:10px 24px;border-radius:6px;text-decoration:none;font-weight:600;font-size:14px;">View Invoice</a></p>
<p>Regards,<br><strong>National College Australia</strong><br>RTO: 91000</p>
</div>
';
    // Attach the invoice PDF (all instalments); fall back to a plain email if it can't be generated
    $invoice_pdf = null;
    try {
        require_once(__DIR__ . '/includes/invoice_pdf_helper.php');
        $invoice_pdf = generate_invoice_pdf_file($invoice_id, $connection);
    } catch (Throwable $e) {
        error_log('Invoice PDF generation failed for ' . $inv_number . ': ' . $e->getMessage());
    }

    try {
        if ($invoice_pdf && $invoice_pdf['success']) {
            $attach_name = preg_replace('/[^A-Za-z0-9\-]/', '', $inv_number) . '.pdf';
            send_mail_with_attachment($enr['email_address'], $mail_subject, $mail_body, $invoice_pdf['file_path'], $attach_name, ['email_category' => 'invoice_issued']);
        } else {
            $mail_body = str_replace('A copy of your invoice (<strong>' . htmlspecialchars($inv_number) . '.pdf</strong>) is attached to this email. ', '', $mail_body);
            send_mail($enr['email_address'], $mail_subject, $mail_body, ['email_category' => 'invoice_issued']);
        }
    } catch (Throwable $e) { /* already logged in send_mail */ }
}

echo json_encode(['success' => true, 'invoice_number' => $inv_number, 'invoice_id' => $invoice_id]);
