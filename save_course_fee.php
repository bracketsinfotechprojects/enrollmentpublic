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

$course_id  = intval($_POST['course_id']  ?? 0);
$course_fee = floatval($_POST['course_fee'] ?? 0);

if ($course_id <= 0) {
    echo json_encode(['success' => false, 'message' => 'Invalid course ID: ' . $course_id]);
    exit;
}

$sql    = "UPDATE courses SET course_fee = $course_fee WHERE course_id = $course_id";
$result = mysqli_query($connection, $sql);

if ($result) {
    echo json_encode(['success' => true, 'updated' => mysqli_affected_rows($connection)]);
} else {
    echo json_encode(['success' => false, 'message' => mysqli_error($connection)]);
}
exit;
