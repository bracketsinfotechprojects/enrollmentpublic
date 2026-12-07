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

// course_status: 1 = Inactive, 0 = Active (the rest of the app filters on course_status != 1)
$course_id = intval($_POST['course_id'] ?? 0);
$active    = intval($_POST['active'] ?? -1);

if ($course_id <= 0) {
    echo json_encode(['success' => false, 'message' => 'Invalid course ID: ' . $course_id]);
    exit;
}
if ($active !== 0 && $active !== 1) {
    echo json_encode(['success' => false, 'message' => 'Invalid status.']);
    exit;
}

$new_status = $active ? 0 : 1;
$result = mysqli_query($connection, "UPDATE courses SET course_status = $new_status WHERE course_id = $course_id");

if ($result) {
    echo json_encode(['success' => true, 'active' => $active === 1]);
} else {
    echo json_encode(['success' => false, 'message' => mysqli_error($connection)]);
}
exit;
