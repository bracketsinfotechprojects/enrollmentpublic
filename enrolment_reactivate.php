<?php
include('includes/dbconnect.php');
if (session_status() === PHP_SESSION_NONE) { session_start(); }
if (!isset($_SESSION['user_id']) || $_SESSION['user_id'] === '') {
    header('Location: index.php');
    exit;
}
// Allow Admin (user_type 1) and Staff (user_type 2) per CR-13
if (@$_SESSION['user_type'] != 1 && @$_SESSION['user_type'] != 2) {
    header('Location: dashboard.php');
    exit;
}

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$return_to = (isset($_GET['return_to']) && $_GET['return_to'] === 'view') ? "enrolment_view.php?id=$id" : "enrolment_list.php";

if ($id > 0) {
    mysqli_query($connection, "UPDATE enrolment_form_new SET status = 'pending', updated_status = 'pending' WHERE id = $id AND (updated_status = 'cancelled' OR status = 'cancelled') LIMIT 1");
}

header("Location: $return_to");
exit;
