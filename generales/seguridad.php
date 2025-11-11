<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true) {
    header("Location: ../generales/login.php");
    exit;
}

function check_role_access(array $allowed_roles) {
    // Incluir la conexión a la base de datos
    include '../generales/conexion.php'; 
    
    $current_user_id = $_SESSION['username']; // Usamos el username como identificador
    $session_role = $_SESSION['role'];
    $db_role = null;

    try {
        // 1. Obtener el rol actual del usuario desde la Base de Datos
        $sql = "SELECT Role FROM mysql.roles_mapping WHERE User = ? AND HOST = '%'";
        $stmt = $conn->prepare($sql);
        
        if ($stmt === false) {
            throw new Exception("Error al preparar la consulta de rol: " . $conn->error);
        }
        
        $stmt->bind_param("s", $current_user_id);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($row = $result->fetch_assoc()) {
            $db_role = $row['Role'];
        }
        $stmt->close();

        // 2. Comprobar si el rol de la sesión es diferente al de la DB
        // Esto detecta cuando un administrador cambia el rol del usuario
        if ($db_role === null || $db_role !== $session_role) {
            // Si el usuario ya no existe (null) o el rol ha cambiado
            session_unset();
            session_destroy();
            header("Location: ../generales/login.php?error=role_changed");
            exit(); 
        }

        // 3. Comprobar permisos de acceso (Lógica de seguridad original)
        if (!in_array($session_role, $allowed_roles)) {
            // El rol (que es el mismo en DB y sesión) no tiene acceso a esta página
            session_unset();
            session_destroy();
            header("Location: ../generales/login.php?error=access_denied");
            exit();
        }

    } catch (Exception $e) {
        // Manejo de errores de DB
        error_log("Security DB Error for user $current_user_id: " . $e->getMessage());
        session_unset();
        session_destroy();
        header("Location: ../generales/login.php?error=system_error");
        exit(); 
    }
}
?>