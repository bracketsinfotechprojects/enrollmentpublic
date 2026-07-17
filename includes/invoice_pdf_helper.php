<?php
/**
 * generate_installment_pdf_file()
 * Generates a TCPDF invoice for the given installment and saves it to
 * uploads/invoices/. Returns ['success'=>bool, 'file_path'=>..., 'rel_path'=>...].
 */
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
                WHERE invoice_id = eis.invoice_id AND status = 'paid') AS total_paid_amount
        FROM enrolment_invoice_installments eis
        LEFT JOIN enrolment_invoices ei ON ei.id = eis.invoice_id
        LEFT JOIN courses            c  ON c.course_id = eis.course_id
        WHERE eis.id = $inst_id LIMIT 1
    ");
    if (!$res || mysqli_num_rows($res) === 0) {
        return ['success' => false, 'error' => 'Installment not found.'];
    }
    $d = mysqli_fetch_assoc($res);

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
    $pdf->SetTitle('Invoice ' . ($d['invoice_number'] ?? ''));
    $pdf->SetMargins(15, 5, 15);
    $pdf->SetAutoPageBreak(false);
    $pdf->AddPage();

    // ── Helper ────────────────────────────────────────────────────────────────
    $hsc = function($v) { return htmlspecialchars_decode(htmlspecialchars((string)($v ?? ''), ENT_QUOTES)); };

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
    $course_lbl = trim(($d['course_sname'] ?? '') . ($d['course_name'] ? ($d['course_sname'] ? ' - ' : '') . $d['course_name'] : ''));



    // ─────────────────────────────────────────────────────────────────────────
    //  HEADER
    // ─────────────────────────────────────────────────────────────────────────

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

    // Right side: TAX INVOICE + number + dates (white zone)
    $pdf->SetXY(115, 7);
    $pdf->SetFont('helvetica', '', 7);
    $pdf->SetTextColor(100, 120, 150);
    $pdf->Cell(80, 4.5, 'TAX INVOICE', 0, 1, 'R');

    $pdf->SetXY(115, 12);
    $pdf->SetFont('helvetica', 'B', 15);
    $pdf->SetTextColor(0, 133, 122);
    $pdf->Cell(80, 9, $hsc($d['invoice_number']), 0, 1, 'R');

    $dateText = '';
    if (!empty($d['issue_date'])) $dateText .= 'Issue Date: ' . date('d M Y', strtotime($d['issue_date'])) . "\n";
    if (!empty($d['due_date']))   $dateText .= 'Due Date:   ' . date('d M Y', strtotime($d['due_date']));
    if ($dateText) {
        $pdf->SetXY(115, 23);
        $pdf->SetFont('helvetica', '', 7.5);
        $pdf->SetTextColor(70, 90, 120);
        $pdf->MultiCell(80, 4.2, $dateText, 0, 'R');
    }

    // Dark zone: company name + contact
    $pdf->SetXY(8, 41);
    $pdf->SetFont('helvetica', 'B', 11);
    $pdf->SetTextColor(255, 255, 255);
    $pdf->Cell(100, 6, 'National College Australia', 0, 1, 'L');

    $pdf->SetXY(8, 48);
    $pdf->SetFont('helvetica', '', 7);
    $pdf->SetTextColor(155, 180, 215);
    $pdf->MultiCell(100, 3.8,
        "RTO ID: 91000  \xC2\xB7  ABN: 78 097 149 598\n" .
        "Level 1/118 King William St, Adelaide SA 5000\n" .
        "08 7119 6196  \xC2\xB7  info@nca.edu.au",
        0, 'L');

    // Dark zone: BILL TO / COURSE / ENROLMENT REF
    $pdf->SetXY(8, 58);
    $pdf->SetFont('helvetica', '', 6.5);
    $pdf->SetTextColor(120, 150, 190);
    $pdf->Cell(60, 3.5, 'BILL TO', 0, 1, 'L');
    $pdf->SetXY(8, 61.5);
    $pdf->SetFont('helvetica', 'B', 9);
    $pdf->SetTextColor(240, 245, 255);
    $pdf->Cell(70, 5, $hsc($d['student_name'] ?? '—'), 0, 1, 'L');
    $pdf->SetXY(8, 66.5);
    $pdf->SetFont('helvetica', '', 7);
    $pdf->SetTextColor(155, 180, 215);
    $sid_str = ($d['stu_id'] ?? '') . ($d['email_address'] ? ($d['stu_id'] ? '  \xC2\xB7  ' : '') . $d['email_address'] : '');
    $pdf->Cell(90, 3.5, $hsc($sid_str), 0, 1, 'L');

    $pdf->SetXY(95, 58);
    $pdf->SetFont('helvetica', '', 6.5);
    $pdf->SetTextColor(120, 150, 190);
    $pdf->Cell(60, 3.5, 'COURSE', 0, 1, 'L');
    $pdf->SetXY(95, 61.5);
    $pdf->SetFont('helvetica', 'B', 8);
    $pdf->SetTextColor(240, 245, 255);
    $pdf->MultiCell(60, 4.2, $course_lbl ?: '—', 0, 'L');

    $pdf->SetXY(157, 58);
    $pdf->SetFont('helvetica', '', 6.5);
    $pdf->SetTextColor(120, 150, 190);
    $pdf->Cell(38, 3.5, 'ENROLMENT REF', 0, 1, 'R');
    $pdf->SetXY(157, 61.5);
    $pdf->SetFont('helvetica', 'B', 9);
    $pdf->SetTextColor(240, 245, 255);
    $pdf->Cell(38, 5, $hsc($d['enrolment_id'] ?? '—'), 0, 1, 'R');

    // ─────────────────────────────────────────────────────────────────────────
    //  LINE ITEMS TABLE
    // ─────────────────────────────────────────────────────────────────────────
    $tY  = 84;
    $cW1 = 150; // Item Description
    $cW2 = 30;  // Amount

    $pdf->SetDrawColor(180, 185, 200);
    $pdf->SetLineWidth(0.3);

    // Header row
    $pdf->SetFillColor(245, 247, 250);
    $pdf->SetFont('helvetica', 'B', 8.5);
    $pdf->SetTextColor(55, 70, 98);
    $pdf->SetXY(15, $tY);
    $pdf->Cell($cW1, 7, 'Item Description', 'B', 0, 'C', true);
    $pdf->Cell($cW2, 7, 'Amount', 'B', 0, 0, 'C', true);
    $pdf->Ln(7);

    // Body row
    $rowY = $pdf->GetY();
    $rowH = 52;
    $pdf->Rect(15, $rowY, $cW1 + $cW2, $rowH, 'D');
    $pdf->Line(15 + $cW1, $rowY, 15 + $cW1, $rowY + $rowH);

    // Course Fees
    $pdf->SetFont('helvetica', 'B', 9);
    $pdf->SetTextColor(30, 45, 69);
    $pdf->SetXY(20, $rowY + 6);
    $pdf->Cell($cW1 - 10, 6, 'Course Fees', 0, 0, 'L');
    $pdf->SetFont('helvetica', '', 9);
    $pdf->SetXY(15 + $cW1 + 1, $rowY + 6);
    $pdf->Cell($cW2 - 3, 6, number_format($total_course_fee, 2), 0, 0, 'R');

    // Pending Amount
    $pdf->SetFont('helvetica', 'B', 9);
    $pdf->SetTextColor(30, 45, 69);
    $pdf->SetXY(20, $rowY + 13);
    $pdf->Cell($cW1 - 10, 6, 'Pending Amount', 0, 0, 'L');
    $pdf->SetFont('helvetica', '', 9);
    $pdf->SetXY(15 + $cW1 + 1, $rowY + 13);
    $pdf->Cell($cW2 - 3, 6, number_format($pending_amount, 2), 0, 0, 'R');

    // Amount Paid
    $pdf->SetFont('helvetica', 'B', 9);
    $pdf->SetTextColor(30, 45, 69);
    $pdf->SetXY(20, $rowY + 27);
    $pdf->Cell($cW1 - 10, 6, 'Amount Paid', 0, 0, 'L');
    if ($fully_paid) {
        $pdf->SetFont('helvetica', 'I', 7.5);
        $pdf->SetTextColor(80, 110, 140);
        $pdf->SetXY(20, $rowY + 33);
        $pdf->Cell($cW1 - 10, 5, '(Full amount paid)', 0, 0, 'L');
    }
    $pdf->SetFont('helvetica', '', 9);
    $pdf->SetTextColor(30, 45, 69);
    $pdf->SetXY(15 + $cW1 + 1, $rowY + 27);
    $pdf->Cell($cW2 - 3, 6, number_format($total_paid, 2), 0, 0, 'R');

    $pdf->SetY($rowY + $rowH);

    // Amount Due footer row
    $pdf->SetDrawColor(180, 185, 200);
    $pdf->SetLineWidth(0.3);
    $pdf->SetFont('helvetica', 'B', 9);
    $pdf->SetTextColor(55, 70, 98);
    $pdf->SetX(15);
    $pdf->Cell($cW1, 8, 'Amount Due', 'TB', 0, 'R');
    $pdf->SetTextColor(0, 133, 122);
    $pdf->Cell($cW2, 8, number_format($amount_due, 2), 'TB', 0, 'C');
    $pdf->Ln(8);

    // ─────────────────────────────────────────────────────────────────────────
    //  PAID watermark + payment details
    // ─────────────────────────────────────────────────────────────────────────
    if ($is_paid) {
        $pdf->SetFont('helvetica', 'B', 55);
        $pdf->SetTextColor(210, 245, 240);
        $pdf->StartTransform();
        $pdf->Rotate(32, 105, 148);
        $pdf->Text(52, 148, 'PAID');
        $pdf->StopTransform();

        if (!empty($d['payment_date'])) {
            $pdf->SetY($pdf->GetY() + 3);
            $pdf->SetX(15);
            $pdf->SetFont('helvetica', '', 7.5);
            $pdf->SetTextColor(107, 122, 149);
            $pdf->Cell(180, 5, 'Payment Date: ' . date('d M Y', strtotime($d['payment_date'])), 0, 1, 'L');
            $pdf->SetY($pdf->GetY() + 2);
        } else {
            $pdf->SetY($pdf->GetY() + 6);
        }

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
    $piY = $pdf->GetY();
    $pdf->SetFillColor(230, 244, 243);
    $pdf->SetDrawColor(160, 212, 208);
    $pdf->SetLineWidth(0.4);
    $pdf->RoundedRect(15, $piY, 180, 44, 3, '1111', 'DF');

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
    $pdf->MultiCell(84, 4.2,
        "Bank: Commonwealth Bank\n" .
        "BSB: 085-000  \xC2\xB7  Account: 12 345 678\n" .
        "Account Name: National College Australia\n" .
        "Reference: " . $hsc($d['invoice_number']),
        0, 'L');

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

    // ─────────────────────────────────────────────────────────────────────────
    //  FOOTER
    // ─────────────────────────────────────────────────────────────────────────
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
    $pdf->Cell(180, 3,
        'This is a computer-generated tax invoice. No signature required.  \xC2\xB7  National College Australia  \xC2\xB7  RTO ID 91000  \xC2\xB7  ABN 78 097 149 598',
        0, 0, 'C');

    // ── Save to file ──────────────────────────────────────────────────────────
    $upload_dir = __DIR__ . '/../uploads/invoices/';
    if (!is_dir($upload_dir)) {
        @mkdir($upload_dir, 0755, true);
    }

    $safe_inv = preg_replace('/[^A-Za-z0-9\-]/', '', $d['invoice_number'] ?? $inst_id);
    $filename  = 'NCA-Invoice-' . $safe_inv . '-inst' . $inst_id . '.pdf';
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
        'total'      => $total,
        'method'     => $d['payment_method'] ?? '',
        'pay_date'   => $d['payment_date'] ?? '',
        'course'     => $course_lbl,
    ];
}
