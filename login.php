<?php
session_start();
require 'conexion.php';

if (isset($_SESSION['admin_id'])) {
    header("Location: panel.php");
    exit();
}

$error = "";

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $usuario = trim($_POST['usuario']);
    $password = trim($_POST['password']);

    $stmt = $conn->prepare("SELECT id_admin, nombre, password FROM administradores WHERE usuario = ?");
    $stmt->bind_param("s", $usuario);
    $stmt->execute();
    $resultado = $stmt->get_result();

    if ($row = $resultado->fetch_assoc()) {
        if ($password === $row['password'] || password_verify($password, $row['password'])) {
            $_SESSION['admin_id'] = $row['id_admin'];
            $_SESSION['admin_nombre'] = $row['nombre'];
            header("Location: panel.php");
            exit();
        } else {
            $error = "Contraseña incorrecta.";
        }
    } else {
        $error = "Usuario administrador no encontrado.";
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Acceso Administrador | Tridente DP</title>
    <link rel="stylesheet" href="estilos.css">
</head>
<body class="login-body">
    <div class="login-card">
        <h2 style="color: var(--indigo-principal); text-align: center; margin-bottom: 0.3rem;">Tridente DP</h2>
        <p style="text-align: center; color: var(--texto-gris); font-size: 0.9rem; margin-bottom: 1.5rem;">Control de Fiados • Acceso Administrador</p>

        <?php if ($error): ?>
            <div style="background: #FEE2E2; color: #DC2626; padding: 0.7rem; border-radius: 8px; margin-bottom: 1rem; font-size: 0.9rem; text-align: center;">
                <?= htmlspecialchars($error) ?>
            </div>
        <?php endif; ?>

        <form method="POST">
            <div class="grupo-input">
                <label>Usuario</label>
                <input type="text" name="usuario" placeholder="admin" required autofocus>
            </div>
            <div class="grupo-input">
                <label>Clave de Acceso</label>
                <input type="password" name="password" placeholder="••••••••" required>
            </div>
            <button type="submit" class="btn" style="width: 100%; margin-top: 0.5rem;">Entrar al Sistema</button>
        </form>
    </div>
</body>
</html>