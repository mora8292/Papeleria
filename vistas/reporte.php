<?php
    include '../generales/seguridad.php';
    check_role_access(['gerente', 'administrador']);
    include '../generales/conexion.php';

    $reporte_generado = false;
    $fecha_reporte = date('Y-m-d'); 

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['fecha_reporte'])) {
        $fecha_reporte = $_POST['fecha_reporte'];
        $reporte_generado = true;

        // Reporte de Ventas por día
        $stmt_ventas = $conn->prepare("SELECT v.total_venta, dv.tipo, SUM(dv.cantidad) as cantidad_total, dv.precio_unitario, p.nombre_producto, s.nombre_servicio
                                    FROM ventas v
                                    JOIN detalle_venta dv ON v.clv_venta = dv.clv_venta
                                    LEFT JOIN productos p ON dv.clv_producto = p.clv_producto
                                    LEFT JOIN servicios s ON dv.clv_servicio = s.clv_servicio
                                    WHERE DATE(v.fecha_hora) = ?
                                    GROUP BY dv.tipo, dv.clv_producto, dv.clv_servicio
                                    ORDER BY dv.tipo, v.clv_venta");
        $stmt_ventas->bind_param("s", $fecha_reporte);
        $stmt_ventas->execute();
        $reporte_ventas = $stmt_ventas->get_result()->fetch_all(MYSQLI_ASSOC);

        // Suma total del día
        $stmt_total_dia = $conn->prepare("SELECT SUM(total_venta) as gran_total FROM ventas WHERE DATE(fecha_hora) = ?");
        $stmt_total_dia->bind_param("s", $fecha_reporte);
        $stmt_total_dia->execute();
        $total_dia = $stmt_total_dia->get_result()->fetch_assoc()['gran_total'] ?? 0;
    }
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Reporte de Ventas</title>
    <link rel="stylesheet" href="../styles.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body>
    <?php include '../generales/menu.php'; ?>

    <div class="container">
        <h2>Reporte de Ventas por Día</h2>
        <form method="POST" action="../vistas/reporte.php" class="form-reporte">
            <label for="fecha_reporte">Seleccione la fecha del reporte:</label>
            <input type="date" id="fecha_reporte" name="fecha_reporte" value="<?php echo htmlspecialchars($fecha_reporte); ?>" required>
            <button type="submit" class="btn"><i class='fas fa-file-text'></i> Generar</button>
        </form>

        <?php if ($reporte_generado): ?>
            <hr>
            <h2>Resumen de Ventas para el <?php echo htmlspecialchars($fecha_reporte); ?></h2>
            <p><strong>Total de Ventas del Día:</strong> $<?php echo htmlspecialchars(number_format($total_dia, 2)); ?></p>

            <h4>Ventas Detalladas por Artículo</h4>
            <table>
                <thead>
                    <tr>
                        <th>Artículo</th>
                        <th>Tipo</th>
                        <th>Cantidad Vendida</th>
                        <th>Ingreso Total</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($reporte_ventas as $item): ?>
                    <tr>
                        <td><?php echo htmlspecialchars($item['nombre_producto'] ?: $item['nombre_servicio']); ?></td>
                        <td><?php echo htmlspecialchars($item['tipo']); ?></td>
                        <td><?php echo htmlspecialchars($item['cantidad_total']); ?></td>
                        <td>$<?php echo htmlspecialchars(number_format($item['cantidad_total'] * $item['precio_unitario'], 2)); ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
</body>
</html>