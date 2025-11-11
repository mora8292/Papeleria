<?php
    include '../generales/seguridad.php';
    check_role_access(['administrador']);
    include '../generales/conexion.php'; 

    // CONFIGURACIÓN DE CONCURRENCIA - AGREGAR
    $conn->autocommit(FALSE);
    $conn->query("SET SESSION TRANSACTION ISOLATION LEVEL READ COMMITTED");

    $database_name = "papeleria";
    $roles_con_privilegios = [];
    $error = '';
    
    $conn = new mysqli("localhost", "root", "", "papeleria"); 
    
    $available_roles = ['administrador', 'gerente', 'vendedor'];

    if (empty($error)) {
        try {
            // AGREGAR MANEJO DE TRANSACCIONES PARA CONCURRENCIA
            $conn->begin_transaction();
            
            foreach ($available_roles as $rol) {
                $tablas = [];
                $columnas = [];

                $sql_grants = "SHOW GRANTS FOR '$rol'";
                $result_grants = $conn->query($sql_grants);
                
                if ($result_grants) {
                    while ($row = $result_grants->fetch_array(MYSQLI_NUM)) {
                        $statement = $row[0];

                        if (preg_match('/GRANT\s+(.+?)\s+ON\s+[`\']?([^`\']*papeleria[^`\']*)[`\']?\.([`\']?[^`\']+[`\']?)/i', $statement, $matches)) {
                            $privileges_str = $matches[1];
                            $table_name = trim($matches[3], '`\'');
                            
                            // Si es USAGE o privilegios globales, saltar
                            if (trim($privileges_str) === 'USAGE') continue;
                            
                            // Procesar privilegios de tabla
                            $tablas[$table_name]['Privileges'] = $privileges_str;
                        }
                        
                        elseif (preg_match('/GRANT\s+([A-Z]+)\s*\(([^)]+)\)\s+ON\s+[`\']?([^`\']*papeleria[^`\']*)[`\']?\.([`\']?[^`\']+[`\']?)/i', $statement, $matches)) {
                            $privilege_type = $matches[1];
                            $column_list = $matches[2];
                            $table_name = trim($matches[4], '`\'');
                            
                            // Procesar cada columna
                            $cols = array_map('trim', explode(',', $column_list));
                            foreach ($cols as $col) {
                                $col = trim($col, '`\' ');
                                if (!empty($col)) {
                                    $key = $table_name . '.' . $col;
                                    if (!isset($columnas[$key])) {
                                        $columnas[$key] = [
                                            'Table_name' => $table_name,
                                            'Column_name' => $col,
                                            'Privileges' => []
                                        ];
                                    }
                                    $columnas[$key]['Privileges'][$privilege_type] = true;
                                }
                            }
                        }
                    }
                } else {
                    $roles_con_privilegios[$rol]['tablas'] = [];
                    $roles_con_privilegios[$rol]['columnas'] = [];
                    continue;
                }
                
                foreach ($columnas as $key => &$data) {
                    $privs_array = array_keys($data['Privileges']);
                    sort($privs_array);
                    $data['Privileges'] = implode(', ', $privs_array);
                }

                $roles_con_privilegios[$rol]['tablas'] = $tablas;
                $roles_con_privilegios[$rol]['columnas'] = $columnas;
            }
            
            $conn->commit();
            
        } catch (Exception $e) {
            $conn->rollback();
            $error = "Error al procesar roles: " . $e->getMessage();
        }
    }
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Gestión de Roles</title>
    <link rel="stylesheet" href="../styles.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
</head>
<body>
    <?php include '../generales/menu.php'; ?>

    <div class="container">
        <h2>Roles y Privilegios</h2>

        <?php if (!empty($error)): ?>
            <p style="color: red; background: #ffe6e6; padding: 10px; border: 1px solid red; border-radius: 5px;">
                Error: <?php echo htmlspecialchars($error); ?>
            </p>
        <?php endif; ?>

        <?php if (empty($roles_con_privilegios)): ?>
            <p class="no-priv">No se encontraron roles con privilegios asignados o la conexión falló.</p>
        <?php else: ?>
            <?php foreach ($roles_con_privilegios as $rol => $datos): ?>
                <div class="role-card">
                    <div class="role-title">
                        <?php echo htmlspecialchars(ucfirst($rol)); ?>
                        <a href="../cruds/crud_roles.php?role=<?php echo urlencode($rol); ?>" 
                           class="btn btn-edit" title='Editar'><i class="fa-solid fa-pen-to-square"></i></a>
                    </div>

                    <?php if (!empty($datos['tablas'])): ?>
                        <?php foreach ($datos['tablas'] as $tabla => $data): ?>
                            <div class="table-group">
                                <strong><?php echo htmlspecialchars($tabla); ?></strong>
                                <div class="priv-list"><?php echo htmlspecialchars($data['Privileges']); ?></div>
                            </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <p class="no-priv">Sin privilegios de acceso completo a tablas.</p>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</body>
</html>