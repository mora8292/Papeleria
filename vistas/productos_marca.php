<?php
    include '../generales/seguridad.php';
    check_role_access(['vendedor']);
    include '../generales/conexion.php';

    $productos = [];
    $marca_nombre = "Marca no encontrada";

    if (isset($_GET['clv_marca'])) {
        $clv_marca = $_GET['clv_marca'];

        // Nombre de la marca
        $stmt_marca = $conn->prepare("SELECT marca FROM marcas WHERE clv_marca = ?");
        $stmt_marca->bind_param("s", $clv_marca);
        $stmt_marca->execute();
        $marca_info = $stmt_marca->get_result()->fetch_assoc();
        if ($marca_info) {
            $marca_nombre = $marca_info['marca'];
        }

        // Productos asociados a esa marca
        $stmt_productos = $conn->prepare("SELECT p.clv_producto, p.nombre_producto, p.stock, p.precio_venta, c.categoria_producto 
                                        FROM productos p
                                        JOIN categorias c ON p.clv_categoria = c.clv_categoria
                                        WHERE p.clv_marca = ?");
        $stmt_productos->bind_param("s", $clv_marca);
        $stmt_productos->execute();
        $productos = $stmt_productos->get_result()->fetch_all(MYSQLI_ASSOC);
    }
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Productos de la Marca: <?php echo htmlspecialchars($marca_nombre); ?></title>
    <link rel="stylesheet" href="../styles.css">
</head>
<body>

    <?php
        include '../generales/menu.php';
    ?>

    <div class="container">
        <h2>Productos de la Marca: <?php echo htmlspecialchars($marca_nombre); ?></h2>
        
        <?php if (empty($productos)): ?>
            <p>No se encontraron productos para esta marca.</p>
        <?php else: ?>
            <table>
                <thead>
                    <tr>
                        <th>Clave</th>
                        <th>Producto</th>
                        <th>Categoría</th>
                        <th>Stock</th>
                        <th>Precio Venta</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($productos as $producto): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($producto['clv_producto']); ?></td>
                            <td><?php echo htmlspecialchars($producto['nombre_producto']); ?></td>
                            <td><?php echo htmlspecialchars($producto['categoria_producto']); ?></td>
                            <td><?php echo htmlspecialchars($producto['stock']); ?></td>
                            <td>$<?php echo htmlspecialchars($producto['precio_venta']); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
        
        <br>
        <a href="../vistas/marcas.php" class="btn">Volver al Listado de Marcas</a>
    </div>

</body>
</html>