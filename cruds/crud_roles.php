<?php
    include '../generales/seguridad.php';
    check_role_access(['administrador']);
    include '../generales/conexion.php'; 

    $conn = new mysqli("localhost", "root", "", "papeleria");

    // CONFIGURACIÓN MEJORADA DE CONCURRENCIA - MANTENER FUNCIONALIDAD EXISTENTE
    $conn->autocommit(FALSE);
    $conn->query("SET SESSION TRANSACTION ISOLATION LEVEL READ COMMITTED");
    $conn->query("SET SESSION innodb_lock_wait_timeout = 10"); 
    $max_retries = 3; 

    $database_name = "papeleria";
    
    if ($conn->connect_error) {
        die("Error de Conexión: " . $conn->connect_error);
    }
    
    $error = '';
    $role_to_edit = $_REQUEST['role'] ?? '';
    $available_roles = ['administrador', 'gerente', 'vendedor'];
    
    $privileges = ['SELECT', 'INSERT', 'UPDATE', 'DELETE']; 

    function get_db_structure($conn, $db_name) {
        $structure = [];
        try {
            $sql_tables = "SELECT TABLE_NAME FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = ?";
            
            $stmt_tables = $conn->prepare($sql_tables);
            $stmt_tables->bind_param("s", $db_name);
            $stmt_tables->execute();
            $result_tables = $stmt_tables->get_result();

            while ($table_row = $result_tables->fetch_assoc()) {
                $table_name = $table_row['TABLE_NAME'];
                $structure[$table_name] = [];

                $sql_cols = "SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?";
                $stmt_cols = $conn->prepare($sql_cols);
                $stmt_cols->bind_param("ss", $db_name, $table_name);
                $stmt_cols->execute();
                $result_cols = $stmt_cols->get_result();

                while ($col_row = $result_cols->fetch_assoc()) {
                    $structure[$table_name][] = $col_row['COLUMN_NAME'];
                }
                $stmt_cols->close();
            }
            $stmt_tables->close();
        } catch (Exception $e) {
             error_log("Error al cargar estructura DB: " . $e->getMessage());
        }
        return $structure;
    }

    // Privilegios 
    function get_current_privileges($conn, $role, $db_name) {
        $privs = []; 
        $safe_role = $conn->real_escape_string($role);
        $sql = "SHOW GRANTS FOR '$safe_role'"; 
        $result = $conn->query($sql);
        
        if ($result) {
            while ($row = $result->fetch_array(MYSQLI_NUM)) {
                $statement = $row[0];
                
                // Privilegios de tabla completa
                if (preg_match('/GRANT\s+([A-Z,\s]+)\s+ON\s+`?' . preg_quote($db_name) . '`?\.`?([^`]+)`?/i', $statement, $matches)) {
                    $raw_privs = trim($matches[1]);
                    $table_name = $matches[2];
                    
                    if (!isset($privs[$table_name])) {
                        $privs[$table_name] = ['table' => []];
                    }

                    $granted_privs = array_map('strtolower', array_map('trim', explode(',', $raw_privs)));
                    foreach ($granted_privs as $priv) {
                        if (in_array($priv, ['select', 'insert', 'update', 'delete'])) {
                            $privs[$table_name]['table'][$priv] = true;
                        }
                    }
                }
                // Privilegios de columna
                elseif (preg_match('/GRANT\s+([A-Z]+)\s*\(([^)]+)\)\s+ON\s+`?' . preg_quote($db_name) . '`?\.`?([^`]+)`?/i', $statement, $matches)) {
                    $privilege = strtolower($matches[1]);
                    $columns = array_map('trim', explode(',', $matches[2]));
                    $table_name = $matches[3];
                    
                    if (!isset($privs[$table_name])) {
                        $privs[$table_name] = ['table' => []];
                    }
                    
                    foreach ($columns as $col) {
                        $col = trim($col, '`');
                        if (!isset($privs[$table_name][$col])) {
                            $privs[$table_name][$col] = [];
                        }
                        $privs[$table_name][$col][$privilege] = true;
                    }
                }
            }
        }
        return $privs;
    }

    $db_structure = get_db_structure($conn, $database_name);
    $current_privs = get_current_privileges($conn, $role_to_edit, $database_name);

    // UPDATE
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && $role_to_edit) {
        $safe_role = $conn->real_escape_string($role_to_edit);
        $changes = $_POST['privileges'] ?? [];
        
        $retry_count = 0; 
        do {
            $conn->begin_transaction();
            $transaction_success = false;
            
            try {
                // VERIFICACIÓN DE CONCURRENCIA 
                if (!in_array($role_to_edit, $available_roles)) {
                    throw new Exception("Rol no válido para edición.");
                }
                
                // VERIFICAR QUE EL ROL EXISTA EN EL SISTEMA
                $check_role_stmt = $conn->prepare("SELECT 1 FROM mysql.roles_mapping WHERE Role = ? LIMIT 1");
                $check_role_stmt->bind_param("s", $role_to_edit);
                $check_role_stmt->execute();
                if ($check_role_stmt->get_result()->num_rows === 0) {
                    throw new Exception("El rol especificado no existe en el sistema.");
                }
                $check_role_stmt->close();
                
                // REVOCAR TODOS los privilegios existentes en la base de datos papeleria
                foreach ($db_structure as $table => $columns) {
                    $safe_table = $conn->real_escape_string($table);
                    // Revocar todos los privilegios en esta tabla
                    $conn->query("REVOKE ALL PRIVILEGES ON `$database_name`.`$safe_table` FROM '$safe_role'");
                }
                
                // APLICAR los nuevos privilegios
                foreach ($changes as $table => $table_privs) {
                    $safe_table = $conn->real_escape_string($table);
                    
                    $table_grants = $table_privs['table'] ?? [];
                    $column_grants = $table_privs['column'] ?? [];
                    
                    // Procesar privilegios a nivel de TABLA
                    $table_privileges = [];
                    foreach (['select', 'insert', 'update', 'delete'] as $priv) {
                        if (isset($table_grants[$priv])) {
                            $table_privileges[] = strtoupper($priv);
                        }
                    }
                    
                    // Si hay privilegios de tabla, aplicarlos
                    if (!empty($table_privileges)) {
                        $priv_list = implode(', ', $table_privileges);
                        $sql_grant = "GRANT $priv_list ON `$database_name`.`$safe_table` TO '$safe_role'";
                        
                        if (!$conn->query($sql_grant)) {
                            throw new Exception("Error al otorgar privilegios de tabla ($priv_list) a $table: " . $conn->error);
                        }
                    }
                    
                    // Procesar privilegios a nivel de COLUMNA 
                    $column_privileges = [];
                    foreach ($column_grants as $columna => $col_privs) {
                        $safe_columna = $conn->real_escape_string($columna);
                        
                        foreach (['select', 'insert', 'update'] as $priv) {
                            // Solo aplicar privilegios de columna
                            if (isset($col_privs[$priv]) && !isset($table_grants[$priv])) {
                                if (!isset($column_privileges[$priv])) {
                                    $column_privileges[$priv] = [];
                                }
                                $column_privileges[$priv][] = "`$safe_columna`";
                            }
                        }
                    }
                    
                    // Aplicar privilegios de columna
                    foreach ($column_privileges as $privilege => $columns) {
                        if (!empty($columns)) {
                            $column_list = implode(', ', array_unique($columns));
                            $sql_grant = "GRANT $privilege ($column_list) ON `$database_name`.`$safe_table` TO '$safe_role'";
                            
                            if (!$conn->query($sql_grant)) {
                                throw new Exception("Error al otorgar privilegios de columna ($privilege) a $table: " . $conn->error);
                            }
                        }
                    }
                }
                
                $conn->query("FLUSH PRIVILEGES");
                $conn->commit();
                $transaction_success = true;
                
                header("Location: ../vistas/roles.php?message=Privilegios del rol " . urlencode($role_to_edit) . " actualizados correctamente.");
                exit();

            } catch (Exception $e) {
                $conn->rollback();
                
                $error_code = $conn->errno;
                $error_message = $e->getMessage();
                
                if (($error_code == 1213 || strpos($error_message, 'Deadlock') !== false) && $retry_count < $max_retries) {
                    $retry_count++;
                    usleep(100000 * $retry_count); 
                    continue; 
                } elseif ($error_code == 1205 || strpos($error_message, 'Lock wait timeout') !== false) {
                    $error = "Error: La operación tardó demasiado tiempo. Intente nuevamente.";
                    break;
                } else {
                    $error = "Error al actualizar privilegios: " . $e->getMessage();
                    break;
                }
            }
        } while ($retry_count < $max_retries && !$transaction_success);
    }
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Editar Rol: <?php echo htmlspecialchars(ucfirst($role_to_edit)); ?></title>
    <link rel="stylesheet" href="../styles.css">
    
