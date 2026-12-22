<?php
session_start();
include('../dbcon.php');


header('Content-Type: application/json; charset=utf-8');

$action = $_POST['action'] ?? ($_GET['action'] ?? 'save');

// Auto-create table if missing (safe for local & live environments)
$createTableSql = "CREATE TABLE IF NOT EXISTS rrsv_daily_money_report_snapshot (
    id INT(11) NOT NULL AUTO_INCREMENT,
    report_date DATE NOT NULL,
    scl_session VARCHAR(20) NOT NULL,
    total_students INT(11) NOT NULL DEFAULT 0,
    new_admission_collection DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    readmission_collection DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    total_collection DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    notes TEXT NULL,
    saved_by VARCHAR(100) NOT NULL DEFAULT 'Admin',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uniq_date_session (report_date, scl_session)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
if (!mysqli_query($con, $createTableSql)) {
    echo json_encode(['success' => false, 'error' => mysqli_error($con)]);
    exit;
}

if ($action === 'save') {
    $report_date = mysqli_real_escape_string($con, trim($_POST['report_date'] ?? date('Y-m-d')));
    $scl_session = mysqli_real_escape_string($con, trim($_POST['scl_session'] ?? date('Y')));
    $total_students = intval($_POST['total_students'] ?? 0);
    $new_adm = floatval($_POST['new_admission_collection'] ?? 0);
    $readm = floatval($_POST['readmission_collection'] ?? 0);
    $total = floatval($_POST['total_collection'] ?? 0);
    $notes = mysqli_real_escape_string($con, trim($_POST['notes'] ?? 'Daily Money Report Snapshot'));
    $user = mysqli_real_escape_string($con, $_SESSION['username'] ?? 'Admin');

    // Insert or update on duplicate
    $sql = "INSERT INTO rrsv_daily_money_report_snapshot 
            (report_date, scl_session, total_students, new_admission_collection, readmission_collection, total_collection, notes, saved_by)
            VALUES 
            ('$report_date', '$scl_session', $total_students, $new_adm, $readm, $total, '$notes', '$user')
            ON DUPLICATE KEY UPDATE 
            total_students = VALUES(total_students),
            new_admission_collection = VALUES(new_admission_collection),
            readmission_collection = VALUES(readmission_collection),
            total_collection = VALUES(total_collection),
            notes = VALUES(notes),
            saved_by = VALUES(saved_by),
            created_at = CURRENT_TIMESTAMP";

    if (mysqli_query($con, $sql)) {
        echo json_encode([
            'success' => true,
            'message' => 'Daily snapshot for ' . date('d-m-Y', strtotime($report_date)) . ' saved successfully!'
        ]);
    } else {
        echo json_encode([
            'success' => false,
            'error' => mysqli_error($con)
        ]);
    }
    exit;
} elseif ($action === 'list') {
    $res = mysqli_query($con, "SELECT * FROM rrsv_daily_money_report_snapshot ORDER BY report_date DESC LIMIT 50");
    if (!$res) {
        echo json_encode(['success' => false, 'error' => mysqli_error($con)]);
        exit;
    }
    $list = [];
    while ($r = mysqli_fetch_assoc($res)) {
        $list[] = $r;
    }
    echo json_encode(['success' => true, 'data' => $list]);
    exit;
}
