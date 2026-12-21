<?php
//echo 8475784;
	$DB_NAME="rrsv_bangla";
	$DB_USER="root";
	$DB_PASS="";
	$DB_HOST="localhost";
if($con= mysqli_connect($DB_HOST,$DB_USER,$DB_PASS))
	{
		mysqli_select_db($con,$DB_NAME);	
	}
	else {
	    echo "db not connect";
	}



?>