</head>
<body>
    <?php include '../generales/menu.php'; ?>

    <div class="container">
        <h2>Privilegios para Rol: <?php echo htmlspecialchars(ucfirst($role_to_edit)); ?></h2>
        
        <?php if ($error): ?>
            <p style="color: red; font-weight: bold;"><?php echo htmlspecialchars($error); ?></p>
        <?php endif; ?>

        <?php if (!in_array($role_to_edit, $available_roles)): ?>
            <p style="color: red;">Rol no válido para edición.</p>
        <?php else: ?>

            <form method="POST" action="crud_roles.php">
                <input type="hidden" name="role" value="<?php echo htmlspecialchars($role_to_edit); ?>">

                <?php foreach ($db_structure as $table => $columns): 
                    $table_id = 'table_' . htmlspecialchars($table);
                ?>
                    <div class="table-container">
                        <div class="table-header" id="<?php echo $table_id; ?>_header">
                            <?php echo htmlspecialchars($table); ?>
                        </div>
                        
                        <div class="column-list" id="<?php echo $table_id; ?>_content">
                            <div style="margin-bottom: 15px; border-bottom: 1px dashed #ccc; padding-bottom: 10px;">
                                <strong>Permisos a Nivel de Tabla</strong>
                                <div class="table-checkbox-container">
                                    <?php foreach (['SELECT', 'INSERT', 'UPDATE', 'DELETE'] as $priv): 
                                        $lower_priv = strtolower($priv);
                                        $is_table_level = isset($current_privs[$table]['table'][$lower_priv]);
                                    ?>
                                        <label>
                                            <input type="checkbox" 
                                                   name="privileges[<?php echo htmlspecialchars($table); ?>][table][<?php echo $lower_priv; ?>]" 
                                                   <?php echo $is_table_level ? 'checked' : ''; ?>
                                                   onchange="toggleColumnPrivileges('<?php echo $table_id; ?>', '<?php echo $lower_priv; ?>', this.checked)">
                                            <?php echo $priv; ?>
                                        </label>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                            
                            <div style="margin-bottom: 5px;"><strong>Permisos a Nivel de Columna</strong></div>

                            <?php foreach ($columns as $col): 
                                $col_id = $table_id . '_' . htmlspecialchars($col);
                            ?>
                                <div class="column-item">
                                    <span class="column-label"><?php echo htmlspecialchars($col); ?></span>
                                    <div class="table-checkbox-container">
                                        <?php foreach (['SELECT', 'INSERT', 'UPDATE'] as $priv): 
                                            $lower_priv = strtolower($priv);
                                            $is_col_level = isset($current_privs[$table][$col][$lower_priv]);
                                            $is_table_checked = isset($current_privs[$table]['table'][$lower_priv]);
                                        ?>
                                            <label>
                                                <input type="checkbox" 
                                                       id="<?php echo $col_id . '_' . $lower_priv; ?>"
                                                       name="privileges[<?php echo htmlspecialchars($table); ?>][column][<?php echo htmlspecialchars($col); ?>][<?php echo $lower_priv; ?>]" 
                                                       <?php echo $is_col_level ? 'checked' : ''; ?>
                                                       <?php echo $is_table_checked ? 'disabled' : ''; ?>
                                                       data-table-id="<?php echo $table_id; ?>"
                                                       data-privilege="<?php echo $lower_priv; ?>">
                                                <?php echo $priv; ?>
                                            </label>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
                
                <div class="form-actions" style="margin-top: 20px;">
                    <button type="submit" class="btn btn-success">Guardar</button>
                    <a href="../vistas/roles.php" class="btn">Cancelar</a>
                </div>
            </form>
        <?php endif; ?>
    </div>

    <script>
        // JAVASCRIPT EXISTENTE - MANTENER
        document.addEventListener('DOMContentLoaded', function() {
            document.querySelectorAll('.table-container').forEach(container => {
                const tableId = container.querySelector('.table-header').id.replace('_header', '');
                ['select', 'insert', 'update', 'delete'].forEach(priv => {
                    const tableCheckbox = container.querySelector(`input[name$="[table][${priv}]"]`);
                    if (tableCheckbox) {
                        toggleColumnPrivileges(tableId, priv, tableCheckbox.checked); 
                    }
                });
            });
        });

        function toggleColumnPrivileges(tableId, privilege, isChecked) {
            document.querySelectorAll(`#${tableId}_content input[data-privilege="${privilege}"]`).forEach(colCheckbox => {
                colCheckbox.disabled = isChecked;
                if (isChecked) {
                    colCheckbox.checked = false; 
                }
            });
        }
    </script>
</body>
</html>