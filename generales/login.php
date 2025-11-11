<?php
session_start();
include '../generales/config.php'; 
ini_set('display_errors', 0);
ini_set('display_startup_errors', 0);

if (isset($_SESSION['loggedin']) && $_SESSION['loggedin'] === true) {
    header("Location: ../generales/index.php"); 
    exit;
}

$error = '';

// Manejar mensajes de error de redirección
if (isset($_GET['error'])) {
    switch ($_GET['error']) {
        case 'role_changed':
            $error = "Su rol ha sido modificado. Por favor, inicie sesión nuevamente.";
            break;
        case 'access_denied':
            $error = "No tiene permisos para acceder a esa página.";
            break;
        case 'system_error':
            $error = "Error del sistema. Por favor, contacte a soporte.";
            break;
        default:
            $error = "Ha ocurrido un error. Por favor, inicie sesión nuevamente.";
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username']);
    $password = $_POST['password'];
    
    $conn_user = new mysqli(DB_SERVER, $username, $password, DB_DATABASE, DB_PORT);

    if ($conn_user->connect_error) {
        $error = "Usuario o contraseña incorrectos. Por favor, inténtalo de nuevo.";
    } else {
        $role_query = "SELECT Role FROM mysql.roles_mapping WHERE User = ? AND HOST = '%'";
        $stmt = $conn_user->prepare($role_query);
        $stmt->bind_param("s", $username);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($row = $result->fetch_assoc()) {
            $_SESSION['loggedin'] = true;
            $_SESSION['username'] = $username;
            $_SESSION['password'] = $password; 
            $_SESSION['role'] = $row['Role']; 
            
            header("Location: ../generales/index.php");
            exit;

        } else {
            $error = "Usuario autenticado, pero sin rol asignado. Contacte a soporte.";
        }
        
        $conn_user->close();
    }
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Iniciar Sesión</title>
    <style>
        body { font-family: Arial, sans-serif; background-color: #f4f4f4; display: flex; justify-content: center; align-items: center; height: 100vh; margin: 0; }
        .login-container { background: white; padding: 20px; border-radius: 8px; box-shadow: 0 0 10px rgba(0, 0, 0, 0.1); width: 300px; }
        h2 { text-align: center; color: #333; }
        label { display: block; margin-bottom: 5px; font-weight: bold; }
        input[type="text"], input[type="password"] { width: 100%; padding: 10px; margin-bottom: 15px; border: 1px solid #ccc; border-radius: 4px; box-sizing: border-box; }
        button { width: 100%; padding: 10px; background-color: #5cb85c; color: white; border: none; border-radius: 4px; cursor: pointer; font-size: 16px; }
        button:hover { background-color: #4cae4c; }
        .error { color: red; text-align: center; margin-bottom: 15px; font-size: 14px; }
        .info { color: blue; text-align: center; margin-bottom: 15px; font-size: 14px; }
    </style>
</head>
<body>

    <div class="login-container">
        <h2>Inicio de Sesión</h2>

        <?php if ($error): ?>
            <p class="error"><?php echo htmlspecialchars($error); ?></p>
        <?php endif; ?>

        <form method="POST" action="../generales/login.php">
            
            <label for="username">Usuario:</label>
            <input type="text" id="username" name="username" required>
            
            <label for="password">Contraseña:</label>
            <input type="password" id="password" name="password" required>
            
            <button type="submit">Entrar</button>
            
        </form>
    </div>

</body>
</html>