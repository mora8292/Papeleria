<?php
    include '../generales/seguridad.php';
    check_role_access(['administrador']);
    include '../generales/conexion.php';

    // CONFIGURACIÓN DE CONCURRENCIA
    $conn->autocommit(FALSE);
    $conn->query("SET SESSION TRANSACTION ISOLATION LEVEL READ COMMITTED");
    $conn->query("SET SESSION innodb_lock_wait_timeout = 10"); 
    $max_retries = 3; 

    $servicio = null;
    $title = "Agregar Servicio";
    $action = $_GET['action'] ?? 'create'; 
    $error = '';

    // Obtener la lista de categorías de servicios
    $categorias_stmt = $conn->prepare("SELECT clv_cserv, categoria_servicio FROM categorias_servicios");
    $categorias_stmt->execute();
    $categorias_servicios = $categorias_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $categorias_stmt->close();

    // Cargar datos para el UPDATE
    if (isset($_GET['action']) && $_GET['action'] == 'update' && isset($_GET['clave'])) {
        $clv_servicio = $_GET['clave'];
        $stmt = $conn->prepare("SELECT * FROM servicios WHERE clv_servicio = ?");
        $stmt->bind_param("s", $clv_servicio);
        $stmt->execute();
        $servicio = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if ($servicio) {
            $title = "Editar Servicio";
            $action = "update";
        }
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $clv_servicio = $_POST['clv_servicio'];
        $clv_cserv = $_POST['clv_cserv'];
        $nombre_servicio = $_POST['nombre_servicio'];
        $descripcion = $_POST['descripcion'];
        $precio_venta = $_POST['precio_venta'];

        if ($_POST['action'] == 'create') {
            $retry_count = 0; 
            do {
                $conn->begin_transaction();
                $transaction_success = false;
                
                try {
                    // BLOQUEAR PARA VERIFICACIÓN ATÓMICA
                    $lock_stmt = $conn->prepare("SELECT clv_servicio FROM servicios WHERE clv_servicio = ? FOR UPDATE");
                    $lock_stmt->bind_param("s", $clv_servicio);
                    $lock_stmt->execute();
                    $lock_stmt->close();
                    
                    // Validar unicidad de la clave del servicio 
                    $check_stmt = $conn->prepare("SELECT 1 FROM servicios WHERE clv_servicio = ?");
                    $check_stmt->bind_param("s", $clv_servicio);
                    $check_stmt->execute();
                    $result = $check_stmt->get_result();
                    $check_stmt->close();

                    if ($result->num_rows > 0) {
                        throw new Exception("Error: La clave de servicio '" . htmlspecialchars($clv_servicio) . "' ya existe.");
                    }
                    
                    // Si la clave es única, proceder con la inserción
                    $stmt = $conn->prepare("INSERT INTO servicios (clv_servicio, clv_cserv, nombre_servicio, descripcion, precio_venta) 
                                             VALUES (?, ?, ?, ?, ?)");
                    $stmt->bind_param("ssssd", $clv_servicio, $clv_cserv, $nombre_servicio, $descripcion, $precio_venta);
                    
                    if (!$stmt->execute()) {
                        throw new Exception("Error al ejecutar la inserción: " . $stmt->error);
                    }
                    $stmt->close();
                    
                    $conn->commit();
                    $transaction_success = true;
                    header("Location: ../vistas/servicios.php?message=Servicio agregado correctamente.");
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
                        $error = "Error al crear servicio: " . $e->getMessage();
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
                    // BLOQUEAR EL SERVICIO PARA UPDATE
                    $lock_stmt = $conn->prepare("SELECT clv_servicio FROM servicios WHERE clv_servicio = ? FOR UPDATE");
                    $lock_stmt->bind_param("s", $clv_servicio);
                    $lock_stmt->execute();
                    $lock_stmt->close();
                    
                    $stmt = $conn->prepare("UPDATE servicios SET clv_cserv = ?, nombre_servicio = ?, descripcion = ?, precio_venta = ? 
                                             WHERE clv_servicio = ?");
                    $stmt->bind_param("sssds", $clv_cserv, $nombre_servicio, $descripcion, $precio_venta, $clv_servicio);
                    
                    if (!$stmt->execute()) {
                        throw new Exception("Error al ejecutar la actualización: " . $stmt->error);
                    }
                    $stmt->close();
                    
                    $conn->commit();
                    $transaction_success = true;
                    header("Location: ../vistas/servicios.php?message=Servicio actualizado correctamente.");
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
                        $error = "Error al actualizar servicio: " . $e->getMessage();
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
                
                $lock_stmt = $conn->prepare("SELECT clv_servicio FROM servicios WHERE clv_servicio = ? FOR UPDATE");
                $lock_stmt->bind_param("s", $clave);
                $lock_stmt->execute();
                $lock_stmt->close();
                
                $check_ventas_stmt = $conn->prepare("SELECT COUNT(*) as total FROM detalle_venta WHERE clv_servicio = ?");
                $check_ventas_stmt->bind_param("s", $clave);
                $check_ventas_stmt->execute();
                $ventas_count = $check_ventas_stmt->get_result()->fetch_assoc()['total'];
                $check_ventas_stmt->close();
                
                if ($ventas_count > 0) {
                    $conn->rollback();
                    header("Location: ../vistas/servicios.php?error=" . urlencode("No se puede eliminar éste servicio."));
                    exit();
                }
                
                $stmt = $conn->prepare("DELETE FROM servicios WHERE clv_servicio = ?");
                
                if ($stmt === FALSE) {
                    throw new Exception("Error al preparar la sentencia: " . $conn->error);
                }
                
                $stmt->bind_param("s", $clave);
                
                if ($stmt->execute()) {
                    if ($conn->commit()) {
                        $stmt->close(); 
                        header("Location: ../vistas/servicios.php?message=Servicio eliminado correctamente.");
                        exit();
                    } else {
                        $conn->rollback();
                        throw new Exception("Error al confirmar la transacción: " . $conn->error);
                    }
                } else {
                    $conn->rollback();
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
                    $error_url = "No se puede eliminar este servicio: " . $e->getMessage();
                    header("Location: ../vistas/servicios.php?error=" . urlencode($error_url));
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

    <?php
        include '../generales/menu.php';
    ?>

    <div class="container">
        <h2><?php echo $title; ?></h2>
        <?php if (isset($error) && $error): ?>
            <p style="color: red;"><?php echo htmlspecialchars($error); ?></p>
        <?php endif; ?>

        <form method="POST" action="../cruds/crud_servicios.php">
            <input type="hidden" name="action" value="<?php echo $action; ?>">
            
            <label for="clv_servicio">Clave del Servicio:</label>
            <input type="text" name="clv_servicio" value="<?php echo htmlspecialchars($servicio['clv_servicio'] ?? ''); ?>" <?php echo $action == 'update' ? 'readonly' : ''; ?> required>
            
            <label for="clv_cserv">Categoría de Servicio:</label>
            <select name="clv_cserv" required>
                <option value="">Selecciona una categoría</option>
                <?php foreach ($categorias_servicios as $categoria): ?>
                    <option value="<?php echo htmlspecialchars($categoria['clv_cserv']); ?>" <?php echo ($servicio && $servicio['clv_cserv'] == $categoria['clv_cserv']) ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars($categoria['categoria_servicio']); ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <label for="nombre_servicio">Nombre del Servicio:</label>
            <input type="text" name="nombre_servicio" value="<?php echo htmlspecialchars($servicio['nombre_servicio'] ?? ''); ?>" required>
            
            <label for="descripcion">Descripción:</label>
            <input type="text" name="descripcion" value="<?php echo htmlspecialchars($servicio['descripcion'] ?? ''); ?>" required>
            
            <label for="precio_venta">Precio de Venta:</label>
            <input type="number" step="0.50" name="precio_venta" value="<?php echo htmlspecialchars($servicio['precio_venta'] ?? ''); ?>" required>

            <div class="form-actions">
                <button type="submit" class="btn btn-success">Guardar</button>
                <a href="../vistas/servicios.php" class="btn">Cancelar</a>
            </div>
        </form>
    </div>

</body>
</html>