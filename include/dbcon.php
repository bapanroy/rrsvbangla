<?php
// Set PHP timezone
date_default_timezone_set('Asia/Kolkata');

$DB_NAME="rrsv_bangla";
$DB_USER="root";
$DB_PASS="";
$DB_HOST="localhost";

if($myDB = mysqli_connect($DB_HOST,$DB_USER,$DB_PASS))
{
    mysqli_select_db($myDB,$DB_NAME);

    // Set MySQL session timezone
    mysqli_query($myDB, "SET time_zone = '+05:30'");
}
else {
    echo "db not connect";
}
?>