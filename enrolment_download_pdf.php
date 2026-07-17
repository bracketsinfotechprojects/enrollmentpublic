<?php
include('includes/dbconnect.php');
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['user_id'] === '') {
    header('Location: index.php'); exit;
}
if (@$_SESSION['user_type'] != 1 && @$_SESSION['user_type'] != 2) {
    header('Location: dashboard.php'); exit;
}

$id = isset($_GET['id']) ? intval($_GET['id']) : 0;
if ($id <= 0) { header('Location: enrolment_list.php'); exit; }

$result = mysqli_query($connection, "SELECT * FROM enrolment_form_new WHERE id = $id LIMIT 1");
if (!$result || mysqli_num_rows($result) === 0) {
    header('Location: enrolment_list.php'); exit;
}
$r = mysqli_fetch_assoc($result);

// Map DB columns to keys expected by enrolment_generate_pdf()
$r['emailAddress'] = $r['email_address'] ?? '';

// Build courses_display
$courses_arr = json_decode($r['courses'] ?? '[]', true) ?: [];
$courses_display = '';
if (!empty($courses_arr)) {
    $in  = implode(',', array_map('intval', $courses_arr));
    $cr  = mysqli_query($connection, "SELECT course_sname, course_name FROM courses WHERE course_id IN ($in)");
    $names = [];
    while ($c = mysqli_fetch_assoc($cr)) $names[] = $c['course_sname'] . ' – ' . $c['course_name'];
    $courses_display = implode(', ', $names);
}
$r['courses_display'] = $courses_display;

// Disability types: PDF generator expects an array of indices
$dt = $r['st_disability_type'] ?? '';
if (is_string($dt) && $dt !== '') {
    $dt_arr = array_filter(explode(',', $dt), 'is_numeric');
    $r['st_disability_type'] = array_values($dt_arr);
} else {
    $r['st_disability_type'] = [];
}

require_once __DIR__ . '/includes/enrolment_pdf_generator.php';

$tmpFile = tempnam(sys_get_temp_dir(), 'nca_enrol_') . '.pdf';
enrolment_generate_pdf($r, $tmpFile);

$studentName = trim(($r['given_name'] ?? '') . '_' . ($r['surname'] ?? ''));
$studentName = preg_replace('/[^a-zA-Z0-9_\-]/', '', $studentName) ?: 'enrolment';
$filename    = 'NCA-Enrolment-' . ($r['office_student_id'] ? $r['office_student_id'] : $id) . '-' . $studentName . '.pdf';

header('Content-Type: application/pdf');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Content-Length: ' . filesize($tmpFile));
header('Cache-Control: private, no-cache');
readfile($tmpFile);
@unlink($tmpFile);
exit;
