<?php
    include '../generales/config.php';
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }

    $db_user = $_SESSION['username'] ?? null;
    $db_password = $_SESSION['password'] ?? null;

    $conn = new mysqli(
        DB_SERVER, 
        $db_user, 
        $db_password, 
        DB_DATABASE, 
        DB_PORT
    );

    if ($conn->connect_error) {
        die("Error en la conexión a la Base de Datos: " . $conn->connect_error);
    }

?>