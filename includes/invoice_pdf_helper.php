<?php
/**
 * generate_installment_pdf_file()
 * Generates a TCPDF invoice for the given installment and saves it to
 * uploads/invoices/. Returns ['success'=>bool, 'file_path'=>..., 'rel_path'=>...].
 *
 * generate_invoice_pdf_file()
 * Generates a TCPDF invoice listing every installment of the given invoice
 * (same layout as the receipt) and saves it to uploads/invoices/.
 */

// ── Shared drawing helpers (receipt + invoice use the same layout) ────────────

function nca_pdf_new(string $title)
{
    require_once __DIR__ . '/../vendor/tecnickcom/tcpdf/tcpdf.php';

    // ── Suppress default TCPDF header/footer ─────────────────────────────────
    if (!class_exists('NCA_PDF')) {
        class NCA_PDF extends TCPDF {
            public function Header() {}
            public function Footer() {}
        }
    }

    $pdf = new NCA_PDF('P', 'mm', 'A4', true, 'UTF-8', false);
    $pdf->SetCreator('National College Australia');
    $pdf->SetAuthor('NCA Admin');
    $pdf->SetTitle($title);
    $pdf->SetMargins(15, 5, 15);
    $pdf->SetAutoPageBreak(false);
    $pdf->AddPage();
    return $pdf;
}

function nca_pdf_hsc($v)
{
    return htmlspecialchars_decode(htmlspecialchars((string)($v ?? ''), ENT_QUOTES));
}

/**
 * Header bands: logo, number block (right), company info, BILL TO and COURSE.
 * $h keys: label, number, date_text, bill_name, student_id, email, course
 */
