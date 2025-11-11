<?php
  include '../generales/seguridad.php';
  check_role_access(['vendedor', 'gerente']);
  include '../generales/conexion.php';

  $error = $_GET['error'] ?? null;
  $message = $_GET['message'] ?? null;


  $stmt = $conn -> prepare ("SELECT * FROM ventas ORDER BY fecha_hora DESC");
  $stmt -> execute();
  $ventas = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
?>
<!DOCTYPE html>
<html>
<head>
  <meta charset="utf-8">
  <link rel="stylesheet" href="../styles.css">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  <title>Ventas</title>
</head>
<body>

<?php
  include '../generales/menu.php';
?>

<div class="container">
  <h2>Ventas</h2>
  <?php if (isset($error)): ?>
    <p style="color: red; font-weight: bold;"><?php echo htmlspecialchars($error); ?></p>
  <?php endif; ?>
  <?php if (isset($message)): ?>
    <p style="color: green; font-weight: bold;"><?php echo htmlspecialchars($message); ?></p>
  <?php endif; ?>
  <?php if ($_SESSION['role'] === 'vendedor'): ?>
    <a class="btn btn-success" href="../cruds/crud_ventas.php"><i class="fas fa-plus"></i> Nueva</a>
  <?php endif; ?>
  <table>
    <tr>
        <th>Fecha/Hora</th>
        <th>Total</th>
        <th>Acciones</th>
    </tr>
    <?php foreach($ventas as $v): ?>
    <tr>
      <td><?= $v['fecha_hora'] ?? 'Pendiente' ?></td>
      <td>$<?= number_format($v['total_venta'] ?? 0, 2) ?></td>
      <td>
        <a class="btn" href="../vistas/detalle_venta.php?clave=<?= $v['clv_venta'] ?>"><i class="fas fa-eye"></i> Detalles</a>
        <?php if ($_SESSION['role'] === 'gerente'): ?>
          <a href="../cruds/crud_ventas.php?action=delete&clave=<?php echo htmlspecialchars($v['clv_venta']); ?>" class="btn btn-danger" title='Eliminar'><i class="fa-solid fa-trash"></i></a>
        <?php endif; ?>
    </tr>
    <?php endforeach; ?>
  </table>
</div>
</body>
</html>
