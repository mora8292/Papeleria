<?php
    include '../generales/seguridad.php';
    check_role_access(['vendedor']);
    include '../generales/conexion.php';

    $productos = [];
    $categoria_nombre = "Categoría no encontrada";

    if (isset($_GET['clv_categoria'])) {
        $clv_categoria = $_GET['clv_categoria'];

        // Obtener el nombre de la categoría
        $stmt_categoria = $conn->prepare("SELECT categoria_producto FROM categorias WHERE clv_categoria = ?");
        $stmt_categoria->bind_param("s", $clv_categoria);
        $stmt_categoria->execute();
        $categoria_info = $stmt_categoria->get_result()->fetch_assoc();
        if ($categoria_info) {
            $categoria_nombre = $categoria_info['categoria_producto'];
        }

        // Obtener los productos asociados a esa categoría
        $stmt_productos = $conn->prepare("SELECT p.clv_producto, p.nombre_producto, p.stock, p.precio_venta, m.marca 
                                        FROM productos p
                                        JOIN marcas m ON p.clv_marca = m.clv_marca
                                        WHERE p.clv_categoria = ?");
        $stmt_productos->bind_param("s", $clv_categoria);
        $stmt_productos->execute();
        $productos = $stmt_productos->get_result()->fetch_all(MYSQLI_ASSOC);
    }
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Productos de la Categoría: <?php echo htmlspecialchars($categoria_nombre); ?></title>
    <link rel="stylesheet" href="../styles.css">
</head>
<body>

    <?php
        include '../generales/menu.php';
    ?>

    <div class="container">
        <h2>Productos de la Categoría: <?php echo htmlspecialchars($categoria_nombre); ?></h2>
        
        <?php if (empty($productos)): ?>
            <p>No se encontraron productos para esta categoría.</p>
        <?php else: ?>
            <table>
                <thead>
                    <tr>
                        <th>Clave</th>
                        <th>Producto</th>
                        <th>Marca</th>
                        <th>Stock</th>
                        <th>Precio Venta</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($productos as $producto): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($producto['clv_producto']); ?></td>
                            <td><?php echo htmlspecialchars($producto['nombre_producto']); ?></td>
                            <td><?php echo htmlspecialchars($producto['marca']); ?></td>
                            <td><?php echo htmlspecialchars($producto['stock']); ?></td>
                            <td>$<?php echo htmlspecialchars($producto['precio_venta']); ?></td>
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