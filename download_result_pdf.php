<?php
include('includes/dbconnect.php');
session_start();

if (!isset($_SESSION['user_id']) || $_SESSION['user_id'] === '') {
    http_response_code(403);
    exit('Access denied.');
}

$user_type        = @$_SESSION['user_type'];
$is_student       = ($user_type === 0 || $user_type === 'student');
$student_enrol_id = isset($_SESSION['user_id']) ? intval($_SESSION['user_id']) : 0;
$submission_id    = isset($_GET['submission_id']) ? intval($_GET['submission_id']) : 0;

if ($submission_id <= 0) {
    exit('Invalid submission.');
}

if ($is_student) {
    $sub_sql = "SELECT s.*, a.assessment_name, a.marks AS assessment_total_marks, a.duration
                FROM assessment_submissions s
                INNER JOIN assessment a ON s.assessment_id = a.assessment_id
                WHERE s.submission_id = $submission_id
                  AND s.student_enrol_id = $student_enrol_id
                LIMIT 1";
} else {
    $sub_sql = "SELECT s.*, a.assessment_name, a.marks AS assessment_total_marks, a.duration,
                       enq.st_name, enq.st_surname
                FROM assessment_submissions s
                INNER JOIN assessment a ON s.assessment_id = a.assessment_id
                LEFT JOIN counseling_details cd ON cd.student_user_id = s.student_enrol_id
                LEFT JOIN student_enquiry enq ON enq.st_enquiry_id = cd.st_enquiry_id
                WHERE s.submission_id = $submission_id
                LIMIT 1";
}

$sub_res = mysqli_query($connection, $sub_sql);
if (!$sub_res || mysqli_num_rows($sub_res) === 0) {
    exit('Submission not found.');
}
$submission = mysqli_fetch_assoc($sub_res);

$studentName = '';
if (!$is_student) {
    $studentName = trim(($submission['st_name'] ?? '') . ' ' . ($submission['st_surname'] ?? ''));
}

$ans_query = "SELECT
    q.question_id, q.question_text, q.question_type,
    q.option_1, q.option_2, q.option_3, q.option_4,
    q.correct_option, q.correct_options_multi, q.correct_option_text,
    q.`min` AS q_min, q.`max` AS q_max, q.marks AS question_marks,
    a.answer_id, a.answer_option, a.is_correct, a.marks_obtained
    FROM assessment_answers a
    INNER JOIN assessment_questions q ON a.question_id = q.question_id
    WHERE a.assessment_id = {$submission['assessment_id']}
      AND a.student_enrol_id = {$submission['student_enrol_id']}
    ORDER BY q.question_id";

$ans_result = mysqli_query($connection, $ans_query);
$answers = [];
if ($ans_result) {
    while ($row = mysqli_fetch_assoc($ans_result)) {
        $answers[] = $row;
    }
}

function getOptionLabel($num) {
    return ['A','B','C','D'][$num - 1] ?? '';
}

