<?php
include('includes/dbconnect.php');

session_start();
if(!isset($_SESSION['user_id']) || $_SESSION['user_id'] === ''){
    header('Location: student_login.php');
    exit;
}

$user_type = @$_SESSION['user_type'];
if($user_type !== 1 && $user_type !== 2){
    header("Location: dashboard.php");
    exit;
}

require_once __DIR__ . '/includes/vendor/autoload.php';

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

$assessment_id = isset($_GET['id']) ? intval($_GET['id']) : 0;

$where_clause = $assessment_id > 0 ? "WHERE s.assessment_id = $assessment_id" : "WHERE 1=1";
$params = [];
$param_types = "";

$filter_status = isset($_GET['status']) ? $_GET['status'] : '';
if($filter_status !== ''){
    $where_clause .= " AND s.status = ?";
    $params[] = $filter_status;
    $param_types .= 's';
}

$date_from   = isset($_GET['date_from']) ? trim($_GET['date_from']) : '';
$date_to     = isset($_GET['date_to'])   ? trim($_GET['date_to'])   : '';
$date_single = isset($_GET['date'])      ? trim($_GET['date'])      : '';

if($date_single !== '' && $date_from === '' && $date_to === ''){
    $where_clause .= " AND DATE(s.submitted_at) = ?";
    $params[] = $date_single;
    $param_types .= 's';
} else {
    if($date_from !== ''){
        $where_clause .= " AND DATE(s.submitted_at) >= ?";
        $params[] = $date_from;
        $param_types .= 's';
    }
    if($date_to !== ''){
        $where_clause .= " AND DATE(s.submitted_at) <= ?";
        $params[] = $date_to;
        $param_types .= 's';
    }
}

$search_query = isset($_GET['search']) ? trim($_GET['search']) : '';
if($search_query !== ''){
    $search_like = "%$search_query%";
    $where_clause .= " AND (se.st_name LIKE ? OR se.st_surname LIKE ? OR se.st_email LIKE ? OR cd.st_enquiry_id LIKE ?)";
    $params = array_merge($params, array_fill(0, 4, $search_like));
    $param_types .= str_repeat('s', 4);
}

$query = "SELECT
            s.submission_id,
            s.assessment_id,
            s.student_enrol_id,
            s.total_marks,
            s.obtained_marks,
            s.percentage,
            s.status as submission_status,
            a.assessment_name,
            a.passing_marks,
            COALESCE(se.st_name, '') as st_given_name,
            COALESCE(se.st_surname, '') as st_surname,
            COALESCE(cd.st_enquiry_id, '') as st_unique_id,
            COALESCE(se.st_email, '') as st_email,
            (SELECT COUNT(*) FROM assessment_assignments aa
             WHERE aa.assessment_id = s.assessment_id
               AND aa.student_enrol_id = s.student_enrol_id) as assessment_count
          FROM assessment_submissions s
          INNER JOIN assessment a ON s.assessment_id = a.assessment_id
          LEFT JOIN counseling_details cd ON cd.student_user_id = s.student_enrol_id
          LEFT JOIN student_enquiry se ON se.st_enquiry_id = cd.st_enquiry_id
          $where_clause
          ORDER BY a.assessment_name ASC, s.submitted_at DESC";

if($param_types){
    $stmt = mysqli_prepare($connection, $query);
    mysqli_stmt_bind_param($stmt, $param_types, ...$params);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
} else {
    $result = mysqli_query($connection, $query);
}

$rows = [];
if($result){
    while($row = mysqli_fetch_assoc($result)){
        $rows[] = $row;
    }
}

$spreadsheet = new Spreadsheet();
$sheet = $spreadsheet->getActiveSheet();

$headers = ['Sr No', 'Assessment Name', 'Student Name', 'Student Email', 'Student ID', 'Attempted', 'Total Marks', 'Passing Marks', 'Obtained Marks'];
$sheet->fromArray($headers, NULL, 'A1');

$rowNum = 2;
foreach($rows as $i => $r){
    $studentName = trim(($r['st_given_name'] ?? '') . ' ' . ($r['st_surname'] ?? '')) ?: 'N/A';
    $sheet->fromArray([
        $i + 1,
        $r['assessment_name'] ?: 'N/A',
        $studentName,
        $r['st_email'] ?: 'N/A',
        $r['st_unique_id'] ?: 'N/A',
        intval($r['assessment_count']),
        intval($r['total_marks']),
        intval($r['passing_marks']),
        intval($r['obtained_marks'])
    ], NULL, 'A' . $rowNum);
    $rowNum++;
}

foreach(range('A', 'I') as $col){
    $sheet->getColumnDimension($col)->setAutoSize(true);
}

if(function_exists('ob_get_length') && ob_get_length()){
    @ob_clean();
}

$filename = 'assessment_results_' . date('Y-m-d') . '.xlsx';
header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment; filename="' . $filename . '"');
$writer = new Xlsx($spreadsheet);
$writer->save('php://output');
exit;
