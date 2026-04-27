# 🚗 Parqeo — Sistema de Control de Parqueadero

> Proyecto de Grado · Tecnología en Análisis y Desarrollo de Software

Sistema web para la gestión de ingresos, salidas y pagos de un parqueadero. Desarrollado con PHP, MySQL y CSS puro, sin frameworks externos.

---

## ✨ Funcionalidades

- **Autenticación** con sesiones PHP y contraseñas hasheadas (`password_hash`)
- **Dashboard** con métricas en tiempo real: vehículos activos, ingresos del día y alertas de mensualidades vencidas
- **Registro de entrada** con selección de tipo de vehículo (carro/moto) y modalidad de pago (horas, días, mensual)
- **Registro de salida** con cálculo automático del cobro según tiempo transcurrido
- **Historial** con filtros por placa y fecha
- **Alertas automáticas** de mensualidades vencidas (más de 30 días)
- **Diseño responsivo** adaptado a móvil, tablet y escritorio
- Protección contra **XSS** y **CSRF**

---

## 🛠️ Tecnologías

| Capa | Tecnología |

| Backend | PHP 7.4+ |
| Base de datos | MySQL 5.7+ / MariaDB 10.3+ |
| Frontend | HTML5, CSS3 (sin frameworks) |
| Servidor local | XAMPP |
| Tipografía | Syne + JetBrains Mono (Google Fonts) |

---

## 📁 Estructura del proyecto

```
parqeo/
├── conexion.php   # Configuración de la base de datos
├── login.php      # Autenticación y cierre de sesión
├── app.php        # Front controller: dashboard, ingreso, salida, historial
├── estilo.css     # Sistema de diseño completo
└── parqeo.sql     # Script de creación de BD con datos de prueba
```

---

## 🚀 Instalación local (XAMPP)

### 1. Requisitos previos
- [XAMPP](https://www.apachefriends.org/) con Apache y MySQL activos
- PHP 7.4 o superior

### 2. Clonar el repositorio
```bash
git clone https://github.com/jorgemt-z/parqeo.git
```
Mueve la carpeta clonada a `C:\xampp\htdocs\parqeo`

### 3. Crear la base de datos
1. Abre `http://localhost/phpmyadmin`
2. Ve a **Importar** → selecciona `parqeo.sql` → **Continuar**

### 4. Configurar la conexión
Abre `conexion.php` y ajusta los valores si es necesario:
```php
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');        // vacío por defecto en XAMPP
define('DB_NAME', 'parqeo');
```

### 5. Abrir en el navegador
```
http://localhost/parqeo/login.php
```

---

## 🔑 Credenciales de prueba

| Usuario | Contraseña | Rol |
|---|---|---|
| `admin` | `1234` | Administrador |
| `operador` | `abcd` | Operador |

---

## 💰 Tarifas configuradas

| Modalidad | Carro | Moto |
|---|---|---|
| Por hora | $3.000 | $1.500 |
| Por día | $20.000 | $10.000 |
| Mensual | $180.000 | $90.000 |

Las tarifas se pueden modificar fácilmente en las constantes al inicio de `app.php`.

---

## 🗄️ Modelo de base de datos

```
usuarios
├── id, usuario, contrasena, rol, creado_en

vehiculos
├── id, placa, tipo, modalidad
├── fecha_ingreso, fecha_salida

pagos
├── id, vehiculo_id (FK), monto, fecha_pago
```

---

## 🔒 Seguridad implementada

- Contraseñas almacenadas con `password_hash()` (bcrypt)
- Salida HTML sanitizada con `htmlspecialchars()` para prevenir XSS
- Tokens CSRF en todos los formularios POST
- Consultas con `prepared statements` para prevenir inyección SQL
- Regeneración de ID de sesión tras login exitoso (`session_regenerate_id`)

---

## 📸 Capturas

![alt text](image.png)

![alt text](image-1.png)
---

## 👤 Autor

**Jorge Martinez** · Tecnología en Análisis y Desarrollo de Software - SENA
📍 Colombia · 2026

---

## 📄 Licencia

Este proyecto fue desarrollado con fines académicos.