function getUserAnswerText($answer) {
    $qt         = intval($answer['question_type']);
    $userAnswer = $answer['answer_option'];

    if (in_array($qt, [1, 5])) {
        $optNum = intval($userAnswer);
        if ($optNum >= 1 && $optNum <= 4 && !empty($answer['option_' . $optNum])) {
            return getOptionLabel($optNum) . '. ' . $answer['option_' . $optNum];
        }
        return $userAnswer ?: 'No answer';
    }
    if ($qt == 2) {
        if ($userAnswer == '1' || strtolower((string)$userAnswer) == 'true')  return 'True';
        if ($userAnswer == '2' || strtolower((string)$userAnswer) == 'false') return 'False';
        return 'No answer';
    }
    if ($qt == 3) {
        $selected = json_decode($userAnswer, true);
        if (is_array($selected) && count($selected)) {
            $opts = [];
            foreach ($selected as $sel) {
                $opts[] = getOptionLabel(intval($sel)) . '. ' . ($answer['option_' . $sel] ?? 'N/A');
            }
            return implode(', ', $opts);
        }
        return 'No answer';
    }
    if (in_array($qt, [4, 6, 9])) {
        return ($userAnswer !== null && $userAnswer !== '') ? $userAnswer : 'No answer';
    }
    if ($qt == 7) {
        return ($userAnswer !== null && $userAnswer !== '') ? $userAnswer : 'No answer';
    }
    if ($qt == 8) {
        return ($userAnswer !== null && $userAnswer !== '') ? $userAnswer : 'No answer';
    }
    if (in_array($qt, [10, 11])) {
        return ($userAnswer !== null && $userAnswer !== '') ? $userAnswer : 'No answer';
    }
    if ($qt == 12) {
        $selArr = json_decode($userAnswer, true);
        if (is_array($selArr) && count($selArr)) {
            return implode(', ', $selArr);
        }
        return 'No answer';
    }
    if ($qt == 13) {
        $ts = $userAnswer ? strtotime($userAnswer) : false;
        return $ts ? date('d M Y', $ts) : ($userAnswer ?: 'No answer');
    }
    if ($qt == 14) {
        $ts = $userAnswer ? strtotime($userAnswer) : false;
        return $ts ? date('h:i A', $ts) : ($userAnswer ?: 'No answer');
    }
    if ($qt == 15) {
        $ts = $userAnswer ? strtotime($userAnswer) : false;
        return $ts ? date('d M Y, h:i A', $ts) : ($userAnswer ?: 'No answer');
    }
    return ($userAnswer !== null && $userAnswer !== '') ? $userAnswer : 'No answer';
}

function getCorrectAnswerText($answer) {
    $qt = intval($answer['question_type']);

    if (in_array($qt, [1, 5])) {
        $co = intval($answer['correct_option']);
        if ($co >= 1 && $co <= 4 && !empty($answer['option_' . $co])) {
            return getOptionLabel($co) . '. ' . $answer['option_' . $co];
        }
        return $answer['correct_option'] ?: 'Not set';
    }
    if ($qt == 2) {
        $co = (string)($answer['correct_option'] ?? '');
        if ($co === '1' || strtolower($co) === 'true')  return 'True';
        if ($co === '0' || $co === '2' || strtolower($co) === 'false') return 'False';
        return $co ?: 'Not set';
    }
    if ($qt == 3) {
        $corrArr = json_decode($answer['correct_options_multi'] ?? '[]', true);
        if (is_array($corrArr) && count($corrArr)) {
            $items = [];
            foreach ($corrArr as $c) {
                $items[] = getOptionLabel(intval($c)) . '. ' . ($answer['option_' . $c] ?? 'N/A');
            }
            return implode(', ', $items);
        }
        return 'Not set';
    }
    if ($qt == 4) {
        $ct = $answer['correct_options_multi'] ?: ($answer['correct_option_text'] ?? '');
        return $ct ?: 'Manual grading required';
    }
    if ($qt == 6) {
        $ct = $answer['correct_option_text'] ?? '';
        return $ct ?: '—';
    }
    if ($qt == 7) {
        $expNum = $answer['correct_option_text'] ?? '';
        $minV   = $answer['q_min'] ?? '';
        $maxV   = $answer['q_max'] ?? '';
        $parts  = [];
        if ($expNum !== '') $parts[] = 'Expected: ' . $expNum;
        if ($minV !== '' || $maxV !== '') $parts[] = 'Range: ' . ($minV !== '' ? $minV : '—') . ' – ' . ($maxV !== '' ? $maxV : '—');
        return $parts ? implode(' | ', $parts) : 'Not set';
    }
    if ($qt == 8) {
        $expUrl = $answer['correct_option_text'] ?? '';
        return $expUrl ?: 'Not set';
    }
    if ($qt == 9) {
        $ct = $answer['correct_option_text'] ?? '';
        return $ct ?: 'Manual grading required';
    }
    if ($qt == 10) {
        $allOpts  = json_decode($answer['option_1'] ?? '[]', true) ?: [];
        $corrIdx  = json_decode($answer['correct_options_multi'] ?? '[]', true) ?: [];
        $vals = [];
        foreach ($corrIdx as $cv) {
            $idx = intval($cv) - 1;
            $vals[] = isset($allOpts[$idx]) && $allOpts[$idx] !== '' ? $allOpts[$idx] : $cv;
        }
        return $vals ? implode(', ', $vals) : 'Not set';
    }
    if ($qt == 11) {
        $allOpts = json_decode($answer['option_1'] ?? '[]', true) ?: [];
        $co      = $answer['correct_option'] ?? '';
        $idx     = intval($co) - 1;
        if (isset($allOpts[$idx]) && $allOpts[$idx] !== '') return $allOpts[$idx];
        return $co ?: 'Not set';
    }
    if ($qt == 12) {
        $allOpts = json_decode($answer['option_1'] ?? '[]', true) ?: [];
        $corrIdx = json_decode($answer['correct_options_multi'] ?? '[]', true) ?: [];
        $vals = [];
        foreach ($corrIdx as $cv) {
            $idx = intval($cv) - 1;
            $vals[] = isset($allOpts[$idx]) && $allOpts[$idx] !== '' ? $allOpts[$idx] : $cv;
        }
        return $vals ? implode(', ', $vals) : 'Not set';
    }
    if ($qt == 13) {
        $ct = $answer['correct_option_text'] ?? '';
        $ts = $ct ? strtotime($ct) : false;
        return $ts ? date('d M Y', $ts) : ($ct ?: 'Not set');
    }
    if ($qt == 14) {
        $ct = $answer['correct_option_text'] ?? '';
        $ts = $ct ? strtotime($ct) : false;
        return $ts ? date('h:i A', $ts) : ($ct ?: 'Not set');
    }
    if ($qt == 15) {
        $ct = $answer['correct_option_text'] ?? '';
        $ts = $ct ? strtotime($ct) : false;
        return $ts ? date('d M Y, h:i A', $ts) : ($ct ?: 'Not set');
    }
    $co = $answer['correct_option'] ?? '';
    return $co ?: 'Not set';
}

