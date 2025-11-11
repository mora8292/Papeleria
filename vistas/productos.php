<?php
    include '../generales/seguridad.php';
    check_role_access(['vendedor', 'administrador']);
    include '../generales/conexion.php';

    $error = $_GET['error'] ?? null;
    $message = $_GET['message'] ?? null;

    // Obtención de parámetros de filtro y búsqueda
    $busqueda_query = $_GET['busqueda'] ?? '';
    $filtro_categoria = $_GET['categoria'] ?? '';
    $filtro_marca = $_GET['marca'] ?? '';
    $mostrar_stock_bajo = isset($_GET['stock_bajo']) && $_GET['stock_bajo'] == 'true';

    $sql = "SELECT p.clv_producto, p.nombre_producto, p.stock, p.stock_minimo, p.precio_venta, c.categoria_producto, m.marca 
            FROM productos p
            JOIN categorias c ON p.clv_categoria = c.clv_categoria
            JOIN marcas m ON p.clv_marca = m.clv_marca";

    $params = [];
    $types = '';
    $where_clauses = [];
    
    //Filtro de búsqueda general (clave o nombre)
    if (!empty($busqueda_query)) {
        $where_clauses[] = "(p.clv_producto LIKE ? OR p.nombre_producto LIKE ?)";
        $busqueda = "%" . $busqueda_query . "%";
        $params[] = $busqueda;
        $params[] = $busqueda;
        $types .= 'ss';
    }

    //Filtro por categoría
    if (!empty($filtro_categoria)) {
        $where_clauses[] = "c.clv_categoria = ?";
        $params[] = $filtro_categoria;
        $types .= 's';
    }

    //Filtro por marca
    if (!empty($filtro_marca)) {
        $where_clauses[] = "m.clv_marca = ?";
        $params[] = $filtro_marca;
        $types .= 's';
    }

    //Filtro por stock bajo
    if ($mostrar_stock_bajo) {
        $where_clauses[] = "p.stock <= p.stock_minimo";
    }

    //Aplicar cláusulas WHERE si existen
    if (!empty($where_clauses)) {
        $sql .= " WHERE " . implode(" AND ", $where_clauses);
    }

    $stmt = $conn->prepare($sql);
    if (!empty($params)) {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    $productos = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

    //Consultas para llenar categorías y marcas
    $categorias_query = $conn->query("SELECT clv_categoria, categoria_producto FROM categorias ORDER BY categoria_producto");
    $categorias = $categorias_query->fetch_all(MYSQLI_ASSOC);

    $marcas_query = $conn->query("SELECT clv_marca, marca FROM marcas ORDER BY marca");
    $marcas = $marcas_query->fetch_all(MYSQLI_ASSOC);
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Productos</title>
    <link rel="stylesheet" href="../styles.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body>

    <?php include '../generales/menu.php'; ?>

    <div class="container">
        <h2>Productos</h2>
        <?php if (isset($error)): ?>
            <p style="color: red; font-weight: bold;"><?php echo htmlspecialchars($error); ?></p>
        <?php endif; ?>
        <?php if (isset($message)): ?>
            <p style="color: green; font-weight: bold;"><?php echo htmlspecialchars($message); ?></p>
        <?php endif; ?>
        
        <div class="form-busqueda">
            <form method="GET" action="../vistas/productos.php" class="form-busqueda">
                
                <input type="text" name="busqueda" placeholder="Buscar clave/nombre..." 
                       value="<?php echo htmlspecialchars($busqueda_query); ?>">
                
                <select name="categoria">
                    <option value="">Todas las Categorías</option>
                    <?php foreach ($categorias as $c): ?>
                        <option value="<?php echo htmlspecialchars($c['clv_categoria']); ?>"
                                <?php echo ($filtro_categoria == $c['clv_categoria']) ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($c['categoria_producto']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <select name="marca">
                    <option value="">Todas las Marcas</option>
                    <?php foreach ($marcas as $m): ?>
                        <option value="<?php echo htmlspecialchars($m['clv_marca']); ?>"
                                <?php echo ($filtro_marca == $m['clv_marca']) ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($m['marca']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <button type="submit" class="btn" title='Filtrar'><i class="fas fa-filter"></i>Filtrar</button>
            </form>
        </div>

        <?php if ($_SESSION['role'] === 'administrador'): ?>
            <a href="../cruds/crud_productos.php?action=create" class="btn btn-success"><i class="fas fa-plus"></i> Nuevo</a>
        <?php endif; ?>
        
        <?php if (!$mostrar_stock_bajo): ?>
            <a href="?stock_bajo=true" class="btn stock-low">Productos con Stock Bajo</a>
        <?php else: ?>
            <a href="productos.php" class="btn">Mostrar Todos</a>
        <?php endif; ?>
        
        <table>
            <thead>
                <tr>
                    <th>Clave</th>
                    <th>Producto</th>
                    <th>Categoría</th>
                    <th>Marca</th>
                    <th>Stock</th>
                    <th>Precio Venta</th>
                    <?php if ($_SESSION['role'] === 'administrador'): ?>
                        <th>Acciones</th> <?php endif; ?>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($productos as $producto): ?>
                    <tr class="<?php echo ($producto['stock'] <= $producto['stock_minimo']) ? 'stock-low' : ''; ?>">
                        <td><?php echo htmlspecialchars($producto['clv_producto']); ?></td>
                        <td><?php echo htmlspecialchars($producto['nombre_producto']); ?></td>
                        <td><?php echo htmlspecialchars($producto['categoria_producto']); ?></td>
                        <td><?php echo htmlspecialchars($producto['marca']); ?></td>
                        <td><?php echo htmlspecialchars($producto['stock']); ?></td>
                        <td>$<?php echo htmlspecialchars($producto['precio_venta']); ?></td>
                        <?php if ($_SESSION['role'] === 'administrador'): ?>
                            <td>
                                <a href="../cruds/crud_productos.php?action=update&clave=<?php echo htmlspecialchars($producto['clv_producto']); ?>" class="btn" title='Editar'><i class="fa-solid fa-pen-to-square"></i></a>
                                <a href="../cruds/crud_productos.php?action=delete&clave=<?php echo htmlspecialchars($producto['clv_producto']); ?>" class="btn btn-danger" title='Eliminar'><i class="fa-solid fa-trash"></i></a>
                            </td>
                        <?php endif; ?>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

</body>
</html>