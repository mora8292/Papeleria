<?php
    include '../generales/seguridad.php';
    check_role_access(['administrador']);
    include '../generales/conexion.php'; 

    $conn = new mysqli("localhost", "root", "", "papeleria");

    // CONFIGURACIÓN DE CONCURRENCIA
    $conn->autocommit(FALSE);
    $conn->query("SET SESSION TRANSACTION ISOLATION LEVEL READ COMMITTED");
    $conn->query("SET SESSION innodb_lock_wait_timeout = 10"); 
    $max_retries = 3;

    $title = "Agregar Usuario";
    $action = $_REQUEST['action'] ?? 'create';
    $error = '';
    $user_data = ['User' => '', 'Host' => '%', 'Roles' => []];
    $user_roles_actual = [];
    
    $available_roles = ['administrador', 'gerente', 'vendedor'];

    // Cargar datos para edición
    if ($action === 'edit' && isset($_GET['user'], $_GET['host'])) {
        $user_data['User'] = $_GET['user'];
        $user_data['Host'] = $_GET['host'];
        $title = "Editar Rol de Usuario";

        try {
            $stmt = $conn->prepare("SELECT Role FROM mysql.roles_mapping WHERE User = ? AND Host = ?");
            $stmt->bind_param("ss", $user_data['User'], $user_data['Host']);
            $stmt->execute();
            $result = $stmt->get_result();
            while ($row = $result->fetch_assoc()) {
                $user_roles_actual[] = $row['Role'];
            }
            $stmt->close();
        } catch (mysqli_sql_exception $e) {
            $error = "Error al cargar roles del usuario: " . $e->getMessage();
        }
    }
    
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $post_action = $_POST['action'];

        if ($post_action === 'create') {
            $user = trim($_POST['user']);
            $password = $_POST['password'];
            $role_to_assign = $_POST['role'] ?? null;
            $host = '%'; 
            
            if (empty($user) || empty($password) || empty($role_to_assign)) {
                $error = "Todos los campos son obligatorios.";
            } else {
                $retry_count = 0;
                do {
                    $conn->begin_transaction();
                    $transaction_success = false;
                    
                    try {
                        $safe_user = $conn->real_escape_string($user);
                        $safe_host = $conn->real_escape_string($host);
                        $safe_password = $conn->real_escape_string($password);
                        $safe_role = $conn->real_escape_string($role_to_assign);

                        // BLOQUEAR PARA VERIFICACIÓN ATÓMICA
                        $lock_stmt = $conn->prepare("SELECT User FROM mysql.user WHERE User = ? AND Host = ? FOR UPDATE");
                        $lock_stmt->bind_param("ss", $user, $host);
                        $lock_stmt->execute();
                        $lock_stmt->close();

                        // VERIFICAR SI EL USUARIO YA EXISTE - PREVENIR RACE CONDITION
                        $check_user_stmt = $conn->prepare("SELECT 1 FROM mysql.user WHERE User = ? AND Host = ?");
                        $check_user_stmt->bind_param("ss", $user, $host);
                        $check_user_stmt->execute();
                        if ($check_user_stmt->get_result()->num_rows > 0) {
                            throw new Exception("El usuario '$user'@'$host' ya existe en el sistema.");
                        }
                        $check_user_stmt->close();

                        // VERIFICAR QUE EL ROL EXISTA
                        if (!in_array($role_to_assign, $available_roles)) {
                            throw new Exception("El rol '$role_to_assign' no es válido.");
                        }

                        // CREAR USUARIO
                        if (!$conn->query("CREATE USER '$safe_user'@'$safe_host' IDENTIFIED BY '$safe_password'")) {
                             throw new Exception("Error al crear usuario: " . $conn->error);
                        }
                        
                        // ASIGNAR ROL
                        if ($conn->query("GRANT '$safe_role' TO '$safe_user'@'$safe_host'")) {
                            $conn->query("SET DEFAULT ROLE '$safe_role' FOR '$safe_user'@'$safe_host'");
                            $conn->query("GRANT SELECT ON mysql.roles_mapping TO '$safe_user'@'$safe_host'");
                        } else {
                            $conn->query("DROP USER '$safe_user'@'$safe_host'"); 
                            throw new Exception("Error al asignar el rol: " . $conn->error);
                        }
                        
                        $conn->query("FLUSH PRIVILEGES");
                        $conn->commit();
                        $transaction_success = true;
                        header("Location: ../vistas/usuarios.php?message=Usuario " . urlencode($user) . " creado y rol asignado correctamente.");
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
                            $error = "Error al crear usuario: " . $e->getMessage();
                            break;
                        }
                    }
                } while ($retry_count < $max_retries && !$transaction_success);
            }
            // Mantener datos en caso de error
            $user_data['User'] = $user ?? '';
        } 
        
        // UPDATE ROL
        else if ($post_action === 'update_role') {
            $user = trim($_POST['user']);
            $host = $_POST['host'];
            $new_role = $_POST['new_role'] ?? null;

            if (empty($user) || empty($new_role)) {
                 $error = "El usuario y el rol son obligatorios.";
            } else {
                $retry_count = 0;
                do {
                    $conn->begin_transaction();
                    $transaction_success = false;
                    
                    try {
                        $safe_user = $conn->real_escape_string($user);
                        $safe_host = $conn->real_escape_string($host);
                        $safe_new_role = $conn->real_escape_string($new_role);

                        // BLOQUEAR PARA VERIFICACIÓN ATÓMICA
                        $lock_stmt = $conn->prepare("SELECT User FROM mysql.user WHERE User = ? AND Host = ? FOR UPDATE");
                        $lock_stmt->bind_param("ss", $user, $host);
                        $lock_stmt->execute();
                        $lock_stmt->close();

                        // VERIFICAR QUE EL USUARIO EXISTA
                        $check_user_stmt = $conn->prepare("SELECT 1 FROM mysql.user WHERE User = ? AND Host = ?");
                        $check_user_stmt->bind_param("ss", $user, $host);
                        $check_user_stmt->execute();
                        if ($check_user_stmt->get_result()->num_rows === 0) {
                            throw new Exception("El usuario '$user'@'$host' no existe en el sistema.");
                        }
                        $check_user_stmt->close();

                        // VERIFICAR QUE EL ROL EXISTA
                        if (!in_array($new_role, $available_roles)) {
                            throw new Exception("El rol '$new_role' no es válido.");
                        }

                        // Revocar todos los roles disponibles
                        foreach ($available_roles as $role) {
                            $safe_role = $conn->real_escape_string($role);
                            $conn->query("REVOKE '$safe_role' FROM '$safe_user'@'$safe_host'");
                        }
                        
                        // Asignar el nuevo rol
                        if (!$conn->query("GRANT '$safe_new_role' TO '$safe_user'@'$safe_host'")) {
                            throw new Exception("Error al asignar el nuevo rol: " . $conn->error);
                        }
                        $conn->query("SET DEFAULT ROLE '$safe_new_role' FOR '$safe_user'@'$safe_host'");

                        $conn->query("FLUSH PRIVILEGES");
                        $conn->commit();
                        $transaction_success = true;
                        header("Location: ../vistas/usuarios.php?message=Rol del usuario " . urlencode($user) . " actualizado a " . urlencode($new_role) . " correctamente.");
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
                            $error = "Error al actualizar rol: " . $e->getMessage();
                            break;
                        }
                    }
                } while ($retry_count < $max_retries && !$transaction_success);

                if (!$transaction_success) {
                    $user_data['User'] = $user;
                    $user_data['Host'] = $host;
                    $title = "Editar Roles para " . htmlspecialchars($user);

                    // Recargar roles actuales
                    $user_roles_actual = [];
                    try {
                        $stmt = $conn->prepare("SELECT Role FROM mysql.roles_mapping WHERE User = ? AND Host = ?");
                        $stmt->bind_param("ss", $user, $host);
                        $stmt->execute();
                        $result = $stmt->get_result();
                        while ($row = $result->fetch_assoc()) {
                            $user_roles_actual[] = $row['Role'];
                        }
                        $stmt->close();
                    } catch (Exception $ex) {
                        $error .= " | No se pudieron recargar los roles.";
                    }
                    $action = 'edit';
                }
            }
        }
        
        // DELETE 
        else if ($post_action === 'delete') {
            $user = trim($_POST['user']);
            $host = $_POST['host'];

            if (empty($user) || empty($host)) {
                $error = "Clave de usuario no proporcionada.";
            } else {
                $retry_count = 0;
                do {
                    $conn->begin_transaction();
                    $transaction_success = false;
                    
                    try {
                        $safe_user = $conn->real_escape_string($user);
                        $safe_host = $conn->real_escape_string($host);

                        // BLOQUEAR PARA VERIFICACIÓN ATÓMICA
                        $lock_stmt = $conn->prepare("SELECT User FROM mysql.user WHERE User = ? AND Host = ? FOR UPDATE");
                        $lock_stmt->bind_param("ss", $user, $host);
                        $lock_stmt->execute();
                        $lock_stmt->close();

                        // VERIFICAR QUE EL USUARIO EXISTA
                        $check_user_stmt = $conn->prepare("SELECT 1 FROM mysql.user WHERE User = ? AND Host = ?");
                        $check_user_stmt->bind_param("ss", $user, $host);
                        $check_user_stmt->execute();
                        if ($check_user_stmt->get_result()->num_rows === 0) {
                            throw new Exception("El usuario '$user'@'$host' no existe en el sistema.");
                        }
                        $check_user_stmt->close();

                        if (!$conn->query("DROP USER '$safe_user'@'$safe_host'")) {
                             throw new Exception("Error al eliminar usuario: " . $conn->error);
                        }
                        
                        $conn->query("FLUSH PRIVILEGES");
                        $conn->commit();
                        $transaction_success = true;

                        header("Location: ../vistas/usuarios.php?message=Usuario " . urlencode($user) . " eliminado correctamente.");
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
                            $error = "Error al eliminar usuario: " . $e->getMessage();
                            break;
                        }
                    }
                } while ($retry_count < $max_retries && !$transaction_success);
            }
        }
    }

    if ($action === 'create' || $action === 'edit'):
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title><?php echo $title; ?></title>
    <link rel="stylesheet" href="../styles.css">
