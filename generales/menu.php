<?php
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    $user_role = $_SESSION['role']; 
?>

<header>
    <nav>
        <ul>
            <li><a href="../generales/index.php">Inicio</a></li>
            <?php if ($user_role === 'vendedor' || $user_role === 'gerente'): ?>
                <li><a href="../vistas/ventas.php">Ventas</a></li>
            <?php endif; ?>
            <?php if ($user_role === 'administrador' || $user_role === 'vendedor'): ?>
                <li><a href="../vistas/productos.php">Productos</a></li>
                <li><a href="../vistas/servicios.php">Servicios</a></li>
            <?php endif; ?>

            <?php if ($user_role === 'administrador'): ?>
                <li><a href="../vistas/categorias.php">Categorías</a></li>
                <li><a href="../vistas/marcas.php">Marcas</a></li>
                <li><a href="../vistas/provedores.php">Proveedores</a></li>
                <li><a href="../vistas/usuarios.php">Usuarios</a></li>
                <li><a href="../vistas/roles.php">Roles</a></li>
            <?php endif; ?>

            <?php if ($user_role === 'administrador' || $user_role === 'gerente'): ?>
                <li><a href="../vistas/reporte.php">Reporte</a></li>
            <?php endif; ?>

            <li><a href="../generales/logout.php">Cerrar sesión</a></li>
        </ul>
    </nav>
</header>
<div class="curva-container">
    <svg class="curva" viewBox="0 0 1200 200" preserveAspectRatio="none">
        
        <defs>
            <linearGradient id="gradienteCurva" x1="0%" y1="0%" x2="100%" y2="0%">
                <stop offset="0%" style="stop-color:#222b3f;stop-opacity:1" /> 
                <stop offset="100%" style="stop-color:#382238;stop-opacity:1" />
            </linearGradient>
        </defs>

        <path d="M0,0 L0,30 C300,70 900,-10 1200,30 L1200,0 Z" fill="url(#gradienteCurva)" />
    </svg>
</div>
