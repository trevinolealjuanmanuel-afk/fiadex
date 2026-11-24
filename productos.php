<?php
session_start();
require 'conexion.php';

if (!isset($_SESSION['admin_id'])) {
    header("Location: login.php");
    exit();
}

$mensaje = "";
$tipo_alerta = "";

// Registrar nuevo producto
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['crear_producto'])) {
    $nombre = trim($_POST['nombre']);
    $precio = floatval($_POST['precio']);
    $stock = intval($_POST['stock']);

    if (!empty($nombre) && $precio > 0 && $stock >= 0) {
        $stmt = $conn->prepare("INSERT INTO productos (nombre, precio, stock) VALUES (?, ?, ?)");
        $stmt->bind_param("sdi", $nombre, $precio, $stock);
        if ($stmt->execute()) {
            $mensaje = "Producto agregado al catálogo.";
            $tipo_alerta = "exito";
        } else {
            $mensaje = "Error al guardar producto: " . $conn->error;
            $tipo_alerta = "error";
        }
        $stmt->close();
    } else {
        $mensaje = "Verifica que el nombre sea válido y el precio mayor a $0.";
        $tipo_alerta = "error";
    }
}

// Actualizar stock o precio
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['actualizar_producto'])) {
    $id_prod = intval($_POST['id_producto']);
    $nuevo_precio = floatval($_POST['nuevo_precio']);
    $nuevo_stock = intval($_POST['nuevo_stock']);

    if ($nuevo_precio > 0 && $nuevo_stock >= 0) {
        $stmt = $conn->prepare("UPDATE productos SET precio = ?, stock = ? WHERE id_producto = ?");
        $stmt->bind_param("dii", $nuevo_precio, $nuevo_stock, $id_prod);
        if ($stmt->execute()) {
            $mensaje = "Inventario actualizado correctamente.";
            $tipo_alerta = "exito";
        }
        $stmt->close();
    }
}

// Consultar inventario
$productos = $conn->query("SELECT * FROM productos ORDER BY nombre ASC");
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Productos | Tridente DP</title>
    <link rel="stylesheet" href="estilos.css">
    <style>
        .layout-productos {
            display: grid;
            grid-template-columns: 320px 1fr;
            gap: 24px;
            align-items: start;
            max-width: 1200px;
            margin: 0 auto;
        }
        .btn-fintech {
            background: linear-gradient(135deg, #4F46E5, #311068);
            color: #fff;
            border: none;
            padding: 10px 16px;
            border-radius: 8px;
            font-weight: 600;
            cursor: pointer;
            transition: transform 0.15s ease, box-shadow 0.15s ease;
        }
        .btn-fintech:hover {
            transform: translateY(-1px);
            box-shadow: 0 4px 12px rgba(79, 70, 229, 0.35);
        }
        .input-fintech {
            width: 100%;
            padding: 9px 12px;
            border: 1px solid #CBD5E1;
            border-radius: 8px;
            margin-top: 5px;
            box-sizing: border-box;
        }
        .grupo-campo { margin-bottom: 14px; }
        .grupo-campo label { font-size: 0.9rem; font-weight: 600; color: #334155; }
        @media (max-width: 900px) {
            .layout-productos { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>

    <nav class="navbar">
        <div class="nav-marca">Tridente DP | Control de Fiados</div>
        <div class="nav-links">
            <a href="panel.php">Panel</a>
            <a href="clientes.php">Clientes</a>
            <a href="productos.php" class="activo">Productos</a>
            <span class="nav-usuario">Admin: <?php echo htmlspecialchars($_SESSION['admin_nombre'] ?? 'Admin'); ?></span>
            <a href="logout.php" class="btn-salir">Salir</a>
        </div>
    </nav>

    <div class="contenedor" style="max-width: 1240px; margin: 24px auto; padding: 0 20px;">
        <?php if ($mensaje): ?>
            <div class="alerta <?php echo $tipo_alerta; ?>" style="margin-bottom: 20px; padding: 12px 16px; border-radius: 8px; background: <?php echo $tipo_alerta === 'exito' ? '#DCFCE7' : '#FEE2E2'; ?>; color: <?php echo $tipo_alerta === 'exito' ? '#166534' : '#991B1B'; ?>;">
                <?php echo htmlspecialchars($mensaje); ?>
            </div>
        <?php endif; ?>

        <div class="layout-productos">
            
            <!-- Formulario Nuevo Producto -->
            <div class="tarjeta">
                <h2 style="margin-bottom: 16px; color: #311068;">Nuevo Producto</h2>
                <form method="POST">
                    <div class="grupo-campo">
                        <label>Nombre del Producto:</label>
                        <input type="text" name="nombre" class="input-fintech" placeholder="Ej. Aceite 1L" required>
                    </div>
                    <div class="grupo-campo">
                        <label>Precio Unitario ($ MXN):</label>
                        <input type="number" step="0.01" name="precio" class="input-fintech" placeholder="Ej. 45.00" required>
                    </div>
                    <div class="grupo-campo">
                        <label>Stock Inicial (unidades):</label>
                        <input type="number" name="stock" class="input-fintech" value="10" min="0" required>
                    </div>
                    <button type="submit" name="crear_producto" class="btn-fintech" style="width: 100%; margin-top: 6px;">
                        Agregar Producto
                    </button>
                </form>
            </div>

            <!-- Inventario Actual -->
            <div class="tarjeta" style="overflow-x: auto;">
                <h2 style="margin-bottom: 16px; color: #311068;">Inventario de Tienda</h2>
                <table class="tabla-fintech" style="width: 100%; border-collapse: collapse;">
                    <thead>
                        <tr>
                            <th>Producto</th>
                            <th>Precio ($ MXN)</th>
                            <th>Stock</th>
                            <th>Acción</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while ($p = $productos->fetch_assoc()): ?>
                        <tr>
                            <td>
                                <strong><?php echo htmlspecialchars($p['nombre']); ?></strong>
                                <?php if ($p['stock'] <= 3): ?>
                                    <span style="background: #FEE2E2; color: #DC2626; font-size: 0.75rem; padding: 2px 6px; border-radius: 4px; margin-left: 6px;">Bajo</span>
                                <?php endif; ?>
                            </td>
                            <form method="POST">
                                <input type="hidden" name="id_producto" value="<?php echo $p['id_producto']; ?>">
                                <td>
                                    <input type="number" step="0.01" name="nuevo_precio" value="<?php echo $p['precio']; ?>" style="width: 95px; padding: 6px; border: 1px solid #CBD5E1; border-radius: 6px;">
                                </td>
                                <td>
                                    <input type="number" name="nuevo_stock" value="<?php echo $p['stock']; ?>" min="0" style="width: 75px; padding: 6px; border: 1px solid #CBD5E1; border-radius: 6px;">
                                </td>
                                <td>
                                    <button type="submit" name="actualizar_producto" class="btn-fintech" style="padding: 6px 12px; font-size: 0.85rem;">Guardar</button>
                                </td>
                            </form>
                        </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>

        </div>
    </div>

</body>
</html>