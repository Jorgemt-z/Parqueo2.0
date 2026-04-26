-- ═══════════════════════════════════════════════════════════════════════════
--  PARQEO — Script de base de datos
--  Motor: MySQL 5.7+ / MariaDB 10.3+
--  Ejecutar en phpMyAdmin o consola MySQL
-- ═══════════════════════════════════════════════════════════════════════════

CREATE DATABASE IF NOT EXISTS parqeo
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE parqeo;

-- ─── Tabla: usuarios ────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS usuarios (
  id          INT UNSIGNED     NOT NULL AUTO_INCREMENT,
  usuario     VARCHAR(50)      NOT NULL UNIQUE,
  contrasena  VARCHAR(255)     NOT NULL,          -- usar password_hash()
  rol         ENUM('admin','operador') NOT NULL DEFAULT 'operador',
  creado_en   DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id)
) ENGINE=InnoDB;

-- ─── Tabla: vehiculos ────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS vehiculos (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  placa          VARCHAR(10)  NOT NULL,
  tipo           ENUM('carro','moto') NOT NULL,
  modalidad      ENUM('horas','días','mensual') NOT NULL,
  fecha_ingreso  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  fecha_salida   DATETIME     NULL DEFAULT NULL,
  PRIMARY KEY (id),
  INDEX idx_placa        (placa),
  INDEX idx_activos      (fecha_salida),
  INDEX idx_fecha_ing    (fecha_ingreso)
) ENGINE=InnoDB;

-- ─── Tabla: pagos ────────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS pagos (
  id            INT UNSIGNED   NOT NULL AUTO_INCREMENT,
  vehiculo_id   INT UNSIGNED   NOT NULL,
  monto         DECIMAL(12,2)  NOT NULL,
  fecha_pago    DATETIME       NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  CONSTRAINT fk_pago_vehiculo
    FOREIGN KEY (vehiculo_id) REFERENCES vehiculos(id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  INDEX idx_fecha_pago (fecha_pago)
) ENGINE=InnoDB;

-- ═══════════════════════════════════════════════════════════════════════════
--  DATOS DE PRUEBA
-- ═══════════════════════════════════════════════════════════════════════════

-- Usuario admin  →  contraseña: 1234
-- Usuario operador → contraseña: abcd
-- (hashes generados con password_hash en PHP)
INSERT INTO usuarios (usuario, contrasena, rol) VALUES
  ('admin',    '$2y$12$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'admin'),
  ('operador', '$2y$12$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'operador');

-- Nota: el hash de arriba corresponde a la contraseña "password".
-- Para producción, genera tus propios hashes así en PHP:
--   echo password_hash('tu_clave', PASSWORD_DEFAULT);

-- Vehículos de prueba (algunos activos, algunos con salida)
INSERT INTO vehiculos (placa, tipo, modalidad, fecha_ingreso, fecha_salida) VALUES
  ('ABC123', 'carro', 'horas',   NOW() - INTERVAL 2 HOUR,  NULL),
  ('XYZ789', 'moto',  'días',    NOW() - INTERVAL 1 DAY,   NULL),
  ('JKL456', 'carro', 'mensual', NOW() - INTERVAL 32 DAY,  NULL),
  ('MNO321', 'moto',  'horas',   NOW() - INTERVAL 5 HOUR,  NOW() - INTERVAL 1 HOUR),
  ('PQR654', 'carro', 'días',    NOW() - INTERVAL 3 DAY,   NOW() - INTERVAL 6 HOUR);

-- Pagos de los vehículos que ya salieron
INSERT INTO pagos (vehiculo_id, monto, fecha_pago) VALUES
  (4, 6000.00,  NOW() - INTERVAL 1 HOUR),
  (5, 60000.00, NOW() - INTERVAL 6 HOUR);
