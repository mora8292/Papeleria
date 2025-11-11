<?php
    include '../generales/seguridad.php';
    check_role_access(['vendedor', 'gerente']);
    include '../generales/conexion.php';

    // CONFIGURACIÓN DE CONCURRENCIA
    $conn->autocommit(FALSE);
    $conn->query("SET SESSION TRANSACTION ISOLATION LEVEL READ COMMITTED");
    $conn->query("SET SESSION innodb_lock_wait_timeout = 10"); 
    $max_retries = 3; 

    ini_set('display_errors', 1);
    ini_set('display_startup_errors', 1);

    $clv = $_GET['clave'] ?? '';
    $error = ''; 

    if(isset($_POST['accion'])){
        $clv_detalle = $_POST['clv_detalle'] ?? null;

        if($_POST['accion']=='agregar'){
            $codigo = $_POST['codigo']; 
            $tipo = $_POST['tipo']; 
            
            $retry_count = 0; 
            do {
                $conn->begin_transaction();
                $transaction_success = false;
                
                try { 
                    // Si es un producto: buscar si la clave dada existe 
                    if($tipo=='producto'){
                        // BLOQUEAR el producto 
                        $stmt = $conn->prepare("SELECT * FROM productos WHERE clv_producto=? OR nombre_producto=? FOR UPDATE");
                        if ($stmt === FALSE) {
                            throw new Exception("Error al preparar consulta de producto: " . $conn->error);
                        }
                        $stmt->bind_param("ss", $codigo, $codigo);
                        $stmt->execute();
                        $res = $stmt->get_result();
                        $p   = $res->fetch_assoc();
                        $stmt->close();
                        
                        if (!$p) {
                            $error='Producto no encontrado';
                            $conn->rollback();
                            break;
                        } else {

                            // VERIFICAR STOCK 
                            if ($p['stock'] < 1) {
                                $error = "No hay stock disponible para este producto.";
                                $conn->rollback();
                                break;
                            } else {
                                $precio   = $p['precio_venta'];
                                $clv_prod = $p['clv_producto'];
                                $cantidad=1;
                                
                                // Insertar detalle de venta
                                $sql=("INSERT INTO detalle_venta (clv_venta, tipo, clv_producto, cantidad, precio_unitario, total)
                                         VALUES (?,?,?,?,?,?)");
                                $stmt = $conn->prepare($sql);
                                if ($stmt === FALSE) {
                                    throw new Exception("Error al preparar la inserción de producto: " . $conn->error);
                                }
                                $stmt->bind_param("issidd",$clv,$tipo,$clv_prod,$cantidad,$precio,$precio);
                                $resultado = $stmt->execute();
                                $stmt->close();

                                if (!$resultado) {
                                    throw new Exception("Error al insertar el detalle del producto.");
                                }
                                
                                $conn->commit();
                                $transaction_success = true;
                            }
                        }

                    } else {
                        // Si es servicio
                        $srv = $conn->prepare("SELECT * FROM servicios WHERE clv_servicio=? OR nombre_servicio=?");
                        if ($srv === FALSE) {
                            throw new Exception("Error al preparar consulta de servicio: " . $conn->error);
                        }
                        $srv->bind_param("ss", $codigo, $codigo);
                        $srv->execute();
                        $res = $srv->get_result();
                        $s = $res->fetch_assoc();
                        $srv->close();

                        if (!$s) {
                            $error='Servicio no encontrado';
                            $conn->rollback();
                            break;
                        } else {
                            $precio       = $s['precio_venta'];
                            $clv_servicio = $s['clv_servicio'];
                            $cantidad=1;

                            // Insertar detalle de venta
                            $sql = "INSERT INTO detalle_venta (clv_venta, tipo, clv_servicio, cantidad, precio_unitario, total)
                                 VALUES (?,?,?,?,?,?)";
                            $stmt = $conn->prepare($sql);
                            if ($stmt === FALSE) {
                                throw new Exception("Error al preparar la inserción de servicio: " . $conn->error);
                            }
                            $stmt->bind_param("issidd", $clv, $tipo, $clv_servicio, $cantidad, $precio, $precio);
                            $resultado = $stmt->execute();
                            $stmt->close();

                            if (!$resultado) {
                                throw new Exception("Error al insertar el detalle del servicio.");
                            }
                            $conn->commit();
                            $transaction_success = true;
                        }
                    }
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
                        $error = "Error al agregar ítem: " . $e->getMessage();
                        break;
                    }
                }
            } while ($retry_count < $max_retries && !$transaction_success);
        }

        if($_POST['accion']=='sumar'){
            $retry_count = 0;
            do {
                $conn->begin_transaction();
                $transaction_success = false;
                
                try {
                    $stmt_select = $conn->prepare("SELECT cantidad, precio_unitario FROM detalle_venta WHERE clv_detalle = ?");
                    if ($stmt_select === FALSE) {
                        throw new Exception("Error al preparar consulta SELECT: " . $conn->error);
                    }
                    $stmt_select->bind_param("i", $clv_detalle);
                    $stmt_select->execute();
                    $result = $stmt_select->get_result();
                    $detalle = $result->fetch_assoc();
                    $stmt_select->close();
                    
                    if (!$detalle) {
                        throw new Exception("Detalle de venta no encontrado.");
                    }
                    
                    $nueva_cantidad = $detalle['cantidad'] + 1;
                    $nuevo_total = $nueva_cantidad * $detalle['precio_unitario'];
                    
                    $stmt = $conn->prepare("UPDATE detalle_venta SET cantidad = ?, total = ? WHERE clv_detalle = ?");
                    if ($stmt === FALSE) {
                        throw new Exception("Error al preparar consulta UPDATE: " . $conn->error);
                    }
                    $stmt->bind_param("idi", $nueva_cantidad, $nuevo_total, $clv_detalle);
                    $stmt->execute();
                    $stmt->close();
                    
                    $conn->commit();
                    $transaction_success = true;
                } catch (Exception $e) {
                    $conn->rollback();
                    
                    $error_code = $conn->errno;
                    if (($error_code == 1213) && $retry_count < $max_retries) {
                        $retry_count++;
                        usleep(100000 * $retry_count);
                        continue;
                    } else {
                        $error = "Error al aumentar cantidad: " . $e->getMessage();
                        break;
                    }
                }
            } while ($retry_count < $max_retries && !$transaction_success);
        }

        if($_POST['accion']=='restar'){
            $retry_count = 0; 
            do {
                $conn->begin_transaction();
                $transaction_success = false;
                
                try {
                    $stmt_select = $conn->prepare("SELECT cantidad, precio_unitario FROM detalle_venta WHERE clv_detalle = ?");
                    if ($stmt_select === FALSE) {
                        throw new Exception("Error al preparar consulta SELECT: " . $conn->error);
                    }
                    $stmt_select->bind_param("i", $clv_detalle);
                    $stmt_select->execute();
                    $result = $stmt_select->get_result();
                    $detalle = $result->fetch_assoc();
                    $stmt_select->close();
                    
                    if (!$detalle) {
                        throw new Exception("Detalle de venta no encontrado.");
                    }
                    
                    $nueva_cantidad = max(1, $detalle['cantidad'] - 1);
                    $nuevo_total = $nueva_cantidad * $detalle['precio_unitario'];
                    
                    $stmt = $conn->prepare("UPDATE detalle_venta SET cantidad = ?, total = ? WHERE clv_detalle = ?");
                    if ($stmt === FALSE) {
                        throw new Exception("Error al preparar consulta UPDATE: " . $conn->error);
                    }
                    $stmt->bind_param("idi", $nueva_cantidad, $nuevo_total, $clv_detalle);
                    $stmt->execute();
                    $stmt->close();
                    
                    $conn->commit();
                    $transaction_success = true;
                } catch (Exception $e) {
                    $conn->rollback();
                    
                    $error_code = $conn->errno;
                    if (($error_code == 1213) && $retry_count < $max_retries) {
                        $retry_count++;
                        usleep(100000 * $retry_count);
                        continue;
                    } else {
                        $error = "Error al disminuir cantidad: " . $e->getMessage();
                        break;
                    }
                }
            } while ($retry_count < $max_retries && !$transaction_success);
        }
        
        if($_POST['accion']=='eliminar'){
            // Autentificar un usuario gerente
            $clv_detalle = $_POST['clv_detalle'] ?? null;
            $gerente_user = $_POST['gerente_user'] ?? '';
            $gerente_pass = $_POST['gerente_pass'] ?? '';
            
            $retry_count = 0; 
            do {
                $conn->begin_transaction();
                $transaction_success = false;
                
                try {
                    if (!empty($gerente_user) && !empty($gerente_pass)) {
                        $conexion = new mysqli (DB_SERVER, $gerente_user, $gerente_pass, DB_DATABASE, DB_PORT);
                        if ($conexion->connect_error) {
                            throw new Exception("Error de validación: Usuario o contraseña de gerente incorrecta.");
                        } else {
                            $role_query = "SELECT Role FROM mysql.roles_mapping WHERE User = ? AND HOST = '%'";
                            $stmt = $conexion->prepare($role_query);
                            if ($stmt === FALSE) {
                                throw new Exception("Error al preparar consulta de rol: " . $conexion->error);
                            }
                            $stmt->bind_param("s", $gerente_user);
                            $stmt->execute();
                            $result = $stmt->get_result();

                            if ($row = $result->fetch_assoc()) {
                                $_SESSION['role_gerente'] = $row['Role']; 
                            } 

                            $conexion->begin_transaction();
                            if ($_SESSION['role_gerente'] === 'gerente') {
                                // Eliminar el detalle
                                $stmt = $conexion->prepare("DELETE FROM detalle_venta WHERE clv_detalle=?");
                                if ($stmt === FALSE) {
                                    throw new Exception("Credenciales del Gerente no proporcionadas para esta acción." . $conexion->error);
                                }
                                $stmt->bind_param("i", $clv_detalle);
                                $stmt->execute();
                                $stmt->close();
                                
                                $conexion->commit();
                                $conn->commit();
                                $transaction_success = true;
                            } else {
                                throw new Exception("Acceso denegado: Usuario sin privilegios.");
                            }
                        }
                    } else {
                        throw new Exception("Credenciales del Gerente no proporcionadas.");
                    }
                } catch (Exception $e) {
                    $conn->rollback();
                    
                    $error_code = $conn->errno;
                    if (($error_code == 1213) && $retry_count < $max_retries) {
                        $retry_count++;
                        usleep(100000 * $retry_count);
                        continue;
                    } else {
                        $error = $e->getMessage();
                        break;
                    }
                }
            } while ($retry_count < $max_retries && !$transaction_success);       
        }

        if($_POST['accion']=='finalizar'){
            $retry_count = 0; 
            do {
                $conn->begin_transaction();
                $transaction_success = false;
                
                try {
                    // OBTENER DETALLES Y BLOQUEAR PRODUCTOS
                    $stmt = $conn->prepare("SELECT dv.clv_producto, dv.cantidad, p.stock, p.nombre_producto 
                                           FROM detalle_venta dv 
                                           JOIN productos p ON dv.clv_producto = p.clv_producto 
                                           WHERE dv.clv_venta = ? 
                                           FOR UPDATE");
                    if ($stmt === FALSE) {
                        throw new Exception("Error al preparar consulta de detalles: " . $conn->error);
                    }
                    $stmt->bind_param("s", $clv);
                    $stmt->execute();
                    $detalles_venta = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
                    $stmt->close();
                    
                    // VERIFICAR STOCK 
                    foreach ($detalles_venta as $item) {
                        if ($item['stock'] < $item['cantidad']) {
                            throw new Exception("Stock insuficiente para " . $item['nombre_producto'] . "");
                        }
                    }
                    
                    // ACTUALIZAR STOCK 
                    foreach ($detalles_venta as $item) {
                        $stmt = $conn->prepare("UPDATE productos 
                                               SET stock = stock - ? 
                                               WHERE clv_producto = ? AND stock >= ?");
                        if ($stmt === FALSE) {
                            throw new Exception("Error al preparar actualización de stock: " . $conn->error);
                        }
                        $stmt->bind_param("isi", $item['cantidad'], $item['clv_producto'], $item['cantidad']);
                        $stmt->execute();
                        
                        $affected_rows = $stmt->affected_rows;
                        $stmt->close();
                        
                        if ($affected_rows === 0) {
                            throw new Exception("Error al actualizar stock para: " . $item['nombre_producto']);
                        }
                    }
                    
                    // CALCULAR Y ACTUALIZAR TOTAL DE VENTA
                    $stmt = $conn->prepare("SELECT SUM(total) AS t FROM detalle_venta WHERE clv_venta = ?");
                    if ($stmt === FALSE) {
                        throw new Exception("Error al preparar consulta de total: " . $conn->error);
                    }
                    $stmt->bind_param("s", $clv);
                    $stmt->execute();
                    $total_result = $stmt->get_result()->fetch_assoc();
                    $total = $total_result['t'] ?? 0;
                    $stmt->close();
                    
                    $stmt = $conn->prepare("UPDATE ventas SET fecha_hora = NOW(), total_venta = ? WHERE clv_venta = ?");
                    if ($stmt === FALSE) {
                        throw new Exception("Error al preparar actualización de venta: " . $conn->error);
                    }
                    $stmt->bind_param("ds", $total, $clv);
                    $stmt->execute();
                    $stmt->close();
                    
                    $conn->commit();
                    $transaction_success = true;
                    header("Location: ../vistas/ventas.php?message=Venta finalizada correctamente");
                    exit();
                    
                } catch (Exception $e) {
                    $conn->rollback();
                    
                    $error_code = $conn->errno;
                    if (($error_code == 1213 || strpos($e->getMessage(), 'Deadlock') !== false) && $retry_count < $max_retries) {
                        $retry_count++;
                        usleep(100000 * $retry_count);
                        continue;
                    } elseif ($error_code == 1205 || strpos($e->getMessage(), 'Lock wait timeout') !== false) {
                        $error = "Error: La operación tardó demasiado tiempo. Intente nuevamente.";
                        break;
                    } else {
                        $error = "Error al finalizar la venta: " . $e->getMessage();
                        break;
                    }
                }
            } while ($retry_count < $max_retries && !$transaction_success);
        }
    }

    $res = $conn->query("SELECT * FROM detalle_venta WHERE clv_venta='$clv'");
    $detalles = $res ? $res->fetch_all(MYSQLI_ASSOC) : [];
    
    $totalQuery = $conn->query("SELECT IFNULL(SUM(total), 0) AS total FROM detalle_venta WHERE clv_venta='$clv'");
    $totalRow   = $totalQuery ? $totalQuery->fetch_assoc() : ['total' => 0];
    $totalVenta = $totalRow['total'];
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Detalles de Venta</title>
    <link rel="stylesheet" href="../styles.css">

    <script>
        function pedirCredenciales(clvDetalle) {
            var user = prompt("Ingrese su usuario de Gerente para eliminar:");
            if (!user) return;

            var pass = prompt("Ingrese la contraseña del Gerente:");
            if (!pass) return; 
            
            var form = document.createElement('form');
            form.method = 'POST';
            form.action = '';

            var inputDetalle = document.createElement('input');
            inputDetalle.type = 'hidden';
            inputDetalle.name = 'clv_detalle';
            inputDetalle.value = clvDetalle;
            form.appendChild(inputDetalle);

            var inputAccion = document.createElement('input');
            inputAccion.type = 'hidden';
            inputAccion.name = 'accion';
            inputAccion.value = 'eliminar';
            form.appendChild(inputAccion);
            
            var inputUser = document.createElement('input');
            inputUser.type = 'hidden';
            inputUser.name = 'gerente_user';
            inputUser.value = user;
            form.appendChild(inputUser);

            var inputPass = document.createElement('input');
            inputPass.type = 'hidden';
            inputPass.name = 'gerente_pass';
            inputPass.value = pass;
            form.appendChild(inputPass);

            document.body.appendChild(form);
            form.submit();
        }
    </script>
</head>
<body>
    <header><h1>Venta en proceso</h1></header>
    <div class="container">
        <?php if (!empty($error)): ?>
            <p style="color: red;"><?php echo htmlspecialchars($error); ?></p>
        <?php endif; ?>
        <form method="post" class="form-busqueda">
            <input type="text" name="codigo" placeholder="Clave o nombre" required>
            <select name="tipo">
                <option value="producto">Producto</option>
                <option value="servicio">Servicio</option>
            </select>
            <button class="btn" name="accion" value="agregar">Agregar</button>
        </form>

        <table>
            <thead>
                <tr>
                    <th>Clave</th>
                    <th>Cantidad</th>
                    <th>Precio</th>
                    <th>Total</th>
                    <th>Acciones</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach($detalles as $d): ?>
                <tr>
                    <td><?= $d['clv_producto'] ?: $d['clv_servicio'] ?></td>
                    <td><?= $d['cantidad'] ?></td>
                    <td>$<?= number_format($d['precio_unitario'],2) ?></td>
                    <td>$<?= number_format($d['total'],2) ?></td>
                    <td>
                        <form method="post" style="display:inline-block;">
                            <input type="hidden" name="clv_detalle" value="<?= $d['clv_detalle'] ?>">
                            <button class="btn" name="accion" value="sumar">+</button>
                            <button class="btn" name="accion" value="restar">-</button>
                            <button class="btn btn-danger" type="button" onclick="pedirCredenciales(<?= $d['clv_detalle'] ?>)">X</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>

        <h2>Total: $<?= number_format($totalVenta, 2) ?></h2>
        <form method="post" class="form-actions">
            <button class="btn btn-success" name="accion" value="finalizar">Guardar Venta</button>
        </form>
    </div>
</body>
</html>