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
  contrasena  VARCHAR(255)     NOT NULL,          -- hash generado con password_hash()
  rol         ENUM('admin','operador') NOT NULL DEFAULT 'operador',
  creado_en   DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id)
) ENGINE=InnoDB;

-- ─── Tabla: contratos_mensuales ─────────────────────────────────────────────
-- Un contrato por placa y mes. Mientras está activo y no han pasado 30 días,
-- el vehículo entra y sale sin pagar.
CREATE TABLE IF NOT EXISTS contratos_mensuales (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  placa         VARCHAR(10)  NOT NULL,
  tipo          ENUM('carro','moto') NOT NULL,
  fecha_inicio  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  activo        TINYINT(1)   NOT NULL DEFAULT 1,
  PRIMARY KEY (id),
  INDEX idx_contrato_placa (placa, activo)
) ENGINE=InnoDB;

-- ─── Tabla: vehiculos (cada fila es un movimiento de entrada/salida) ─────────
CREATE TABLE IF NOT EXISTS vehiculos (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  placa          VARCHAR(10)  NOT NULL,
  tipo           ENUM('carro','moto') NOT NULL,
  modalidad      ENUM('horas','días','mensual') NOT NULL,
  fecha_ingreso  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  fecha_salida   DATETIME     NULL DEFAULT NULL,
  contrato_id    INT UNSIGNED NULL DEFAULT NULL,
  PRIMARY KEY (id),
  INDEX idx_placa        (placa),
  INDEX idx_activos      (fecha_salida),
  INDEX idx_fecha_ing    (fecha_ingreso),
  CONSTRAINT fk_vehiculo_contrato
    FOREIGN KEY (contrato_id) REFERENCES contratos_mensuales(id)
    ON DELETE SET NULL ON UPDATE CASCADE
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

-- Usuario admin    → contraseña: 1234
-- Usuario operador → contraseña: abcd
-- (hashes generados con password_hash en PHP)
INSERT INTO usuarios (usuario, contrasena, rol) VALUES
  ('admin',    '$2y$10$Qr4ETcEKDBRgs8I3.xyDy.lDCFGodfcbwT9TIae1nG6G525ga9j7.', 'admin'),
  ('operador', '$2y$10$Tw1N7dgYuNGAAqeo7GYGpe1wZXWcJjuUmAYLj0C6IrULYMrvolnVq', 'operador');

-- Para producción, cambia estas contraseñas desde "Gestión de usuarios"
-- o genera tus propios hashes así en PHP:
--   echo password_hash('tu_clave', PASSWORD_DEFAULT);

-- Contrato mensual vencido (para ver la alerta en el dashboard)
INSERT INTO contratos_mensuales (id, placa, tipo, fecha_inicio, activo) VALUES
  (1, 'JKL456', 'carro', NOW() - INTERVAL 32 DAY, 1);

-- Vehículos de prueba (algunos activos, algunos con salida)
INSERT INTO vehiculos (id, placa, tipo, modalidad, fecha_ingreso, fecha_salida, contrato_id) VALUES
  (1, 'ABC123', 'carro', 'horas',   NOW() - INTERVAL 2 HOUR,  NULL,                    NULL),
  (2, 'XYZ789', 'moto',  'días',    NOW() - INTERVAL 1 DAY,   NULL,                    NULL),
  (3, 'JKL456', 'carro', 'mensual', NOW() - INTERVAL 32 DAY,  NULL,                    1),
  (4, 'MNO321', 'moto',  'horas',   NOW() - INTERVAL 5 HOUR,  NOW() - INTERVAL 1 HOUR, NULL),
  (5, 'PQR654', 'carro', 'días',    NOW() - INTERVAL 3 DAY,   NOW() - INTERVAL 6 HOUR, NULL);

-- Pagos: la mensualidad se cobra al ingresar; horas y días al salir
INSERT INTO pagos (vehiculo_id, monto, fecha_pago) VALUES
  (3, 180000.00, NOW() - INTERVAL 32 DAY),
  (4, 6000.00,   NOW() - INTERVAL 1 HOUR),
  (5, 60000.00,  NOW() - INTERVAL 6 HOUR);
