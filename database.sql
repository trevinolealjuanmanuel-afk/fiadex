CREATE DATABASE IF NOT EXISTS tridente_dp CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE tridente_dp;

CREATE TABLE administradores (
    id_admin INT AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(100) NOT NULL,
    usuario VARCHAR(50) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL
);

INSERT INTO administradores (nombre, usuario, password) 
VALUES ('Juan Manuel (Admin)', 'admin', '12345');

CREATE TABLE clientes (
    id_cliente INT AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(120) NOT NULL,
    telefono VARCHAR(20),
    limite_credito DECIMAL(10,2) NOT NULL DEFAULT 5000.00,
    saldo_actual DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    estado ENUM('activo', 'bloqueado') DEFAULT 'activo',
    fecha_registro TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

INSERT INTO clientes (nombre, telefono, limite_credito, saldo_actual) VALUES
('María López', '8211001122', 5000.00, 1250.00),
('Carlos Ruiz', '8211003344', 5000.00, 4850.00);

CREATE TABLE productos (
    id_producto INT AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(100) NOT NULL,
    precio DECIMAL(10,2) NOT NULL,
    stock INT NOT NULL DEFAULT 0
);

INSERT INTO productos (nombre, precio, stock) VALUES
('Refresco 2L', 38.00, 25),
('Frijol Negro 1kg', 42.00, 18),
('Huevo Cartera 30 pzas', 85.00, 12),
('Leche Entera 1L', 27.50, 30);

CREATE TABLE fiados (
    id_fiado INT AUTO_INCREMENT PRIMARY KEY,
    id_cliente INT NOT NULL,
    id_producto INT NULL,
    concepto VARCHAR(150) NOT NULL,
    cantidad INT NOT NULL DEFAULT 1,
    monto DECIMAL(10,2) NOT NULL,
    fecha TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (id_cliente) REFERENCES clientes(id_cliente) ON DELETE CASCADE,
    FOREIGN KEY (id_producto) REFERENCES productos(id_producto) ON DELETE SET NULL
);

CREATE TABLE abonos (
    id_abono INT AUTO_INCREMENT PRIMARY KEY,
    id_cliente INT NOT NULL,
    monto DECIMAL(10,2) NOT NULL,
    nota VARCHAR(150),
    fecha TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (id_cliente) REFERENCES clientes(id_cliente) ON DELETE CASCADE
);