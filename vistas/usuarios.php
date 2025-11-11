<?php
    include '../generales/seguridad.php';
    check_role_access(['administrador']);
    include '../generales/conexion.php';

    // CONFIGURACIÓN DE CONCURRENCIA - AGREGAR
    $conn->autocommit(FALSE);
    $conn->query("SET SESSION TRANSACTION ISOLATION LEVEL READ COMMITTED");

    // 1. Obtención de parámetros de filtro y búsqueda
    $message = $_GET['message'] ?? '';
    $busqueda_query = $_GET['busqueda'] ?? '';
    $filtro_rol = $_GET['rol'] ?? '';

    $usuarios_con_rol = [];
    $roles_existentes = [];
    $error = null;

    try {
        // AGREGAR TRANSACCIÓN PARA CONSULTAS
        $conn->begin_transaction();
        
        // --- CONSULTA PARA OBTENER ROLES ÚNICOS (PARA EL FILTRO) ---
        $roles_query = $conn->query("SELECT DISTINCT Role FROM mysql.roles_mapping ORDER BY Role");
        if ($roles_query) {
            $roles_existentes = $roles_query->fetch_all(MYSQLI_ASSOC);
        }

        // --- CONSULTA PRINCIPAL DE USUARIOS Y ROLES (CON FILTROS) ---
        
        $sql = "
            SELECT u.User, u.Host, GROUP_CONCAT(rm.Role SEPARATOR ', ') AS Roles
            FROM mysql.user u
            JOIN mysql.roles_mapping rm ON u.User = rm.User AND u.Host = rm.Host
            WHERE u.Host = '%'
        ";

        $params = [];
        $types = '';
        $where_clauses = [];

        // Filtro de búsqueda por nombre de usuario (LIKE)
        if (!empty($busqueda_query)) {
            $where_clauses[] = "u.User LIKE ?";
            $busqueda = "%" . $busqueda_query . "%";
            $params[] = $busqueda;
            $types .= 's';
        }

        // Filtro por rol específico
        if (!empty($filtro_rol)) {
            // Utilizamos HAVING para filtrar por el rol concatenado si el usuario puede tener múltiples roles
            // Si el rol es el único asignado, lo buscamos en el rol mapeado.
            // La cláusula HAVING se aplicará después del GROUP BY.
            $where_clauses[] = "rm.Role = ?"; 
            $params[] = $filtro_rol;
            $types .= 's';
        }
        
        // Aplicar cláusulas WHERE si existen
        if (!empty($where_clauses)) {
            // NOTA: Para el filtro de Rol, es más limpio aplicar WHERE rm.Role = ?
            // Si el filtro de rol existe, añadimos la cláusula directamente a la condición de JOIN/WHERE.
            // Si solo existe la búsqueda por nombre, se aplica WHERE u.User LIKE ?
            if (count($where_clauses) > 0) {
                 $sql .= " AND " . implode(" AND ", $where_clauses);
            }
        }
        
        // Cierre de la consulta con GROUP BY y ORDER BY
        $sql .= " GROUP BY u.User, u.Host ORDER BY u.User";

        $stmt = $conn->prepare($sql);
        
        if ($stmt === false) {
             throw new Exception("Error al preparar la consulta SQL: " . $conn->error);
        }

        if (!empty($params)) {
            // Solo bind_param si hay filtros
            $stmt->bind_param($types, ...$params);
        }
        
        $stmt->execute();
        $usuarios_con_rol = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        
        $conn->commit();
        
    } catch (Exception $e) {
        $conn->rollback();
        $error = "Error al cargar usuarios y roles: " . $e->getMessage();
    }
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Administración de Usuarios</title>
    <link rel="stylesheet" href="../styles.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body>
    <?php include '../generales/menu.php'; ?>

    <div class="container">
        <h2>Usuarios</h2>
        
        <?php if (!empty($message)): ?>
            <p style="color: green; font-weight: bold;"><?php echo htmlspecialchars($message); ?></p>
        <?php endif; ?>
        <?php if (isset($error)): ?>
            <p style="color: red;"><?php echo htmlspecialchars($error); ?></p>
        <?php endif; ?>

        <div class="form-busqueda" style="margin-bottom: 20px;">
            <form method="GET" action="../vistas/usuarios.php" class="form-busqueda">
                <input type="text" name="busqueda" placeholder="Buscar por nombre de usuario..." 
                       value="<?php echo htmlspecialchars($busqueda_query); ?>">
                
                <select name="rol">
                    <option value="">Todos los Roles</option>
                    <?php foreach ($roles_existentes as $r): ?>
                        <option value="<?php echo htmlspecialchars($r['Role']); ?>"
                                <?php echo ($filtro_rol == $r['Role']) ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($r['Role']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <button type="submit" class="btn" title='Filtrar'><i class="fas fa-filter"></i>Filtrar</button>
            </form>
        </div>
        <div class="form-actions" style="margin-bottom: 20px;">
            <a href="../cruds/crud_usuarios.php?action=create" class="btn btn-success"><i class="fas fa-plus"></i> Nuevo</a>
        </div>

        <?php if (empty($usuarios_con_rol)): ?>
            <p>No se encontraron usuarios con roles asignados que coincidan con los criterios de búsqueda.</p>
        <?php else: ?>
            <table>
                <thead>
                    <tr>
                        <th>Usuario</th>
                        <th>Rol</th>
                        <th>Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($usuarios_con_rol as $usuario): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($usuario['User']); ?></td>
                            <td><?php echo htmlspecialchars($usuario['Roles']); ?></td>
                            <td>
                                <a href="../cruds/crud_usuarios.php?action=edit&user=<?php echo urlencode($usuario['User']); ?>&host=<?php echo urlencode($usuario['Host']); ?>" class="btn btn-primary" title='Editar'><i class="fa-solid fa-pen-to-square"></i></a>
                                
                                <form method="POST" action="../cruds/crud_usuarios.php" style="display:inline-block;" onsubmit="return confirm('¿Está seguro de que desea eliminar al usuario <?php echo htmlspecialchars($usuario['User']); ?>? Esta acción es irreversible y eliminará el usuario de la base de datos.');">
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="user" value="<?php echo htmlspecialchars($usuario['User']); ?>">
                                    <input type="hidden" name="host" value="<?php echo htmlspecialchars($usuario['Host']); ?>">
                                    <button type="submit" class="btn btn-danger" title='Eliminar'><i class="fa-solid fa-trash"></i></button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
</body>
</html>