function getCorrectAnswerLabel($qt) {
    if (in_array($qt, [4, 9]))    return 'Model Answer:';
    if (in_array($qt, [3, 12]))   return 'Correct Answers:';
    return 'Correct Answer:';
}

// ── Build HTML for TCPDF ──────────────────────────────────────────────────────
require_once __DIR__ . '/vendor/tecnickcom/tcpdf/tcpdf.php';

$pdf = new TCPDF('P', 'mm', 'A4', true, 'UTF-8');
$pdf->SetCreator('Assessment Portal');
$pdf->SetAuthor('Assessment Portal');
$pdf->SetTitle('Result - ' . $submission['assessment_name']);
$pdf->SetMargins(12, 12, 12);
$pdf->SetAutoPageBreak(true, 15);
$pdf->SetFont('helvetica', '', 10);
$pdf->setPrintHeader(false);
$pdf->setPrintFooter(false);
$pdf->AddPage();

$perc      = number_format(floatval($submission['percentage']), 1);
$obtained  = $submission['obtained_marks'];
$total     = $submission['total_marks'];
$submittedAt = !empty($submission['submitted_at'])
    ? date('d M Y, h:i A', strtotime($submission['submitted_at']))
    : '—';

$statusMap = [0 => 'In Progress', 1 => 'Submitted', 2 => 'Graded'];
$statusLabel = $statusMap[intval($submission['submission_status'])] ?? 'Unknown';

$logoPath = __DIR__ . '/assets/images/logo-dark-flat.jpg';
if (file_exists($logoPath)) {
    $pdf->Image($logoPath, 12, 10, 30, 20, 'JPG');
}

$html = '<br/><br/>';

// Title block
$html .= '<table width="100%" cellpadding="4" cellspacing="0">';
$html .= '<tr>';
$html .= '<td width="45%"></td>';
$html .= '<td width="55%" align="right">';
$html .= '<font size="14"><b>' . htmlspecialchars($submission['assessment_name']) . '</b></font><br/>';
$html .= '<font size="9" color="#555555">Assessment Result</font>';
$html .= '</td>';
$html .= '</tr>';
$html .= '</table>';
$html .= '<hr/>';

// Summary block
if (!$is_student && $studentName) {
    $html .= '<table width="100%" cellpadding="3" cellspacing="0">';
    $html .= '<tr><td><font size="9"><b>Student:</b> ' . htmlspecialchars($studentName) . '</font></td>';
    if (!empty($submission['st_unique_id'])) {
        $html .= '<td align="right"><font size="9"><b>ID:</b> ' . htmlspecialchars($submission['st_unique_id']) . '</font></td>';
    }
    $html .= '</tr></table>';
}

