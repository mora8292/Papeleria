<?php
    include '../generales/seguridad.php';
    check_role_access(['administrador']);
    include '../generales/conexion.php';

    // CONFIGURACIÓN DE CONCURRENCIA
    $conn->autocommit(FALSE);
    $conn->query("SET SESSION TRANSACTION ISOLATION LEVEL READ COMMITTED");
    $conn->query("SET SESSION innodb_lock_wait_timeout = 10"); 
    $max_retries = 3; 

    $categoria = null;
    $title = "Agregar Categoría";
    $action = $_GET['action'] ?? 'create';
    $error = '';

    // Cargar datos para el UPDATE
    if (isset($_GET['type']) && $_GET['type'] == 'service' && isset($_GET['clave']) && $action == 'update') {
        $clv_cserv = $_GET['clave'];
        $stmt = $conn->prepare("SELECT * FROM categorias_servicios WHERE clv_cserv = ?");
        $stmt->bind_param("s", $clv_cserv);
        $stmt->execute();
        $categoria = $stmt->get_result()->fetch_assoc();
        if ($categoria) {
            $title = "Editar Categoría";
            $action = "update";
        }
    }

    // CREATE o UPDATE
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $clv_cserv = $_POST['clv_cserv'];
        $categoria_servicio = $_POST['categoria_servicio'];

        if ($_POST['action'] == 'create') {
            $retry_count = 0; 
            do {
                $conn->begin_transaction();
                $transaction_success = false;
                
                try {
                    // BLOQUEAR PARA VERIFICACIÓN ATÓMICA
                    $lock_stmt = $conn->prepare("SELECT clv_cserv FROM categorias_servicios WHERE clv_cserv = ? FOR UPDATE");
                    $lock_stmt->bind_param("s", $clv_cserv);
                    $lock_stmt->execute();
                    $lock_stmt->close();
                    
                    // Verificar unicidad bajo bloqueo
                    $check_stmt = $conn->prepare("SELECT 1 FROM categorias_servicios WHERE clv_cserv = ?");
                    $check_stmt->bind_param("s", $clv_cserv);
                    $check_stmt->execute();
                    
                    if ($check_stmt->get_result()->num_rows > 0) {
                        throw new Exception("Error: La clave de categoría '" . htmlspecialchars($clv_cserv) . "' ya existe.");
                    }
                    $check_stmt->close();

                    //Inserción
                    $stmt = $conn->prepare("INSERT INTO categorias_servicios (clv_cserv, categoria_servicio) VALUES (?, ?)");
                    $stmt->bind_param("ss", $clv_cserv, $categoria_servicio);
                    
                    if (!$stmt->execute()) {
                        throw new Exception("Error al crear: " . $stmt->error);
                    }
                    $stmt->close();
                    
                    $conn->commit();
                    $transaction_success = true;
                    header("Location: ../vistas/categorias.php?message=Categoría agregada correctamente.");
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
                        $error = $e->getMessage();
                        break;
                    }
                }
            } while ($retry_count < $max_retries && !$transaction_success);
            
        } else if ($_POST['action'] == 'update') {
            $retry_count = 0; 
            do {
                $conn->begin_transaction();
                $transaction_success = false;
                
                try {
                    // BLOQUEAR PARA UPDATE
                    $lock_stmt = $conn->prepare("SELECT clv_cserv FROM categorias_servicios WHERE clv_cserv = ? FOR UPDATE");
                    $lock_stmt->bind_param("s", $clv_cserv);
                    $lock_stmt->execute();
                    $lock_stmt->close();
                    
                    $stmt = $conn->prepare("UPDATE categorias_servicios SET categoria_servicio = ? WHERE clv_cserv = ?");
                    $stmt->bind_param("ss", $categoria_servicio, $clv_cserv);
                    
                    if (!$stmt->execute()) {
                        throw new Exception("Error al actualizar: " . $stmt->error);
                    }
                    $stmt->close();
                    
                    $conn->commit();
                    $transaction_success = true;
                    header("Location: ../vistas/categorias.php?message=Categoría actualizada correctamente.");
                    exit();
                    
                } catch (Exception $e) {
                    $conn->rollback();
                    
                    $error_code = $conn->errno;
                    $error_message = $e->getMessage();
                    
                    if (($error_code == 1213 || strpos($error_message, 'Deadlock') !== false) && $retry_count < $max_retries) {
                        $retry_count++;
                        usleep(100000 * $retry_count);
                        continue;
                    } elseif ($error_code == 1205) {
                        $error = "Error: Tiempo de espera agotado. Intente nuevamente.";
                        break;
                    } else {
                        $error = $e->getMessage();
                        break;
                    }
                }
            } while ($retry_count < $max_retries && !$transaction_success);
        }
    } else if ($action === 'delete' && isset($_GET['clave'])) { 
        $clave = $_GET['clave'];
        $retry_count = 0; 
        do {
            try {
                $conn->begin_transaction();
                
                // BLOQUEAR Y VERIFICAR DEPENDENCIAS
                $lock_stmt = $conn->prepare("SELECT clv_cserv FROM categorias_servicios WHERE clv_cserv = ? FOR UPDATE");
                $lock_stmt->bind_param("s", $clave);
                $lock_stmt->execute();
                $lock_stmt->close();
                
                // VERIFICAR SERVICIOS ASOCIADOS
                $check_services_stmt = $conn->prepare("SELECT COUNT(*) as total FROM servicios WHERE clv_cserv = ?");
                $check_services_stmt->bind_param("s", $clave);
                $check_services_stmt->execute();
                $services_count = $check_services_stmt->get_result()->fetch_assoc()['total'];
                $check_services_stmt->close();
                
                if ($services_count > 0) {
                    $conn->rollback();
                    header("Location: ../vistas/categorias.php?error=" . urlencode("No se puede eliminar esta categoría.") . "&type=servicio");
                    exit();
                }
                
                $stmt = $conn->prepare("DELETE FROM categorias_servicios WHERE clv_cserv = ?");
                $stmt->bind_param("s", $clave);
                
                if ($stmt->execute()) {
                    $conn->commit();
                    $stmt->close(); 
                    header("Location: ../vistas/categorias.php?message=Categoría eliminada correctamente.");
                    exit();
                } else {
                    throw new Exception("Error al eliminar: " . $stmt->error);
                }
            } catch (Exception $e) {
                $conn->rollback();
                
                $error_code = $conn->errno;
                if ($error_code == 1213 && $retry_count < $max_retries) {
                    $retry_count++;
                    usleep(100000 * $retry_count);
                    continue;
                } else {
                    header("Location: ../vistas/categorias.php?error=" . urlencode($e->getMessage()) . "&type=servicio");
                    exit();
                }
            }
        } while ($retry_count < $max_retries);
    }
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
        <?php if (isset($error) && $error): ?>
            <p style="color: red;"><?php echo htmlspecialchars($error); ?></p>
        <?php endif; ?>
        <form method="POST" action="../cruds/crud_categorias_servicios.php">
            <input type="hidden" name="action" value="<?php echo $action; ?>">
            <label for="clv_cserv">Clave de la Categoría:</label>
            <input type="text" name="clv_cserv" value="<?php echo htmlspecialchars($categoria['clv_cserv'] ?? ''); ?>" <?php echo $action == 'update' ? 'readonly' : ''; ?> required>
            <label for="categoria_servicio">Nombre de la Categoría:</label>
            <input type="text" name="categoria_servicio" value="<?php echo htmlspecialchars($categoria['categoria_servicio'] ?? ''); ?>" required>
            <div class="form-actions">
                <button type="submit" class="btn btn-success">Guardar</button>
                <a href="../vistas/categorias.php" class="btn">Cancelar</a>
            </div>
        </form>
    </div>
</body>
</html>