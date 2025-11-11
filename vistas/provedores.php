<?php
    include '../generales/seguridad.php';
    check_role_access(['administrador']);
    include '../generales/conexion.php';

    $error = $_GET['error'] ?? null;
    $message = $_GET['message'] ?? null;

    $stmt = $conn->prepare("SELECT p.clv_proveedor, p.empresa, c.categoria_producto,
                                GROUP_CONCAT(DISTINCT pt.telefono SEPARATOR ', ') AS telefonos,
                                GROUP_CONCAT(DISTINCT pc.correo SEPARATOR ', ') AS correos
                            FROM proveedores p
                            JOIN categorias c ON p.clv_categoria = c.clv_categoria
                            LEFT JOIN proveedores_telefonos pt ON p.clv_proveedor = pt.clv_proveedor
                            LEFT JOIN proveedores_correos pc ON p.clv_proveedor = pc.clv_proveedor
                            GROUP BY p.clv_proveedor, p.empresa, c.categoria_producto
                            ORDER BY p.clv_proveedor;");
    $stmt->execute();

    $provedores = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Proveedores</title>
    <link rel="stylesheet" href="../styles.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body>

    <?php include '../generales/menu.php'; ?>

    <div class="container">
        <h2>Proveedores</h2>
        <?php if (isset($error)): ?>
            <p style="color: red; font-weight: bold;"><?php echo htmlspecialchars($error); ?></p>
        <?php endif; ?>
        <?php if (isset($message)): ?>
            <p style="color: green; font-weight: bold;"><?php echo htmlspecialchars($message); ?></p>
        <?php endif; ?>
        
        <a href="../cruds/crud_provedores.php" class="btn btn-success" title='Nuevo'> <i class="fas fa-plus"></i> Nuevo</a>
        
        <table>
            <thead>
                <tr>
                    <th>Clave</th>
                    <th>Empresa</th>
                    <th>Categoría</th>
                    <th>Teléfonos</th>
                    <th>Correos</th>
                    <th>Acciones</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($provedores as $provedor): ?>
                    <tr>
                        <td><?php echo htmlspecialchars($provedor['clv_proveedor']); ?></td>
                        <td><?php echo htmlspecialchars($provedor['empresa']); ?></td>
                        <td><?php echo htmlspecialchars($provedor['categoria_producto']); ?></td>
                        <td><?php echo htmlspecialchars($provedor['telefonos'] ?? 'N/A'); ?></td>
                        <td><?php echo htmlspecialchars($provedor['correos'] ?? 'N/A'); ?></td>
                        <td>
                            <a href="../cruds/crud_provedores.php?action=update&clave=<?php echo htmlspecialchars($provedor['clv_proveedor']); ?>" class="btn" title='Editar'><i class="fas fa-pen-to-square"></i></a>
                            <a href="../cruds/crud_provedores.php?action=delete&clave=<?php echo htmlspecialchars($provedor['clv_proveedor']); ?>" class="btn btn-danger" title='Eliminar'><i class="fas fa-trash"></i></a>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

</body>
</html>