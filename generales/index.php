<!DOCTYPE html>
<html lang="es">
<head>
    <title>Papelería</title>
    <link rel="stylesheet" href="../styles.css">
</head>
<body>

    <?php
        include '../generales/menu.php';
        include '../generales/seguridad.php';
        check_role_access(['vendedor', 'gerente', 'administrador']);
    ?>

    <div class="container">
        <div class="index-section">
            <h1>Bienvenido a la Papelería</h1>
            <p>Gestión de productos, servicios, ventas, proveedores y más.</p>
            <div class="cta-buttons">
                <a href="../vistas/productos.php" class="btn btn-success">Ver Productos</a>
                <a href="../vistas/ventas.php" class="btn">Realizar Venta</a>
            </div>
        </div>
    </div>

</body>
</html>