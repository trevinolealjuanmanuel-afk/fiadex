<?php
session_start();
require 'conexion.php';

if (!isset($_SESSION['admin_id'])) {
    header("Location: login.php");
    exit();
}

$mensaje = "";
$tipo_alerta = "";

// Registrar nuevo cliente
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['crear_cliente'])) {
    $nombre = trim($_POST['nombre']);
    $telefono = trim($_POST['telefono']);
    $limite = floatval($_POST['limite_credito']);

    if (!empty($nombre) && $limite > 0) {
        $stmt = $conn->prepare("INSERT INTO clientes (nombre, telefono, limite_credito, saldo_actual, estado) VALUES (?, ?, ?, 0.00, 'activo')");
        $stmt->bind_param("ssd", $nombre, $telefono, $limite);
        if ($stmt->execute()) {
            $mensaje = "Cliente registrado correctamente.";
            $tipo_alerta = "exito";
        } else {
            $mensaje = "Error al registrar cliente: " . $conn->error;
            $tipo_alerta = "error";
        }
        $stmt->close();
    } else {
        $mensaje = "Ingresa un nombre válido y un límite mayor a $0.";
        $tipo_alerta = "error";
    }
}

// Actualizar límite y estado del cliente
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['actualizar_cliente'])) {
    $id_cliente = intval($_POST['id_cliente']);
    $nuevo_limite = floatval($_POST['nuevo_limite']);
    $nuevo_estado = $_POST['nuevo_estado'] === 'bloqueado' ? 'bloqueado' : 'activo';

    if ($nuevo_limite >= 0) {
        $stmt = $conn->prepare("UPDATE clientes SET limite_credito = ?, estado = ? WHERE id_cliente = ?");
        $stmt->bind_param("dsi", $nuevo_limite, $nuevo_estado, $id_cliente);
        if ($stmt->execute()) {
            $mensaje = "Datos del cliente actualizados.";
            $tipo_alerta = "exito";
        }
        $stmt->close();
    }
}

// Consultar todos los clientes
$clientes = $conn->query("SELECT * FROM clientes ORDER BY nombre ASC");
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Clientes | Tridente DP</title>
    <link rel="stylesheet" href="estilos.css">
    <style>
        .layout-clientes {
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
            .layout-clientes { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>

    <nav class="navbar">
        <div class="nav-marca">Tridente DP | Control de Fiados</div>
        <div class="nav-links">
            <a href="panel.php">Panel</a>
            <a href="clientes.php" class="activo">Clientes</a>
            <a href="productos.php">Productos</a>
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

        <div class="layout-clientes">
            
            <!-- Formulario Nuevo Cliente -->
            <div class="tarjeta">
                <h2 style="margin-bottom: 16px; color: #311068;">Registrar Cliente</h2>
                <form method="POST">
                    <div class="grupo-campo">
                        <label>Nombre Completo:</label>
                        <input type="text" name="nombre" class="input-fintech" placeholder="Ej. Ana Martínez" required>
                    </div>
                    <div class="grupo-campo">
                        <label>Teléfono (opcional):</label>
                        <input type="text" name="telefono" class="input-fintech" placeholder="Ej. 821 123 4567">
                    </div>
                    <div class="grupo-campo">
                        <label>Límite de Crédito ($ MXN):</label>
                        <input type="number" step="0.01" name="limite_credito" class="input-fintech" value="5000.00" required>
                    </div>
                    <button type="submit" name="crear_cliente" class="btn-fintech" style="width: 100%; margin-top: 6px;">
                        Guardar Cliente
                    </button>
                </form>
            </div>

            <!-- Listado de Clientes -->
            <div class="tarjeta" style="overflow-x: auto;">
                <h2 style="margin-bottom: 16px; color: #311068;">Directorio de Clientes</h2>
                <table class="tabla-fintech" style="width: 100%; border-collapse: collapse;">
                    <thead>
                        <tr>
                            <th>Cliente</th>
                            <th>Teléfono</th>
                            <th>Saldo Actual</th>
                            <th>Límite y Estado</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while ($c = $clientes->fetch_assoc()): ?>
                        <tr>
                            <td><strong><?php echo htmlspecialchars($c['nombre']); ?></strong></td>
                            <td><?php echo htmlspecialchars($c['telefono'] ?: '—'); ?></td>
                            <td style="font-weight: bold; color: <?php echo $c['saldo_actual'] > 0 ? '#DC2626' : '#059669'; ?>;">
                                $<?php echo number_format($c['saldo_actual'], 2); ?>
                            </td>
                            <td>
                                <form method="POST" style="display: flex; gap: 6px; align-items: center;">
                                    <input type="hidden" name="id_cliente" value="<?php echo $c['id_cliente']; ?>">
                                    <input type="number" step="0.01" name="nuevo_limite" value="<?php echo $c['limite_credito']; ?>" style="width: 95px; padding: 6px; border: 1px solid #CBD5E1; border-radius: 6px;">
                                    <select name="nuevo_estado" style="padding: 6px; border: 1px solid #CBD5E1; border-radius: 6px;">
                                        <option value="activo" <?php echo $c['estado'] === 'activo' ? 'selected' : ''; ?>>Activo</option>
                                        <option value="bloqueado" <?php echo $c['estado'] === 'bloqueado' ? 'selected' : ''; ?>>Bloqueado</option>
                                    </select>
                                    <button type="submit" name="actualizar_cliente" class="btn-fintech" style="padding: 6px 10px; font-size: 0.85rem;">OK</button>
                                </form>
                            </td>
                        </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>

        </div>
    </div>

</body>
</html>