<?php
date_default_timezone_set('Asia/Kolkata');
session_start();
include '../../../include/config.php';
include '../../dbcon.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_data']) || ($_SESSION['role'] ?? '') !== 'teacher') {
    echo json_encode(['balance' => 0]);
    exit;
}

$teacher_raw_id = (int) ($_SESSION['user_id'] ?? ($_SESSION['user_data']['id'] ?? 0));
if ($teacher_raw_id <= 0) {
    echo json_encode(['balance' => 0]);
    exit;
}

$teacher_key = mysqli_real_escape_string($con, 'TCH-' . $teacher_raw_id);

$q = mysqli_query($con, "
    SELECT balance
    FROM rrsv_food_wallet
    WHERE student_id = '$teacher_key'
");

$row = $q ? mysqli_fetch_assoc($q) : null;
echo json_encode([
    'balance' => isset($row['balance']) ? (float) $row['balance'] : 0
]);
