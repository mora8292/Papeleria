<?php
    include '../generales/seguridad.php';
    check_role_access(['administrador']);
    include '../generales/conexion.php';

    // CONFIGURACIÓN DE CONCURRENCIA
    $conn->autocommit(FALSE);
    $conn->query("SET SESSION TRANSACTION ISOLATION LEVEL READ COMMITTED");
    $conn->query("SET SESSION innodb_lock_wait_timeout = 10");
    $max_retries = 3; 

    $provedor = null;
    $title = "Agregar Proveedor";
    $action = $_GET['action'] ?? 'create';
    $error = '';
    
    // Carga de categorías y datos existentes
    $categorias_stmt = $conn->prepare("SELECT clv_categoria, categoria_producto FROM categorias");
    $categorias_stmt->execute();
    $categorias = $categorias_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $categorias_stmt->close();
    
    // Cargar datos para el UPDATE
    if (isset($_GET['action']) && $_GET['action'] == 'update' && isset($_GET['clave'])) {
        $clv_provedor = $_GET['clave'];
        
        // Incluir timestamps en todas las consultas
        $stmt = $conn->prepare("SELECT *, UNIX_TIMESTAMP(last_updated) as proveedor_timestamp FROM proveedores WHERE clv_proveedor = ?");
        $stmt->bind_param("s", $clv_provedor);
        $stmt->execute();
        $provedor = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        // Se leen los teléfonos con timestamps
        $stmt_tel = $conn->prepare("SELECT telefono, UNIX_TIMESTAMP(last_updated) as tel_timestamp FROM proveedores_telefonos WHERE clv_proveedor = ?");
        $stmt_tel->bind_param("s", $clv_provedor);
        $stmt_tel->execute();
        $provedor_telefonos = $stmt_tel->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt_tel->close();

        // Se leen los correos con timestamps
        $stmt_email = $conn->prepare("SELECT correo, UNIX_TIMESTAMP(last_updated) as email_timestamp FROM proveedores_correos WHERE clv_proveedor = ?");
        $stmt_email->bind_param("s", $clv_provedor);
        $stmt_email->execute();
        $provedor_correos = $stmt_email->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt_email->close();
        
        if ($provedor) {
            $title = "Editar Proveedor";
            $action = "update";
        }
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $clv_provedor = $_POST['clv_proveedor'];
        $clv_categoria = $_POST['clv_categoria'];
        $empresa = $_POST['empresa'];
        
        if ($_POST['action'] == 'create') {
            $retry_count = 0;
            do {
                $conn->begin_transaction();
                $transaction_success = false;
                
                try {
                    // ORDEN CONSISTENTE DE BLOQUEOS
                    $lock_order = [
                        "SELECT clv_proveedor FROM proveedores WHERE clv_proveedor = ? FOR UPDATE",
                        "SELECT clv_categoria FROM categorias WHERE clv_categoria = ? FOR UPDATE",
                        "SELECT telefono FROM proveedores_telefonos WHERE telefono = ? FOR UPDATE",
                        "SELECT correo FROM proveedores_correos WHERE correo = ? FOR UPDATE"
                    ];
                    
                    foreach ($lock_order as $lock_query) {
                        $lock_stmt = $conn->prepare($lock_query);
                        if (strpos($lock_query, 'clv_proveedor') !== false) {
                            $lock_stmt->bind_param("s", $clv_provedor);
                        } elseif (strpos($lock_query, 'clv_categoria') !== false) {
                            $lock_stmt->bind_param("s", $clv_categoria);
                        } elseif (strpos($lock_query, 'telefono') !== false && !empty($_POST['telefono'])) {
                            $lock_stmt->bind_param("s", $_POST['telefono']);
                        } elseif (strpos($lock_query, 'correo') !== false && !empty($_POST['correo'])) {
                            $lock_stmt->bind_param("s", $_POST['correo']);
                        } else {
                            continue;
                        }
                        $lock_stmt->execute();
                        $lock_stmt->close();
                    }
                    
                    // Verificar si la clave ya existe 
                    $check_clv = $conn->prepare("SELECT 1 FROM proveedores WHERE clv_proveedor = ?");
                    $check_clv->bind_param("s", $clv_provedor);
                    $check_clv->execute();
                    if ($check_clv->get_result()->num_rows > 0) {
                        $check_clv->close();
                        throw new Exception("La clave de proveedor '" . htmlspecialchars($clv_provedor) . "' ya existe.");
                    }
                    $check_clv->close();

                    // Verificar categoría única 
                    $check_stmt = $conn->prepare("SELECT clv_proveedor FROM proveedores WHERE clv_categoria = ? FOR UPDATE");
                    $check_stmt->bind_param("s", $clv_categoria);
                    $check_stmt->execute();
                    if ($check_stmt->get_result()->num_rows > 0) {
                        $check_stmt->close();
                        throw new Exception("Esta categoría ya tiene un proveedor asignado.");
                    }
                    $check_stmt->close();
                    
                    // Verificar teléfono único
                    if (!empty($_POST['telefono'])) {
                        $check_tel_unique = $conn->prepare("SELECT 1 FROM proveedores_telefonos WHERE telefono = ? FOR UPDATE");
                        $check_tel_unique->bind_param("s", $_POST['telefono']);
                        $check_tel_unique->execute();
                        if ($check_tel_unique->get_result()->num_rows > 0) {
                            $check_tel_unique->close();
                            throw new Exception("El teléfono ingresado ya existe para otro proveedor.");
                        }
                        $check_tel_unique->close();
                    }
                    
                    // Verificar correo único 
                    if (!empty($_POST['correo'])) {
                        $check_email_unique = $conn->prepare("SELECT 1 FROM proveedores_correos WHERE correo = ? FOR UPDATE");
                        $check_email_unique->bind_param("s", $_POST['correo']);
                        $check_email_unique->execute();
                        if ($check_email_unique->get_result()->num_rows > 0) {
                            $check_email_unique->close();
                            throw new Exception("El correo ingresado ya existe para otro proveedor.");
                        }
                        $check_email_unique->close();
                    }

                    // INSERCIONES 
                    $stmt = $conn->prepare("INSERT INTO proveedores (clv_proveedor, clv_categoria, empresa) VALUES (?, ?, ?)");
                    $stmt->bind_param("sss", $clv_provedor, $clv_categoria, $empresa);
                    if (!$stmt->execute()) { 
                        throw new Exception("Error al insertar proveedor principal: " . $stmt->error); 
                    }
                    $stmt->close();

                    if (!empty($_POST['telefono'])) {
                        $stmt_tel = $conn->prepare("INSERT INTO proveedores_telefonos (clv_proveedor, telefono) VALUES (?, ?)");
                        $stmt_tel->bind_param("ss", $clv_provedor, $_POST['telefono']);
                        if (!$stmt_tel->execute()) { 
                            throw new Exception("Error al insertar teléfono: " . $stmt_tel->error); 
                        }
                        $stmt_tel->close();
                    }
                    
                    if (!empty($_POST['correo'])) {
                        $stmt_email = $conn->prepare("INSERT INTO proveedores_correos (clv_proveedor, correo) VALUES (?, ?)");
                        $stmt_email->bind_param("ss", $clv_provedor, $_POST['correo']);
                        if (!$stmt_email->execute()) { 
                            throw new Exception("Error al insertar correo: " . $stmt_email->error); 
                        }
                        $stmt_email->close();
                    }
                    
                    $conn->commit();
                    $transaction_success = true; 
                    header("Location: ../vistas/provedores.php?message=Proveedor agregado correctamente.");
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
                        $error = "Error al crear proveedor: " . $e->getMessage();
                        break;
                    }
                }
            } while ($retry_count < $max_retries && !$transaction_success);

        // UPDATE
        } else if ($_POST['action'] == 'update') {
            $retry_count = 0; 
            do {
                $conn->begin_transaction();
                $transaction_success = false; 
                
                try {
                    // VERIFICACIÓN DE CONCURRENCIA CON TIMESTAMPS
                    $proveedor_timestamp = $_POST['proveedor_timestamp'] ?? null;
                    if ($proveedor_timestamp) {
                        $check_proveedor_timestamp = $conn->prepare("SELECT 1 FROM proveedores WHERE clv_proveedor = ? AND UNIX_TIMESTAMP(last_updated) = ?");
                        $check_proveedor_timestamp->bind_param("ss", $clv_provedor, $proveedor_timestamp);
                        $check_proveedor_timestamp->execute();
                        if ($check_proveedor_timestamp->get_result()->num_rows == 0) {
                            throw new Exception("El proveedor ha sido modificado por otro usuario, vuelve a intentarlo.");
                        }
                        $check_proveedor_timestamp->close();
                    }

                    // Verificar timestamps de teléfonos existentes
                    $telefonos_timestamps = $_POST['telefonos_timestamps'] ?? [];
                    $telefonos_originales = $_POST['telefonos_originales'] ?? [];
                    foreach ($telefonos_originales as $index => $telefono_original) {
                        $timestamp = $telefonos_timestamps[$index] ?? null;
                        if ($timestamp) {
                            $check_tel_timestamp = $conn->prepare("SELECT 1 FROM proveedores_telefonos WHERE clv_proveedor = ? AND telefono = ? AND UNIX_TIMESTAMP(last_updated) = ?");
                            $check_tel_timestamp->bind_param("sss", $clv_provedor, $telefono_original, $timestamp);
                            $check_tel_timestamp->execute();
                            if ($check_tel_timestamp->get_result()->num_rows == 0) {
                                throw new Exception("El teléfono '$telefono_original' ha sido modificado o eliminado por otro usuario.");
                            }
                            $check_tel_timestamp->close();
                        }
                    }

                    // Verificar timestamps de correos existentes
                    $correos_timestamps = $_POST['correos_timestamps'] ?? [];
                    $correos_originales = $_POST['correos_originales'] ?? [];
                    foreach ($correos_originales as $index => $correo_original) {
                        $timestamp = $correos_timestamps[$index] ?? null;
                        if ($timestamp) {
                            $check_email_timestamp = $conn->prepare("SELECT 1 FROM proveedores_correos WHERE clv_proveedor = ? AND correo = ? AND UNIX_TIMESTAMP(last_updated) = ?");
                            $check_email_timestamp->bind_param("sss", $clv_provedor, $correo_original, $timestamp);
                            $check_email_timestamp->execute();
                            if ($check_email_timestamp->get_result()->num_rows == 0) {
                                throw new Exception("El correo '$correo_original' ha sido modificado o eliminado por otro usuario.");
                            }
                            $check_email_timestamp->close();
                        }
                    }
                    
                    $lock_stmt = $conn->prepare("SELECT clv_proveedor FROM proveedores WHERE clv_proveedor = ? FOR UPDATE");
                    $lock_stmt->bind_param("s", $clv_provedor);
                    $lock_stmt->execute(); 
                    $lock_stmt->close();
                    
                    // Categoría: que no haya sido tomada por otro proveedor durante el bloqueo
                    $check_stmt = $conn->prepare("SELECT clv_proveedor FROM proveedores WHERE clv_categoria = ? AND clv_proveedor != ?");
                    $check_stmt->bind_param("ss", $clv_categoria, $clv_provedor);
                    $check_stmt->execute();
                    if ($check_stmt->get_result()->num_rows > 0) {
                        $check_stmt->close();
                        throw new Exception("Error: Esta categoría ya tiene un proveedor asignado.");
                    }
                    $check_stmt->close();

                    // Nuevos teléfonos: que no hayan sido agregados a otro proveedor
                    $telefonos_nuevos = $_POST['telefonos_nuevos'] ?? [];
                    foreach ($telefonos_nuevos as $telefono) {
                        if (!empty($telefono)) {
                            $check_tel_unique = $conn->prepare("SELECT 1 FROM proveedores_telefonos WHERE telefono = ? FOR UPDATE");
                            $check_tel_unique->bind_param("s", $telefono);
                            $check_tel_unique->execute();
                            if ($check_tel_unique->get_result()->num_rows > 0) {
                                $check_tel_unique->close();
                                throw new Exception("Error: El teléfono '" . htmlspecialchars($telefono) . "' ya existe para otro proveedor.");
                            }
                            $check_tel_unique->close();
                        }
                    }
                    
                    // Nuevos correos: que no hayan sido agregados a otro proveedor
                    $correos_nuevos = $_POST['correos_nuevos'] ?? [];
                    foreach ($correos_nuevos as $correo) {
                        if (!empty($correo)) {
                            $check_email_unique = $conn->prepare("SELECT 1 FROM proveedores_correos WHERE correo = ? FOR UPDATE");
                            $check_email_unique->bind_param("s", $correo);
                            $check_email_unique->execute();
                            if ($check_email_unique->get_result()->num_rows > 0) {
                                $check_email_unique->close();
                                throw new Exception("Error: El correo '" . htmlspecialchars($correo) . "' ya existe para otro proveedor.");
                            }
                            $check_email_unique->close();
                        }
                    }
                    
                    // Teléfonos existentes modificados: que el nuevo valor no exista en otro proveedor
                    $telefonos_existentes = $_POST['telefonos_existentes'] ?? [];
                    $telefonos_originales = $_POST['telefonos_originales'] ?? [];
                    foreach ($telefonos_existentes as $index => $telefono) {
                        $original = $telefonos_originales[$index];
                        if ($telefono != $original) {
                            $check_tel_unique = $conn->prepare("SELECT 1 FROM proveedores_telefonos WHERE telefono = ? AND clv_proveedor != ?");
                            $check_tel_unique->bind_param("ss", $telefono, $clv_provedor);
                            $check_tel_unique->execute();
                            if ($check_tel_unique->get_result()->num_rows > 0) {
                                $check_tel_unique->close();
                                throw new Exception("Error: El número de teléfono '" . htmlspecialchars($telefono) . "' ya está registrado con otro proveedor.");
                            }
                            $check_tel_unique->close();
                        }
                    }

                    // Correos existentes modificados: que el nuevo valor no exista en otro proveedor
                    $correos_existentes = $_POST['correos_existentes'] ?? [];
                    $correos_originales = $_POST['correos_originales'] ?? [];
                    foreach ($correos_existentes as $index => $correo) {
                        $original = $correos_originales[$index];
                        if ($correo != $original) {
                            $check_email_unique = $conn->prepare("SELECT 1 FROM proveedores_correos WHERE correo = ? AND clv_proveedor != ?");
                            $check_email_unique->bind_param("ss", $correo, $clv_provedor);
                            $check_email_unique->execute();
                            if ($check_email_unique->get_result()->num_rows > 0) {
                                $check_email_unique->close();
                                throw new Exception("Error: El correo '" . htmlspecialchars($correo) . "' ya está registrado con otro proveedor.");
                            }
                            $check_email_unique->close();
                        }
                    }
                    
                    // Actualizar en la tabla principal
                    $stmt = $conn->prepare("UPDATE proveedores SET clv_categoria = ?, empresa = ? WHERE clv_proveedor = ?");
                    $stmt->bind_param("sss", $clv_categoria, $empresa, $clv_provedor);
                    if (!$stmt->execute()) { throw new Exception("Error al actualizar la tabla principal: " . $stmt->error); }
                    $stmt->close();
                    
                    // Eliminar telefonos
                    $telefonos_a_eliminar = $_POST['telefonos_a_eliminar'] ?? [];
                    foreach ($telefonos_a_eliminar as $tel) {
                        $delete_stmt = $conn->prepare("DELETE FROM proveedores_telefonos WHERE clv_proveedor = ? AND telefono = ?");
                        $delete_stmt->bind_param("ss", $clv_provedor, $tel);
                        if (!$delete_stmt->execute()) { 
                            throw new Exception("Error al eliminar teléfono: " . $delete_stmt->error); 
                        }
                        $delete_stmt->close();
                    }

                    // Eliminar correos
                    $correos_a_eliminar = $_POST['correos_a_eliminar'] ?? [];
                    foreach ($correos_a_eliminar as $email) {
                        $delete_stmt = $conn->prepare("DELETE FROM proveedores_correos WHERE clv_proveedor = ? AND correo = ?");
                        $delete_stmt->bind_param("ss", $clv_provedor, $email);
                        if (!$delete_stmt->execute()) { throw new Exception("Error al eliminar correo: " . $delete_stmt->error); }
                        $delete_stmt->close();
                    }

                    // Actualizar teléfonos existentes
                    foreach ($telefonos_existentes as $index => $telefono) {
                        $original = $telefonos_originales[$index];
                        if ($telefono != $original) {
                            $update_tel = $conn->prepare("UPDATE proveedores_telefonos SET telefono = ? WHERE clv_proveedor = ? AND telefono = ?");
                            $update_tel->bind_param("sss", $telefono, $clv_provedor, $original);
                            if (!$update_tel->execute()) { throw new Exception("Error al actualizar teléfono existente: " . $update_tel->error); }
                            $update_tel->close();
                        }
                    }

                    // Insertar nuevos teléfonos
                    foreach ($telefonos_nuevos as $telefono) {
                        if (!empty($telefono)) {
                            $stmt_tel_insert = $conn->prepare("INSERT INTO proveedores_telefonos (clv_proveedor, telefono) VALUES (?, ?)");
                            $stmt_tel_insert->bind_param("ss", $clv_provedor, $telefono);
                            if (!$stmt_tel_insert->execute()) { throw new Exception("Error al insertar nuevo teléfono: " . $stmt_tel_insert->error); }
                            $stmt_tel_insert->close();
                        }
                    }

                    // Actualizar correos existentes
                    foreach ($correos_existentes as $index => $correo) {
                        $original = $correos_originales[$index];
                        if ($correo != $original) {
                            $update_email = $conn->prepare("UPDATE proveedores_correos SET correo = ? WHERE clv_proveedor = ? AND correo = ?");
                            $update_email->bind_param("sss", $correo, $clv_provedor, $original);
                            if (!$update_email->execute()) { throw new Exception("Error al actualizar correo existente: " . $update_email->error); }
                            $update_email->close();
                        }
                    }
                    
                    // Insertar nuevos correos
                    foreach ($correos_nuevos as $correo) {
                        if (!empty($correo)) {
                            $stmt_email_insert = $conn->prepare("INSERT INTO proveedores_correos (clv_proveedor, correo) VALUES (?, ?)");
                            $stmt_email_insert->bind_param("ss", $clv_provedor, $correo);
                            if (!$stmt_email_insert->execute()) { throw new Exception("Error al insertar nuevo correo: " . $stmt_email_insert->error); }
                            $stmt_email_insert->close();
                        }
                    }

                    $conn->commit();
                    $transaction_success = true;
                    header("Location: ../vistas/provedores.php?message=Proveedor actualizado correctamente.");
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
                        $error = "Error al actualizar proveedor: " . $e->getMessage();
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
                
                // BLOQUEAR el proveedor para verificación atómica
                $lock_stmt = $conn->prepare("SELECT clv_proveedor FROM proveedores WHERE clv_proveedor = ? FOR UPDATE");
                $lock_stmt->bind_param("s", $clave);
                $lock_stmt->execute();
                $lock_stmt->close();
                
                // VERIFICAR SI LA CATEGORÍA DEL PROVEEDOR TIENE PRODUCTOS ASOCIADOS
                $check_products_stmt = $conn->prepare("
                    SELECT COUNT(*) as total_productos 
                    FROM productos p 
                    JOIN proveedores pr ON p.clv_categoria = pr.clv_categoria 
                    WHERE pr.clv_proveedor = ?
                ");
                $check_products_stmt->bind_param("s", $clave);
                $check_products_stmt->execute();
                $result = $check_products_stmt->get_result();
                $row = $result->fetch_assoc();
                $check_products_stmt->close();
                
                // Si hay productos asociados a la categoría del proveedor, NO permitir eliminación
                if ($row['total_productos'] > 0) {
                    $conn->rollback();
                    header("Location: ../vistas/provedores.php?error=No se puede eliminar el proveedor porque tiene una categoría asociada.");
                    exit();
                }
                
                // SI NO HAY PRODUCTOS
                
                // Primero eliminar teléfonos
                $stmt_tel = $conn->prepare("DELETE FROM proveedores_telefonos WHERE clv_proveedor = ?");
                if ($stmt_tel === FALSE) {
                    throw new Exception("Error al preparar eliminación de teléfonos: " . $conn->error);
                }
                $stmt_tel->bind_param("s", $clave);
                $stmt_tel->execute();
                $stmt_tel->close();
                
                // Luego eliminar correos
                $stmt_email = $conn->prepare("DELETE FROM proveedores_correos WHERE clv_proveedor = ?");
                if ($stmt_email === FALSE) {
                    throw new Exception("Error al preparar eliminación de correos: " . $conn->error);
                }
                $stmt_email->bind_param("s", $clave);
                $stmt_email->execute();
                $stmt_email->close();
                
                // Finalmente eliminar el proveedor principal
                $stmt = $conn->prepare("DELETE FROM proveedores WHERE clv_proveedor = ?");
                if ($stmt === FALSE) {
                    throw new Exception("Error al preparar la sentencia: " . $conn->error);
                }
                
                $stmt->bind_param("s", $clave);
                
                if ($stmt->execute()) {
                    if ($conn->commit()) {
                        $stmt->close(); 
                        header("Location: ../vistas/provedores.php?message=Proveedor eliminado correctamente.");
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
                    $error_url = "No se puede eliminar este proveedor: " . $e->getMessage();
                    header("Location: ../vistas/provedores.php?error=" . urlencode($error_url));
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
        <?php if ($error): ?>
            <p style="color: red;"><?php echo htmlspecialchars($error); ?></p>
        <?php endif; ?>

        <form method="POST" action="../cruds/crud_provedores.php" id="form_proveedor">
            <input type="hidden" name="action" value="<?php echo $action; ?>">
            
            <?php if ($action == 'update' && isset($provedor['proveedor_timestamp'])): ?>
                <input type="hidden" name="proveedor_timestamp" value="<?php echo htmlspecialchars($provedor['proveedor_timestamp']); ?>">
            <?php endif; ?>
            
            <label for="clv_proveedor">Clave del Proveedor:</label>
            <input type="text" name="clv_proveedor" value="<?php echo htmlspecialchars($provedor['clv_proveedor'] ?? ''); ?>" <?php echo $action == 'update' ? 'readonly' : ''; ?> required>
            <label for="clv_categoria">Categoría de Productos:</label>
            <select name="clv_categoria" required>
                <option value="">Selecciona una categoría</option>
                <?php foreach ($categorias as $categoria): ?>
                    <option value="<?php echo htmlspecialchars($categoria['clv_categoria']); ?>" <?php echo ($provedor && $provedor['clv_categoria'] == $categoria['clv_categoria']) ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars($categoria['categoria_producto']); ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <label for="empresa">Nombre de la Empresa:</label>
            <input type="text" name="empresa" value="<?php echo htmlspecialchars($provedor['empresa'] ?? ''); ?>" required>
            
            <?php if ($action == 'update'): ?>
                <br><br>
                <div id="telefonos_container">
                    <label>Teléfonos:</label>
                    <?php if (count($provedor_telefonos) > 0): ?>
                        <?php foreach ($provedor_telefonos as $tel): ?>
                            <div class="campo-existente">
                                <br>
                                <input type="text" name="telefonos_existentes[]" value="<?php echo htmlspecialchars($tel['telefono']); ?>">
                                <input type="hidden" name="telefonos_originales[]" value="<?php echo htmlspecialchars($tel['telefono']); ?>">
                                <input type="hidden" name="telefonos_timestamps[]" value="<?php echo htmlspecialchars($tel['tel_timestamp'] ?? ''); ?>">
                                <button type="button" class="btn btn-danger" onclick="eliminarCampoExistente(this, 'telefonos', '<?php echo htmlspecialchars($tel['telefono']); ?>')">Eliminar</button>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
                <br> <button type="button" onclick="agregarCampo('telefonos')" class="btn">Agregar nuevo teléfono</button>

                <br><br>
                <div id="correos_container">
                    <label>Correos:</label>
                    <?php if (count($provedor_correos) > 0): ?>
                        <?php foreach ($provedor_correos as $email): ?>
                            <div class="campo-existente">
                                <br>
                                <input type="email" name="correos_existentes[]" value="<?php echo htmlspecialchars($email['correo']); ?>">
                                <input type="hidden" name="correos_originales[]" value="<?php echo htmlspecialchars($email['correo']); ?>">
                                <input type="hidden" name="correos_timestamps[]" value="<?php echo htmlspecialchars($email['email_timestamp'] ?? ''); ?>">
                                <button type="button" class="btn btn-danger" onclick="eliminarCampoExistente(this, 'correos', '<?php echo htmlspecialchars($email['correo']); ?>')">Eliminar</button>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            <br><button type="button" onclick="agregarCampo('correos')" class="btn">Agregar nuevo correo</button>

            <?php else: ?>

                <label for="telefono">Teléfono:</label>
                <input type="text" name="telefono" value="">
                <label for="correo">Correo:</label>
                <input type="email" name="correo" value="">

            <?php endif; ?>
            
            <div class="form-actions">
                <button type="submit" class="btn btn-success">Guardar</button>
                <a href="../vistas/provedores.php" class="btn">Cancelar</a>
            </div>
        </form>
    </div>

    <script>
        function agregarCampo(tipo) {
            const container = document.getElementById(tipo + '_container');

            const saltoDeLinea = document.createElement('br');
            container.appendChild(saltoDeLinea);

            const div = document.createElement('div');
            const input = document.createElement('input');
            input.type = tipo === 'telefonos' ? 'text' : 'email';
            input.name = tipo + '_nuevos[]';
            input.placeholder = tipo === 'telefonos' ? 'Nuevo ' + tipo.slice(0, -1) : 'Nuevo ' + tipo.slice(0, -1);
            input.required = true;
            
            const botonEliminar = document.createElement('button');
            botonEliminar.type = 'button';
            botonEliminar.classList.add('btn', 'btn-danger');
            botonEliminar.textContent = 'Eliminar';
            botonEliminar.onclick = function() {
                div.remove();
            };

            div.appendChild(input);
            div.appendChild(botonEliminar);
            container.appendChild(div);
        }

        function eliminarCampoExistente(button, tipo, valor) {
            const div = button.parentNode;
            div.remove();

            const inputEliminar = document.createElement('input');
            inputEliminar.type = 'hidden';
            inputEliminar.name = tipo + '_a_eliminar[]';
            inputEliminar.value = valor;
            document.getElementById('form_proveedor').appendChild(inputEliminar);
        }
    </script>
</body>
</html>