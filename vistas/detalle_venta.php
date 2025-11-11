<?php
    include '../generales/seguridad.php';
    check_role_access(['vendedor', 'gerente']);
    include '../generales/conexion.php';

    $venta = null;
    $detalles = [];
    $error = '';

    if (isset($_GET['clave'])) {
        $clv_venta = $_GET['clave'];

        $stmt_venta = $conn->prepare("SELECT * FROM ventas WHERE clv_venta = ?");
        $stmt_venta->bind_param("s", $clv_venta);
        $stmt_venta->execute();
        $venta = $stmt_venta->get_result()->fetch_assoc();

        if ($venta) {
            // Obtener los detalles de la venta
            $stmt_detalles = $conn->prepare("SELECT dv.*, p.nombre_producto, s.nombre_servicio
                                                FROM detalle_venta dv
                                                LEFT JOIN productos p ON dv.clv_producto = p.clv_producto
                                                LEFT JOIN servicios s ON dv.clv_servicio = s.clv_servicio
                                                WHERE dv.clv_venta = ?");
            $stmt_detalles->bind_param("s", $clv_venta);
            $stmt_detalles->execute();
            $detalles = $stmt_detalles->get_result()->fetch_all(MYSQLI_ASSOC);
        } else {
            $error = "Venta no encontrada.";
        }
    } else {
        $error = "Clave de venta no especificada.";
    }
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Detalles de la Venta</title>
    <link rel="stylesheet" href="../styles.css">
</head>
<body>

    <?php
        include '../generales/menu.php';
    ?>

    <div class="container">
        <?php if ($error): ?>
            <p style="color: red;"><?php echo htmlspecialchars($error); ?></p>
        <?php else: ?>
            <h2>Detalles de Venta</h2>
            <p><strong>Fecha y Hora:</strong> <?php echo htmlspecialchars($venta['fecha_hora']); ?></p>
            <p><strong>Total:</strong> $<?php echo htmlspecialchars(number_format($venta['total_venta'], 2)); ?></p>

            <h2>Artículos Vendidos</h2>
            <table>
                <thead>
                    <tr>
                        <th>Artículo</th>
                        <th>Tipo</th>
                        <th>Cantidad</th>
                        <th>Precio Unitario</th>
                        <th>Subtotal</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($detalles as $detalle): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($detalle['nombre_producto'] ?: $detalle['nombre_servicio']); ?></td>
                            <td><?php echo htmlspecialchars(ucfirst($detalle['tipo'])); ?></td>
                            <td><?php echo htmlspecialchars($detalle['cantidad']); ?></td>
                            <td>$<?php echo htmlspecialchars(number_format($detalle['precio_unitario'], 2)); ?></td>
                            <td>$<?php echo htmlspecialchars(number_format($detalle['total'], 2)); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>

            <br>
            <a href="../vistas/ventas.php" class="btn">Volver al Listado de Ventas</a>
        <?php endif; ?>
    </div>

</body>
</html>