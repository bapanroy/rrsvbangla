<?php
session_start();
error_reporting(0);
date_default_timezone_set('Asia/Kolkata');

if (empty($_SESSION['token'])) {
    $_SESSION['token'] = bin2hex(random_bytes(32));
}

include('../../include/dbcon.php');

if (empty($_SESSION['mid'])) {
    if (isset($_GET['ajax']) || isset($_POST['ajax'])) {
        header('Content-Type: application/json');
        echo json_encode(['error' => 'Unauthorized', 'status' => 'error', 'msg' => 'Unauthorized']);
        exit;
    } else {
        header('location:../../login.php');
        exit;
    }
}

$raw_param = trim($_GET['teacher_id'] ?? '');
if (preg_match('/^TCH-(\d+)$/', $raw_param, $m)) {
    $teacher_raw_id = (int) $m[1];
} else {
    $teacher_raw_id = (int) $raw_param;
}

$teacher_key = mysqli_real_escape_string($myDB, 'TCH-' . $teacher_raw_id);
$tch = mysqli_query($myDB, "SELECT id, full_name, tech_phone_no, email FROM rrsv_teacher WHERE id = $teacher_raw_id LIMIT 1");
$teacher = $tch ? mysqli_fetch_assoc($tch) : null;

function generateTeacherTxnId($myDB)
{
    for ($attempt = 0; $attempt < 5; $attempt++) {
        $candidate = 'TXN' . date('ymdHis') . str_pad((string) mt_rand(0, 99), 2, '0', STR_PAD_LEFT);
        $chk = mysqli_query($myDB, "SELECT id FROM rrsv_food_wallet_ledger WHERE tns_id = '$candidate' LIMIT 1");
        if (!$chk || mysqli_num_rows($chk) === 0) {
            return $candidate;
        }
    }
    return 'TXN' . substr((string) round(microtime(true) * 1000), -13) . mt_rand(10, 99);
}

$success = '';
$error = '';
$activeTab = 'recharge';