function nca_pdf_draw_header($pdf, array $h)
{
    // White top zone for logo
    $pdf->SetFillColor(255, 255, 255);
    $pdf->Rect(0, 0, 210, 38, 'F');

    // Teal separator line
    $pdf->SetFillColor(0, 133, 122);
    $pdf->Rect(0, 37.5, 210, 1.5, 'F');

    // Dark navy lower band (company info + bill-to)
    $pdf->SetFillColor(26, 43, 74);
    $pdf->Rect(0, 39, 210, 35, 'F');

    // Teal left accent bar (full height)
    $pdf->SetFillColor(0, 133, 122);
    $pdf->Rect(0, 0, 3, 74, 'F');

    // Logo — use flat JPEG (no alpha) to avoid GD/Imagick requirement
    $logo_path = __DIR__ . '/../assets/images/logo-dark-flat.jpg';
    if (!file_exists($logo_path)) {
        $logo_path = __DIR__ . '/../assets/images/logo-dark.png'; // fallback if JPEG missing
    }
    if (file_exists($logo_path)) {
        $logo_type = str_ends_with($logo_path, '.jpg') ? 'JPEG' : 'PNG';
        try { $pdf->Image($logo_path, 7, 2, 52, 0, $logo_type); } catch (\Exception) { /* skip logo */ }
    }

    // Right side: label + number + dates (white zone)
    $pdf->SetXY(115, 7);
    $pdf->SetFont('helvetica', '', 7);
    $pdf->SetTextColor(100, 120, 150);
    $pdf->Cell(80, 4.5, $h['label'], 0, 1, 'R');

    $pdf->SetXY(115, 12);
    $pdf->SetFont('helvetica', 'B', 15);
    $pdf->SetTextColor(0, 133, 122);
    $pdf->Cell(80, 9, nca_pdf_hsc($h['number']), 0, 1, 'R');

    if (!empty($h['date_text'])) {
        $pdf->SetXY(115, 23);
        $pdf->SetFont('helvetica', '', 7.5);
        $pdf->SetTextColor(70, 90, 120);
        $pdf->MultiCell(80, 4.2, $h['date_text'], 0, 'R');
    }

    // Dark zone: company name + contact
    $pdf->SetXY(8, 41);
    $pdf->SetFont('helvetica', 'B', 11.5);
    $pdf->SetTextColor(255, 255, 255);
    $pdf->Cell(100, 5.5, 'National College Australia', 0, 1, 'L');

    $pdf->SetXY(8, 47.5);
    $pdf->SetFont('helvetica', '', 7);
    $pdf->SetTextColor(155, 180, 215);
    $pdf->MultiCell(100, 3.6,
        "RTO ID: 91000  |  ABN: 78 097 149 598\n" .
        "Level 1/118 King William St, Adelaide SA 5000\n" .
        "08 7119 6196  |  info@nca.edu.au",
        0, 'L');

    // Dark zone: BILL TO
    $student_id = trim($h['student_id'] ?? '');
    $email      = trim($h['email'] ?? '');
    if ($student_id === '' && $email === '' && !empty($h['bill_sub'])) {
        $parts = preg_split('/(?:\s*(?:\xC2\xB7|\|)\s*)/u', $h['bill_sub'], 2);
        if (count($parts) === 2) {
            $student_id = trim($parts[0]);
            $email      = trim($parts[1]);
        } elseif (str_contains($h['bill_sub'], '@')) {
            $email      = trim($h['bill_sub']);
        } else {
            $student_id = trim($h['bill_sub']);
        }
    }

    $bY = 41;
    $pdf->SetXY(115, $bY);
    $pdf->SetFont('helvetica', '', 6.5);
    $pdf->SetTextColor(120, 150, 190);
    $pdf->Cell(80, 3.2, 'BILL TO', 0, 1, 'R');
    $bY += 3.5;

    $student_name = trim($h['bill_name'] ?? '');
    if ($student_name === '') $student_name = '—';
    $name_sz = (mb_strlen($student_name, 'UTF-8') > 30) ? 8 : 9;
    $pdf->SetXY(115, $bY);
    $pdf->SetFont('helvetica', 'B', $name_sz);
    $pdf->SetTextColor(240, 245, 255);
    $pdf->Cell(80, 4.5, nca_pdf_hsc($student_name), 0, 1, 'R');
    $bY += 4.5;

    if ($student_id !== '') {
        $id_str = 'Student ID: ' . mb_strtoupper($student_id, 'UTF-8');
        $id_sz  = (mb_strlen($id_str, 'UTF-8') > 32) ? 6.5 : 7;
        $pdf->SetXY(115, $bY);
        $pdf->SetFont('helvetica', '', $id_sz);
        $pdf->SetTextColor(155, 180, 215);
        $pdf->Cell(80, 3.6, nca_pdf_hsc($id_str), 0, 1, 'R');
        $bY += 3.6;
    }

    if ($email !== '') {
        $email_str = (stripos($email, 'Email:') === 0) ? $email : 'Email: ' . $email;
        $email_sz  = (mb_strlen($email_str, 'UTF-8') > 32) ? 6.2 : 7;
        $pdf->SetXY(115, $bY);
        $pdf->SetFont('helvetica', '', $email_sz);
        $pdf->SetTextColor(155, 180, 215);
        $pdf->Cell(80, 3.6, nca_pdf_hsc($email_str), 0, 1, 'R');
        $bY += 3.6;
    }

    // Dark zone: COURSE (shown on invoice, omitted on receipts)
    if (!empty($h['course'])) {
        $course_raw = trim((string) $h['course']);
        // Normalize "CODE - Name" (ensuring a space on each side of the dash)
        $course_text = preg_replace('/([A-Z0-9]{2,8})\s*[-–—]\s*(.+)/u', '$1 - $2', $course_raw);
        $full_course_line = 'COURSE  ' . $course_text;

        $pdf->SetTextColor(255, 255, 255);
        $avail_w = 194; // Available width inside dark banner (margins 8 to 202)
        $pdf->SetFont('helvetica', 'B', 8);
        $str_w = $pdf->GetStringWidth($full_course_line);
        $font_sz = 8;
        if ($str_w > $avail_w) {
            $font_sz = max(6.5, 8 * ($avail_w / $str_w));
            $pdf->SetFont('helvetica', 'B', $font_sz);
        }

        $pdf->SetXY(8, 62);
        $pdf->MultiCell($avail_w, 4.5, nca_pdf_hsc($full_course_line), 0, 'L');
    }
}

/**
 * $invoice_number given (instalment receipt): BSB and Account on separate lines,
 * plus an "Invoice Number" line above the reference.
 */
