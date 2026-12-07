<?php
include('includes/dbconnect.php');
include('includes/stripe_config.php');
session_start();

if (!isset($_SESSION['user_id']) || $_SESSION['user_id'] === '') {
    header('Location: student_login.php'); exit;
}

$session_id = $_GET['session_id'] ?? '';
$inst_id    = intval($_GET['inst'] ?? 0);

// Fallback: recover inst_id from session if the GET param was lost
if ($inst_id <= 0 && $session_id) {
    $inst_id = intval($_SESSION['stripe_inst_' . $session_id] ?? 0);
}

if (!$session_id) {
    header('Location: student_invoice.php'); exit;
}

// Verify session with Stripe
// ── LOCAL dev (XAMPP lacks CA bundle) ──
// $ch = curl_init('https://api.stripe.com/v1/checkout/sessions/' . urlencode($session_id));
// curl_setopt_array($ch, [
//     CURLOPT_RETURNTRANSFER => true,
//     CURLOPT_USERPWD        => STRIPE_SECRET_KEY . ':',
//     CURLOPT_SSL_VERIFYPEER => false,
//     CURLOPT_SSL_VERIFYHOST => 0,
//     CURLOPT_TIMEOUT        => 15,
// ]);
// ── LIVE server ──
$ch = curl_init('https://api.stripe.com/v1/checkout/sessions/' . urlencode($session_id));
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_USERPWD        => STRIPE_SECRET_KEY . ':',
    CURLOPT_SSL_VERIFYPEER => true,
    CURLOPT_SSL_VERIFYHOST => 2,
    CURLOPT_TIMEOUT        => 15,
]);
$response  = curl_exec($ch);
$curl_err  = curl_error($ch);
curl_close($ch);

$data = json_decode($response ?: '{}', true) ?? [];

// Last-resort inst_id fallback from Stripe metadata (if GET and session both failed)
if ($inst_id <= 0 && !empty($data['metadata']['installment_id'])) {
    $inst_id = intval($data['metadata']['installment_id']);
}

// Still no inst_id — can't proceed
if ($inst_id <= 0) {
    $_SESSION['stripe_flash'] = ['type' => 'danger', 'msg' => 'Payment reference lost. Please contact support.'];
    header('Location: student_invoice.php'); exit;
}

// Clean up the reverse-map session key
unset($_SESSION['stripe_inst_' . $session_id]);

$stripe_payment_status = $data['payment_status']         ?? 'unknown';
$stripe_payment_intent = $data['payment_intent']         ?? '';
$stripe_response_esc   = mysqli_real_escape_string($connection, $response);
$esc_session           = mysqli_real_escape_string($connection, $session_id);
$esc_pi                = mysqli_real_escape_string($connection, $stripe_payment_intent);
$esc_pstatus           = mysqli_real_escape_string($connection, $stripe_payment_status);

