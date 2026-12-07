<?php
include('includes/dbconnect.php');
if (session_status() === PHP_SESSION_NONE) { session_start(); }
if (!isset($_SESSION['user_id']) || $_SESSION['user_id'] === '') {
    header('Location: index.php');
    exit;
}
if ((int)@$_SESSION['user_type'] !== 1) {
    header('Location: dashboard.php');
    exit;
}

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$return_to = (isset($_GET['return_to']) && $_GET['return_to'] === 'view' && $id > 0) ? "enrolment_view.php?id=$id" : "enrolment_list.php";

if ($id > 0) {
    // Auto-add 'cancelled' to the status ENUM if not already present
    $col = mysqli_fetch_assoc(mysqli_query($connection, "SHOW COLUMNS FROM enrolment_form_new LIKE 'status'"));
    if ($col && stripos($col['Type'], "'cancelled'") === false) {
        mysqli_query($connection, "ALTER TABLE enrolment_form_new MODIFY COLUMN status ENUM('pending','complete','raise_query','resolve_query','cancelled') NOT NULL DEFAULT 'pending'");
    }

    mysqli_query($connection, "UPDATE enrolment_form_new SET status = 'cancelled', updated_status = 'cancelled' WHERE id = $id AND updated_status != 'cancelled' AND status != 'cancelled' LIMIT 1");
}

header("Location: $return_to");
exit;
