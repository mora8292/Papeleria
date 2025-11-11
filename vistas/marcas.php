<?php
    include '../generales/seguridad.php';
    check_role_access(['vendedor', 'administrador']);
    include '../generales/conexion.php';

    $error = $_GET['error'] ?? null;
    $message = $_GET['message'] ?? null;

    $busqueda_query = $_GET['busqueda'] ?? '';
    $filtro_categoria = $_GET['categoria'] ?? '';

    // Consulta base
    $sql = "SELECT m.clv_marca, m.marca FROM marcas m";

    $params = [];
    $types = '';
    $where_clauses = [];
    $join_clauses = "";
    
    // Filtrado por Categoría
    if (!empty($filtro_categoria)) {
        $join_clauses .= " JOIN marcas_categorias mc ON m.clv_marca = mc.clv_marca";
        $where_clauses[] = "mc.clv_categoria = ?";
        $params[] = $filtro_categoria;
        $types .= 's';
    }

    // Búsqueda General
    if (!empty($busqueda_query)) {
        $where_clauses[] = "(m.clv_marca LIKE ? OR m.marca LIKE ?)";
        $busqueda = "%" . $busqueda_query . "%";
        $params[] = $busqueda;
        $params[] = $busqueda;
        $types .= 'ss';
    }
    
    // Consulta
    $sql .= $join_clauses;
    if (!empty($where_clauses)) {
        $sql .= " WHERE " . implode(" AND ", $where_clauses);
    }
    $sql .= " GROUP BY m.clv_marca, m.marca ORDER BY m.marca"; 

    $stmt = $conn->prepare($sql);
    if ($stmt === FALSE) {
        $error = "Error de SQL al cargar marcas: " . htmlspecialchars($conn->error) . " [SQL: " . htmlspecialchars($sql) . "]";
        $marcas = [];
    } else {
        if (!empty($params)) {
            if (!$stmt->bind_param($types, ...$params)) {
                 $error = "Error al enlazar parámetros: " . $stmt->error;
            }
        }
        
        if (!isset($error)) {
            if ($stmt->execute()) {
                $marcas = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            } else {
                $error = "Error al ejecutar la consulta de marcas: " . $stmt->error;
                $marcas = [];
            }
        }
        if (isset($stmt)) $stmt->close();
    }

    // Consulta para llenar categorías
    $categorias_query = $conn->query("SELECT clv_categoria, categoria_producto FROM categorias ORDER BY categoria_producto");
    $categorias = $categorias_query->fetch_all(MYSQLI_ASSOC);
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Marcas</title>
    <link rel="stylesheet" href="../styles.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body>

    <?php
        include '../generales/menu.php';
    ?>

    <div class="container">
        <h2>Listado de Marcas</h2>
        <?php if (isset($message)): ?>
            <p style="color: green; font-weight: bold;"><?php echo htmlspecialchars($message); ?></p>
        <?php endif; ?>
        <?php if (isset($error)): ?>
            <p style="color: red; font-weight: bold;"><?php echo htmlspecialchars($error); ?></p>
        <?php endif; ?>
        
        <div class="form-busqueda">
            <form method="GET" action="../vistas/marcas.php" class="form-busqueda">
                <input type="text" name="busqueda" placeholder="Buscar clave o nombre de marca..." 
                       value="<?php echo htmlspecialchars($busqueda_query); ?>">
                
                <select name="categoria">
                    <option value="">Categorías</option>
                    <?php foreach ($categorias as $c): ?>
                        <option value="<?php echo htmlspecialchars($c['clv_categoria']); ?>"
                                <?php echo ($filtro_categoria == $c['clv_categoria']) ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($c['categoria_producto']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <button type="submit" class="btn"><i class="fas fa-filter"></i> Filtrar</button>
            </form>
        </div>
        
        <?php if ($_SESSION['role'] === 'administrador'): ?>
            <a href="../cruds/crud_marcas.php?action=create" class="btn btn-success" title='Nuevo'> <i class="fas fa-plus"></i> Nuevo</a>
        <?php endif; ?>
        
        <table>
            <thead>
                <tr>
                    <th>Clave</th>
                    <th>Marca</th>
                    <?php if ($_SESSION['role'] === 'administrador'): ?>
                        <th>Acciones</th>
                    <?php endif; ?>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($marcas)): ?>
                    <tr>
                         <td>No se encontraron marcas.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($marcas as $marca): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($marca['clv_marca']); ?></td>
                            <td><?php echo htmlspecialchars($marca['marca']); ?></td>
                            
                            <?php if ($_SESSION['role'] === 'administrador'): ?>
                                <td>
                                    <a href="../cruds/crud_marcas.php?action=update&clave=<?php echo htmlspecialchars($marca['clv_marca']); ?>" class="btn" title='Editar'><i class="fas fa-pen-to-square"></i></a>
                                    <a href="../cruds/crud_marcas.php?action=delete&clave=<?php echo htmlspecialchars($marca['clv_marca']); ?>" class="btn btn-danger" title='Eliminar'><i class="fas fa-trash"></i></a>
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