$html .= '<table width="100%" cellpadding="5" cellspacing="0" style="background-color:#f0f4ff;border:1px solid #c7d2fe;border-radius:6px;" border="0">';
$html .= '<tr>';
$html .= '<td width="33%" align="center"><font size="20"><b>' . $perc . '%</b></font><br/><font size="8" color="#555555">Score</font></td>';
$html .= '<td width="33%" align="center"><font size="18"><b>' . $obtained . ' / ' . $total . '</b></font><br/><font size="8" color="#555555">Marks Obtained</font></td>';
$html .= '<td width="34%" align="center"><font size="12"><b>' . $statusLabel . '</b></font><br/><font size="8" color="#555555">Status</font><br/><font size="7" color="#777777">' . $submittedAt . '</font></td>';
$html .= '</tr>';
$html .= '</table>';
$html .= '<br/>';

// Answer review heading
$html .= '<font size="12"><b>Answer Review</b></font>';
$html .= '<hr/>';

$qNum = 1;
foreach ($answers as $answer) {
    $qt        = intval($answer['question_type']);
    $isCorrect = intval($answer['is_correct']) === 1;
    $obtained_q = intval($answer['marks_obtained']);
    $qMarks    = intval($answer['question_marks']);

    if ($obtained_q > 0 && $obtained_q < $qMarks) {
        $borderColor = '#ffc107';
        $bgColor     = '#fffbeb';
        $label       = 'Partial';
        $labelColor  = '#92400e';
    } elseif ($isCorrect) {
        $borderColor = '#198754';
        $bgColor     = '#f0fdf4';
        $label       = 'Correct';
        $labelColor  = '#166534';
    } else {
        $borderColor = '#dc3545';
        $bgColor     = '#fff5f5';
        $label       = 'Incorrect';
        $labelColor  = '#991b1b';
    }

    $userAns      = getUserAnswerText($answer);
    $correctAns   = getCorrectAnswerText($answer);
    $correctLabel = getCorrectAnswerLabel($qt);
    $qText        = strip_tags($answer['question_text']);

    $html .= '<table width="100%" cellpadding="5" cellspacing="0" style="border:1px solid ' . $borderColor . ';background-color:' . $bgColor . ';margin-bottom:3px;" border="0">';

    // Question row
    $html .= '<tr>';
    $html .= '<td width="5%" valign="top"><font size="9"><b>' . $qNum . '.</b></font></td>';
    $html .= '<td width="75%" valign="top"><font size="9">' . htmlspecialchars($qText) . '</font></td>';
    $html .= '<td width="20%" align="right" valign="top">';
    $html .= '<font size="8" color="' . $labelColor . '"><b>' . $label . '</b></font>';
    $html .= '&nbsp;<font size="8" color="#333333">' . $obtained_q . '/' . $qMarks . ' marks</font>';
    $html .= '</td>';
    $html .= '</tr>';

    // Answer row — always show both Your Answer and Correct/Model Answer
    $html .= '<tr>';
    $html .= '<td></td>';
    $html .= '<td colspan="2">';
    $html .= '<table width="100%" cellpadding="2" cellspacing="0" border="0">';
    $html .= '<tr valign="top">';
    $html .= '<td width="50%">';
    $html .= '<font size="8" color="#444444"><b>Your Answer:</b></font><br/>';
    $html .= '<font size="8">' . nl2br(htmlspecialchars($userAns)) . '</font>';
    $html .= '</td>';
    $html .= '<td width="50%">';
    $html .= '<font size="8" color="#166534"><b>' . $correctLabel . '</b></font><br/>';
    $html .= '<font size="8">' . nl2br(htmlspecialchars($correctAns)) . '</font>';
    $html .= '</td>';
    $html .= '</tr>';
    $html .= '</table>';
    $html .= '</td>';
    $html .= '</tr>';

    $html .= '</table>';
    $html .= '<br/>';
    $qNum++;
}

$pdf->writeHTML($html, true, false, true, false, '');

$filename = 'Result_' . preg_replace('/[^A-Za-z0-9_-]/', '_', $submission['assessment_name']) . '_' . $submission_id . '.pdf';
$pdf->Output($filename, 'D');
exit;