</head>
<body>
    <?php include '../generales/menu.php'; ?>

    <div class="container">
        <h2><?php echo $title; ?></h2>
        
        <?php if ($error): ?>
            <p style="color: red;"><?php echo htmlspecialchars($error); ?></p>
        <?php endif; ?>

        <form method="POST" action="crud_usuarios.php">
            <input type="hidden" name="action" value="<?php echo $action === 'create' ? 'create' : 'update_role'; ?>">
            
            <label for="user">Nombre de Usuario:</label>
            <input type="text" name="user" value="<?php echo htmlspecialchars($user_data['User']); ?>" <?php echo $action === 'edit' ? 'readonly' : ''; ?> required><br><br>
            
            <?php if ($action === 'create'): ?>
                <label for="password">Contraseña:</label><br>
                <input type="password" name="password" required><br><br><br>
            <?php else: ?>
                <input type="hidden" name="host" value="<?php echo htmlspecialchars($user_data['Host']); ?>">
            <?php endif; ?>

            <label for="role"><?php echo $action === 'create' ? 'Rol:' : 'Nuevo Rol:'; ?></label>
            <select name="<?php echo $action === 'create' ? 'role' : 'new_role'; ?>" required>
                <option value="">Seleccione un Rol</option>
                <?php foreach ($available_roles as $role): 
                    $selected = ($action === 'edit' && in_array($role, $user_roles_actual)) ? 'selected' : '';
                ?>
                    <option value="<?php echo htmlspecialchars($role); ?>" <?php echo $selected; ?>>
                        <?php echo htmlspecialchars(ucfirst($role)); ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <p class="nota-form">Nota: Solo se puede asignar un rol principal por usuario.</p>
            
            <div class="form-actions">
                <button type="submit" class="btn btn-success">Guardar</button>
                <a href="../vistas/usuarios.php" class="btn">Cancelar</a>
            </div>
        </form>
    </div>
</body>
</html>

<?php 
    endif; 
?>