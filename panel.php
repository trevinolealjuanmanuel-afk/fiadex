<?php
session_start();
require 'conexion.php';

if (!isset($_SESSION['admin_id'])) {
    header("Location: login.php");
    exit();
}

$mensaje = "";
$tipo_mensaje = "ok";

// 1. PROCESAR NUEVO FIADO (Frente Tarjeta 1)
if (isset($_POST['registrar_fiado'])) {
    $id_cliente = intval($_POST['id_cliente']);
    $modo = $_POST['modo_fiado'];
    $id_producto = null;
    $concepto = "";
    $cantidad = 1;
    $monto = 0.0;

    if ($modo === 'catalogo' && !empty($_POST['id_producto'])) {
        $id_producto = intval($_POST['id_producto']);
        $cantidad = max(1, intval($_POST['cantidad']));
        $res_p = $conn->query("SELECT nombre, precio, stock FROM productos WHERE id_producto = $id_producto");
        if ($prod = $res_p->fetch_assoc()) {
            $concepto = $prod['nombre'] . " (x" . $cantidad . ")";
            $monto = floatval($prod['precio']) * $cantidad;
        }
    } else {
        $concepto = trim($_POST['concepto_manual']);
        $monto = floatval($_POST['monto_manual']);
    }

    $res_c = $conn->query("SELECT nombre, limite_credito, saldo_actual FROM clientes WHERE id_cliente = $id_cliente");
    if ($cli = $res_c->fetch_assoc()) {
        $nuevo_saldo = floatval($cli['saldo_actual']) + $monto;
        if ($monto <= 0 || empty($concepto)) {
            $mensaje = "Ingresa un concepto y monto válidos.";
            $tipo_mensaje = "error";
        } elseif ($nuevo_saldo > floatval($cli['limite_credito'])) {
            $mensaje = "⚠️ BLOQUEADO: El fiado de $" . number_format($monto, 2) . " excede el límite de $" . number_format($cli['limite_credito'], 2) . " de " . $cli['nombre'] . ".";
            $tipo_mensaje = "error";
        } else {
            $stmt = $conn->prepare("INSERT INTO fiados (id_cliente, id_producto, concepto, cantidad, monto) VALUES (?, ?, ?, ?, ?)");
            $stmt->bind_param("iisid", $id_cliente, $id_producto, $concepto, $cantidad, $monto);
            $stmt->execute();

            $nuevo_estado = ($nuevo_saldo >= floatval($cli['limite_credito'])) ? 'bloqueado' : 'activo';
            $conn->query("UPDATE clientes SET saldo_actual = $nuevo_saldo, estado = '$nuevo_estado' WHERE id_cliente = $id_cliente");

            if ($id_producto) {
                $conn->query("UPDATE productos SET stock = GREATEST(0, stock - $cantidad) WHERE id_producto = $id_producto");
            }

            $mensaje = "✅ Fiado registrado por $" . number_format($monto, 2) . " a " . $cli['nombre'] . ".";
        }
    }
}

// 2. PROCESAR VENTA AL CONTADO EN EFECTIVO (Reverso Tarjeta 1)
if (isset($_POST['registrar_contado'])) {
    $id_prod_contado = intval($_POST['id_producto_contado']);
    $cant_contado = max(1, intval($_POST['cantidad_contado']));
    $pago_con = floatval($_POST['pago_con']);

    $res_p = $conn->query("SELECT nombre, precio, stock FROM productos WHERE id_producto = $id_prod_contado");
    if ($prod = $res_p->fetch_assoc()) {
        $total_venta = floatval($prod['precio']) * $cant_contado;
        if ($cant_contado > intval($prod['stock'])) {
            $mensaje = "⚠️ Stock insuficiente de " . $prod['nombre'] . " (disponible: " . $prod['stock'] . ").";
            $tipo_mensaje = "error";
        } elseif ($pago_con < $total_venta) {
            $mensaje = "⚠️ El efectivo recibido ($" . number_format($pago_con, 2) . ") es menor al total ($" . number_format($total_venta, 2) . ").";
            $tipo_mensaje = "error";
        } else {
            $cambio = $pago_con - $total_venta;
            $conn->query("UPDATE productos SET stock = stock - $cant_contado WHERE id_producto = $id_prod_contado");
            $mensaje = "💵 Venta al contado: " . $cant_contado . "x " . $prod['nombre'] . " ($" . number_format($total_venta, 2) . ") • Cambio a entregar: $" . number_format($cambio, 2);
        }
    }
}

