<?php 
    session_start();
    session_destroy();
    header("Location: ../generales/login.php");
    exit();
?>