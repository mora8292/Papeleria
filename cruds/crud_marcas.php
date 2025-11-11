<?php
    include '../generales/seguridad.php';
    check_role_access(['administrador']);
    include '../generales/conexion.php';

    // CONFIGURACIÓN CONCURRENCIA
    $conn->autocommit(FALSE);
    $conn->query("SET SESSION TRANSACTION ISOLATION LEVEL READ COMMITTED");
    $conn->query("SET SESSION innodb_lock_wait_timeout = 10"); 
    $max_retries = 3; 

    $marca = null;
    $categorias_asignadas = []; 
    $title = "Agregar Marca";
    $action = $_GET['action'] ?? 'create'; 
    $error = '';
    $message = '';

    // Categorías disponibles
    $categorias_stmt = $conn->query("SELECT clv_categoria, categoria_producto FROM categorias ORDER BY categoria_producto");
    $categorias = $categorias_stmt->fetch_all(MYSQLI_ASSOC);

    // Cargar datos para el UPDATE
    if (isset($_GET['clave'])) {
        $clv_marca = $_GET['clave'];

        // Cargar datos de la marca
        $stmt = $conn->prepare("SELECT * FROM marcas WHERE clv_marca = ?");
        $stmt->bind_param("s", $clv_marca);
        $stmt->execute();
        $marca = $stmt->get_result()->fetch_assoc();
        
        // Cargar categorías asignadas
        $stmt_cat = $conn->prepare("SELECT clv_categoria FROM marcas_categorias WHERE clv_marca = ?");
        $stmt_cat->bind_param("s", $clv_marca);
        $stmt_cat->execute();
        $result_cat = $stmt_cat->get_result();
        while ($row = $result_cat->fetch_assoc()) {
            $categorias_asignadas[] = $row['clv_categoria'];
        }

        if ($marca && $action === 'update') {
            $title = "Editar Marca";
            $action = "update";
        }
    }
    
    // CREATE o UPDATE
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $clv_marca = $_POST['clv_marca'];
        $nombre_marca = $_POST['marca']; 
        $categorias_seleccionadas = $_POST['categorias'] ?? []; 
        $post_action = $_POST['action'];

        // CREATE
        if ($post_action == 'create') {
            $retry_count = 0; 
            do {
                $conn->begin_transaction();
                $transaction_success = false;
                
                try {
                    // BLOQUEO PARA VERIFICACIÓN ATÓMICA
                    $lock_stmt = $conn->prepare("SELECT clv_marca FROM marcas WHERE clv_marca = ? FOR UPDATE");
                    $lock_stmt->bind_param("s", $clv_marca);
                    $lock_stmt->execute();
                    $lock_stmt->close();
                    
                    // Validar unicidad de la clave de la marca 
                    $check_stmt = $conn->prepare("SELECT 1 FROM marcas WHERE clv_marca = ?");
                    $check_stmt->bind_param("s", $clv_marca);
                    $check_stmt->execute();
                    $result = $check_stmt->get_result();

                    if ($result->num_rows > 0) {
                        throw new Exception("Error: La clave de marca '" . htmlspecialchars($clv_marca) . "' ya existe.");
                    }
                    $check_stmt->close();

                    // Inserción en marcas
                    $stmt = $conn->prepare("INSERT INTO marcas (clv_marca, marca) VALUES (?, ?)");
                    $stmt->bind_param("ss", $clv_marca, $nombre_marca);
                    
                    if (!$stmt->execute()) {
                        throw new Exception("Error al insertar marca principal: " . $stmt->error);
                    }
                    $stmt->close();

                    // Inserción en marcas_categorias
                    if (!empty($categorias_seleccionadas)) {
                        $sql_insert_cat = "INSERT INTO marcas_categorias (clv_marca, clv_categoria) VALUES (?, ?)";
                        $stmt_cat_insert = $conn->prepare($sql_insert_cat);

                        if ($stmt_cat_insert === FALSE) {
                            throw new Exception("Error al preparar la asignación de categorías: " . $conn->error);
                        }

                        foreach ($categorias_seleccionadas as $cat_clave) {
                            $stmt_cat_insert->bind_param("ss", $clv_marca, $cat_clave);
                            if (!$stmt_cat_insert->execute()) {
                                throw new Exception("Error al asignar categoría '" . htmlspecialchars($cat_clave) . "': " . $stmt_cat_insert->error);
                            }
                        }
                        $stmt_cat_insert->close();
                    }

                    $conn->commit();
                    $transaction_success = true;
                    header("Location: ../vistas/marcas.php?message=Marca agregada correctamente.");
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
                        $error = "Error al crear marca: " . $e->getMessage();
                        break;
                    }
                }
            } while ($retry_count < $max_retries && !$transaction_success);
            
        // UPDATE
        } else if ($post_action === 'update') {
            $retry_count = 0; 
            do {
                $conn->begin_transaction();
                $transaction_success = false;
                
                try {
                    // BLOQUEAR LA MARCA PARA UPDATE
                    $lock_stmt = $conn->prepare("SELECT clv_marca FROM marcas WHERE clv_marca = ? FOR UPDATE");
                    $lock_stmt->bind_param("s", $clv_marca);
                    $lock_stmt->execute();
                    $lock_stmt->close();
                    
                    // Actualización en tabla principal
                    $stmt = $conn->prepare("UPDATE marcas SET marca = ? WHERE clv_marca = ?");
                    $stmt->bind_param("ss", $nombre_marca, $clv_marca);
                    
                    if (!$stmt->execute()) {
                        throw new Exception("Error al actualizar marca: " . $stmt->error);
                    }
                    $stmt->close();
                    
                    // Eliminar relaciones existentes
                    $stmt_delete = $conn->prepare("DELETE FROM marcas_categorias WHERE clv_marca = ?");
                    $stmt_delete->bind_param("s", $clv_marca);
                    if (!$stmt_delete->execute()) {
                        throw new Exception("Error al limpiar categorías: " . $stmt_delete->error);
                    }
                    $stmt_delete->close();

                    // Insertar nuevas relaciones
                    if (!empty($categorias_seleccionadas)) {
                        $sql_insert_cat = "INSERT INTO marcas_categorias (clv_marca, clv_categoria) VALUES (?, ?)";
                        $stmt_cat_insert = $conn->prepare($sql_insert_cat);

                        if ($stmt_cat_insert === FALSE) {
                            throw new Exception("Error al preparar la re-asignación de categorías: " . $conn->error);
                        }

                        foreach ($categorias_seleccionadas as $cat_clave) {
                            $stmt_cat_insert->bind_param("ss", $clv_marca, $cat_clave); 
                            if (!$stmt_cat_insert->execute()) {
                                throw new Exception("Error al re-asignar categoría '" . htmlspecialchars($cat_clave) . "': " . $stmt_cat_insert->error);
                            }
                        }
                        $stmt_cat_insert->close();
                    }

                    $conn->commit();
                    $transaction_success = true;
                    header("Location: ../vistas/marcas.php?message=Marca actualizada correctamente.");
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
                        $error = "Error al actualizar marca: " . $e->getMessage();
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
                $lock_stmt = $conn->prepare("SELECT clv_marca FROM marcas WHERE clv_marca = ? FOR UPDATE");
                $lock_stmt->bind_param("s", $clave);
                $lock_stmt->execute();
                $lock_stmt->close();
                
                // VERIFICAR SI HAY PRODUCTOS ASOCIADOS
                $check_products_stmt = $conn->prepare("SELECT COUNT(*) as total_productos FROM productos WHERE clv_marca = ?");
                $check_products_stmt->bind_param("s", $clave);
                $check_products_stmt->execute();
                $result = $check_products_stmt->get_result();
                $row = $result->fetch_assoc();
                $check_products_stmt->close();
                
                // Si hay productos asociados, NO permitir eliminación
                if ($row['total_productos'] > 0) {
                    $conn->rollback();
                    header("Location: ../vistas/marcas.php?error=No se puede eliminar la marca porque tiene productos asociados.");
                    exit();
                }
                
                // Primero eliminar relaciones en marcas_categorias
                $stmt_relaciones = $conn->prepare("DELETE FROM marcas_categorias WHERE clv_marca = ?");
                if ($stmt_relaciones === FALSE) {
                    throw new Exception("Error al preparar eliminación de relaciones: " . $conn->error);
                }
                $stmt_relaciones->bind_param("s", $clave);
                $stmt_relaciones->execute();
                $stmt_relaciones->close();
                
                // Luego eliminar la marca principal
                $stmt = $conn->prepare("DELETE FROM marcas WHERE clv_marca = ?");
                
                if ($stmt === FALSE) {
                    throw new Exception("Error al preparar la sentencia: " . $conn->error);
                }
                
                $stmt->bind_param("s", $clave);
                
                if ($stmt->execute()) {
                    if ($conn->commit()) {
                        $stmt->close(); 
                        header("Location: ../vistas/marcas.php?message=Marca eliminada correctamente.");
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
                    $error_url = "No se puede eliminar esta marca: " . $e->getMessage();
                    header("Location: ../vistas/marcas.php?error=" . urlencode($error_url));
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
    <style>
        .checkbox-group {
            border: 1px solid #ccc;
            padding: 10px;
            max-height: 200px;
            overflow-y: auto;
        }
        .checkbox-group label {
            display: block;
            margin-bottom: 5px;
        }
    </style>
</head>
<body>

    <?php include '../generales/menu.php'; ?>

    <div class="container">
        <h2><?php echo $title; ?></h2>
        <?php if ($error): ?>
            <p style="color: red;"><?php echo htmlspecialchars($error); ?></p>
        <?php endif; ?>

        <form method="POST" action="../cruds/crud_marcas.php">
            <input type="hidden" name="action" value="<?php echo $action; ?>">
            
            <label for="clv_marca">Clave de la Marca:</label>
            <input type="text" name="clv_marca" value="<?php echo htmlspecialchars($marca['clv_marca'] ?? ''); ?>" <?php echo $action == 'update' ? 'readonly' : ''; ?> required>
            
            <label for="marca">Nombre de la Marca:</label>
            <input type="text" name="marca" value="<?php echo htmlspecialchars($marca['marca'] ?? ''); ?>" required>
            
            <label>Categorías Relacionadas:</label>
            <div class="checkbox-group">
                <?php foreach ($categorias as $categoria): 
                    $clv = $categoria['clv_categoria'];
                    // Verificar si la categoría está asignada a la marca (solo en 'update')
                    $checked = ($action == 'update' && in_array($clv, $categorias_asignadas)) ? 'checked' : '';
                ?>
                    <label>
                        <input type="checkbox" name="categorias[]" value="<?php echo htmlspecialchars($clv); ?>" <?php echo $checked; ?>>
                        <?php echo htmlspecialchars($categoria['categoria_producto']); ?>
                    </label>
                <?php endforeach; ?>
            </div>
            <br>
            
            <div class="form-actions">
                <button type="submit" class="btn btn-success">Guardar</button>
                <a href="../vistas/marcas.php" class="btn">Cancelar</a>
            </div>
        </form>
    </div>

</body>
</html>