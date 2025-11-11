<?php
    include '../generales/seguridad.php';
    check_role_access(['vendedor', 'administrador']);
    include '../generales/conexion.php';

    $error = $_GET['error'] ?? null;
    $message = $_GET['message'] ?? null;
    $busqueda_query = $_GET['busqueda'] ?? '';
    $filtro_categoria = $_GET['categoria'] ?? '';

    try {
        $sql = "SELECT s.clv_servicio, s.nombre_servicio, c.categoria_servicio, s.descripcion, s.precio_venta 
                FROM servicios s
                JOIN categorias_servicios c ON s.clv_cserv = c.clv_cserv";

        $params = [];
        $types = '';
        $where_clauses = [];

        // Filtro de búsqueda general
        if (!empty($busqueda_query)) {
            $where_clauses[] = "(s.clv_servicio LIKE ? OR s.nombre_servicio LIKE ?)";
            $busqueda = "%" . $busqueda_query . "%";
            $params[] = $busqueda;
            $params[] = $busqueda;
            $types .= 'ss';
        }

        // Filtro por categoría
        if (!empty($filtro_categoria)) {
            $where_clauses[] = "c.clv_cserv = ?";
            $params[] = $filtro_categoria;
            $types .= 's';
        }

        // Aplicar cláusulas WHERE si existen
        if (!empty($where_clauses)) {
            $sql .= " WHERE " . implode(" AND ", $where_clauses);
        }

        $stmt = $conn->prepare($sql);
        if (!empty($params)) {
            $stmt->bind_param($types, ...$params);
        }
        $stmt->execute();
        $servicios = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        
        // Consulta para llenar categorías
        $categorias_query = $conn->query("SELECT clv_cserv, categoria_servicio FROM categorias_servicios ORDER BY categoria_servicio");
        $categorias = $categorias_query->fetch_all(MYSQLI_ASSOC);
        
    } catch (Exception $e) {
        error_log("Error en servicios.php: " . $e->getMessage()); 
        $error = "Error al cargar los servicios. Intente más tarde.";
        $servicios = [];
        $categorias = [];
    }
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Servicios</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../styles.css">
</head>
<body>

    <?php
        include '../generales/menu.php';
    ?>

    <div class="container">
        <h2>Servicios</h2>
        <?php if (isset($error)): ?>
            <p style="color: red; font-weight: bold;"><?php echo htmlspecialchars($error); ?></p>
        <?php endif; ?>
        <?php if (isset($message)): ?>
            <p style="color: green; font-weight: bold;"><?php echo htmlspecialchars($message); ?></p>
        <?php endif; ?>

        <div class="form-busqueda">
            <form method="GET" action="../vistas/servicios.php" class="form-busqueda">
                <input type="text" name="busqueda" placeholder="Buscar por clave o nombre..." 
                       value="<?php echo htmlspecialchars($busqueda_query); ?>">
                
                <select name="categoria">
                    <option value="">Todas las Categorías</option>
                    <?php foreach ($categorias as $c): ?>
                        <option value="<?php echo htmlspecialchars($c['clv_cserv']); ?>"
                                <?php echo ($filtro_categoria == $c['clv_cserv']) ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($c['categoria_servicio']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <button type="submit" class="btn" title='Filtrar'><i class="fas fa-filter"></i>Filtrar</button>
            </form>
        </div>
        
        <?php if ($_SESSION['role'] === 'administrador'): ?>
            <a href="../cruds/crud_servicios.php?action=create" class="btn btn-success"><i class="fas fa-plus"></i> Nuevo</a>
        <?php endif; ?>
        
        <table>
            <thead>
                <tr>
                    <th>Clave</th>
                    <th>Servicio</th>
                    <th>Categoria</th>
                    <th>Descripción</th>
                    <th>Precio Venta</th>
                    <?php if ($_SESSION['role'] === 'administrador'): ?>
                        <th>Acciones</th> <?php endif; ?>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($servicios)): ?>
                    <tr>
                        <td colspan="6">No se encontraron servicios.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($servicios as $servicio): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($servicio['clv_servicio']); ?></td>
                            <td><?php echo htmlspecialchars($servicio['nombre_servicio']); ?></td>
                            <td><?php echo htmlspecialchars($servicio['categoria_servicio']); ?></td>
                            <td><?php echo htmlspecialchars($servicio['descripcion']); ?></td>
                            <td>$<?php echo htmlspecialchars($servicio['precio_venta']); ?></td>
                            <?php if ($_SESSION['role'] === 'administrador'): ?>
                                <td>
                                    <a href="../cruds/crud_servicios.php?action=update&clave=<?php echo urlencode($servicio['clv_servicio']); ?>" class="btn" title='Editar'><i class="fa-solid fa-pen-to-square"></i></a>
                                    <a href="../cruds/crud_servicios.php?action=delete&clave=<?php echo urlencode($servicio['clv_servicio']); ?>" class="btn btn-danger" title='Eliminar'><i class="fa-solid fa-trash"></i></a>
                                </td>
                            <?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

</body>
</html>