function nca_pdf_draw_payment_instructions($pdf, string $reference, ?string $invoice_number = null)
{
    if ($invoice_number !== null) {
        $bank_lines =
            "Bank: Commonwealth Bank\n" .
            "BSB: 085-000\n" .
            "Account: 12 345 678\n" .
            "Account Name: National College Australia\n" .
            "Invoice Number: " . nca_pdf_hsc($invoice_number !== '' ? $invoice_number : '—') . "\n" .
            "Reference: " . nca_pdf_hsc($reference);
        $boxH = 50;
    } else {
        $bank_lines =
            "Bank: Commonwealth Bank\n" .
            "BSB: 085-000  \xC2\xB7  Account: 12 345 678\n" .
            "Account Name: National College Australia\n" .
            "Reference: " . nca_pdf_hsc($reference);
        $boxH = 44;
    }

    $piY = $pdf->GetY();
    $pdf->SetFillColor(230, 244, 243);
    $pdf->SetDrawColor(160, 212, 208);
    $pdf->SetLineWidth(0.4);
    $pdf->RoundedRect(15, $piY, 180, $boxH, 3, '1111', 'DF');

    $pdf->SetXY(21, $piY + 6);
    $pdf->SetFont('helvetica', 'B', 8);
    $pdf->SetTextColor(0, 95, 86);
    $pdf->Cell(0, 5, 'Payment Instructions', 0, 1, 'L');

    $pdf->SetXY(21, $piY + 13);
    $pdf->SetFont('helvetica', 'B', 7.5);
    $pdf->SetTextColor(25, 60, 58);
    $pdf->Cell(85, 4, 'Bank Transfer (EFT)', 0, 1, 'L');
    $pdf->SetXY(21, $piY + 17);
    $pdf->SetFont('helvetica', '', 7.5);
    $pdf->SetTextColor(30, 50, 60);
    $pdf->MultiCell(84, 4.2, $bank_lines, 0, 'L');

    $pdf->SetXY(110, $piY + 13);
    $pdf->SetFont('helvetica', 'B', 7.5);
    $pdf->SetTextColor(25, 60, 58);
    $pdf->Cell(80, 4, 'Other Payment Methods', 0, 1, 'L');
    $pdf->SetXY(110, $piY + 17);
    $pdf->SetFont('helvetica', '', 7.5);
    $pdf->SetTextColor(30, 50, 60);
    $pdf->MultiCell(80, 4.2,
        "Credit/Debit Card: via student portal\n" .
        "ncalearnerhub.com\n\n" .
        "Enquiries: accounts@nca.edu.au\n" .
        "Phone: 08 7119 6196",
        0, 'L');
}

function nca_pdf_draw_footer($pdf, string $bottom_line)
{
    $fY = 256;
    $pdf->SetFillColor(248, 250, 252);
    $pdf->Rect(0, $fY, 210, 32, 'F');
    $pdf->SetDrawColor(229, 231, 235);
    $pdf->SetLineWidth(0.3);
    $pdf->Line(0, $fY, 210, $fY);

    $fcols = [
        ['Terms & Conditions', "Payment due within 30 days of issue.\nLate payments may incur a \$50 admin fee.\nRefund policy: NCA Refund Policy v1.0."],
        ['Privacy',            "Personal info collected under the\nPrivacy Act 1988 (Cth) & NCA Privacy Policy.\nContact info@nca.edu.au for queries."],
        ['Contact Us',         "National College Australia\nLevel 1/118 King William St\nAdelaide SA 5000\n08 7119 6196  \xC2\xB7  info@nca.edu.au"],
    ];
    $fx = 15;
    foreach ($fcols as $fc) {
        $pdf->SetXY($fx, $fY + 5);
        $pdf->SetFont('helvetica', 'B', 6.5);
        $pdf->SetTextColor(55, 70, 98);
        $pdf->Cell(55, 4, $fc[0], 0, 1, 'L');
        $pdf->SetXY($fx, $fY + 9.5);
        $pdf->SetFont('helvetica', '', 6);
        $pdf->SetTextColor(107, 122, 149);
        $pdf->MultiCell(55, 3.3, $fc[1], 0, 'L');
        $fx += 60;
    }

    $pdf->SetFillColor(26, 43, 74);
    $pdf->Rect(0, 289, 210, 8, 'F');
    $pdf->SetXY(15, 292);
    $pdf->SetFont('helvetica', '', 5.5);
    $pdf->SetTextColor(150, 172, 208);
    $pdf->Cell(180, 3, $bottom_line, 0, 0, 'C');
}

