<?php
    include '../generales/seguridad.php';
    check_role_access(['administrador']);
    include '../generales/conexion.php';

    // CONFIGURACIÓN CONCURRENCIA
    $conn->autocommit(FALSE);
    $conn->query("SET SESSION TRANSACTION ISOLATION LEVEL READ COMMITTED");
    $conn->query("SET SESSION innodb_lock_wait_timeout = 10");
    $max_retries = 3; 

    $producto = null;
    $title = "Agregar Producto";
    $action = $_GET['action'] ?? 'create'; 
    $error = '';

    // Categorias disponibles
    $categorias_stmt = $conn->prepare("SELECT clv_categoria, categoria_producto FROM categorias");
    $categorias_stmt->execute();
    $categorias = $categorias_stmt->get_result()->fetch_all(MYSQLI_ASSOC);

    // Marcas disponibles
    $marcas_stmt = $conn->prepare("SELECT clv_marca, marca FROM marcas");
    $marcas_stmt->execute();
    $marcas = $marcas_stmt->get_result()->fetch_all(MYSQLI_ASSOC);

    // Cargar datos para el UPDATE
    if (isset($_GET['action']) && $_GET['action'] === 'update' && isset($_GET['clave'])) {
        $clv_producto = $_GET['clave'];
        $stmt = $conn->prepare("SELECT * FROM productos WHERE clv_producto = ?");
        $stmt->bind_param("s", $clv_producto);
        $stmt->execute();
        $producto = $stmt->get_result()->fetch_assoc();
        if ($producto) {
            $title = "Editar Producto";
            $action = "update";
        }
    }

    // CREATE o UPDATE
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $clv_producto = $_POST['clv_producto'];
        $clv_categoria = $_POST['clv_categoria'];
        $clv_marca = $_POST['clv_marca'];
        $nombre_producto = $_POST['nombre_producto'];
        $descripcion = $_POST['descripcion'];
        $stock = (int)$_POST['stock']; 
        $stock_minimo = (int)$_POST['stock_minimo'];
        $precio_compra = $_POST['precio_compra'];
        $precio_venta = $_POST['precio_venta'];

        if ($_POST['action'] === 'create') {
            $retry_count = 0; 
            do {
                $conn->begin_transaction();
                $transaction_success = false;
                
                try {
                    // BLOQUEAR PARA VERIFICACIÓN ATÓMICA
                    $lock_stmt = $conn->prepare("SELECT clv_producto FROM productos WHERE clv_producto = ? FOR UPDATE");
                    $lock_stmt->bind_param("s", $clv_producto);
                    $lock_stmt->execute();
                    $lock_stmt->close();
                    
                    // Validar unicidad de la clave del producto 
                    $check_stmt = $conn->prepare("SELECT 1 FROM productos WHERE clv_producto = ?");
                    $check_stmt->bind_param("s", $clv_producto);
                    $check_stmt->execute();
                    $result = $check_stmt->get_result();
                    $check_stmt->close();
                    
                    if ($result->num_rows > 0) {
                        throw new Exception("La clave de producto '" . htmlspecialchars($clv_producto) . "' ya existe.");
                    }
                    
                    // Si la clave es única, proceder con la inserción
                    $stmt = $conn->prepare("INSERT INTO productos (clv_producto, clv_categoria, clv_marca, nombre_producto, descripcion, stock, stock_minimo, precio_compra, precio_venta) 
                                             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
                    $stmt->bind_param("ssssiidds", $clv_producto, $clv_categoria, $clv_marca, $nombre_producto, $descripcion, $stock, $stock_minimo, $precio_compra, $precio_venta);
                    
                    if (!$stmt->execute()) {
                        throw new Exception("Error al ejecutar la inserción: " . $stmt->error);
                    }
                    $stmt->close();

                    $conn->commit();
                    $transaction_success = true;
                    header("Location: ../vistas/productos.php?message=Producto agregado correctamente.");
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
                        $error = "Error al crear: " . $e->getMessage();
                        break;
                    }
                }
            } while ($retry_count < $max_retries && !$transaction_success);

        } else if ($_POST['action'] === 'update') {
            $retry_count = 0; 
            do {
                $conn->begin_transaction();
                $transaction_success = false;
                
                try {
                    // BLOQUEAR EL PRODUCTO PARA UPDATE
                    $lock_stmt = $conn->prepare("SELECT clv_producto FROM productos WHERE clv_producto = ? FOR UPDATE");
                    $lock_stmt->bind_param("s", $clv_producto);
                    $lock_stmt->execute();
                    $lock_stmt->close();
                    
                    $stmt = $conn->prepare("UPDATE productos SET clv_categoria = ?, clv_marca = ?, nombre_producto = ?, descripcion = ?, stock = ?, stock_minimo = ?, precio_compra = ?, precio_venta = ? 
                                             WHERE clv_producto = ?");
                    $stmt->bind_param("ssssiidds", $clv_categoria, $clv_marca, $nombre_producto, $descripcion, $stock, $stock_minimo, $precio_compra, $precio_venta, $clv_producto);
                    
                    if (!$stmt->execute()) {
                        throw new Exception("Error al ejecutar la actualización: " . $stmt->error);
                    }
                    $stmt->close();

                    $conn->commit();
                    $transaction_success = true;
                    header("Location: ../vistas/productos.php?message=Producto actualizado correctamente.");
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
                        $error = "Error al actualizar: " . $e->getMessage();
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
                $lock_stmt = $conn->prepare("SELECT clv_producto FROM productos WHERE clv_producto = ? FOR UPDATE");
                $lock_stmt->bind_param("s", $clave);
                $lock_stmt->execute();
                $lock_stmt->close();
                
                // VERIFICAR VENTAS ASOCIADAS
                $check_ventas_stmt = $conn->prepare("SELECT COUNT(*) as total FROM detalle_venta WHERE clv_producto = ?");
                $check_ventas_stmt->bind_param("s", $clave);
                $check_ventas_stmt->execute();
                $ventas_count = $check_ventas_stmt->get_result()->fetch_assoc()['total'];
                $check_ventas_stmt->close();
                
                if ($ventas_count > 0) {
                    $conn->rollback();
                    header("Location: ../vistas/productos.php?error=" . urlencode("No se puede eliminar éste producto."));
                    exit();
                }
                
                $stmt = $conn->prepare("DELETE FROM productos WHERE clv_producto = ?");
                
                if ($stmt === FALSE) {
                    throw new Exception("Error al preparar la sentencia: " . $conn->error);
                }
                
                $stmt->bind_param("s", $clave);
                
                if ($stmt->execute()) {
                    if ($conn->commit()) {
                        $stmt->close(); 
                        header("Location: ../vistas/productos.php?message=Producto eliminado correctamente.");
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
                    $error_url = "No se puede eliminar este producto: " . $e->getMessage();
                    header("Location: ../vistas/productos.php?error=" . urlencode($error_url));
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

        <form method="POST" action="../cruds/crud_productos.php">
            <input type="hidden" name="action" value="<?php echo $action; ?>">
            
            <label for="clv_producto">Clave del Producto:</label>
            <input type="text" name="clv_producto" value="<?php echo htmlspecialchars ($producto['clv_producto'] ?? '' ); ?>" <?php echo $action == 'update' ? 'readonly' : ''; ?> required>
            
            <label for="clv_categoria">Categoría:</label>
            <select name="clv_categoria" required>
                <option value="">Selecciona una categoría</option>
                <?php foreach ($categorias as $categoria): ?>
                    <option value="<?php echo htmlspecialchars($categoria['clv_categoria']); ?>" <?php echo ($producto && $producto['clv_categoria'] == $categoria['clv_categoria']) ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars($categoria['categoria_producto']); ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <label for="clv_marca">Marca:</label>
            <select name="clv_marca" required>
                <option value="">Selecciona una marca</option>
                <?php foreach ($marcas as $marca): ?>
                    <option value="<?php echo htmlspecialchars($marca['clv_marca']); ?>" <?php echo ($producto && $producto['clv_marca'] == $marca['clv_marca']) ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars($marca['marca']); ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <label for="nombre_producto">Nombre del Producto:</label>
            <input type="text" name="nombre_producto" value="<?php echo htmlspecialchars($producto['nombre_producto'] ?? ''); ?>" required>
            
            <label for="descripcion">Descripción:</label>
            <input type="text" name="descripcion" value="<?php echo htmlspecialchars($producto['descripcion'] ?? ''); ?>" required>

            <label for="stock">Stock:</label>
            <input type="number" name="stock" value="<?php echo htmlspecialchars($producto['stock'] ?? ''); ?>" required>

            <label for="stock_minimo">Stock Mínimo:</label>
            <input type="number" name="stock_minimo" value="<?php echo htmlspecialchars($producto['stock_minimo'] ?? ''); ?>" required>

            <label for="precio_compra">Precio de Compra:</label>
            <input type="number" step="0.50" name="precio_compra" value="<?php echo htmlspecialchars($producto['precio_compra'] ?? ''); ?>" required>

            <label for="precio_venta">Precio de Venta:</label>
            <input type="number" step="0.50" name="precio_venta" value="<?php echo htmlspecialchars($producto['precio_venta'] ?? ''); ?>" required>

            <div class="form-actions">
                <button type="submit" class="btn btn-success">Guardar</button>
                <a href="../vistas/productos.php" class="btn">Cancelar</a>
            </div>
        </form>
    </div>

</body>
</html>