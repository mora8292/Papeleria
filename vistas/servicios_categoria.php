<?php
    include '../generales/seguridad.php';
    check_role_access(['vendedor']);
    include '../generales/conexion.php';

    $servicios = [];
    $categoria_nombre = "Categoría no encontrada";

    if (isset($_GET['clv_cserv'])) {
        $clv_cserv = $_GET['clv_cserv'];

        // 1. Obtener el nombre de la categoría
        $stmt_categoria = $conn->prepare("SELECT categoria_servicio FROM categorias_servicios WHERE clv_cserv = ?");
        $stmt_categoria->bind_param("s", $clv_cserv);
        $stmt_categoria->execute();
        $categoria_info = $stmt_categoria->get_result()->fetch_assoc();
        if ($categoria_info) {
            $categoria_nombre = $categoria_info['categoria_servicio'];
        }

        // 2. Obtener los servicios asociados a esa categoría
        $stmt_servicios = $conn->prepare("SELECT clv_servicio, nombre_servicio, precio_venta FROM servicios WHERE clv_cserv = ?");
        $stmt_servicios->bind_param("s", $clv_cserv);
        $stmt_servicios->execute();
        $servicios = $stmt_servicios->get_result()->fetch_all(MYSQLI_ASSOC);
    }
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Servicios de la Categoría: <?php echo htmlspecialchars($categoria_nombre); ?></title>
    <link rel="stylesheet" href="../styles.css">
</head>
<body>

    <?php
        include '../generales/menu.php';
    ?>

    <div class="container">
        <h2>Servicios de la Categoría: <?php echo htmlspecialchars($categoria_nombre); ?></h2>
        
        <?php if (empty($servicios)): ?>
            <p>No se encontraron servicios para esta categoría.</p>
        <?php else: ?>
            <table>
                <thead>
                    <tr>
                        <th>Clave</th>
                        <th>Servicio</th>
                        <th>Precio</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($servicios as $servicio): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($servicio['clv_servicio']); ?></td>
                            <td><?php echo htmlspecialchars($servicio['nombre_servicio']); ?></td>
                            <td>$<?php echo htmlspecialchars($servicio['precio_venta']); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>

        <br>
        <a href="../vistas/categorias.php" class="btn">Volver al Listado de Categorías</a>
    </div>

</body>
</html>