function generate_installment_pdf_file(int $inst_id, mysqli $connection): array
{
    // ── Fetch data ────────────────────────────────────────────────────────────
    $res = mysqli_query($connection, "
        SELECT eis.*,
               ei.invoice_number, ei.student_name, ei.student_id AS stu_id,
               ei.email_address, ei.enrolment_id,
               c.course_sname, c.course_name,
               (SELECT COALESCE(SUM(amount + gst_amount),0)
                FROM enrolment_invoice_installments
                WHERE invoice_id = eis.invoice_id) AS total_course_fee,
               (SELECT COALESCE(SUM(amount + gst_amount),0)
                FROM enrolment_invoice_installments
                WHERE invoice_id = eis.invoice_id AND status = 'paid') AS total_paid_amount,
               (SELECT COUNT(*)
                FROM enrolment_invoice_installments
                WHERE invoice_id = eis.invoice_id AND id <= eis.id) AS inst_no
        FROM enrolment_invoice_installments eis
        LEFT JOIN enrolment_invoices ei ON ei.id = eis.invoice_id
        LEFT JOIN courses            c  ON c.course_id = eis.course_id
        WHERE eis.id = $inst_id LIMIT 1
    ");
    if (!$res || mysqli_num_rows($res) === 0) {
        return ['success' => false, 'error' => 'Installment not found.'];
    }
    $d = mysqli_fetch_assoc($res);

    // Receipt number = this installment's unique ID (e.g. NCA0002T1)
    $receipt_no = ($d['invoice_unique_id'] ?? '') ?: '—';
    $pdf = nca_pdf_new('Receipt ' . $receipt_no);

    // ── Helper ────────────────────────────────────────────────────────────────
    $hsc = 'nca_pdf_hsc';

    // ── Derived values ────────────────────────────────────────────────────────
    $amount           = floatval($d['amount']);
    $gst              = floatval($d['gst_amount']);
    $total            = $amount + $gst;
    $is_paid          = ($d['status'] === 'paid');
    $total_course_fee = floatval($d['total_course_fee']);
    $total_paid       = floatval($d['total_paid_amount']);
    $pending_amount   = max(0.0, $total_course_fee - $total_paid);
    $amount_due       = $pending_amount;
    $fully_paid       = $amount_due < 0.01;
    require_once __DIR__ . '/course_label_helper.php';
    $course_lbl = nca_course_label($d['course_sname'] ?? '', $d['course_name'] ?? '');

    // Payment details breakdown
    $current_paid   = $is_paid ? $total : 0.0;
    $previous_paid  = max(0.0, $total_paid - $current_paid);
    $inst_no        = intval($d['inst_no'] ?? 1);
    $method_labels  = [
        'stripe'        => 'Card (Online)',
        'card'          => 'Card',
        'eftpos'        => 'Card (EFTPOS)',
        'bank_transfer' => 'Bank Transfer',
        'cash'          => 'Cash',
        'cheque'        => 'Cheque',
        'money_order'   => 'Money Order',
        'other'         => 'Other',
    ];
    $method_raw     = strtolower(trim($d['payment_method'] ?? ''));
    $method_lbl     = $method_raw === '' ? '—' : ($method_labels[$method_raw] ?? ucwords(str_replace('_', ' ', $method_raw)));
    $ordinals       = ['First', 'Second', 'Third', 'Fourth', 'Fifth', 'Sixth', 'Seventh', 'Eighth', 'Ninth', 'Tenth'];
    $ordinal        = $ordinals[$inst_no - 1] ?? ($inst_no . 'th');
    if (!$is_paid) {
        $status_lbl = 'Pending';
    } elseif ($fully_paid) {
        $status_lbl = 'Full Amount Paid';
    } else {
        $status_lbl = $ordinal . ' Instalment Paid (Instalment No. ' . $inst_no . ')';
    }
    $description = $course_lbl ?: (($d['invoice_type'] ?? '') ?: 'Course Fees');



    // ─────────────────────────────────────────────────────────────────────────
    //  HEADER
    // ─────────────────────────────────────────────────────────────────────────
    $dateText = '';
    if (!empty($d['issue_date'])) $dateText .= 'Issue Date: ' . date('d M Y', strtotime($d['issue_date'])) . "\n";
    if (!empty($d['due_date']))   $dateText .= 'Due Date:   ' . date('d M Y', strtotime($d['due_date']));

    nca_pdf_draw_header($pdf, [
        'label'      => "TAX INVOICE  \xC2\xB7  RECEIPT NO",
        'number'     => $receipt_no,
        'date_text'  => $dateText,
        'bill_name'  => $d['student_name'] ?? '',
        'student_id' => $d['stu_id'] ?? '',
        'email'      => $d['email_address'] ?? '',
        'course'     => '',
    ]);

    // ─────────────────────────────────────────────────────────────────────────
    //  PAID watermark (drawn first so the details print on top of it)
    // ─────────────────────────────────────────────────────────────────────────
    if ($is_paid) {
        $pdf->SetFont('helvetica', 'B', 55);
        $pdf->SetTextColor(210, 245, 240);
        $pdf->StartTransform();
        $pdf->Rotate(32, 105, 148);
        $pdf->Text(52, 148, 'PAID');
        $pdf->StopTransform();
    }

    // ─────────────────────────────────────────────────────────────────────────
    //  PAYMENT DETAILS TABLE
    // ─────────────────────────────────────────────────────────────────────────
    $tY  = 84;
    $cW1 = 70;  // Label
    $cW2 = 110; // Value
    $rH  = 7;

    $pdf->SetDrawColor(180, 185, 200);
    $pdf->SetLineWidth(0.3);

    // Header row
    $pdf->SetFillColor(245, 247, 250);
    $pdf->SetFont('helvetica', 'B', 9);
    $pdf->SetTextColor(55, 70, 98);
    $pdf->SetXY(15, $tY);
    $pdf->Cell($cW1 + $cW2, 8, '  Payment Details', 1, 1, 'L', true);

    $pay_date_lbl = (!empty($d['payment_date']) && $is_paid) ? date('d M Y', strtotime($d['payment_date'])) : '—';
    $rows = [
        ['Description',                  $description],
        ['Course fees (including tax)',  '$' . number_format($total_course_fee, 2)],
        ['Previous payment received',    '$' . number_format($previous_paid, 2)],
        ['Current payment received',     '$' . number_format($current_paid, 2)],
        ['Total amount paid to date',    '$' . number_format($total_paid, 2)],
        ['Remaining balance',            '$' . number_format($pending_amount, 2)],
        ['Payment method',               $is_paid ? $method_lbl : '—'],
        ['Payment date',                 $pay_date_lbl],
        ['Payment status',               $status_lbl],
    ];
    foreach ($rows as $i => $r) {
        $is_status = ($i === count($rows) - 1);
        $pdf->SetFont('helvetica', '', 8.5);
        $h = max($rH, $pdf->getStringHeight($cW2 - 4, $hsc($r[1])) + 2);
        $y = $pdf->GetY();

        $pdf->SetXY(15, $y);
        $pdf->SetFont('helvetica', 'B', 8.5);
        $pdf->SetTextColor(55, 70, 98);
        $pdf->MultiCell($cW1, $h, '  ' . $r[0], 1, 'L', false, 0, '', '', true, 0, false, true, $h, 'M');

        $pdf->SetFont('helvetica', $is_status ? 'B' : '', 8.5);
        if ($is_status) {
            $is_paid ? $pdf->SetTextColor(0, 133, 122) : $pdf->SetTextColor(180, 83, 9);
        } else {
            $pdf->SetTextColor(30, 45, 69);
        }
        $pdf->MultiCell($cW2, $h, $hsc($r[1]), 1, 'L', false, 1, '', '', true, 0, false, true, $h, 'M');
    }

    if ($is_paid) {
        $pdf->SetY($pdf->GetY() + 4);
        $pdf->SetX(15);
        $pdf->SetFont('helvetica', 'B', 9);
        $pdf->SetTextColor(0, 133, 122);
        $pdf->Cell(180, 5, 'Thank you for your payment.', 0, 1, 'L');
        $pdf->SetY($pdf->GetY() + 3);

        if (!empty($d['additional_note'])) {
            $noteText  = $hsc($d['additional_note']);
            $pdf->SetFont('helvetica', '', 7.5);
            $textH     = $pdf->getStringHeight(172, $noteText);
            $boxH      = $textH + 10; // label row (4) + padding top/bottom (3+3)
            $noteY     = $pdf->GetY();

            $pdf->SetFillColor(248, 249, 250);
            $pdf->SetDrawColor(180, 185, 200);
            $pdf->SetLineWidth(0.3);
            $pdf->RoundedRect(15, $noteY, 180, $boxH, 2, '1111', 'DF');

            $pdf->SetXY(19, $noteY + 3);
            $pdf->SetFont('helvetica', 'B', 7);
            $pdf->SetTextColor(90, 100, 120);
            $pdf->Cell(0, 4, 'Note:', 0, 1, 'L');

            $pdf->SetXY(19, $pdf->GetY());
            $pdf->SetFont('helvetica', '', 7.5);
            $pdf->SetTextColor(60, 70, 90);
            $pdf->MultiCell(172, 4.5, $noteText, 0, 'L');

            $pdf->SetY($noteY + $boxH + 3);
        }
    } else {
        $pdf->SetY($pdf->GetY() + 8);
    }

    // ─────────────────────────────────────────────────────────────────────────
    //  PAYMENT INSTRUCTIONS BOX
    // ─────────────────────────────────────────────────────────────────────────
    nca_pdf_draw_payment_instructions($pdf, $receipt_no, (string) ($d['invoice_number'] ?? ''));

    // ─────────────────────────────────────────────────────────────────────────
    //  FOOTER
    // ─────────────────────────────────────────────────────────────────────────
    nca_pdf_draw_footer($pdf,
        "This is a computer-generated tax invoice. No signature required.  \xC2\xB7  National College Australia  \xC2\xB7  RTO ID 91000  \xC2\xB7  ABN 78 097 149 598");

    // ── Save to file ──────────────────────────────────────────────────────────
    $upload_dir = __DIR__ . '/../uploads/invoices/';
    if (!is_dir($upload_dir)) {
        @mkdir($upload_dir, 0755, true);
    }

    $safe_rcpt = preg_replace('/[^A-Za-z0-9\-]/', '', ($d['invoice_unique_id'] ?? '') ?: (string) $inst_id);
    $filename  = 'NCA-Receipt-' . $safe_rcpt . '-inst' . $inst_id . '.pdf';
    $file_path = $upload_dir . $filename;
    $rel_path  = 'uploads/invoices/' . $filename;

    $pdf->Output($file_path, 'F');

    return [
        'success'    => true,
        'file_path'  => $file_path,
        'rel_path'   => $rel_path,
        'filename'   => $filename,
        'student'    => $d['student_name'] ?? '',
        'email'      => $d['email_address'] ?? '',
        'inv_number' => $d['invoice_number'] ?? '',
        'receipt_no' => $d['invoice_unique_id'] ?? '',
        'total'      => $total,
        'method'     => $d['payment_method'] ?? '',
        'pay_date'   => $d['payment_date'] ?? '',
        'course'     => $course_lbl,
    ];
}

function generate_invoice_pdf_file(int $invoice_id, mysqli $connection): array
{
    // ── Fetch data ────────────────────────────────────────────────────────────
    $inv = mysqli_fetch_assoc(mysqli_query($connection,
        "SELECT * FROM enrolment_invoices WHERE id = $invoice_id LIMIT 1"
    ));
    if (!$inv) {
        return ['success' => false, 'error' => 'Invoice not found.'];
    }

    $inst_res = mysqli_query($connection,
        "SELECT eis.*, c.course_sname, c.course_name
         FROM enrolment_invoice_installments eis
         LEFT JOIN courses c ON c.course_id = eis.course_id
         WHERE eis.invoice_id = $invoice_id
         ORDER BY eis.id ASC"
    );
    $installments = [];
    while ($inst_res && ($r = mysqli_fetch_assoc($inst_res))) $installments[] = $r;
    if (!$installments) {
        return ['success' => false, 'error' => 'Invoice has no installments.'];
    }

    require_once __DIR__ . '/course_label_helper.php';
    $hsc = 'nca_pdf_hsc';

    // ── Derived values ────────────────────────────────────────────────────────
    $inv_number   = $inv['invoice_number'] ?: '—';
    $total_amount = 0.0;
    $total_gst    = 0.0;
    $total_paid   = 0.0;
    $courses      = [];
    $banner_courses = [];
    foreach ($installments as $i => $r) {
        $line_total = floatval($r['amount']) + floatval($r['gst_amount']);
        $total_amount += floatval($r['amount']);
        $total_gst    += floatval($r['gst_amount']);
        if ($r['status'] === 'paid') $total_paid += $line_total;

        $c_code  = trim((string)($r['course_name'] ?? ''));
        $c_title = trim((string)($r['course_sname'] ?? ''));
        if ($c_code !== '' && $c_title !== '') {
            $b_lbl = $c_code . ' - ' . $c_title;
        } elseif ($c_code !== '') {
            $b_lbl = $c_code;
        } else {
            $b_lbl = $c_title;
        }
        if ($b_lbl !== '' && !in_array($b_lbl, $banner_courses, true)) {
            $banner_courses[] = $b_lbl;
        }

        $lbl = nca_course_label($c_title, $c_code);
        if ($lbl !== '' && !in_array($lbl, $courses, true)) $courses[] = $lbl;
        $installments[$i]['course_lbl'] = $lbl;
    }
    $grand_total = $total_amount + $total_gst;
    $balance_due = max(0.0, $grand_total - $total_paid);

    $issue_ts = !empty($installments[0]['issue_date']) ? strtotime($installments[0]['issue_date']) : strtotime($inv['created_at'] ?? 'now');

    // ─────────────────────────────────────────────────────────────────────────
    //  HEADER
    // ─────────────────────────────────────────────────────────────────────────
    $pdf = nca_pdf_new('Invoice ' . $inv_number);
    $header = [
        'label'      => 'INVOICE NO',
        'number'     => $inv_number,
        'date_text'  => 'Issue Date: ' . date('d M Y', $issue_ts) . "\n" .
                        'Instalments: ' . count($installments),
        'bill_name'  => $inv['student_name'] ?? '',
        'student_id' => $inv['student_id'] ?? '',
        'email'      => $inv['email_address'] ?? '',
        'course'     => implode(', ', $banner_courses),
    ];
    $footer_line = "This is a computer-generated invoice. No signature required.  \xC2\xB7  National College Australia  \xC2\xB7  RTO ID 91000  \xC2\xB7  ABN 78 097 149 598";
    nca_pdf_draw_header($pdf, $header);

    // ─────────────────────────────────────────────────────────────────────────
    //  INSTALMENT SCHEDULE TABLE
    // ─────────────────────────────────────────────────────────────────────────
    // # | Description | Amount | Tax | Total | Due Date  (= 180mm)
    $cols  = [[8, '#', 'C'], [88, 'Description', 'L'], [22, 'Amount', 'R'], [18, 'Tax', 'R'], [22, 'Total', 'R'], [22, 'Due Date', 'C']];
    $rH    = 7;
    $limit = 250; // keep clear of the footer band

    $draw_table_head = function () use ($pdf, $cols, $rH) {
        $pdf->SetDrawColor(180, 185, 200);
        $pdf->SetLineWidth(0.3);
        $pdf->SetFillColor(245, 247, 250);
        $pdf->SetFont('helvetica', 'B', 9);
        $pdf->SetTextColor(55, 70, 98);
        $pdf->SetX(15);
        $pdf->Cell(180, 8, '  Instalment Schedule', 1, 1, 'L', true);
        $pdf->SetFont('helvetica', 'B', 7.5);
        $pdf->SetX(15);
        foreach ($cols as $c) {
            $pdf->Cell($c[0], $rH, $c[1], 1, 0, $c[2], true);
        }
        $pdf->Ln();
    };
    $new_page = function () use ($pdf, $header, $footer_line) {
        nca_pdf_draw_footer($pdf, $footer_line);
        $pdf->AddPage();
        nca_pdf_draw_header($pdf, $header);
        $pdf->SetY(84);
    };

    $pdf->SetY(84);
    $draw_table_head();

    // ── TOTAL COURSE FEE ROW (Reference display row at top of schedule) ──────
    $tcfY = $pdf->GetY();
    $tcfH = 10.5;
    $pdf->SetDrawColor(180, 185, 200);
    $pdf->SetLineWidth(0.3);
    $pdf->SetFillColor(230, 245, 244); // Light teal background
    $pdf->Rect(15, $tcfY, 180, $tcfH, 'DF');

    // Left: Title + Note
    $pdf->SetXY(18, $tcfY + 1.6);
    $pdf->SetFont('helvetica', 'B', 9.5);
    $pdf->SetTextColor(26, 43, 74); // Dark navy
    $pdf->Cell(115, 4.2, 'TOTAL COURSE FEE', 0, 1, 'L');

    $pdf->SetXY(18, $tcfY + 5.8);
    $pdf->SetFont('helvetica', '', 6.8);
    $pdf->SetTextColor(110, 120, 135); // Small grey text
    $pdf->Cell(115, 3.5, 'Reference amount only - not an additional charge', 0, 1, 'L');

    // Right: Large bold teal amount (sum of installments excluding tax)
    $pdf->SetXY(130, $tcfY + 2.2);
    $pdf->SetFont('helvetica', 'B', 12);
    $pdf->SetTextColor(0, 133, 122); // Teal, same as invoice number
    $pdf->Cell(61, 6, '$' . number_format($total_amount, 2), 0, 0, 'R');

    $pdf->SetY($tcfY + $tcfH);

    foreach ($installments as $i => $r) {
        $amount   = floatval($r['amount']);
        $gst      = floatval($r['gst_amount']);
        $pay_type = trim((string) ($r['payment_type'] ?? ''));
        if ($pay_type === '') {
            $pay_type = ($i === 0) ? 'Initial Payment' : ('Instalment: ' . $i);
        }
        $desc     = $pay_type;
        $type     = trim(($r['invoice_type'] ?? '') . (!empty($r['funding_type']) ? ' / ' . $r['funding_type'] : ''));
        if ($type !== '') $desc .= "\n" . $type;
        $due      = !empty($r['due_date']) ? date('d M Y', strtotime($r['due_date'])) : '—';

        $pdf->SetFont('helvetica', '', 8);
        $h = max($rH, $pdf->getStringHeight($cols[1][0] - 2, $hsc($desc)) + 2);
        if ($pdf->GetY() + $h > $limit) {
            $new_page();
            $draw_table_head();
        }

        $cells = [
            (string) ($i + 1),
            $hsc($desc),
            '$' . number_format($amount, 2),
            '$' . number_format($gst, 2),
            '$' . number_format($amount + $gst, 2),
            $due,
        ];
        $pdf->SetX(15);
        $pdf->SetTextColor(30, 45, 69);
        foreach ($cells as $k => $text) {
            $last = ($k === count($cells) - 1);
            $pdf->SetFont('helvetica', $k === 4 ? 'B' : '', 8);
            $pdf->MultiCell($cols[$k][0], $h, $text, 1, $cols[$k][2], false, $last ? 1 : 0, '', '', true, 0, false, true, $h, 'M');
        }
    }

    // ── Totals ────────────────────────────────────────────────────────────────
    $summary = [
        ['Subtotal (excluding tax)',   '$' . number_format($total_amount, 2)],
        ['Tax',                        '$' . number_format($total_gst, 2)],
        ['Total fees (including tax)', '$' . number_format($grand_total, 2)],
        ['Amount paid to date',        '$' . number_format($total_paid, 2)],
        ['Balance due',                '$' . number_format($balance_due, 2) . ' AUD'],
    ];
    if ($pdf->GetY() + count($summary) * $rH > $limit) {
        $new_page();
    }
    foreach ($summary as $k => $s) {
        $is_due = ($k === count($summary) - 1);
        $pdf->SetX(15);
        $pdf->SetFillColor(245, 247, 250);
        $pdf->SetFont('helvetica', 'B', 8.5);
        $pdf->SetTextColor(55, 70, 98);
        $pdf->Cell(136, $rH, $s[0] . '  ', 1, 0, 'R', true);
        $pdf->SetFont('helvetica', 'B', 8.5);
        $is_due ? $pdf->SetTextColor(0, 133, 122) : $pdf->SetTextColor(30, 45, 69);
        $pdf->Cell(44, $rH, $s[1] . ' ', 1, 1, 'R', true);
    }

    // ── Thank you line (reusing style from generate_installment_pdf_file) ────
    $pdf->SetY($pdf->GetY() + 3);
    $pdf->SetX(15);
    $pdf->SetFont('helvetica', 'B', 9);
    $pdf->SetTextColor(0, 133, 122);
    $pdf->Cell(180, 5, 'Thank you for your payment', 0, 1, 'L');
    $pdf->SetY($pdf->GetY() + 2);

    // ─────────────────────────────────────────────────────────────────────────
    //  PAYMENT INSTRUCTIONS BOX
    // ─────────────────────────────────────────────────────────────────────────
    if ($pdf->GetY() + 44 > $limit) {
        $new_page();
    }
    nca_pdf_draw_payment_instructions($pdf, $inv_number);

    // ─────────────────────────────────────────────────────────────────────────
    //  FOOTER
    // ─────────────────────────────────────────────────────────────────────────
    nca_pdf_draw_footer($pdf, $footer_line);

    // ── Save to file ──────────────────────────────────────────────────────────
    $upload_dir = __DIR__ . '/../uploads/invoices/';
    if (!is_dir($upload_dir)) {
        @mkdir($upload_dir, 0755, true);
    }

    $safe_inv  = preg_replace('/[^A-Za-z0-9\-]/', '', $inv['invoice_number'] ?: (string) $invoice_id);
    $filename  = 'NCA-Invoice-' . $safe_inv . '.pdf';
    $file_path = $upload_dir . $filename;

    $pdf->Output($file_path, 'F');

    return [
        'success'    => true,
        'file_path'  => $file_path,
        'rel_path'   => 'uploads/invoices/' . $filename,
        'filename'   => $filename,
        'inv_number' => $inv['invoice_number'] ?? '',
        'total'      => $grand_total,
    ];
}
