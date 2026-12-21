<?php
date_default_timezone_set('Asia/Kolkata');
session_start();

include '../../../include/config.php';
include '../../dbcon.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode([
        'status' => 'error',
        'msg' => 'Invalid request method'
    ]);
    exit;
}

if (isset($_POST['ajax']) && $_POST['ajax'] === 'cancel_order') {

    if (!isset($_SESSION['user_data']) || ($_SESSION['role'] ?? '') !== 'teacher') {
        echo json_encode(['status' => 'error', 'msg' => 'Unauthorized']);
        exit;
    }

    $teacher_raw_id = (int) ($_SESSION['user_id'] ?? ($_SESSION['user_data']['id'] ?? 0));
    $id = (int) ($_POST['id'] ?? 0);

    if ($teacher_raw_id <= 0 || $id <= 0) {
        echo json_encode(['status' => 'error', 'msg' => 'Invalid request']);
        exit;
    }

    $teacher_key = mysqli_real_escape_string($con, 'TCH-' . $teacher_raw_id);

    mysqli_begin_transaction($con);

    try {
        $res = mysqli_query($con, "
            SELECT oi.id, oi.price, oi.quantity, oi.status, oi.order_date
            FROM rrsv_food_order_items oi
            JOIN rrsv_food_orders o ON o.id = oi.order_id
            WHERE oi.id = $id
              AND o.student_id = '$teacher_key'
            FOR UPDATE
        ");

        $row = $res ? mysqli_fetch_assoc($res) : null;
        if (!$row) {
            throw new Exception('Order not found');
        }

        if ($row['status'] === 'Cancelled') {
            mysqli_commit($con);
            echo json_encode(['status' => 'ok', 'msg' => 'Already cancelled']);
            exit;
        }

        $tomorrow = strtotime(date('Y-m-d', strtotime('+1 day')));
        if (strtotime($row['order_date']) < $tomorrow) {
            throw new Exception('Orders for today or past dates cannot be cancelled');
        }

        $refund = (float) $row['price'] * (int) $row['quantity'];

        // Generate unique transaction ID (<= 20 chars)
        $txn_id = '';
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $candidate = 'TXN' . date('ymdHis') . str_pad((string) mt_rand(0, 99), 2, '0', STR_PAD_LEFT);
            $chk = mysqli_query($con, "SELECT id FROM rrsv_food_wallet_ledger WHERE tns_id = '$candidate' LIMIT 1");
            if (!$chk || mysqli_num_rows($chk) === 0) {
                $txn_id = $candidate;
                break;
            }
        }
        if ($txn_id === '') {
            throw new Exception('Unable to generate transaction ID');
        }

        $u1 = mysqli_query($con, "
            UPDATE rrsv_food_order_items
            SET status = 'Cancelled'
            WHERE id = $id
        ");
        if (!$u1) {
            throw new Exception('Failed to cancel order item');
        }

        $wCheck = mysqli_query($con, "SELECT id FROM rrsv_food_wallet WHERE student_id = '$teacher_key' FOR UPDATE");
        if ($wCheck && mysqli_num_rows($wCheck) > 0) {
            $u2 = mysqli_query($con, "
                UPDATE rrsv_food_wallet
                SET balance = balance + $refund
                WHERE student_id = '$teacher_key'
            ");
        } else {
            $u2 = mysqli_query($con, "
                INSERT INTO rrsv_food_wallet (student_id, balance)
                VALUES ('$teacher_key', $refund)
            ");
        }
        if (!$u2) {
            throw new Exception('Failed to refund wallet');
        }

        $desc = mysqli_real_escape_string($con, 'Food order cancelled (Item #' . $id . ')');
        $u3 = mysqli_query($con, "
            INSERT INTO rrsv_food_wallet_ledger (student_id, tns_id, amount, type, description, created_at, is_delete)
            VALUES ('$teacher_key', '$txn_id', $refund, 'Credit', '$desc', NOW(), 'No')
        ");
        if (!$u3) {
            throw new Exception('Failed to record refund transaction');
        }

        mysqli_commit($con);

        echo json_encode([
            'status' => 'ok',
            'msg' => 'Order cancelled successfully'
        ]);
    } catch (Exception $e) {
        mysqli_rollback($con);
        echo json_encode([
            'status' => 'error',
            'msg' => $e->getMessage()
        ]);
    }
    exit;
}

echo json_encode(['status' => 'error', 'msg' => 'Unknown action']);
exit;