// 3. PROCESAR ABONO (Frente Tarjeta 2)
if (isset($_POST['registrar_abono'])) {
    $id_cliente = intval($_POST['id_cliente_abono']);
    $monto_abono = floatval($_POST['monto_abono']);
    $nota = trim($_POST['nota_abono']);

    $res_c = $conn->query("SELECT nombre, saldo_actual FROM clientes WHERE id_cliente = $id_cliente");
    if ($cli = $res_c->fetch_assoc()) {
        $saldo_actual = floatval($cli['saldo_actual']);
        if ($monto_abono <= 0 || $monto_abono > $saldo_actual) {
            $mensaje = "⚠️ El abono debe ser mayor a $0 y no superar la deuda actual ($" . number_format($saldo_actual, 2) . ").";
            $tipo_mensaje = "error";
        } else {
            $stmt = $conn->prepare("INSERT INTO abonos (id_cliente, monto, nota) VALUES (?, ?, ?)");
            $stmt->bind_param("ids", $id_cliente, $monto_abono, $nota);
            $stmt->execute();

            $nuevo_saldo = $saldo_actual - $monto_abono;
            $conn->query("UPDATE clientes SET saldo_actual = $nuevo_saldo, estado = 'activo' WHERE id_cliente = $id_cliente");
            $mensaje = "💚 Abono de $" . number_format($monto_abono, 2) . " aplicado a " . $cli['nombre'] . ".";
        }
    }
}

// CONSULTAS PARA DASHBOARD
$total_cartera = $conn->query("SELECT COALESCE(SUM(saldo_actual), 0) AS total FROM clientes")->fetch_assoc()['total'];
$clientes_activos = $conn->query("SELECT COUNT(*) AS c FROM clientes WHERE saldo_actual > 0")->fetch_assoc()['c'];
$clientes_limite = $conn->query("SELECT COUNT(*) AS c FROM clientes WHERE saldo_actual >= limite_credito")->fetch_assoc()['c'];

$clientes = $conn->query("SELECT * FROM clientes ORDER BY saldo_actual DESC");
$productos = $conn->query("SELECT * FROM productos WHERE stock > 0 ORDER BY nombre ASC");

