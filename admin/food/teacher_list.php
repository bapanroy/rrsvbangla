<?php
session_start();
error_reporting(0);

include('../../include/header.php');
include('../../include/dbcon.php');
date_default_timezone_set('Asia/Kolkata');

if (empty($_SESSION['mid'])) {
    header('location:../../login.php');
    exit;
}
$page_title = "Teacher Order Summary";
?>

<div class="main-panel">
    <div class="content-wrapper">

        <div class="card">
            <div class="card-body">
                <h4 class="card-title">
                    Teacher-wise Order Summary
                </h4>
            </div>
        </div>

        <div class="col-12 grid-margin ">
            <div class="card table-responsive">
                <div class="card-body">

                    <h2 class="page-title"></h2>
                    <table id="teacherTable" class="table table-striped table-bordered">
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>Teacher ID</th>
                                <th>Teacher Name</th>
                                <th>Phone</th>
                                <th>Balance</th>
                                <th>Total Orders</th>
                                <th>Total Amount (₹)</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            $cnt = 1;

                            $sql = "
                                SELECT
                                    t.id,
                                    CONCAT('TCH-', t.id) AS teacher_key,
                                    t.full_name,
                                    t.tech_phone_no,
                                    COALESCE(w.balance, 0) AS balance,
                                    COUNT(DISTINCT o.id) AS total_orders,
                                    COALESCE(SUM(
                                        CASE
                                            WHEN i.status = 'Confirmed'
                                            THEN (i.price * i.quantity)
                                            ELSE 0
                                        END
                                    ), 0) AS total_amount
                                FROM rrsv_teacher t
                                LEFT JOIN rrsv_food_orders o
                                    ON o.student_id = CONCAT('TCH-', t.id)
                                LEFT JOIN rrsv_food_order_items i
                                    ON i.order_id = o.id
                                    AND i.status = 'Confirmed'
                                LEFT JOIN rrsv_food_wallet w
                                    ON w.student_id = CONCAT('TCH-', t.id)
                                GROUP BY t.id, t.full_name, t.tech_phone_no, w.balance
                                ORDER BY total_orders DESC, t.full_name ASC
                            ";

                            $query = mysqli_query($myDB, $sql);

                            if ($query) {
                                while ($row = mysqli_fetch_assoc($query)) {
                                    ?>
                                    <tr>
                                        <td><?= $cnt++; ?></td>
                                        <td><?= htmlspecialchars($row['teacher_key']); ?></td>
                                        <td><?= htmlspecialchars($row['full_name']); ?></td>
                                        <td><?= htmlspecialchars($row['tech_phone_no']); ?></td>
                                        <td class="text-right"><?= number_format((float) $row['balance'], 2); ?></td>
                                        <td class="text-center"><?= (int) $row['total_orders']; ?></td>
                                        <td class="text-right"><?= number_format((float) $row['total_amount'], 2); ?></td>
                                        <td class="text-center">
                                            <a href="teacher_manage.php?teacher_id=<?= urlencode($row['teacher_key']); ?>" class="btn btn-xs btn-info">
                                                <i class="fa fa-eye"></i> View
                                            </a>
                                        </td>
                                    </tr>
                                    <?php
                                }
                            }
                            ?>
                        </tbody>
                    </table>

                </div>
            </div>
        </div>

    </div>
<link href='<?php echo BASE_URL; ?>libray/DataTables/datatables.min.css' rel='stylesheet' type='text/css'>
<?php include('../../include/footer.php'); ?>

<script>
$(document).ready(function () {
    $('#teacherTable').DataTable({
        paging: true,
        searching: true,
        ordering: true,
        info: true,
        lengthChange: true,
        pageLength: 10,
        order: [[0, 'asc']]
    });
});
</script>
