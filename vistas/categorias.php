<?php
    include '../generales/seguridad.php';
    check_role_access(['vendedor', 'administrador']);
    include '../generales/conexion.php';

    $error = $_GET['error'] ?? null;
    $type = $_GET['type'] ?? null;

    $stmt_productos = $conn->prepare("SELECT * FROM categorias");
    $stmt_productos->execute();
    $categorias_productos = $stmt_productos->get_result()->fetch_all(MYSQLI_ASSOC);

    $stmt_servicios = $conn->prepare("SELECT * FROM categorias_servicios");
    $stmt_servicios->execute();
    $categorias_servicios = $stmt_servicios->get_result()->fetch_all(MYSQLI_ASSOC);
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Categorías</title>
    <link rel="stylesheet" href="../styles.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body>

    <?php
        include '../generales/menu.php';
    ?>

    <div class="container">
        <h2>Categorías de Productos</h2>
        <?php if (isset($error) && $type === "producto"): ?>
            <p style="color: red; font-weight: bold;"><?php echo htmlspecialchars($error); ?></p>
        <?php endif; ?>
        
        <a href="../cruds/crud_categorias_productos.php?type=product&action=create" class="btn btn-success"><i class="fas fa-plus"></i> Nuevo</a>
        
        <table>
            <thead>
                <tr>
                    <th>Clave</th>
                    <th>Categoría</th>
                    <th>Acciones</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($categorias_productos as $categoria): ?>
                    <tr>
                        <td><?php echo htmlspecialchars($categoria['clv_categoria']); ?></td>
                        <td><?php echo htmlspecialchars($categoria['categoria_producto']); ?></td>
                        <td>
                            <a href="../cruds/crud_categorias_productos.php?type=product&action=update&clave=<?php echo htmlspecialchars($categoria['clv_categoria']); ?>" class="btn" title='Editar'><i class="fa-solid fa-pen-to-square"></i></a>
                            <a href="../cruds/crud_categorias_productos.php?type=product&action=delete&clave=<?php echo htmlspecialchars($categoria['clv_categoria']); ?>" class="btn btn-danger" title='Eliminar'><i class="fa-solid fa-trash"></i></a>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <div class="container">
        <h2>Categorías de Servicios</h2>
        <?php if (isset($error) && $type === "servicio"): ?>
            <p style="color: red; font-weight: bold;"><?php echo htmlspecialchars($error); ?></p>
        <?php endif; ?>
        
        <a href="../cruds/crud_categorias_servicios.php" class="btn btn-success" title='Nuevo'><i class="fas fa-plus"></i> Nuevo</a>
        
        <table>
            <thead>
                <tr>
                    <th>Clave</th>
                    <th>Categoría</th>
                    <th>Acciones</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($categorias_servicios as $categoria): ?>
                    <tr>
                        <td><?php echo htmlspecialchars($categoria['clv_cserv']); ?></td>
                        <td><?php echo htmlspecialchars($categoria['categoria_servicio']); ?></td>
                        <td>
                            <a href="../cruds/crud_categorias_servicios.php?type=service&action=update&clave=<?php echo htmlspecialchars($categoria['clv_cserv']); ?>" class="btn" title='Editar'><i class="fa-solid fa-pen-to-square"></i></a>
                            <a href="../cruds/crud_categorias_servicios.php?type=service&action=delete&clave=<?php echo htmlspecialchars($categoria['clv_cserv']); ?>" class="btn btn-danger" title='Eliminar'><i class="fa-solid fa-trash"></i></a>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

</body>
</html>