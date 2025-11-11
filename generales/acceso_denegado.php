<?php
    include '../generales/seguridad.php'; 
    $redirect_url = '../generales/index.php';
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Acceso Denegado</title>
    <link rel="stylesheet" href="../styles.css">
    <style>
        body { 
            display: flex; 
            justify-content: center; 
            align-items: center; 
            height: 100vh; 
            text-align: center;
        }
    </style>
</head>
<body>
    <div class="error">
        <h3>Acceso Denegado</h3>
        <p>
            Lo sentimos <?php echo htmlspecialchars($_SESSION['role'] ?? 'Usuario'); ?>, no tienes los privilegios necesarios para ver la página que solicitaste.
        </p>
        <p>
            Si crees que esto es un error, contacta al administrador del sistema.
        </p>
        
        <a href="<?php echo $redirect_url; ?>" class="btn">
            Volver
        </a>
    </div>
</body>
</html>