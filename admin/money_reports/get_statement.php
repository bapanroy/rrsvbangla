<?php
session_start();
include('../dbcon.php');


header('Content-Type: application/json; charset=utf-8');

$student_id = intval($_GET['student_id'] ?? ($_POST['student_id'] ?? 0));
$period = $_GET['period'] ?? ($_POST['period'] ?? 'all'); // 'all', 'h1' (Jan-Jun), 'h2' (Jul-Dec)

if ($student_id <= 0) {
    echo json_encode(['success' => false, 'error' => 'Invalid student ID']);
    exit;
}


$st_q = mysqli_query($con, "
    SELECT b.*,
           f.monthly_fee AS fee_monthly_fee,
           MAX(a.admission_val) AS fee_admission_val,
           MIN(CASE
               WHEN (a.admission_fee_val > 0 OR a.re_admission_fee_val > 0)
                    AND a.scl_month IN ('January','February','March','April','May','June','July','August','September','October','November','December')
               THEN FIELD(a.scl_month,'January','February','March','April','May','June','July','August','September','October','November','December')
               ELSE NULL
           END) AS adm_fee_month
    FROM rrsv_scl_studen_fee AS a
    INNER JOIN rrsv_student_registration AS b
        ON a.pay_id = b.id
    LEFT JOIN rrsv_fee AS f
        ON f.scl_class = b.scl_class
        AND f.scl_session = b.scl_session
    WHERE b.id = '$student_id'
    GROUP BY b.id
    ORDER BY b.scl_class ASC,
    CAST(b.scl_roll_no AS UNSIGNED) ASC,
    b.scl_name ASC
");
// $st_q = mysqli_query($con, "SELECT * FROM rrsv_student_registration WHERE id = $student_id LIMIT 1");
// $st_q = mysqli_query($con, "
//     SELECT s.*, f.monthly_fee
//     FROM rrsv_student_registration AS s
//     LEFT JOIN rrsv_fee AS f
//         ON f.scl_class = s.scl_class
//         AND f.scl_session = s.scl_session
//     WHERE s.id = '$student_id'
//     LIMIT 1
// ");
if (!$st_q || mysqli_num_rows($st_q) === 0) {
    echo json_encode(['success' => false, 'error' => 'Student not found']);
    exit;
}

$student = mysqli_fetch_assoc($st_q);

// Fee components
$isNew = ($student['add_status'] === 'New Admission' || (floatval($student['admission_fee_val']) > 0 && $student['add_status'] !== 'Readmission'));
$admFee = $isNew ? (floatval($student['admission_fee_val']) > 0 ? floatval($student['admission_fee_val']) : floatval($student['re_admission_fee_val'])) : 0;
$readmFee = !$isNew ? (floatval($student['re_admission_fee_val']) > 0 ? floatval($student['re_admission_fee_val']) : floatval($student['admission_fee_val'])) : 0;

$regMonthlyFee = floatval($student['monthly_fee']);
$tblMonthlyFee = floatval($student['fee_monthly_fee'] ?? 0);
$totMonthlyVal = floatval($student['totalmonthly_fee_val']);
if ($regMonthlyFee > 0) {
    $monthlyFee = $regMonthlyFee;
} elseif ($tblMonthlyFee > 0) {
    $monthlyFee = $tblMonthlyFee;
} elseif ($totMonthlyVal > 0) {
    $monthlyFee = $totMonthlyVal / 12;
} else {
    $monthlyFee = 0;
}
// Calculate tuition/car start month based on admission date vs session year
$sessionYear = intval($student['scl_session']);
$admDateStr  = trim($student['scl_date'] ?? '');
$startMonth  = 1;
if (!empty($admDateStr) && $admDateStr !== '0000-00-00' && $sessionYear > 0) {
    $admTs = strtotime($admDateStr);
    if ($admTs !== false) {
        $admYear = intval(date('Y', $admTs));
        if ($admYear < $sessionYear) {
            $startMonth = 1;
        } elseif ($admYear === $sessionYear) {
            $admMonth = intval(date('n', $admTs));
            $admFeeMonth = intval($student['adm_fee_month'] ?? 0);
            $startMonth = ($admFeeMonth >= $admMonth && $admFeeMonth <= 12) ? $admFeeMonth : $admMonth;
        } else {
            $startMonth = 12;
        }
    }
}
$totalBillableMonths = max(0, 12 - $startMonth + 1);

$yearlyTuition = $monthlyFee * $totalBillableMonths;
$carRate =  floatval($student['carfee'] ?? 0);
$hasCar = ( $carRate > 0);
$carCost = $hasCar ? $carRate : 0;
$yearlyCar = $hasCar ? ($carCost * $totalBillableMonths) : 0;

$uniform = floatval($student['uniformval']);
$shoes = floatval($student['shoessockesval']);
$winter = floatval($student['sweaterslaxcap_val']);
$bag = floatval($student['bagval']);
$books = floatval($student['bookcost']);
$copy = floatval($student['copycost']);
$diary = floatval($student['diaryval']);
$icard = floatval($student['icardval']);
$admForm = (floatval($student['admissionval']) > 0) ? floatval($student['admissionval']) : floatval($student['fee_admission_val'] ?? 0);

$totalItems = $uniform + $shoes + $winter + $bag + $books + $copy + $diary + $icard + $admForm;
$fullYearGross = ($isNew ? $admFee : $readmFee) + $yearlyTuition + $yearlyCar + $totalItems;

// Fetch payments
$pay_q = mysqli_query($con, "
    SELECT * FROM rrsv_scl_studen_fee 
    WHERE pay_id = $student_id 
    ORDER BY scl_date ASC, id ASC
");

$payments = [];
$totalPaid = 0;
$h1Paid = 0;
$h2Paid = 0;

// Note: admissionval was already paid when admission was taken
if ($admForm > 0) {
    $totalPaid += $admForm;
    $h1Paid += $admForm;
    $admDate = (!empty($student['scl_date']) && $student['scl_date'] !== '0000-00-00') ? $student['scl_date'] : ($student['scl_session'] . '-01-01');
    $payments[] = [
        'id' => 'adm_form_' . $student_id,
        'recep_no' => 'ADM-FORM',
        'date' => $admDate,
        'month' => 'Admission',
        'purpose' => 'Admission Form Fee (Paid at Admission)',
        'paid' => $admForm,
        'mode' => 'Cash',
        'monthly_fee' => 0,
        'car_fee' => 0,
        'advance_due' => 0,
        'val_ad_du' => 'Paid'
    ];
}

$h1Months = ['January', 'February', 'March', 'April', 'May', 'June'];
$h2Months = ['July', 'August', 'September', 'October', 'November', 'December'];

while ($p = mysqli_fetch_assoc($pay_q)) {
    $amt = floatval($p['payment_recive']);
    $totalPaid += $amt;

    $pMonth = trim($p['scl_month']);
    if (in_array($pMonth, $h1Months)) {
        $h1Paid += $amt;
    } elseif (in_array($pMonth, $h2Months)) {
        $h2Paid += $amt;
    } else {
        // Fallback by scl_date month
        if (!empty($p['scl_date']) && $p['scl_date'] !== '0000-00-00') {
            $mNum = intval(date('n', strtotime($p['scl_date'])));
            if ($mNum <= 6) $h1Paid += $amt; else $h2Paid += $amt;
        }
    }

    $payments[] = [
        'id' => $p['id'],
        'recep_no' => $p['recep_no'],
        'date' => $p['scl_date'],
        'month' => $p['scl_month'],
        'purpose' => $p['purpose'] ?: 'Fee Payment',
        'paid' => $amt,
        'mode' => $p['usingtype'] ?: 'Cash',
        'monthly_fee' => floatval($p['monthly_fee_val']),
        'car_fee' => floatval($p['car_fee']),
        'advance_due' => floatval($p['advance_due']),
        'val_ad_du' => $p['val_ad_du']
    ];
}

// Current month calculation
$currentMonthNum = intval(date('n'));
$elapsedMonths = ($currentMonthNum >= $startMonth) ? ($currentMonthNum - $startMonth + 1) : 0;
$expectedUpToNow = ($isNew ? $admFee : $readmFee) + $totalItems + ($elapsedMonths * $monthlyFee) + ($elapsedMonths * $carCost);

$currentDue = max(0, $expectedUpToNow - $totalPaid);
$advanceAmount = max(0, $totalPaid - $expectedUpToNow);
$yearEndDue = max(0, $fullYearGross - $totalPaid);

// Guardian contact
$phone = $student['scl_phone_no'] ?: ($student['father_phone_no'] ?: '');
$cleanPhone = preg_replace('/[^0-9]/', '', $phone);
if (strlen($cleanPhone) === 10) {
    $cleanPhone = '91' . $cleanPhone;
}

$monthName = date('F');
$waMessage = "Dear Guardian,\nFee Statement for " . $student['scl_name'] . " (Reg: " . $student['scl_reg_no'] . ", Class: " . $student['scl_class'] . "):\n"
    . "- Full Year Package: Rs. " . number_format($fullYearGross, 2) . "\n"
    . "- Total Paid to date: Rs. " . number_format($totalPaid, 2) . "\n"
    . "- Current Due (as of " . $monthName . "): Rs. " . number_format($currentDue, 2) . "\n"
    . ($advanceAmount > 0 ? "- Advance Balance: Rs. " . number_format($advanceAmount, 2) . "\n" : "")
    . "- Year-End Balance: Rs. " . number_format($yearEndDue, 2) . "\n"
    . "Rasulpur Ramkrishna Sarada Vidyapith. Ph: 7699364592";

echo json_encode([
    'success' => true,
    'student' => [
        'id' => $student['id'],
        'reg_no' => $student['scl_reg_no'],
        'roll_no' => $student['scl_roll_no'],
        'name' => $student['scl_name'],
        'class' => $student['scl_class'],
        'section' => $student['scl_section'] ?? '',
        'session' => $student['scl_session'],
        'father_name' => $student['scl_father_name'],
        'phone' => $phone,
        'clean_phone' => $cleanPhone,
        'type' => $isNew ? 'New Admission' : 'Re-Admission',
        'has_car' => $hasCar ? 'Yes' : 'No',
        'monthly_fee' => $monthlyFee,
        'start_month' => $startMonth,
        'billable_months' => $totalBillableMonths,
        'car_cost' => $carCost,
        'full_year_gross' => $fullYearGross,
        'total_paid' => $totalPaid,
        'h1_paid' => $h1Paid,
        'h2_paid' => $h2Paid,
        'current_due' => $currentDue,
        'advance_amount' => $advanceAmount,
        'year_end_due' => $yearEndDue,
        'components' => [
            'admission_fee' => $admFee,
            'readmission_fee' => $readmFee,
            'yearly_tuition' => $yearlyTuition,
            'yearly_car' => $yearlyCar,
            'uniform' => $uniform,
            'shoes' => $shoes,
            'winter' => $winter,
            'bag' => $bag,
            'books' => $books,
            'copy' => $copy,
            'diary' => $diary,
            'icard' => $icard,
            'adm_form' => $admForm
        ]
    ],
    'payments' => $payments,
    'whatsapp_message' => $waMessage,
    'whatsapp_url' => $cleanPhone ? "https://api.whatsapp.com/send?phone=" . $cleanPhone . "&text=" . urlencode($waMessage) : ""
]);