/* ================= POST: RECHARGE ================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['recharge'])) {
    $activeTab = 'recharge';
    if (!isset($_POST['token'], $_SESSION['token']) || !hash_equals($_SESSION['token'], $_POST['token'])) {
        $error = "Invalid request";
    } else {
        $_SESSION['token'] = bin2hex(random_bytes(32));

        $amount = (float) ($_POST['amount'] ?? 0);
        $note = mysqli_real_escape_string($myDB, trim($_POST['note'] ?? 'Wallet Recharge'));
        if ($note === '') {
            $note = 'Wallet Recharge';
        }

        if ($teacher_raw_id <= 0 || !$teacher) {
            $error = "Invalid teacher selected.";
        } elseif ($amount <= 0) {
            $error = "Please enter a valid positive amount.";
        } else {
            mysqli_begin_transaction($myDB);
            try {
                $check = mysqli_query(
                    $myDB,
                    "SELECT balance FROM rrsv_food_wallet WHERE student_id = '$teacher_key' FOR UPDATE"
                );

                if (!$check || mysqli_num_rows($check) == 0) {
                    $wRes = mysqli_query($myDB, "
                        INSERT INTO rrsv_food_wallet (student_id, balance)
                        VALUES ('$teacher_key', $amount)
                    ");
                } else {
                    $wRes = mysqli_query($myDB, "
                        UPDATE rrsv_food_wallet
                        SET balance = balance + $amount
                        WHERE student_id = '$teacher_key'
                    ");
                }
                if (!$wRes) {
                    throw new Exception('Wallet update failed');
                }

                $txn_id = generateTeacherTxnId($myDB);
                $lRes = mysqli_query($myDB, "
                    INSERT INTO rrsv_food_wallet_ledger (student_id, tns_id, amount, type, description)
                    VALUES ('$teacher_key', '$txn_id', $amount, 'Credit', '$note')
                ");
                if (!$lRes) {
                    throw new Exception('Ledger insert failed');
                }

                mysqli_commit($myDB);
                $success = "Wallet recharged successfully (₹" . number_format($amount, 2) . ")";
            } catch (Exception $e) {
                mysqli_rollback($myDB);
                $error = "Recharge failed: " . $e->getMessage();
            }
        }
    }
}

/* ================= AJAX: DELETE LEDGER ================= */
if (isset($_POST['ajax']) && $_POST['ajax'] === 'delete_ledger') {
    header('Content-Type: application/json');
    $id = (int) ($_POST['id'] ?? 0);
    $password = $_POST['password'] ?? '';

    $adminId = (int) $_SESSION['mid'];
    $admin = mysqli_fetch_assoc(mysqli_query(
        $myDB,
        "SELECT admin_pwd FROM rrsv_admin WHERE admin_id = $adminId LIMIT 1"
    ));

    if (!$admin || $password !== $admin['admin_pwd']) {
        // Fallback to admin_id = 2 as used in student_manage.php
        $admin2 = mysqli_fetch_assoc(mysqli_query(
            $myDB,
            "SELECT admin_pwd FROM rrsv_admin WHERE admin_id = 2 LIMIT 1"
        ));
        if (!$admin2 || $password !== $admin2['admin_pwd']) {
            echo json_encode(['status' => 'error', 'msg' => 'Invalid password']);
            exit;
        }
    }

    mysqli_begin_transaction($myDB);
    try {
        $row = mysqli_fetch_assoc(mysqli_query($myDB, "
            SELECT student_id, amount, type
            FROM rrsv_food_wallet_ledger
            WHERE id = $id AND is_delete = 'No'
            FOR UPDATE
        "));

        if (!$row) {
            throw new Exception('Ledger not found');
        }

        $owner_id = mysqli_real_escape_string($myDB, $row['student_id']);
        $amount = (float) $row['amount'];

        $wallet = mysqli_fetch_assoc(mysqli_query($myDB, "
            SELECT balance
            FROM rrsv_food_wallet
            WHERE student_id = '$owner_id'
            FOR UPDATE
        "));
        $wBalance = (float) ($wallet['balance'] ?? 0);

        if ($row['type'] === 'Credit') {
            if ($wBalance < $amount) {
                throw new Exception('Insufficient wallet balance');
            }
            mysqli_query($myDB, "
                UPDATE rrsv_food_wallet
                SET balance = balance - $amount
                WHERE student_id = '$owner_id'
            ");
        } else {
            mysqli_query($myDB, "
                UPDATE rrsv_food_wallet
                SET balance = balance + $amount
                WHERE student_id = '$owner_id'
            ");
        }

        mysqli_query($myDB, "
            UPDATE rrsv_food_wallet_ledger
            SET is_delete = 'Yes'
            WHERE id = $id
        ");

        mysqli_commit($myDB);
        echo json_encode(['status' => 'success']);
    } catch (Exception $e) {
        mysqli_rollback($myDB);
        echo json_encode(['status' => 'error', 'msg' => $e->getMessage()]);
    }
    exit;
}

/* ================= AJAX: GET ORDERS BY DATE ================= */
if (isset($_GET['ajax']) && $_GET['ajax'] === 'get_orders') {
    header('Content-Type: application/json');
    $date = mysqli_real_escape_string($myDB, $_GET['date'] ?? '');
    $tParam = mysqli_real_escape_string($myDB, $_GET['teacher_id'] ?? $teacher_key);

    $q = mysqli_query($myDB, "
        SELECT
            oi.id,
            oi.meal_type,
            oi.order_date,
            p.package_name,
            oi.price
        FROM rrsv_food_order_items oi
        INNER JOIN rrsv_food_orders o ON o.id = oi.order_id
        INNER JOIN rrsv_menu_package p ON p.id = oi.food_id
        WHERE o.student_id = '$tParam'
          AND oi.order_date = '$date'
          AND oi.status = 'Confirmed'
        ORDER BY FIELD(oi.meal_type, 'Breakfast', 'Lunch', 'Tiffin', 'Dinner'), oi.meal_type
    ");

    $data = [];
    if ($q) {
        while ($r = mysqli_fetch_assoc($q)) {
            $data[] = $r;
        }
    }
    echo json_encode($data);
    exit;
}

/* ================= AJAX: CANCEL ORDER ITEM (SOFT CANCEL + REFUND + LEDGER) ================= */
if (isset($_POST['ajax']) && $_POST['ajax'] === 'cancel_order') {
    header('Content-Type: application/json');
    $id = (int) ($_POST['id'] ?? 0);

    mysqli_begin_transaction($myDB);
    try {
        $res = mysqli_query($myDB, "
            SELECT oi.id, oi.price, oi.quantity, oi.status, o.student_id
            FROM rrsv_food_order_items oi
            JOIN rrsv_food_orders o ON o.id = oi.order_id
            WHERE oi.id = $id AND o.student_id = '$teacher_key'
            FOR UPDATE
        ");
        $row = $res ? mysqli_fetch_assoc($res) : null;

        if (!$row) {
            throw new Exception('Order item not found');
        }
        if ($row['status'] === 'Cancelled') {
            mysqli_commit($myDB);
            echo json_encode(['status' => 'ok', 'msg' => 'Already cancelled']);
            exit;
        }

        $refund = (float) $row['price'] * (int) $row['quantity'];

        mysqli_query($myDB, "UPDATE rrsv_food_order_items SET status = 'Cancelled' WHERE id = $id");
        mysqli_query($myDB, "UPDATE rrsv_food_wallet SET balance = balance + $refund WHERE student_id = '$teacher_key'");

        $txn_id = generateTeacherTxnId($myDB);
        $desc = mysqli_real_escape_string($myDB, 'Food order cancelled by Admin (Item #' . $id . ')');
        mysqli_query($myDB, "
            INSERT INTO rrsv_food_wallet_ledger (student_id, tns_id, amount, type, description, created_at, is_delete)
            VALUES ('$teacher_key', '$txn_id', $refund, 'Credit', '$desc', NOW(), 'No')
        ");

        mysqli_commit($myDB);
        echo json_encode(['status' => 'ok', 'msg' => 'Order cancelled and ₹' . number_format($refund, 2) . ' refunded']);
    } catch (Exception $e) {
        mysqli_rollback($myDB);
        echo json_encode(['status' => 'error', 'msg' => $e->getMessage()]);
    }
    exit;
}

/* ================= WALLET BALANCE ================= */
$walletRes = mysqli_query($myDB, "SELECT balance FROM rrsv_food_wallet WHERE student_id = '$teacher_key'");
$wallet = $walletRes ? mysqli_fetch_assoc($walletRes) : null;
$balance = isset($wallet['balance']) ? (float) $wallet['balance'] : 0.0;

$days = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
$meals = ['Breakfast', 'Lunch', 'Dinner', 'Tiffin'];
$today = date('Y-m-d');

/* ================= POST: SUBMIT ORDERS ================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_orders'])) {
    $activeTab = 'food_order';
    $start_date = trim($_POST['start_date'] ?? '');
    $end_date = trim($_POST['end_date'] ?? '');
    $orders = $_POST['orders'] ?? [];

    if ($start_date === '' || $end_date === '') {
        $error = "Please select both start date and end date.";
    } elseif ($end_date < $start_date) {
        $error = "End date cannot be earlier than start date.";
    } elseif (empty($orders)) {
        $error = "Please select at least one food item before placing order.";
    } else {
        $period = new DatePeriod(
            new DateTime($start_date),
            new DateInterval('P1D'),
            (new DateTime($end_date))->modify('+1 day')
        );

        $items = [];
        $total = 0.0;

        foreach ($period as $d) {
            $date = $d->format('Y-m-d');
            $day = $d->format('l');

            if (!empty($orders[$day])) {
                foreach ($orders[$day] as $meal => $food_ids) {
                    $mealEsc = mysqli_real_escape_string($myDB, $meal);
                    $chkRes = mysqli_query($myDB, "
                        SELECT COUNT(*) AS c
                        FROM rrsv_food_order_items oi
                        JOIN rrsv_food_orders o ON o.id = oi.order_id
                        WHERE o.student_id = '$teacher_key'
                          AND oi.order_date = '$date'
                          AND oi.meal_type = '$mealEsc'
                          AND oi.status = 'Confirmed'
                    ");
                    $chk = $chkRes ? mysqli_fetch_assoc($chkRes) : ['c' => 0];

                    if ((int) $chk['c'] > 0) {
                        $error = "Already ordered $meal on " . date('d-m-Y', strtotime($date));
                        break 2;
                    }

                    foreach ($food_ids as $fid) {
                        $fidInt = (int) $fid;
                        $pRes = mysqli_query($myDB, "SELECT price FROM rrsv_menu_package WHERE id = $fidInt LIMIT 1");
                        $p = $pRes ? mysqli_fetch_assoc($pRes) : null;
                        if ($p) {
                            $price = (float) $p['price'];
                            $total += $price;
                            $items[] = [$fidInt, $mealEsc, $date, $price];
                        }
                    }
                }
            }
        }

        if ($error === '') {
            if (empty($items) || $total <= 0) {
                $error = "No items selected for the chosen date range.";
            } else {
                mysqli_begin_transaction($myDB);
                try {
                    $wRes = mysqli_query($myDB, "
                        SELECT balance FROM rrsv_food_wallet WHERE student_id = '$teacher_key' FOR UPDATE
                    ");
                    $wRow = $wRes ? mysqli_fetch_assoc($wRes) : null;
                    $lockedBalance = isset($wRow['balance']) ? (float) $wRow['balance'] : 0.0;

                    if ($total > $lockedBalance) {
                        throw new Exception("Insufficient wallet balance. Required: ₹" . number_format($total, 2) . ", Available: ₹" . number_format($lockedBalance, 2));
                    }

                    $sdEsc = mysqli_real_escape_string($myDB, $start_date);
                    $edEsc = mysqli_real_escape_string($myDB, $end_date);

                    mysqli_query($myDB, "
                        INSERT INTO rrsv_food_orders (student_id, start_date, end_date, total_amount, status)
                        VALUES ('$teacher_key', '$sdEsc', '$edEsc', $total, 'Confirmed')
                    ");
                    $oid = mysqli_insert_id($myDB);

                    foreach ($items as $item) {
                        mysqli_query($myDB, "
                            INSERT INTO rrsv_food_order_items (order_id, food_id, meal_type, order_date, price, quantity, status)
                            VALUES ($oid, {$item[0]}, '{$item[1]}', '{$item[2]}', {$item[3]}, 1, 'Confirmed')
                        ");
                    }

                    mysqli_query($myDB, "
                        UPDATE rrsv_food_wallet
                        SET balance = balance - $total
                        WHERE student_id = '$teacher_key'
                    ");

                    $txn_id = generateTeacherTxnId($myDB);
                    mysqli_query($myDB, "
                        INSERT INTO rrsv_food_wallet_ledger (student_id, tns_id, amount, type, description)
                        VALUES ('$teacher_key', '$txn_id', $total, 'Debit', 'Food Order')
                    ");

                    mysqli_commit($myDB);
                    $balance = $lockedBalance - $total;
                    $success = "Order placed successfully. Total ₹" . number_format($total, 2);
                } catch (Exception $e) {
                    mysqli_rollback($myDB);
                    $error = $e->getMessage();
                }
            }
        }
    }
}

/* ================= CALENDAR DATA ================= */
$events = [];
$evQ = mysqli_query($myDB, "
    SELECT oi.order_date, oi.meal_type, SUM(oi.price * oi.quantity) AS total
    FROM rrsv_food_order_items oi
    JOIN rrsv_food_orders o ON o.id = oi.order_id
    WHERE o.student_id = '$teacher_key' AND oi.status = 'Confirmed'
    GROUP BY oi.order_date, oi.meal_type
");

if ($evQ) {
    while ($r = mysqli_fetch_assoc($evQ)) {
        if ($r['meal_type'] === 'Breakfast') {
            $color = '#22c55e';
        } elseif ($r['meal_type'] === 'Lunch') {
            $color = '#f97316';
        } elseif ($r['meal_type'] === 'Dinner') {
            $color = '#6366f1';
        } elseif ($r['meal_type'] === 'Tiffin') {
            $color = '#14b8a6';
        } else {
            $color = '#64748b';
        }

        $events[] = [
            'title' => $r['meal_type'] . ' ₹' . $r['total'],
            'start' => $r['order_date'],
            'backgroundColor' => $color
        ];
    }
}
?>
<style>
.hide-checkbox { display: none !important; }
.errorWrap {
    padding: 10px;
    margin: 0 0 20px 0;
    background: #dd3d36;
    color: #fff;
    box-shadow: 0 1px 1px 0 rgba(0, 0, 0, .1);
}
.succWrap {
    padding: 10px;
    margin: 0 0 20px 0;
    background: #5cb85c;
    color: #fff;
    box-shadow: 0 1px 1px 0 rgba(0, 0, 0, .1);
}
.boxed-tabs {
    border-bottom: none;
    margin-bottom: 0;
}
.boxed-tabs > li {
    margin-bottom: 20px;
    margin-right: 6px;
}
.boxed-tabs > li > a {
    border: 1px solid #e5e5e5;
    border-bottom: none;
    background: #15698f;
    color: #fbf9f6;
    padding: 10px 18px;
    font-weight: 600;
    border-radius: 6px 6px 0 0;
}
.boxed-tabs > li.active > a,
.boxed-tabs > li.active > a:hover,
.boxed-tabs > li.active > a:focus {
    background: #0b58a1;
    color: #f7f8f8;
    border-color: #e5e5e5;
}
.boxed-tabs > li > a:hover {
    background: #bc5cad;
}
.wallet-badge {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    background: rgba(255,255,255,.15);
    padding: 8px 14px;
    border-radius: 20px;
    font-weight: 600;
}
.wallet-amount { font-size: 15px; }
@media (max-width: 768px) {
    .text-right { text-align: left !important; }
    .mt-10-sm { margin-top: 10px; }
}
.m-24 { margin-top: 24px; }
.ml-5 { margin-left: 5px !important; }
.mt-5 { margin-top: 5px !important; }
.p-5 { padding: 5px !important; }
</style>

<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/4.7.0/css/font-awesome.min.css">
<link href="https://cdn.jsdelivr.net/npm/fullcalendar@6.1.8/index.global.min.css" rel="stylesheet">
<script src="https://cdn.jsdelivr.net/npm/fullcalendar@6.1.8/index.global.min.js"></script>
<link href='<?php echo BASE_URL; ?>libray/DataTables/datatables.min.css' rel='stylesheet' type='text/css'>

<?php include('../../include/header.php'); ?>
<div class="main-panel">
    <div class="content-wrapper">

        <div class="card">
            <div class="card-body bg-primary">
                <div class="row align-items-center">
                    <div class="col-md-8 col-sm-12">
                        <h3 class="m-0 font-weight-bold">
                            🍽️ Teacher Food &amp; Orders
                        </h3>
                        <small class="text-light">
                            <?= htmlspecialchars($teacher['full_name'] ?? 'Unknown Teacher') ?> (<?= htmlspecialchars($teacher_key) ?>)
                        </small>
                    </div>
                    <div class="col-md-4 col-sm-12 text-right mt-10-sm">
                        <div class="wallet-badge">
                            <svg height="26" width="26" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                                <path d="M22.005 6h-7a6 6 0 0 0 0 12h7v2a1 1 0 0 1-1 1h-18a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1h18a1 1 0 0 1 1 1v2Zm-7 2h8v8h-8a4 4 0 1 1 0-8Zm0 3v2h3v-2h-3Z"
                                      fill="currentColor"/>
                            </svg>
                            <span class="wallet-amount">
                                ₹ <span id="walletBalance"><?= number_format($balance, 2) ?></span>
                            </span>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-12 grid-margin">
            <div class="card">
                <div class="card-body">

                    <ul class="nav nav-tabs boxed-tabs">
                        <li class="<?= $activeTab === 'recharge' ? 'active' : '' ?>">
                            <a href="#recharge" data-toggle="tab">RECHARGE</a>
                        </li>
                        <li>
                            <a href="#recharge_history" data-toggle="tab">RECHARGE HISTORY</a>
                        </li>
                        <li class="<?= $activeTab === 'food_order' ? 'active' : '' ?>">
                            <a href="#food_order" data-toggle="tab">FOOD ORDER 📅</a>
                        </li>
                        <li>
                            <a href="#d_order" role="tab" data-toggle="tab">Calendar Order 📅</a>
                        </li>
                        <li>
                            <a href="#order_summary" data-toggle="tab">ORDER SUMMARY</a>
                        </li>
                        <li>
                            <a href="#wallet_ledger" data-toggle="tab">YOUR TRANSACTIONS</a>
                        </li>
                    </ul>

                    <div class="tab-content" style="margin-top:20px;">

                        <!-- TAB 1: RECHARGE -->
                        <div class="tab-pane <?= $activeTab === 'recharge' ? 'active' : '' ?>" id="recharge">
                            <?php if ($success !== '' && $activeTab === 'recharge') { ?>
                                <div class="succWrap"><?= htmlspecialchars($success) ?></div>
                            <?php } ?>
                            <?php if ($error !== '' && $activeTab === 'recharge') { ?>
                                <div class="errorWrap"><?= htmlspecialchars($error) ?></div>
                            <?php } ?>

                            <form method="post">
                                <input type="hidden" name="token" value="<?= htmlspecialchars($_SESSION['token']) ?>">
                                <input type="hidden" name="teacher_id" value="<?= htmlspecialchars($teacher_key) ?>">

                                <div class="form-group mb-2 row">
                                    <div class="col-md-3">
                                        <label>Amount</label>
                                        <input type="number" step="0.01" min="1" name="amount" class="form-control" required>
                                    </div>
                                </div>
                                <div class="form-group mb-2 row">
                                    <div class="col-md-3">
                                        <label>Note</label>
                                        <input type="text" name="note" class="form-control" value="Wallet Recharge" readonly>
                                    </div>
                                </div>
                                <div class="form-group mb-2 row">
                                    <div class="col-md-2" style="margin-top:25px;">
                                        <button class="btn btn-success" name="recharge">Recharge</button>
                                    </div>
                                </div>
                            </form>
                        </div>

                        <!-- TAB 2: RECHARGE HISTORY -->
                        <div class="tab-pane table-responsive" id="recharge_history">
                            <table class="table table-striped table-bordered">
                                <thead>
                                    <tr>
                                        <th>#</th>
                                        <th>Teacher</th>
                                        <th>Amount</th>
                                        <th>Type</th>
                                        <th>Description</th>
                                        <th>Date</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php
                                    $i = 1;
                                    $rq = mysqli_query($myDB, "
                                        SELECT l.*, t.full_name
                                        FROM rrsv_food_wallet_ledger l
                                        JOIN rrsv_teacher t ON CONCAT('TCH-', t.id) = l.student_id
                                        WHERE l.type = 'Credit'
                                          AND l.student_id = '$teacher_key'
                                          AND l.is_delete = 'No'
                                          AND l.description = 'Wallet Recharge'
                                        ORDER BY l.created_at DESC
                                    ");
                                    if ($rq) {
                                        while ($r = mysqli_fetch_assoc($rq)) {
                                            ?>
                                            <tr>
                                                <td><?= $i++ ?></td>
                                                <td><?= htmlspecialchars($r['full_name']) ?></td>
                                                <td><?= number_format((float) $r['amount'], 2) ?></td>
                                                <td><?= htmlspecialchars($r['type']) ?></td>
                                                <td><?= htmlspecialchars($r['description']) ?></td>
                                                <td><?= date('d-m-Y h:i A', strtotime($r['created_at'])) ?></td>
                                            </tr>
                                            <?php
                                        }
                                    }
                                    ?>
                                </tbody>
                            </table>
                        </div>

                        <!-- TAB 3: FOOD ORDER -->
                        <div class="tab-pane table-responsive <?= $activeTab === 'food_order' ? 'active' : '' ?>" id="food_order">
                            <?php if ($success !== '' && $activeTab === 'food_order') { ?>
                                <div class="succWrap"><?= htmlspecialchars($success) ?></div>
                            <?php } ?>
                            <?php if ($error !== '' && $activeTab === 'food_order') { ?>
                                <div class="errorWrap"><?= htmlspecialchars($error) ?></div>
                            <?php } ?>

                            <form method="post" id="foodOrderForm">
                                <div class="row mb-3 align-items-center">
                                    <div class="col-md-4 d-flex align-items-center">
                                        <label class="me-2 mb-0 fw-bold">Start Date:</label>
                                        <input type="date" id="start_date" name="start_date" class="form-control" required min="<?= $today ?>">
                                    </div>
                                    <div class="col-md-4 d-flex align-items-center">
                                        <label class="me-2 mb-0 fw-bold">End Date:</label>
                                        <input type="date" id="end_date" name="end_date" class="form-control" required min="<?= $today ?>">
                                    </div>
                                    <div class="col-md-4 m-24">
                                        <button type="submit" name="submit_orders" class="btn btn-primary w-100">
                                            Place Orders
                                        </button>
                                    </div>
                                </div>

                                <table class="table table-striped table-bordered mt-3">
                                    <tr>
                                        <th>Day</th>
                                        <?php foreach ($meals as $m): ?>
                                            <th>
                                                <?= htmlspecialchars($m) ?>
                                                <input type="checkbox" class="meal-check-all ml-5 mt-5 p-5" data-meal="<?= htmlspecialchars($m) ?>">
                                            </th>
                                        <?php endforeach; ?>
                                    </tr>
                                    <?php foreach ($days as $day): ?>
                                        <tr>
                                            <td><b><?= htmlspecialchars($day) ?></b></td>
                                            <?php foreach ($meals as $meal): ?>
                                                <td>
                                                    <?php
                                                    $dayEsc = mysqli_real_escape_string($myDB, $day);
                                                    $mealEsc = mysqli_real_escape_string($myDB, $meal);
                                                    $qm = mysqli_query($myDB, "
                                                        SELECT p.id, p.package_name, p.price
                                                        FROM rrsv_menu_package p
                                                        JOIN rrsv_food_daily_menu d ON d.food_id = p.id
                                                        WHERE d.day_name = '$dayEsc'
                                                          AND d.meal_type = '$mealEsc'
                                                          AND (d.status IS NULL OR d.status = 'Active')
                                                    ");
                                                    if ($qm) {
                                                        while ($r = mysqli_fetch_assoc($qm)) {
                                                            $pkgName = htmlspecialchars($r['package_name']);
                                                            $pkgPrice = number_format((float) $r['price'], 2);
                                                            echo "<div>
                                                                <input type='checkbox' class='meal-checkbox hide-checkbox' data-meal='" . htmlspecialchars($meal) . "' name='orders[$day][$meal][]' value='{$r['id']}'>
                                                                {$pkgName} ₹{$pkgPrice}
                                                            </div>";
                                                        }
                                                    }
                                                    ?>
                                                </td>
                                            <?php endforeach; ?>
                                        </tr>
                                    <?php endforeach; ?>
                                </table>
                            </form>
                        </div>

                        <!-- TAB 4: CALENDAR ORDER -->
                        <div class="tab-pane table-responsive" id="d_order">
                            <h3>Orders Calendar</h3>
                            <div id="calendar" style="max-width: 100%; margin: 20px auto;"></div>

                            <div class="modal fade" id="orderModal">
                                <div class="modal-dialog">
                                    <div class="modal-content">
                                        <div class="modal-header">
                                            <h5 class="modal-title">Orders on <span id="orderModalDate"></span></h5>
                                            <button type="button" class="close" data-dismiss="modal">&times;</button>
                                        </div>
                                        <div class="modal-body" id="orderBody"></div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- TAB 5: ORDER SUMMARY -->
                        <div class="tab-pane table-responsive" id="order_summary">
                            <table class="table table-striped table-bordered">
                                <thead>
                                    <tr>
                                        <th>#</th>
                                        <th>Food Package</th>
                                        <th>Meal</th>
                                        <th>Status</th>
                                        <th>Date</th>
                                        <th class="text-right">Rate</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php
                                    $i = 1;
                                    $grandTotal = 0;
                                    $currentOrder = 0;

                                    $oq = mysqli_query($myDB, "
                                        SELECT
                                            i.id,
                                            o.id AS order_id,
                                            o.created_at,
                                            i.order_date,
                                            i.meal_type,
                                            i.price,
                                            i.quantity,
                                            (i.price * i.quantity) AS item_total,
                                            i.status,
                                            m.package_name
                                        FROM rrsv_food_orders o
                                        JOIN rrsv_food_order_items i ON i.order_id = o.id
                                        JOIN rrsv_menu_package m ON m.id = i.food_id
                                        WHERE o.student_id = '$teacher_key'
                                        ORDER BY o.id DESC, i.order_date ASC
                                    ");

                                    if ($oq) {
                                        while ($r = mysqli_fetch_assoc($oq)) {
                                            if ($currentOrder != $r['order_id']) {
                                                echo "<tr style='background:#e9ecef;font-weight:bold'>
                                                    <td colspan='6'>
                                                        🧾 Order #{$r['order_id']} | Created: " . date('d-m-Y h:i A', strtotime($r['created_at'])) . "
                                                    </td>
                                                </tr>";
                                                $currentOrder = $r['order_id'];
                                            }

                                            if ($r['status'] === 'Confirmed') {
                                                $grandTotal += (float) $r['item_total'];
                                            }
                                            ?>
                                            <tr>
                                                <td><?= $i++ ?></td>
                                                <td><?= htmlspecialchars($r['package_name']) ?></td>
                                                <td><?= htmlspecialchars($r['meal_type']) ?></td>
                                                <td>
                                                    <?php if ($r['status'] === 'Cancelled') { ?>
                                                        <span class="badge badge-danger">Cancelled</span>
                                                    <?php } else { ?>
                                                        <span class="badge badge-success">Confirmed</span>
                                                        <button type="button" class="btn btn-danger btn-xs" onclick="cancelOrder(<?= (int) $r['id'] ?>)">✖</button>
                                                    <?php } ?>
                                                </td>
                                                <td><?= date('d-m-Y', strtotime($r['order_date'])) ?></td>
                                                <td class="text-right">
                                                    <?php if ($r['status'] === 'Cancelled') { ?>
                                                        <span class="text-success">+ <?= number_format((float) $r['price'], 2) ?></span>
                                                    <?php } else { ?>
                                                        <span class="text-danger">- <?= number_format((float) $r['price'], 2) ?></span>
                                                    <?php } ?>
                                                </td>
                                            </tr>
                                            <?php
                                        }
                                    }
                                    ?>
                                    <tr style="background:#d1ecf1;font-weight:bold">
                                        <td colspan="5" class="text-right">ORDER TOTAL</td>
                                        <td class="text-right">₹ <?= number_format($grandTotal, 2) ?></td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>

                        <!-- TAB 6: WALLET LEDGER / TRANSACTIONS -->
                        <div class="tab-pane table-responsive" id="wallet_ledger">
                            <table class="table table-bordered table-striped">
                                <thead>
                                    <tr>
                                        <th>#</th>
                                        <th>Date</th>
                                        <th>Description</th>
                                        <th class="text-right">Rs (₹)</th>
                                        <th>Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php
                                    $i = 1;
                                    $creditTotal = 0;
                                    $debitTotal = 0;

                                    $lq = mysqli_query($myDB, "
                                        SELECT l.*
                                        FROM rrsv_food_wallet_ledger l
                                        WHERE l.student_id = '$teacher_key'
                                          AND l.is_delete = 'No'
                                        ORDER BY l.created_at ASC
                                    ");

                                    if ($lq && mysqli_num_rows($lq) > 0) {
                                        while ($r = mysqli_fetch_assoc($lq)) {
                                            if ($r['type'] === 'Credit') {
                                                $creditTotal += (float) $r['amount'];
                                            } else {
                                                $debitTotal += (float) $r['amount'];
                                            }
                                            ?>
                                            <tr>
                                                <td><?= $i++ ?></td>
                                                <td><?= date('d-m-Y h:i A', strtotime($r['created_at'])) ?></td>
                                                <td><?= htmlspecialchars($r['description']) ?></td>
                                                <td class="text-right">
                                                    <?php if ($r['type'] === 'Credit') { ?>
                                                        <span class="text-success">+ <?= number_format((float) $r['amount'], 2) ?></span>
                                                    <?php } else { ?>
                                                        <span class="text-danger">- <?= number_format((float) $r['amount'], 2) ?></span>
                                                    <?php } ?>
                                                </td>
                                                <td>
                                                    <?php if ($r['type'] === 'Credit' && $r['description'] === 'Wallet Recharge') { ?>
                                                        <button
                                                            class="btn btn-danger btn-xs delete-ledger text-white"
                                                            data-id="<?= (int) $r['id'] ?>"
                                                            data-amount="<?= htmlspecialchars($r['amount']) ?>"
                                                            data-type="<?= htmlspecialchars($r['type']) ?>">
                                                            <i class="fa fa-trash"></i>
                                                        </button>
                                                    <?php } ?>
                                                </td>
                                            </tr>
                                            <?php
                                        }
                                        $ledgerBalance = $creditTotal - $debitTotal;
                                        ?>
                                        <tr style="background:#fff3cd;font-weight:bold">
                                            <td colspan="5" class="text-success text-right">
                                                Current Balance : <b>₹ <?= number_format($ledgerBalance, 2) ?></b>
                                            </td>
                                        </tr>
                                        <?php
                                    }
                                    ?>
                                </tbody>
                            </table>
                        </div>

                    </div>
                </div>
            </div>
        </div>

    </div>
</div>

<script src="https://maxcdn.bootstrapcdn.com/bootstrap/3.4.1/js/bootstrap.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script src="<?php echo BASE_URL; ?>libray/DataTables/datatables.min.js"></script>

<script>
let calendar;
let calendarLoaded = false;

$('a[href="#d_order"]').on('shown.bs.tab', function () {
    if (calendarLoaded) {
        calendar.updateSize();
        return;
    }

    calendar = new FullCalendar.Calendar(document.getElementById('calendar'), {
        initialView: 'dayGridMonth',
        height: 'auto',
        headerToolbar: {
            left: 'prev,next today',
            center: 'title',
            right: ''
        },
        events: <?= json_encode($events) ?>,
        eventClick: function (info) {
            let date = info.event.startStr.split('T')[0];
            $('#orderModalDate').text(date);
            $('#orderModal').modal('show');
            $('#orderBody').html('<div class="text-center text-muted">Loading...</div>');

            $.get(
                '?ajax=get_orders&date=' + encodeURIComponent(date) + '&teacher_id=<?= urlencode($teacher_key) ?>',
                function (res) {
                    if (res.error) {
                        $('#orderBody').html('<div class="text-danger">Unable to load orders.</div>');
                        return;
                    }
                    let html = '<table class="table table-bordered table-striped"><thead><tr><th>Meal</th><th>Package</th><th>Price</th><th>Action</th></tr></thead><tbody>';
                    if (!res || res.length === 0) {
                        html += '<tr><td colspan="4" class="text-center text-muted">No confirmed orders for this date</td></tr>';
                    } else {
                        res.forEach(o => {
                            html += `
                                <tr>
                                    <td>${o.meal_type}</td>
                                    <td>${o.package_name}</td>
                                    <td>₹${parseFloat(o.price).toFixed(2)}</td>
                                    <td><button class="btn btn-danger btn-xs" onclick="cancelOrder(${o.id})">✖ Cancel</button></td>
                                </tr>
                            `;
                        });
                    }
                    html += '</tbody></table>';
                    $('#orderBody').html(html);
                },
                'json'
            );
        }
    });

    calendar.render();
    calendarLoaded = true;
});

function cancelOrder(id) {
    Swal.fire({
        title: 'Cancel Order Item?',
        text: 'This will refund the amount back to the teacher wallet.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Yes, cancel it'
    }).then((result) => {
        if (!result.isConfirmed) return;
        $.post(
            window.location.href,
            { ajax: 'cancel_order', id: id },
            function (res) {
                if (res && res.status === 'ok') {
                    Swal.fire('Cancelled!', res.msg, 'success').then(() => location.reload());
                } else {
                    Swal.fire('Error', (res && res.msg) ? res.msg : 'Cancel failed', 'error');
                }
            },
            'json'
        );
    });
}

function refreshBalance() {
    $.ajax({
        url: 'get_balance.php',
        type: 'GET',
        data: { student_id: '<?= $teacher_key ?>' },
        dataType: 'json',
        success: function (res) {
            if (res && res.balance !== undefined) {
                $('#walletBalance').text(parseFloat(res.balance).toFixed(2));
            }
        }
    });
}

refreshBalance();
setInterval(refreshBalance, 5000);

$(document).ready(function () {
    setTimeout(function () {
        $('.succWrap').slideUp('slow');
    }, 3000);
});

$(document).on('change', '.meal-check-all', function () {
    let meal = $(this).data('meal');
    let checked = $(this).is(':checked');
    $('.meal-checkbox[data-meal="' + meal + '"]').prop('checked', checked);
});

$(document).on('submit', '#foodOrderForm', function (e) {
    let checked = $('.meal-checkbox:checked').length;
    if (checked === 0) {
        Swal.fire({
            icon: 'warning',
            title: 'No Food Selected',
            text: 'Please select at least one food item before placing order'
        });
        e.preventDefault();
        return false;
    }
});

$(document).on('click', '.delete-ledger', function () {
    let id = $(this).data('id');
    let btn = $(this);

    Swal.fire({
        title: 'Delete Ledger?',
        text: 'Enter admin password',
        input: 'password',
        inputPlaceholder: 'Admin Password',
        showCancelButton: true,
        confirmButtonText: 'Delete',
        confirmButtonColor: '#d33',
        cancelButtonText: 'Cancel'
    }).then((result) => {
        if (!result.isConfirmed) return;
        let password = result.value;
        if (!password) {
            Swal.fire('Error', 'Password required', 'error');
            return;
        }

        $.ajax({
            url: window.location.href,
            type: 'POST',
            dataType: 'json',
            data: { ajax: 'delete_ledger', id: id, password: password },
            success: function (res) {
                if (res.status === 'success') {
                    Swal.fire({
                        icon: 'success',
                        title: 'Deleted!',
                        text: 'Ledger removed successfully',
                        timer: 1500,
                        showConfirmButton: false
                    });
                    btn.closest('tr').fadeOut(300, function () {
                        $(this).remove();
                        refreshBalance();
                    });
                } else {
                    Swal.fire('Error', res.msg || 'Delete failed', 'error');
                }
            },
            error: function () {
                Swal.fire('Error', 'Server error occurred', 'error');
            }
        });
    });
});
</script>
<?php include('../../include/footer.php'); ?>
