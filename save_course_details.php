<?php
ob_start();
ini_set('display_errors', 0);
error_reporting(0);

session_start();
include('includes/dbconnect.php');

ob_clean();
header('Content-Type: application/json');

if (@$_SESSION['user_type'] == '') {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

// Note: in the courses table course_sname holds the course NAME and course_name holds the course CODE
$course_id   = intval($_POST['course_id'] ?? 0);
$course_title = trim($_POST['course_title'] ?? '');
$course_code  = trim($_POST['course_code']  ?? '');

if ($course_id <= 0) {
    echo json_encode(['success' => false, 'message' => 'Invalid course ID: ' . $course_id]);
    exit;
}
if ($course_title === '' || $course_code === '') {
    echo json_encode(['success' => false, 'message' => 'Course name and course code are required.']);
    exit;
}
if (mb_strlen($course_title) > 255 || mb_strlen($course_code) > 255) {
    echo json_encode(['success' => false, 'message' => 'Course name and course code must be 255 characters or fewer.']);
    exit;
}

// A code can be shared by specialisations (e.g. CHC33021 Ageing / Disability), but name + code must not repeat
$dup = mysqli_prepare($connection, "SELECT course_id FROM courses WHERE course_name = ? AND course_sname = ? AND course_id <> ? LIMIT 1");
mysqli_stmt_bind_param($dup, 'ssi', $course_code, $course_title, $course_id);
mysqli_stmt_execute($dup);
mysqli_stmt_store_result($dup);
if (mysqli_stmt_num_rows($dup) > 0) {
    echo json_encode(['success' => false, 'message' => 'Another course already exists with this name and code.']);
    exit;
}
mysqli_stmt_close($dup);

$stmt = mysqli_prepare($connection, "UPDATE courses SET course_sname = ?, course_name = ? WHERE course_id = ?");
mysqli_stmt_bind_param($stmt, 'ssi', $course_title, $course_code, $course_id);
$result = mysqli_stmt_execute($stmt);

if ($result) {
    echo json_encode(['success' => true, 'updated' => mysqli_stmt_affected_rows($stmt)]);
} else {
    echo json_encode(['success' => false, 'message' => mysqli_error($connection)]);
}
exit;
