<?php
$host = "localhost";
$usuario = "root";
$contrasena = "";
$base_datos = "tridente_dp";

$conn = new mysqli($host, $usuario, $contrasena, $base_datos);

if ($conn->connect_error) {
    die("Error de conexión con la base de datos: " . $conn->connect_error);
}
$conn->set_charset("utf8mb4");
?>