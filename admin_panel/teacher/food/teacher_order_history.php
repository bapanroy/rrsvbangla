<?php
date_default_timezone_set('Asia/Kolkata');
session_start();

include '../../../include/config.php';
include '../../dbcon.php';

// Access Control: Only logged-in teachers can access
if (!isset($_SESSION['user_data']) || ($_SESSION['role'] ?? '') !== 'teacher') {
    header("Location: ../../index.php?error=Unauthorized Access");
    exit;
}

$teacher_raw_id = (int) ($_SESSION['user_id'] ?? ($_SESSION['user_data']['id'] ?? 0));
if ($teacher_raw_id <= 0) {
    header("Location: ../../index.php?error=Unauthorized Access");
    exit;
}

$teacher_key = mysqli_real_escape_string($con, 'TCH-' . $teacher_raw_id);
$tch_res = mysqli_query($con, "SELECT id, full_name, tech_phone_no, email FROM rrsv_teacher WHERE id = $teacher_raw_id LIMIT 1");
$teacher = $tch_res ? mysqli_fetch_assoc($tch_res) : null;
if (!$teacher) {
    $teacher = [
        'id' => $teacher_raw_id,
        'full_name' => $_SESSION['user_data']['full_name'] ?? 'Teacher',
        'tech_phone_no' => $_SESSION['user_data']['tech_phone_no'] ?? '',
        'email' => $_SESSION['user_data']['email'] ?? ''
    ];
}

if (empty($_SESSION['teacher_food_token'])) {
    $_SESSION['teacher_food_token'] = bin2hex(random_bytes(32));
}

function generateTeacherTxnId($con)
{
    for ($attempt = 0; $attempt < 5; $attempt++) {
        $candidate = 'TXN' . date('ymdHis') . str_pad((string) mt_rand(0, 99), 2, '0', STR_PAD_LEFT);
        $chk = mysqli_query($con, "SELECT id FROM rrsv_food_wallet_ledger WHERE tns_id = '$candidate' LIMIT 1");
        if (!$chk || mysqli_num_rows($chk) === 0) {
            return $candidate;
        }
    }
    return 'TXN' . substr((string) round(microtime(true) * 1000), -13) . mt_rand(10, 99);
}

$success = '';
$error = '';
$activeTab = 'recharge';