if ($stripe_payment_status === 'paid') {
    $tx_status   = 'success';
    $today_date  = date('Y-m-d');

    // Ensure offline-payment + pdf columns exist
    $needed_cols = [
        'payment_method' => "VARCHAR(30)  DEFAULT NULL",
        'payment_date'   => "DATE         DEFAULT NULL",
        'receiver_name'  => "VARCHAR(150) DEFAULT NULL",
        'payment_notes'  => "TEXT         DEFAULT NULL",
        'proof_image'    => "VARCHAR(255) DEFAULT NULL",
        'pdf_path'       => "VARCHAR(255) DEFAULT NULL",
    ];
    foreach ($needed_cols as $col => $def) {
        $cc = mysqli_query($connection, "SHOW COLUMNS FROM `enrolment_invoice_installments` LIKE '$col'");
        if ($cc && mysqli_num_rows($cc) === 0) {
            mysqli_query($connection, "ALTER TABLE `enrolment_invoice_installments` ADD COLUMN `$col` $def");
        }
    }

    // Mark installment paid; record method + date
    mysqli_query($connection,
        "UPDATE enrolment_invoice_installments
         SET status='paid', payment_method='stripe', payment_date='$today_date'
         WHERE id=$inst_id"
    );

    // Fetch invoice_id for this installment
    $inv_res = mysqli_query($connection, "SELECT invoice_id FROM enrolment_invoice_installments WHERE id=$inst_id LIMIT 1");
    $inv_row = $inv_res ? mysqli_fetch_assoc($inv_res) : null;
    $inv_id  = $inv_row ? intval($inv_row['invoice_id']) : 0;

    // If all installments for this invoice are paid, mark invoice paid too
    if ($inv_id > 0) {
        $chk = mysqli_query($connection,
            "SELECT COUNT(*) AS total, SUM(status='paid') AS paid_count
             FROM enrolment_invoice_installments WHERE invoice_id=$inv_id"
        );
        $counts = mysqli_fetch_assoc($chk);
        if ($counts && $counts['total'] > 0 && $counts['total'] == $counts['paid_count']) {
            mysqli_query($connection, "UPDATE enrolment_invoices SET status='paid' WHERE id=$inv_id");
        }
    }

    // ── Generate PDF, store file, send email ──────────────────────────────────
    $pdf_sent = false;
    try {
        require_once __DIR__ . '/includes/invoice_pdf_helper.php';
        require_once __DIR__ . '/includes/mail_function.php';

        $pdfResult = generate_installment_pdf_file($inst_id, $connection);

        if ($pdfResult['success']) {
            // Store path in DB
            $rel_esc = mysqli_real_escape_string($connection, $pdfResult['rel_path']);
            mysqli_query($connection,
                "UPDATE enrolment_invoice_installments SET pdf_path='$rel_esc' WHERE id=$inst_id"
            );

            // Send confirmation email with PDF attachment
            $student_email = trim($pdfResult['email'] ?? '');
            if ($student_email && filter_var($student_email, FILTER_VALIDATE_EMAIL)) {
                $student_name = $pdfResult['student']    ?: 'Student';
                $inv_number   = $pdfResult['inv_number'] ?: '';
                $paid_total   = '$' . number_format($pdfResult['total'], 2);
                $course_lbl   = $pdfResult['course']     ?: '—';
                $pay_date_fmt = date('d M Y');
                $year         = date('Y');

                // Receipt number = this installment's unique ID (e.g. NCA0002T1)
                $rcpt_row       = mysqli_fetch_assoc(mysqli_query($connection,
                    "SELECT invoice_unique_id FROM enrolment_invoice_installments WHERE id=$inst_id LIMIT 1"
                ));
                $receipt_number = ($rcpt_row['invoice_unique_id'] ?? '') ?: $inv_number;

                $email_subject = "Payment Confirmation – Receipt No: $receipt_number";
                $email_body = '<!DOCTYPE html><html><head><meta charset="utf-8">
<style>
body{margin:0;padding:0;background:#f2f5fa;font-family:Arial,sans-serif;color:#1e2d45}
.wrap{max-width:600px;margin:30px auto;background:#fff;border-radius:10px;overflow:hidden;box-shadow:0 4px 24px rgba(26,43,74,.10)}
.hdr{background:linear-gradient(135deg,#1a2b4a 0%,#0d3d54 55%,#005f56 100%);padding:28px 36px}
.hdr-name{font-size:20px;font-weight:700;color:#fff}
.hdr-sub{font-size:12px;color:rgba(255,255,255,.55);margin-top:4px}
.body{padding:32px 36px}
.confirm-badge{display:inline-block;background:#d1fae5;color:#065f46;font-size:12px;font-weight:700;padding:5px 14px;border-radius:20px;margin-bottom:18px}
.greeting{font-size:16px;font-weight:600;color:#1a2b4a;margin-bottom:8px}
.intro{font-size:13.5px;color:#374662;line-height:1.6;margin-bottom:22px}
.detail-table{width:100%;border-collapse:collapse;margin-bottom:22px}
.detail-table td{padding:11px 14px;font-size:13px;border-bottom:1px solid #e8ecf4}
.detail-table tr:last-child td{border-bottom:none}
.detail-table .lbl{color:#6b7a95;width:42%}
.detail-table .val{font-weight:600;color:#1e2d45}
.amount{color:#059669;font-size:16px;font-weight:700}
.callout{background:#e6f4f3;border-left:4px solid #00857a;border-radius:4px;padding:13px 16px;font-size:12.5px;color:#1a5c58;margin-bottom:24px;line-height:1.6}
.stripe-note{background:#f5f3ff;border-left:4px solid #635bff;border-radius:4px;padding:10px 14px;font-size:12px;color:#4338ca;margin-bottom:18px}
.footer-strip{background:#f8fafc;border-top:1px solid #dde3ed;padding:18px 36px;font-size:11px;color:#9ba3b8;text-align:center;line-height:1.7}
</style></head><body>
<div class="wrap">
  <div class="hdr">
    <div class="hdr-name">National College Australia</div>
    <div class="hdr-sub">RTO ID: 91000 &nbsp;&middot;&nbsp; ABN: 78 097 149 598</div>
  </div>
  <div class="body">
    <div class="confirm-badge">&#10003; Payment Confirmed</div>
    <div class="greeting">Dear ' . htmlspecialchars($student_name) . ',</div>
    <p class="intro">Thank you for your payment via Stripe. Your receipt is attached to this email as a PDF. Please keep a copy for your records.</p>
    <div class="stripe-note">&#128274;&nbsp; Secured payment processed via <strong>Stripe</strong> &mdash; your card details are never stored by NCA.</div>
    <table class="detail-table">
      <tr><td class="lbl">Receipt Number</td><td class="val">' . htmlspecialchars($receipt_number) . '</td></tr>
      <tr><td class="lbl">Course</td><td class="val">' . htmlspecialchars($course_lbl) . '</td></tr>
      <tr><td class="lbl">Amount Paid (inc. Tax)</td><td class="val"><span class="amount">' . $paid_total . ' AUD</span></td></tr>
      <tr><td class="lbl">Payment Method</td><td class="val">Stripe (Online Card Payment)</td></tr>
      <tr><td class="lbl">Payment Date</td><td class="val">' . $pay_date_fmt . '</td></tr>
    </table>
    <div class="callout">
      &#128196;&nbsp; Your receipt (<strong>' . htmlspecialchars($receipt_number) . '.pdf</strong>) is attached. If you have any questions, contact <a href="mailto:accounts@nationalcollege.edu.au" style="color:#00857a">accounts@nationalcollege.edu.au</a> or call <strong>08 7119 6196</strong>.
    </div>
    <p style="margin:20px 0;text-align:center;"><a href="' . APP_URL . '/student_login.php" style="display:inline-block;background:#405189;color:#ffffff;padding:12px 28px;border-radius:6px;text-decoration:none;font-weight:600;font-size:14px;">Login to Student Portal</a></p>
  </div>
  <div class="footer-strip">
    &copy; ' . $year . ' National College Australia &nbsp;&middot;&nbsp; RTO: 91000 &nbsp;&middot;&nbsp; ABN: 78 097 149 598<br>
    Level 1/118 King William Street, Adelaide SA 5000
  </div>
</div>
</body></html>';

                $attach_name = preg_replace('/[^A-Za-z0-9\-]/', '', $receipt_number) . '.pdf';
                send_mail_with_attachment(
                    $student_email,
                    $email_subject,
                    $email_body,
                    $pdfResult['file_path'],
                    $attach_name,
                    ['email_category' => 'stripe_payment_confirmation']
                );
                $pdf_sent = true;
            }
        }
    } catch (\Throwable $e) {
        // PDF/email failure must not block the success redirect
        error_log('Stripe PDF/email error for inst ' . $inst_id . ': ' . $e->getMessage());
    }

    $flash_msg = 'Payment successful! Your installment has been marked as paid.';
    if ($pdf_sent) $flash_msg .= ' A confirmation email with your invoice PDF has been sent.';
    $_SESSION['stripe_flash'] = ['type' => 'success', 'msg' => $flash_msg];
} else {
    $tx_status = 'failed';
    $detail = $curl_err ? " (Connection error: $curl_err)" : " (Status: $stripe_payment_status)";
    $_SESSION['stripe_flash'] = ['type' => 'warning', 'msg' => 'Payment could not be verified.' . $detail . ' Please contact support if your payment was deducted.'];
}

// Update transaction log
mysqli_query($connection,
    "UPDATE online_payment_transactions
     SET status='$tx_status',
         payment_status='$esc_pstatus',
         stripe_payment_intent='$esc_pi',
         stripe_response='$stripe_response_esc',
         completed_at=NOW()
     WHERE stripe_session_id='$esc_session'
     ORDER BY id DESC LIMIT 1"
);

header("Location: installment_view.php?id=$inst_id");
exit;