// Últimos 5 movimientos combinados (Fiados y Abonos) para el reverso de la Tarjeta 2
$movimientos = $conn->query("
    (SELECT 'Fiado' AS tipo, c.nombre AS cliente, f.concepto AS detalle, f.monto, f.fecha 
     FROM fiados f JOIN clientes c ON f.id_cliente = c.id_cliente)
    UNION ALL
    (SELECT 'Abono' AS tipo, c.nombre AS cliente, COALESCE(NULLIF(a.nota,''), 'Abono a cuenta') AS detalle, a.monto, a.fecha 
     FROM abonos a JOIN clientes c ON a.id_cliente = c.id_cliente)
    ORDER BY fecha DESC LIMIT 5
");
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Panel Principal | Tridente DP</title>
    <link rel="stylesheet" href="estilos.css">
</head>
<body>
    <nav class="navbar">
        <h1>Tridente DP | Control de Fiados</h1>
        <div class="nav-links">
            <a href="panel.php" class="activo">Panel</a>
            <a href="clientes.php">Clientes</a>
            <a href="productos.php">Productos</a>
            <span style="font-size: 0.85rem; opacity: 0.9;">Admin: <?= htmlspecialchars($_SESSION['admin_nombre']) ?></span>
            <a href="logout.php" style="background: rgba(239,68,68,0.25);">Salir</a>
        </div>
    </nav>

    <div class="contenedor">
        <?php if ($mensaje): ?>
            <div style="padding: 1rem; border-radius: 10px; margin-bottom: 1.5rem; font-weight: 600;
                background: <?= $tipo_mensaje === 'error' ? '#FEE2E2' : '#D1FAE5' ?>;
                color: <?= $tipo_mensaje === 'error' ? '#B91C1C' : '#065F46' ?>;">
                <?= htmlspecialchars($mensaje) ?>
            </div>
        <?php endif; ?>

        <!-- TARJETAS RESUMEN FINTECH -->
        <div class="grid-resumen">
            <div class="tarjeta">
                <p style="color: var(--texto-gris); font-size: 0.9rem; font-weight: 600;">CAPITAL POR COBRAR</p>
                <div class="cifra-fintech">$<?= number_format($total_cartera, 2) ?></div>
            </div>
            <div class="tarjeta">
                <p style="color: var(--texto-gris); font-size: 0.9rem; font-weight: 600;">CLIENTES CON SALDO</p>
                <div class="cifra-fintech"><?= $clientes_activos ?></div>
            </div>
            <div class="tarjeta" style="border-top-color: var(--rojo-alerta);">
                <p style="color: var(--texto-gris); font-size: 0.9rem; font-weight: 600;">EN LÍMITE ($5,000)</p>
                <div class="cifra-fintech" style="color: var(--rojo-alerta);"><?= $clientes_limite ?></div>
            </div>
        </div>

        <!-- TARJETAS INTERACTIVAS CON GIRO 3D -->
        <div class="grid-resumen" style="align-items: start;">
            
            <!-- TARJETA 1: FRENTE = FIADO | REVERSO = VENTA AL CONTADO -->
            <div class="flip-contenedor" id="card_ventas">
                <div class="flip-inner">
                    <!-- CARA FRONTAL -->
                    <div class="tarjeta flip-cara">
                        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 0.8rem;">
                            <h2 style="margin: 0;">Registrar Nuevo Fiado</h2>
                            <button type="button" class="btn" style="padding: 0.35rem 0.7rem; font-size: 0.8rem;" onclick="girarTarjeta('card_ventas')">↻ Venta Contado</button>
                        </div>
                        <form method="POST">
                            <div class="grupo-input">
                                <label>Cliente:</label>
                                <select name="id_cliente" required>
                                    <?php $clientes->data_seek(0); while ($c = $clientes->fetch_assoc()): ?>
                                        <option value="<?= $c['id_cliente'] ?>">
                                            <?= htmlspecialchars($c['nombre']) ?> (Debe: $<?= number_format($c['saldo_actual'], 2) ?>)
                                        </option>
                                    <?php endwhile; ?>
                                </select>
                            </div>
                            <div class="grupo-input">
                                <label>Tipo de Registro:</label>
                                <select name="modo_fiado" id="modo_fiado" onchange="cambiarModoFiado()">
                                    <option value="catalogo">Producto del Catálogo</option>
                                    <option value="manual">Monto / Concepto Manual</option>
                                </select>
                            </div>
                            <div id="bloque_catalogo">
                                <div class="grupo-input">
                                    <label>Producto:</label>
                                    <select name="id_producto">
                                        <?php $productos->data_seek(0); while ($p = $productos->fetch_assoc()): ?>
                                            <option value="<?= $p['id_producto'] ?>">
                                                <?= htmlspecialchars($p['nombre']) ?> - $<?= number_format($p['precio'], 2) ?> (Stock: <?= $p['stock'] ?>)
                                            </option>
                                        <?php endwhile; ?>
                                    </select>
                                </div>
                                <div class="grupo-input">
                                    <label>Cantidad:</label>
                                    <input type="number" name="cantidad" value="1" min="1">
                                </div>
                            </div>
                            <div id="bloque_manual" style="display: none;">
                                <div class="grupo-input">
                                    <label>Concepto Manual:</label>
                                    <input type="text" name="concepto_manual" placeholder="Ej. Pan y fruta">
                                </div>
                                <div class="grupo-input">
                                    <label>Monto ($ MXN):</label>
                                    <input type="number" step="0.01" name="monto_manual" placeholder="Ej. 150.00">
                                </div>
                            </div>
                            <button type="submit" name="registrar_fiado" class="btn" style="width: 100%;">Cargar Fiado</button>
                        </form>
                    </div>

                    <!-- CARA REVERSO (VENTA AL CONTADO) -->
                    <div class="tarjeta flip-cara flip-reverso">
                        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 0.8rem;">
                            <h2 style="margin: 0;">Venta al Contado</h2>
                            <button type="button" class="btn" style="padding: 0.35rem 0.7rem; font-size: 0.8rem; background: #0284C7;" onclick="girarTarjeta('card_ventas')">↺ Volver a Fiado</button>
                        </div>
                        <form method="POST">
                            <div class="grupo-input">
                                <label>Producto:</label>
                                <select name="id_producto_contado" required>
                                    <?php $productos->data_seek(0); while ($p = $productos->fetch_assoc()): ?>
                                        <option value="<?= $p['id_producto'] ?>">
                                            <?= htmlspecialchars($p['nombre']) ?> - $<?= number_format($p['precio'], 2) ?> (Stock: <?= $p['stock'] ?>)
                                        </option>
                                    <?php endwhile; ?>
                                </select>
                            </div>
                            <div class="grupo-input">
                                <label>Cantidad:</label>
                                <input type="number" name="cantidad_contado" value="1" min="1" required>
                            </div>
                            <div class="grupo-input">
                                <label>Efectivo Recibido ($ MXN):</label>
                                <input type="number" step="0.01" name="pago_con" placeholder="Ej. 100.00" required>
                            </div>
                            <button type="submit" name="registrar_contado" class="btn" style="width: 100%; background: #00D4FF; color: #0F172A;">Cobrar y Descontar Stock</button>
                        </form>
                    </div>
                </div>
            </div>

            <!-- TARJETA 2: FRENTE = ABONO | REVERSO = ÚLTIMOS MOVIMIENTOS -->
            <div class="flip-contenedor" id="card_abonos">
                <div class="flip-inner">
                    <!-- CARA FRONTAL -->
                    <div class="tarjeta flip-cara" style="border-top-color: var(--verde-ok);">
                        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 0.8rem;">
                            <h2 style="margin: 0; color: #059669;">Registrar Abono</h2>
                            <button type="button" class="btn btn-verde" style="padding: 0.35rem 0.7rem; font-size: 0.8rem;" onclick="girarTarjeta('card_abonos')">↻ Movimientos</button>
                        </div>
                        <form method="POST">
                            <div class="grupo-input">
                                <label>Cliente que Abona:</label>
                                <select name="id_cliente_abono" required>
                                    <?php $clientes->data_seek(0); while ($c = $clientes->fetch_assoc()): ?>
                                        <option value="<?= $c['id_cliente'] ?>">
                                            <?= htmlspecialchars($c['nombre']) ?> (Deuda: $<?= number_format($c['saldo_actual'], 2) ?>)
                                        </option>
                                    <?php endwhile; ?>
                                </select>
                            </div>
                            <div class="grupo-input">
                                <label>Monto del Abono ($ MXN):</label>
                                <input type="number" step="0.01" name="monto_abono" placeholder="Ej. 200.00" required>
                            </div>
                            <div class="grupo-input">
                                <label>Nota (opcional):</label>
                                <input type="text" name="nota_abono" placeholder="Ej. Abono semanal">
                            </div>
                            <button type="submit" name="registrar_abono" class="btn btn-verde" style="width: 100%;">Aplicar Abono</button>
                        </form>
                    </div>

                    <!-- CARA REVERSO (HISTORIAL RÁPIDO) -->
                    <div class="tarjeta flip-cara flip-reverso">
                        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 0.8rem;">
                            <h2 style="margin: 0;">Últimos Movimientos</h2>
                            <button type="button" class="btn" style="padding: 0.35rem 0.7rem; font-size: 0.8rem; background: #0284C7;" onclick="girarTarjeta('card_abonos')">↺ Volver a Abono</button>
                        </div>
                        <?php if ($movimientos->num_rows > 0): ?>
                            <ul style="list-style: none; font-size: 0.88rem;">
                                <?php while ($m = $movimientos->fetch_assoc()): ?>
                                    <li style="padding: 0.6rem 0; border-bottom: 1px solid rgba(56, 189, 248, 0.2); display: flex; justify-content: space-between;">
                                        <div>
                                            <strong style="color: <?= $m['tipo'] === 'Abono' ? '#34D399' : '#38BDF8' ?>;">
                                                [<?= $m['tipo'] ?>]
                                            </strong> <?= htmlspecialchars($m['cliente']) ?><br>
                                            <small style="color: #94A3B8;"><?= htmlspecialchars($m['detalle']) ?></small>
                                        </div>
                                        <strong>$<?= number_format($m['monto'], 2) ?></strong>
                                    </li>
                                <?php endwhile; ?>
                            </ul>
                        <?php else: ?>
                            <p style="color: #94A3B8; font-size: 0.9rem; padding: 1.5rem 0;">Aún no hay fiados ni abonos registrados hoy. Haz una prueba en el frente para verlos aquí.</p>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

        </div>

        <!-- TABLA DE ESTADO DE CRÉDITO -->
        <div class="tarjeta">
            <h2>Estado de Cuenta de Clientes</h2>
            <table>
                <thead>
                    <tr>
                        <th>Cliente</th>
                        <th>Límite</th>
                        <th>Deuda Actual</th>
                        <th>Uso de Crédito</th>
                    </tr>
                </thead>
                <tbody>
                    <?php $clientes->data_seek(0); while ($c = $clientes->fetch_assoc()): 
                        $porcentaje = ($c['limite_credito'] > 0) ? min(100, ($c['saldo_actual'] / $c['limite_credito']) * 100) : 0;
                        $color_barra = ($porcentaje >= 90) ? 'var(--rojo-alerta)' : (($porcentaje >= 60) ? 'var(--ambar-aviso)' : 'var(--indigo-principal)');
                    ?>
                        <tr>
                            <td>
                                <strong><?= htmlspecialchars($c['nombre']) ?></strong>
                                <?php if ($porcentaje >= 100): ?>
                                    <span class="badge-bloqueado">LÍMITE ALCANZADO</span>
                                <?php endif; ?>
                            </td>
                            <td>$<?= number_format($c['limite_credito'], 2) ?></td>
                            <td><strong>$<?= number_format($c['saldo_actual'], 2) ?></strong></td>
                            <td style="width: 30%;">
                                <small><?= round($porcentaje) ?>% utilizado</small>
                                <div class="barra-credito">
                                    <div class="barra-progreso" style="width: <?= $porcentaje ?>%; background: <?= $color_barra ?>;"></div>
                                </div>
                            </td>
                        </tr>
                    <?php endwhile; ?>
                </tbody>
            </table>
        </div>
    </div>

    <script>
        function cambiarModoFiado() {
            const modo = document.getElementById('modo_fiado').value;
            document.getElementById('bloque_catalogo').style.display = (modo === 'catalogo') ? 'block' : 'none';
            document.getElementById('bloque_manual').style.display = (modo === 'manual') ? 'block' : 'none';
        }

        function girarTarjeta(idContenedor) {
            const contenedor = document.getElementById(idContenedor);
            contenedor.classList.toggle('girada');

            const rect = contenedor.getBoundingClientRect();
            for (let i = 0; i < 18; i++) {
                const p = document.createElement('span');
                p.className = 'particula-azul';
                p.style.left = (Math.random() * rect.width) + 'px';
                p.style.top = (Math.random() * rect.height) + 'px';
                
                const angulo = Math.random() * Math.PI * 2;
                const distancia = 45 + Math.random() * 65;
                p.style.setProperty('--dx', Math.cos(angulo) * distancia + 'px');
                p.style.setProperty('--dy', Math.sin(angulo) * distancia + 'px');
                
                contenedor.appendChild(p);
                setTimeout(() => p.remove(), 850);
            }
        }
    </script>
</body>
</html>