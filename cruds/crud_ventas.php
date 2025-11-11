<?php
    include '../generales/seguridad.php';
    check_role_access(['vendedor', 'gerente']);
    include '../generales/conexion.php';

    // CONFIGURACIÓN MEJORADA DE CONCURRENCIA
    $conn->autocommit(FALSE);
    $conn->query("SET SESSION TRANSACTION ISOLATION LEVEL READ COMMITTED");
    $conn->query("SET SESSION innodb_lock_wait_timeout = 10"); 
    $max_retries = 3; 

    $action = $_GET['action'] ?? '';

    if(!isset($_GET['action']) && !isset($_GET['clave'])) {
        $retry_count = 0; 
        
        do {
            $conn->begin_transaction();
            $transaction_success = false;
            
            try {
                // Inserta una fila vacía para obtener el ID de la venta
                $stmt = $conn->prepare("INSERT INTO ventas () VALUES ()");
                
                if (!$stmt->execute()) {
                    throw new Exception("Error al crear la nueva venta: " . $stmt->error);
                }
                
                $clv = $conn->insert_id; 
                $stmt->close();
                
                $conn->commit();
                $transaction_success = true;
                
                header("Location: ../cruds/detalle.php?clave=$clv");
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
                    error_log("Timeout al iniciar venta: " . $e->getMessage());
                    header("Location: ../vistas/ventas.php?error=La operación tardó demasiado tiempo. Intente nuevamente.");
                    exit();
                } else {
                    error_log("Fallo al iniciar venta: " . $e->getMessage());
                    header("Location: ../vistas/ventas.php?error=Fallo al iniciar la venta.");
                    exit();
                }
            }
        } while ($retry_count < $max_retries && !$transaction_success);
        
    } else if ($action === 'delete' && isset($_GET['clave'])) { 
        $clave = $_GET['clave'];
        $retry_count = 0; 

        do {
            try {
                $conn->begin_transaction();
                
                // BLOQUEAR VENTA PARA VERIFICACIÓN ATÓMICA
                $lock_stmt = $conn->prepare("SELECT clv_venta FROM ventas WHERE clv_venta = ? FOR UPDATE");
                $lock_stmt->bind_param("s", $clave);
                $lock_stmt->execute();
                $lock_stmt->close();
                
                // VERIFICAR DETALLES ASOCIADOS ANTES DE ELIMINAR
                $check_detalles_stmt = $conn->prepare("SELECT COUNT(*) as total FROM detalle_venta WHERE clv_venta = ?");
                $check_detalles_stmt->bind_param("s", $clave);
                $check_detalles_stmt->execute();
                $detalles_count = $check_detalles_stmt->get_result()->fetch_assoc()['total'];
                $check_detalles_stmt->close();
                
                // Si hay detalles asociados, eliminarlos primero
                if ($detalles_count > 0) {
                    $conn->rollback();
                    header("Location: ../vistas/ventas.php?error=No se puede eliminar esta venta.");
                    exit();
                }
                
                $stmt = $conn->prepare("DELETE FROM ventas WHERE clv_venta = ?");
                
                if ($stmt === FALSE) {
                    throw new Exception("Error al preparar la sentencia: " . $conn->error);
                }
                
                $stmt->bind_param("s", $clave);
                
                if ($stmt->execute()) {
                    if ($conn->commit()) {
                        $stmt->close(); 
                        header("Location: ../vistas/ventas.php?message=Venta eliminada correctamente.");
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
                    $error_url = "No se puede eliminar esta venta: " . $e->getMessage();
                    header("Location: ../vistas/ventas.php?error=" . urlencode($error_url));
                    exit();
                }
            }
        } while ($retry_count < $max_retries);
    }
    
exit;