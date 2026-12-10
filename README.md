# 🚗 Parqeo: sistema de control de parqueadero

![CI](https://github.com/Jorgemt-z/Parqueo2.0/actions/workflows/ci.yml/badge.svg)
![PHP](https://img.shields.io/badge/PHP-8.0%2B-777BB4?logo=php&logoColor=white)
![MySQL](https://img.shields.io/badge/MySQL-5.7%2B-4479A1?logo=mysql&logoColor=white)

> Proyecto de grado · Tecnología en Análisis y Desarrollo de Software (SENA)

Sistema web para manejar las entradas, salidas y pagos de un parqueadero de carros y motos. Calcula el cobro según el tiempo y la modalidad (por horas, por días o mensualidad), lleva el control de los contratos mensuales y avisa cuando una mensualidad está vencida.

Está hecho con PHP, MySQL y CSS puro, sin frameworks, para entender bien cada parte: sesiones, consultas preparadas, transacciones y seguridad.

![Dashboard de Parqeo](docs/dashboard.png)

---

## ✨ Funcionalidades

- **Inicio de sesión** con contraseñas cifradas (`password_hash`), dos roles (administrador y operador) y bloqueo temporal tras 5 intentos fallidos.
- **Dashboard** con vehículos registrados hoy, vehículos adentro, ingresos del día y mensualidades vencidas.
- **Registro de entrada** de carros y motos por horas, días o mensualidad, mostrando la tarifa antes de guardar.
- **Registro de salida** con el cálculo automático del cobro y un comprobante en pantalla.
- **Mensualidades:** se cobran al primer ingreso, el vehículo entra y sale sin pagar durante 30 días y, al vencer, el sistema genera un contrato nuevo.
- **Historial** con filtros por placa y fecha. El administrador puede eliminar registros.
- **Gestión de usuarios** (solo el administrador): crear usuarios, cambiar contraseñas y eliminarlos.
- **Diseño responsivo** para celular, tablet y computador.

## 💰 Reglas de cobro

| Modalidad | Carro | Moto | Cómo se cobra |
|---|---|---|---|
| Por hora | $3.000 | $1.500 | Toda fracción de hora se cobra como hora completa (mínimo 1 hora) |
| Por día | $20.000 | $10.000 | Toda fracción de día se cobra como día completo (mínimo 1 día) |
| Mensual | $180.000 | $90.000 | Se paga al ingresar y cubre 30 días de entradas y salidas |

Las tarifas y las reglas están en [`tarifas.php`](tarifas.php), separadas del resto del código para poder probarlas sin base de datos.

---

## 🛠️ Tecnologías

| Capa | Tecnología |
|---|---|
| Backend | PHP 8 (mysqli, sesiones) |
| Base de datos | MySQL 5.7+ / MariaDB 10.3+ |
| Frontend | HTML5, CSS3 y JavaScript sin frameworks |
| Pruebas | Pruebas unitarias en PHP y prueba de punta a punta con `curl` |
| Integración continua | GitHub Actions con un servicio de MySQL 8 |
| Entorno | XAMPP o Docker |

## 📁 Estructura del proyecto

```
Parqueo2.0/
├── login.php            # Inicio y cierre de sesión
├── app.php              # Controlador principal: dashboard, entrada, salida, historial y usuarios
├── tarifas.php          # Tarifas y reglas de cobro (funciones puras)
├── conexion.php         # Conexión a MySQL (lee variables de entorno)
├── estilo.css           # Sistema de diseño completo
├── parqeo.sql           # Base de datos con datos de prueba
├── tests/
│   ├── tarifas_test.php # Pruebas unitarias de las reglas de cobro
│   └── smoke.sh         # Prueba de punta a punta contra la app corriendo
├── .github/workflows/   # Integración continua
├── Dockerfile
└── docker-compose.yml
```

## 🗄️ Modelo de base de datos

```
usuarios               contratos_mensuales
├── id                 ├── id
├── usuario            ├── placa, tipo
├── contrasena (hash)  ├── fecha_inicio
├── rol                └── activo
└── creado_en                 │ 1
                              │
vehiculos (movimientos)       │ N
├── id ◄───────────┐   ┌──────┘
├── placa, tipo    │   │
├── modalidad      │   └── contrato_id (FK, opcional)
├── fecha_ingreso  │
└── fecha_salida   │ 1
                   │
pagos              │ N
├── id             │
├── vehiculo_id ───┘ (FK, se borra en cascada)
├── monto
└── fecha_pago
```

---

## 🚀 Cómo correrlo

### Opción A: XAMPP

1. Instala [XAMPP](https://www.apachefriends.org/) con PHP 8 y enciende Apache y MySQL.
2. Clona el repositorio dentro de `C:\xampp\htdocs\`:
   ```bash
   git clone https://github.com/Jorgemt-z/Parqueo2.0.git parqeo
   ```
3. Abre `http://localhost/phpmyadmin`, ve a **Importar**, selecciona `parqeo.sql` y pulsa **Continuar**.
4. Abre `http://localhost/parqeo/login.php`.

Si tu MySQL tiene otra clave o usuario, ajusta los valores por defecto en `conexion.php` o define las variables de entorno `DB_HOST`, `DB_USER`, `DB_PASS` y `DB_NAME`.

### Opción B: Docker

```bash
docker compose up
```

Luego abre `http://localhost:8080/login.php`. La base de datos se crea sola con los datos de prueba.

### Credenciales de prueba

| Usuario | Contraseña | Rol |
|---|---|---|
| `admin` | `1234` | Administrador |
| `operador` | `abcd` | Operador |

---

## ✅ Pruebas

```bash
# Reglas de cobro (no necesita base de datos)
php tests/tarifas_test.php

# Flujo completo con la app corriendo: login, entrada, salida, mensualidad y CSRF
BASE_URL=http://localhost/parqeo bash tests/smoke.sh
```

Con cada `push`, GitHub Actions revisa la sintaxis de todos los archivos, corre las pruebas unitarias, crea la base de datos en MySQL 8, levanta la aplicación y ejecuta la prueba de punta a punta.

## 🔒 Seguridad

- Contraseñas cifradas con `password_hash()` (bcrypt) y actualización automática del hash si PHP recomienda uno más fuerte.
- Consultas preparadas en todas las operaciones con datos del usuario, para evitar inyección SQL.
- Tokens CSRF en todos los formularios, incluidos el inicio y el cierre de sesión.
- Salida HTML escapada con `htmlspecialchars()` para evitar XSS.
- Regeneración del ID de sesión al iniciar sesión.
- Bloqueo de 5 minutos tras 5 intentos fallidos. Es un control básico que vive en la sesión; en producción se guardaría por IP en la base de datos.
- Transacciones al cobrar una mensualidad o registrar una salida, para que nunca quede un pago sin su movimiento (o al revés).

---

## 📝 Cambios de la versión 2.1

Después de la entrega revisé el proyecto y corregí lo siguiente:

- **Mensualidades:** el código usaba la tabla `contratos_mensuales`, que no estaba en el script SQL, así que registrar una mensualidad fallaba. Agregué la tabla y la relación con `vehiculos`, y reescribí el flujo sin `goto` y dentro de una transacción.
- **Credenciales de prueba:** los hashes del SQL correspondían a la contraseña `password`, no a `1234` y `abcd` como decía la documentación. Ya coinciden.
- **Seguridad del login:** se aceptaban contraseñas guardadas en texto plano y el token CSRF del formulario no se validaba. Ahora solo se aceptan hashes, se valida el token y se limitan los intentos.
- **Cierre de sesión** por `POST` con token, para que un enlace externo no pueda cerrar la sesión.
- **Mensajes:** el aviso de "acceso denegado" nunca se mostraba porque se sobrescribía.
- **Duplicados:** un mensualista con contrato vigente podía registrarse dos veces sin haber salido.
- **Lógica de cobro** separada en `tarifas.php`, con pruebas unitarias e integración continua.

## 📸 Capturas

| Inicio de sesión | Dashboard |
|---|---|
| ![Login](docs/login.png) | ![Dashboard](docs/dashboard.png) |

---

## 👤 Autor

**Jorge Andrés Martínez** · Desarrollador de software en Colombia

[GitHub](https://github.com/Jorgemt-z) · [LinkedIn](https://www.linkedin.com/in/jorge-andr%C3%A9s-mart%C3%ADnez-a16483294/) · [Portafolio](https://jorgemt-z.github.io)

## 📄 Licencia

Proyecto académico, publicado con fines de aprendizaje y portafolio.