/* ================= AJAX: GET ORDERS BY DATE ================= */
if (isset($_GET['ajax']) && $_GET['ajax'] === 'get_orders') {
    header('Content-Type: application/json');
    $date = mysqli_real_escape_string($con, $_GET['date'] ?? '');

    $q = mysqli_query($con, "
        SELECT oi.id, oi.meal_type, oi.order_date, p.package_name, oi.price
        FROM rrsv_food_order_items oi
        JOIN rrsv_food_orders o ON o.id = oi.order_id
        JOIN rrsv_menu_package p ON p.id = oi.food_id
        WHERE o.student_id = '$teacher_key'
          AND oi.order_date = '$date'
          AND oi.status = 'Confirmed'
        ORDER BY FIELD(oi.meal_type, 'Breakfast', 'Lunch', 'Tiffin', 'Dinner'), oi.meal_type
    ");

    $tomorrowTs = strtotime(date('Y-m-d', strtotime('+1 day')));
    $data = [];
    if ($q) {
        while ($r = mysqli_fetch_assoc($q)) {
            $r['can_cancel'] = (strtotime($r['order_date']) >= $tomorrowTs);
            $data[] = $r;
        }
    }
    echo json_encode($data);
    exit;
}

/* ================= POST: WALLET RECHARGE ================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['recharge'])) {
    $activeTab = 'recharge';
    if (!isset($_POST['token'], $_SESSION['teacher_food_token']) || !hash_equals($_SESSION['teacher_food_token'], $_POST['token'])) {
        $error = "Invalid or expired request. Please try again.";
    } else {
        $_SESSION['teacher_food_token'] = bin2hex(random_bytes(32));

        $amount = (float) ($_POST['amount'] ?? 0);
        $note = mysqli_real_escape_string($con, trim($_POST['note'] ?? 'Wallet Recharge'));
        if ($note === '') {
            $note = 'Wallet Recharge';
        }

        if ($amount <= 0) {
            $error = "Please enter a valid positive amount.";
        } else {
            mysqli_begin_transaction($con);
            try {
                $check = mysqli_query($con, "
                    SELECT balance
                    FROM rrsv_food_wallet
                    WHERE student_id = '$teacher_key'
                    FOR UPDATE
                ");

                if (!$check || mysqli_num_rows($check) == 0) {
                    $wRes = mysqli_query($con, "
                        INSERT INTO rrsv_food_wallet (student_id, balance)
                        VALUES ('$teacher_key', $amount)
                    ");
                } else {
                    $wRes = mysqli_query($con, "
                        UPDATE rrsv_food_wallet
                        SET balance = balance + $amount
                        WHERE student_id = '$teacher_key'
                    ");
                }
                if (!$wRes) {
                    throw new Exception('Wallet update failed');
                }

                $txn_id = generateTeacherTxnId($con);
                $lRes = mysqli_query($con, "
                    INSERT INTO rrsv_food_wallet_ledger (student_id, tns_id, amount, type, description)
                    VALUES ('$teacher_key', '$txn_id', $amount, 'Credit', '$note')
                ");
                if (!$lRes) {
                    throw new Exception('Ledger insert failed');
                }

                mysqli_commit($con);
                $success = "Wallet recharged successfully (₹" . number_format($amount, 2) . ")";
            } catch (Exception $e) {
                mysqli_rollback($con);
                $error = "Recharge failed: " . $e->getMessage();
            }
        }
    }
}

/* ================= WALLET BALANCE ================= */
$walletRes = mysqli_query($con, "SELECT balance FROM rrsv_food_wallet WHERE student_id = '$teacher_key'");
$wallet = $walletRes ? mysqli_fetch_assoc($walletRes) : null;
$balance = isset($wallet['balance']) ? (float) $wallet['balance'] : 0.0;

$days = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
$meals = ['Breakfast', 'Lunch', 'Dinner', 'Tiffin'];
$tomorrow = date('Y-m-d', strtotime('+1 day'));

/* ================= POST: SUBMIT ORDERS ================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_orders'])) {
    $activeTab = 'food_order';
    $start_date = trim($_POST['start_date'] ?? '');
    $end_date = trim($_POST['end_date'] ?? '');
    $orders = $_POST['orders'] ?? [];

    if ($start_date === '' || $end_date === '') {
        $error = "Please select both start date and end date.";
    } elseif ($start_date < $tomorrow) {
        $error = "Orders must be placed at least 1 day in advance (starting from " . date('d-m-Y', strtotime($tomorrow)) . ").";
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
                    $mealEsc = mysqli_real_escape_string($con, $meal);
                    $chkRes = mysqli_query($con, "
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
                        $pRes = mysqli_query($con, "SELECT price FROM rrsv_menu_package WHERE id = $fidInt LIMIT 1");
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
                mysqli_begin_transaction($con);
                try {
                    $wRes = mysqli_query($con, "
                        SELECT balance
                        FROM rrsv_food_wallet
                        WHERE student_id = '$teacher_key'
                        FOR UPDATE
                    ");
                    $wRow = $wRes ? mysqli_fetch_assoc($wRes) : null;
                    $lockedBalance = isset($wRow['balance']) ? (float) $wRow['balance'] : 0.0;

                    if ($lockedBalance < $total) {
                        throw new Exception("Insufficient wallet balance. Required: ₹" . number_format($total, 2) . ", Available: ₹" . number_format($lockedBalance, 2));
                    }

                    $sdEsc = mysqli_real_escape_string($con, $start_date);
                    $edEsc = mysqli_real_escape_string($con, $end_date);

                    $oIns = mysqli_query($con, "
                        INSERT INTO rrsv_food_orders (student_id, start_date, end_date, total_amount, status)
                        VALUES ('$teacher_key', '$sdEsc', '$edEsc', $total, 'Confirmed')
                    ");
                    if (!$oIns) {
                        throw new Exception('Failed to create order');
                    }
                    $oid = mysqli_insert_id($con);

                    foreach ($items as $item) {
                        $iIns = mysqli_query($con, "
                            INSERT INTO rrsv_food_order_items (order_id, food_id, meal_type, order_date, price, quantity, status)
                            VALUES ($oid, {$item[0]}, '{$item[1]}', '{$item[2]}', {$item[3]}, 1, 'Confirmed')
                        ");
                        if (!$iIns) {
                            throw new Exception('Failed to save order item');
                        }
                    }

                    $wUpd = mysqli_query($con, "
                        UPDATE rrsv_food_wallet
                        SET balance = balance - $total
                        WHERE student_id = '$teacher_key'
                    ");
                    if (!$wUpd) {
                        throw new Exception('Failed to update wallet');
                    }

                    $txn_id = generateTeacherTxnId($con);
                    $lIns = mysqli_query($con, "
                        INSERT INTO rrsv_food_wallet_ledger (student_id, tns_id, amount, type, description)
                        VALUES ('$teacher_key', '$txn_id', $total, 'Debit', 'Food Order')
                    ");
                    if (!$lIns) {
                        throw new Exception('Failed to record transaction');
                    }

                    mysqli_commit($con);
                    $balance = $lockedBalance - $total;
                    $success = "Order placed successfully. Total ₹" . number_format($total, 2);
                } catch (Exception $e) {
                    mysqli_rollback($con);
                    $error = $e->getMessage();
                }
            }
        }
    }
}

/* ================= CALENDAR DATA ================= */
$events = [];
$evQ = mysqli_query($con, "
    SELECT oi.order_date, oi.meal_type, SUM(oi.price * oi.quantity) AS total
    FROM rrsv_food_order_items oi
    JOIN rrsv_food_orders o ON o.id = oi.order_id
    WHERE o.student_id = '$teacher_key'
      AND oi.status = 'Confirmed'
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
<!DOCTYPE html>
<html>
<?php include('../../header.php'); ?>
<body class="hold-transition skin-blue sidebar-mini">
<div class="wrapper">

    <!-- Header -->
    <header class="main-header">
        <a href="#" class="logo">
            <span class="logo-mini"><b>RRSV</b></span>
            <span class="logo-lg"><img src="<?php echo BASE_URL; ?>libray/images/logo.jpeg" style="height:100%;width:44px;border-radius:50%;"></span>
        </a>
        <?php include '../../top_navbar.php'; ?>
    </header>

    <!-- Sidebar -->
    <?php include '../../left_navbar.php'; ?>

    <!-- Content Wrapper -->
    <div class="content-wrapper">
        <section class="content">
            <div class="row">
                <div class="col-md-12">
                    <div class="box box-primary">
                        <div class="box-body">

                            <style>
                                #calendar {
                                    max-width: 900px;
                                    margin: 20px auto;
                                    background: #fff;
                                    padding: 20px;
                                    border-radius: 10px;
                                    min-height: 550px;
                                    box-shadow: 0 2px 8px rgba(0,0,0,0.1);
                                }
                                .m-24 { margin-top: 24px; }
                                .mt-4 { margin-top: 4px !important; }
                                .p-10 { padding: 10px !important; }
                                .p-5 { padding: 5px !important; }
                                .p-15 { padding: 15px !important; }
                                .ml-5 { margin-left: 5px !important; }
                                .mt-5 { margin-top: 5px !important; }
                                .hide-checkbox { display: none !important; }
                                .errorWrap {
                                    padding: 10px;
                                    margin: 0 0 15px 0;
                                    background: #dd3d36;
                                    color: #fff;
                                    border-radius: 4px;
                                    box-shadow: 0 1px 1px 0 rgba(0,0,0,.1);
                                }
                                .succWrap {
                                    padding: 10px;
                                    margin: 0 0 15px 0;
                                    background: #5cb85c;
                                    color: #fff;
                                    border-radius: 4px;
                                    box-shadow: 0 1px 1px 0 rgba(0,0,0,.1);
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
                                .boxed-tabs {
                                    border-bottom: 1px solid #e5e5e5;
                                    margin-bottom: 0;
                                    padding: 10px 5px 0 5px;
                                }
                                .boxed-tabs > li {
                                    margin-bottom: 8px;
                                    margin-right: 6px;
                                }
                                .boxed-tabs > li > a {
                                    border: 1px solid #e5e5e5;
                                    border-bottom: none;
                                    background: #15698f;
                                    color: #fbf9f6 !important;
                                    padding: 10px 18px;
                                    font-weight: 600;
                                    text-decoration: underline;
                                    border-radius: 6px 6px 0 0;
                                }
                                .boxed-tabs > li.active > a,
                                .boxed-tabs > li.active > a:hover,
                                .boxed-tabs > li.active > a:focus {
                                    background: #0b58a1;
                                    color: #ffffff !important;
                                    border-color: #0b58a1;
                                    text-decoration: underline;
                                }
                                .boxed-tabs > li > a:hover {
                                    background: #0d6efd;
                                    color: #fff !important;
                                }
                                .custom-table tbody tr:nth-child(odd) { background-color: #f1f5f9; }
                                .custom-table tbody tr:nth-child(even) { background-color: #e2e8f0; }
                                .custom-table tbody tr:hover { background-color: #cbd5e1 !important; }
                                @media (max-width: 768px) {
                                    .text-right { text-align: left !important; }
                                    .mt-10-sm { margin-top: 10px; }
                                }
                            </style>

                            <!-- Header Banner -->
                            <div class="panel-heading bg-primary text-white p-15" style="border-radius: 4px 4px 0 0;">
                                <div class="row align-items-center">
                                    <div class="col-md-8 col-sm-12">
                                        <h3 style="margin: 0; font-weight: bold;">
                                            🍽️ Order Your Healthy Food
                                        </h3>
                                        <small class="text-light">
                                            <?= htmlspecialchars($teacher['full_name']) ?> (<?= htmlspecialchars($teacher_key) ?>)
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

                            <div class="p-5" style="color: #dc3545;">
                                <strong>NB: Orders must be placed by 12:00 midnight on the previous day.</strong>
                            </div>

                            <!-- Tabs (exact 6 tabs matching student food module design) -->
                            <ul class="nav nav-tabs boxed-tabs" role="tablist">
                                <li class="<?= $activeTab === 'recharge' ? 'active' : '' ?>">
                                    <a href="#recharge" role="tab" data-toggle="tab">RECHARGE</a>
                                </li>
                                <li>
                                    <a href="#recharge_history" role="tab" data-toggle="tab">RECHARGE HISTORY</a>
                                </li>
                                <li class="<?= $activeTab === 'food_order' ? 'active' : '' ?>">
                                    <a href="#food_order" role="tab" data-toggle="tab">FOOD ORDER 📅</a>
                                </li>
                                <li>
                                    <a href="#d_order" role="tab" data-toggle="tab">Calendar Order 📅</a>
                                </li>
                                <li>
                                    <a href="#order_summary" role="tab" data-toggle="tab">ORDER SUMMARY</a>
                                </li>
                                <li>
                                    <a href="#wallet_ledger" role="tab" data-toggle="tab">YOUR TRANSACTIONS</a>
                                </li>
                            </ul>

                            <div class="tab-content" style="margin-top:20px;">

                                <!-- ================= TAB 1: RECHARGE ================= -->
                                <div class="tab-pane fade <?= $activeTab === 'recharge' ? 'active in' : '' ?>" id="recharge">
                                    <?php if ($success !== '' && $activeTab === 'recharge') { ?>
                                        <div class="succWrap"><?= htmlspecialchars($success) ?></div>
                                    <?php } ?>
                                    <?php if ($error !== '' && $activeTab === 'recharge') { ?>
                                        <div class="errorWrap"><?= htmlspecialchars($error) ?></div>
                                    <?php } ?>

                                    <form method="post">
                                        <input type="hidden" name="token" value="<?= htmlspecialchars($_SESSION['teacher_food_token']) ?>">
                                        <input type="hidden" name="teacher_id" value="<?= htmlspecialchars($teacher_key) ?>">

                                        <div class="form-group row">
                                            <div class="col-md-4">
                                                <label>Teacher</label>
                                                <input type="text" class="form-control" value="<?= htmlspecialchars($teacher['full_name'] . ' (' . $teacher_key . ')') ?>" readonly>
                                            </div>
                                        </div>
                                        <div class="form-group row">
                                            <div class="col-md-3">
                                                <label>Amount (₹)</label>
                                                <input type="number" step="0.01" min="1" name="amount" class="form-control" required>
                                            </div>
                                        </div>
                                        <div class="form-group row">
                                            <div class="col-md-3">
                                                <label>Note</label>
                                                <input type="text" name="note" class="form-control" value="Wallet Recharge" readonly>
                                            </div>
                                        </div>
                                        <div class="form-group row">
                                            <div class="col-md-2" style="margin-top:10px;">
                                                <button type="submit" class="btn btn-success" name="recharge">Recharge</button>
                                            </div>
                                        </div>
                                    </form>
                                </div>

                                <!-- ================= TAB 2: RECHARGE HISTORY ================= -->
                                <div class="tab-pane fade panel-body table-responsive" id="recharge_history">
                                    <table class="table table-bordered table-striped">
                                        <thead>
                                            <tr>
                                                <th>#</th>
                                                <th>Teacher</th>
                                                <th>Amount (₹)</th>
                                                <th>Type</th>
                                                <th>Description</th>
                                                <th>Date</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php
                                            $i = 1;
                                            $rq = mysqli_query($con, "
                                                SELECT l.*, t.full_name
                                                FROM rrsv_food_wallet_ledger l
                                                JOIN rrsv_teacher t ON CONCAT('TCH-', t.id) = l.student_id
                                                WHERE l.type = 'Credit'
                                                  AND l.student_id = '$teacher_key'
                                                  AND l.is_delete = 'No'
                                                  AND l.description = 'Wallet Recharge'
                                                ORDER BY l.created_at DESC
                                            ");
                                            if ($rq && mysqli_num_rows($rq) > 0) {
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
                                            } else {
                                                echo '<tr><td colspan="6" class="text-center text-muted">No recharge history found.</td></tr>';
                                            }
                                            ?>
                                        </tbody>
                                    </table>
                                </div>

                                <!-- ================= TAB 3: FOOD ORDER ================= -->
                                <div class="tab-pane fade <?= $activeTab === 'food_order' ? 'active in' : '' ?>" id="food_order">
                                    <?php if ($success !== '' && $activeTab === 'food_order') { ?>
                                        <div class="succWrap"><?= htmlspecialchars($success) ?></div>
                                    <?php } ?>
                                    <?php if ($error !== '' && $activeTab === 'food_order') { ?>
                                        <div class="errorWrap"><?= htmlspecialchars($error) ?></div>
                                    <?php } ?>

                                    <form method="post" id="foodOrderForm">
                                        <div class="row mb-3">
                                            <div class="col-md-4">
                                                <label><strong>Start Date:</strong></label>
                                                <input type="date" id="start_date" name="start_date" class="form-control" required min="<?= $tomorrow ?>">
                                            </div>
                                            <div class="col-md-4">
                                                <label><strong>End Date:</strong></label>
                                                <input type="date" id="end_date" name="end_date" class="form-control" required min="<?= $tomorrow ?>">
                                            </div>
                                        </div>

                                        <div class="panel-body table-responsive mt-5">
                                            <table class="table table-bordered table-striped mt-3 custom-table">
                                                <thead>
                                                    <tr>
                                                        <th>Day</th>
                                                        <?php foreach ($meals as $m): ?>
                                                            <th>
                                                                <?= htmlspecialchars($m) ?>
                                                                <input type="checkbox" class="meal-check-all ml-5" data-meal="<?= htmlspecialchars($m) ?>" title="Select all <?= htmlspecialchars($m) ?>">
                                                            </th>
                                                        <?php endforeach; ?>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    <?php foreach ($days as $day): ?>
                                                        <tr>
                                                            <td><b><?= htmlspecialchars($day) ?></b></td>
                                                            <?php foreach ($meals as $meal): ?>
                                                                <td>
                                                                    <?php
                                                                    $dayEsc = mysqli_real_escape_string($con, $day);
                                                                    $mealEsc = mysqli_real_escape_string($con, $meal);
                                                                    $qm = mysqli_query($con, "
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
                                                </tbody>
                                            </table>

                                            <div class="col-md-4 m-24" style="padding-left:0;">
                                                <button type="submit" name="submit_orders" class="btn btn-primary">
                                                    Place Orders
                                                </button>
                                            </div>
                                        </div>
                                    </form>
                                </div>

                                <!-- ================= TAB 4: CALENDAR ORDER ================= -->
                                <div class="tab-pane fade" id="d_order">
                                    <h3>Your Orders Calendar</h3>
                                    <div id="calendar"></div>

                                    <!-- Modal -->
                                    <div class="modal fade" id="orderModal" tabindex="-1" role="dialog">
                                        <div class="modal-dialog" role="document">
                                            <div class="modal-content">
                                                <div class="modal-header">
                                                    <button type="button" class="close" data-dismiss="modal">&times;</button>
                                                    <h5 class="modal-title">Orders on <span id="orderModalDate"></span></h5>
                                                </div>
                                                <div class="modal-body" id="orderBody"></div>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <!-- ================= TAB 5: ORDER SUMMARY ================= -->
                                <div class="tab-pane fade panel-body table-responsive" id="order_summary">
                                    <table class="table table-bordered">
                                        <thead>
                                            <tr>
                                                <th>#</th>
                                                <th>Food Package</th>
                                                <th>Meal</th>
                                                <th>Status</th>
                                                <th>Date</th>
                                                <th class="text-right">Rate (₹)</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php
                                            $i = 1;
                                            $grandTotal = 0;
                                            $currentOrder = 0;
                                            $tomorrowTs = strtotime($tomorrow);

                                            $oq = mysqli_query($con, "
                                                SELECT
                                                    i.id,
                                                    o.id AS order_id,
                                                    o.created_at,
                                                    i.order_date,
                                                    i.meal_type,
                                                    i.price,
                                                    i.quantity,
                                                    i.status,
                                                    (i.price * i.quantity) AS item_total,
                                                    m.package_name
                                                FROM rrsv_food_orders o
                                                JOIN rrsv_food_order_items i ON i.order_id = o.id
                                                JOIN rrsv_menu_package m ON m.id = i.food_id
                                                WHERE o.student_id = '$teacher_key'
                                                ORDER BY o.id DESC, i.order_date ASC
                                            ");

                                            if ($oq && mysqli_num_rows($oq) > 0) {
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

                                                    $canDelete = (
                                                        $r['status'] === 'Confirmed'
                                                        && strtotime($r['order_date']) >= $tomorrowTs
                                                    );
                                                    ?>
                                                    <tr>
                                                        <td><?= $i++ ?></td>
                                                        <td><?= htmlspecialchars($r['package_name']) ?></td>
                                                        <td><?= htmlspecialchars($r['meal_type']) ?></td>
                                                        <td>
                                                            <?php if ($r['status'] === 'Cancelled') { ?>
                                                                <span class="label label-danger">Cancelled</span>
                                                            <?php } else { ?>
                                                                <span class="label label-success">Confirmed</span>
                                                                <?php if ($canDelete) { ?>
                                                                    <button type="button" class="btn btn-danger btn-xs cancel-btn" data-id="<?= (int) $r['id'] ?>">✖</button>
                                                                <?php } else { ?>
                                                                    <button type="button" class="btn btn-default btn-xs" disabled>Locked</button>
                                                                <?php } ?>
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
                                            } else {
                                                echo '<tr><td colspan="6" class="text-center text-muted">No orders found.</td></tr>';
                                            }
                                            ?>
                                            <tr style="background:#d1ecf1;font-weight:bold">
                                                <td colspan="5" class="text-right">Order Total</td>
                                                <td class="text-right">₹ <?= number_format($grandTotal, 2) ?></td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>

                                <!-- ================= TAB 6: WALLET LEDGER / TRANSACTIONS ================= -->
                                <div class="tab-pane fade panel-body table-responsive" id="wallet_ledger">
                                    <table class="table table-bordered table-striped">
                                        <thead>
                                            <tr>
                                                <th>#</th>
                                                <th>Date</th>
                                                <th>Description</th>
                                                <th class="text-right">Rs (₹)</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php
                                            $i = 1;
                                            $creditTotal = 0;
                                            $debitTotal = 0;

                                            $lq = mysqli_query($con, "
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
                                                    </tr>
                                                    <?php
                                                }
                                                $ledgerBalance = $creditTotal - $debitTotal;
                                                ?>
                                                <tr style="background:#fff3cd;font-weight:bold">
                                                    <td colspan="4" class="text-success text-right">
                                                        Current Balance : <b>₹ <?= number_format($ledgerBalance, 2) ?></b>
                                                    </td>
                                                </tr>
                                                <?php
                                            } else {
                                                echo '<tr><td colspan="4" class="text-center text-muted">No transactions found.</td></tr>';
                                            }
                                            ?>
                                        </tbody>
                                    </table>
                                </div>

                            </div> <!-- /.tab-content -->
                        </div> <!-- /.box-body -->
                    </div> <!-- /.box -->
                </div>
            </div>
        </section>
    </div>

    <?php include '../../footer.php'; ?>
    <div class="control-sidebar-bg"></div>
</div>

<!-- Scripts -->
<script src="../../assets/js/jquery-2.2.3.min.js"></script>
<script src="../../assets/js/bootstrap.min.js"></script>
<script src="../../assets/js/jquery.dataTables.min.js"></script>
<script src="../../assets/js/dataTables.bootstrap.min.js"></script>
<script src="../../assets/js/app.min.js"></script>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/fullcalendar@5.11.3/main.min.css">
<script src="https://cdn.jsdelivr.net/npm/fullcalendar@5.11.3/main.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

<script>
$(document).on('click', '.cancel-btn', function (e) {
    e.preventDefault();
    cancelOrder($(this).data('id'));
});

function cancelOrder(id) {
    Swal.fire({
        title: 'Are you sure?',
        text: 'Do you want to cancel this order?',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Yes, cancel it'
    }).then((result) => {
        if (!result.isConfirmed) return;

        $.ajax({
            url: 'ajax_food_orders.php',
            type: 'POST',
            dataType: 'json',
            data: { ajax: 'cancel_order', id: id },
            success: function (res) {
                if (res.status === 'ok') {
                    Swal.fire('Cancelled!', res.msg, 'success').then(() => {
                        window.location.href = window.location.pathname;
                    });
                } else {
                    Swal.fire('Error!', res.msg, 'error');
                }
            },
            error: function () {
                Swal.fire('Error!', 'Server error occurred while cancelling order.', 'error');
            }
        });
    });
    return false;
}

$(document).ready(function () {
    setTimeout(function () {
        $('.succWrap').slideUp('slow');
    }, 6000);
});

let calendar;
let calendarLoaded = false;

$(document).on('shown.bs.tab', 'a[href="#d_order"]', function () {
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

            $.get('?ajax=get_orders&date=' + encodeURIComponent(date), function (res) {
                let html = `
                    <table class="table table-bordered table-striped">
                        <thead>
                            <tr>
                                <th>Meal</th>
                                <th>Package</th>
                                <th>Price</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                `;

                if (!res || res.length === 0) {
                    html += '<tr><td colspan="4" class="text-center text-muted">No orders found</td></tr>';
                } else {
                    res.forEach(o => {
                        html += `
                            <tr>
                                <td>${o.meal_type}</td>
                                <td>${o.package_name}</td>
                                <td>₹${parseFloat(o.price).toFixed(2)}</td>
                                <td>
                                    ${o.can_cancel
                                        ? `<button class="btn btn-danger btn-xs" onclick="cancelOrder(${o.id})">✖ Cancel</button>`
                                        : `<button class="btn btn-default btn-xs" disabled>Locked</button>`
                                    }
                                </td>
                            </tr>
                        `;
                    });
                }

                html += '</tbody></table>';
                $('#orderBody').html(html);
            }, 'json');
        }
    });

    calendar.render();
    calendarLoaded = true;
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
            text: 'Please select at least one meal column before placing order.'
        });
        e.preventDefault();
        return false;
    }
});

function refreshBalance() {
    $.ajax({
        url: 'get_balance.php',
        type: 'GET',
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
</script>

</body>
</html>
