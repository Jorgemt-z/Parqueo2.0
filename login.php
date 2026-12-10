<?php
session_start();
require 'conexion.php';

function csrf_token(): string {
    return $_SESSION['csrf'] ??= bin2hex(random_bytes(16));
}
function csrf_verify(): bool {
    return isset($_POST['csrf_token']) && hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf_token']);
}

// ─── Logout (por POST y con token, para que un enlace externo no cierre la sesión)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion'] ?? '') === 'logout') {
    if (csrf_verify()) {
        $_SESSION = [];
        session_destroy();
    }
    header('Location: login.php');
    exit();
}

// ─── Ya está autenticado ──────────────────────────────────────────────────────
if (isset($_SESSION['usuario'])) {
    header('Location: app.php');
    exit();
}

// ─── Límite de intentos: 5 fallos bloquean el login por 5 minutos ───────────
const MAX_INTENTOS   = 5;
const BLOQUEO_SEGUNDOS = 300;

$bloqueadoHasta = $_SESSION['bloqueado_hasta'] ?? 0;
$bloqueado      = $bloqueadoHasta > time();

// ─── Procesar login ───────────────────────────────────────────────────────────
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $usuario = trim($_POST['usuario'] ?? '');
    $clave   = $_POST['clave'] ?? '';

    if ($bloqueado) {
        $minutos = (int) ceil(($bloqueadoHasta - time()) / 60);
        $error = "Demasiados intentos fallidos. Intenta de nuevo en {$minutos} minuto(s).";
    } elseif (!csrf_verify()) {
        $error = 'La sesión expiró. Recarga la página e intenta de nuevo.';
    } elseif ($usuario === '' || $clave === '') {
        $error = 'Por favor completa todos los campos.';
    } else {
        $stmt = $conn->prepare('SELECT id, usuario, contrasena, rol FROM usuarios WHERE usuario = ? LIMIT 1');
        $stmt->bind_param('s', $usuario);
        $stmt->execute();
        $fila = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        // Solo se aceptan contraseñas cifradas con password_hash()
        if ($fila && password_verify($clave, $fila['contrasena'])) {
            // Si PHP recomienda un algoritmo más fuerte, se actualiza el hash
            if (password_needs_rehash($fila['contrasena'], PASSWORD_DEFAULT)) {
                $nuevo = password_hash($clave, PASSWORD_DEFAULT);
                $upd = $conn->prepare('UPDATE usuarios SET contrasena = ? WHERE id = ?');
                $upd->bind_param('si', $nuevo, $fila['id']);
                $upd->execute();
                $upd->close();
            }

            session_regenerate_id(true);
            unset($_SESSION['intentos'], $_SESSION['bloqueado_hasta']);
            $_SESSION['usuario']    = $fila['usuario'];
            $_SESSION['usuario_id'] = (int) $fila['id'];
            $_SESSION['rol']        = $fila['rol'];
            header('Location: app.php');
            exit();
        }

        $_SESSION['intentos'] = ($_SESSION['intentos'] ?? 0) + 1;
        if ($_SESSION['intentos'] >= MAX_INTENTOS) {
            $_SESSION['bloqueado_hasta'] = time() + BLOQUEO_SEGUNDOS;
            $_SESSION['intentos'] = 0;
        }
        $error = 'Usuario o contraseña incorrectos.';
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Parqeo — Acceso</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Syne:wght@400;600;700;800&family=JetBrains+Mono:wght@400;500&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="estilo.css">
</head>
<body class="login-page">

  <div class="login-bg">
    <div class="login-grid-overlay"></div>
    <div class="login-glow"></div>
  </div>

  <main class="login-container">

    <div class="login-brand">
      <div class="brand-icon">
        <svg width="28" height="28" viewBox="0 0 28 28" fill="none">
          <rect x="2" y="8" width="24" height="16" rx="3" stroke="currentColor" stroke-width="2"/>
          <path d="M8 8V6a6 6 0 0 1 12 0v2" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
          <circle cx="9" cy="16" r="2" fill="currentColor"/>
          <circle cx="19" cy="16" r="2" fill="currentColor"/>
          <path d="M9 18v2M19 18v2" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
        </svg>
      </div>
      <span class="brand-name">PARQEO</span>
    </div>

    <div class="login-card">
      <div class="login-header">
        <h1>Bienvenido</h1>
        <p>Sistema de control de parqueadero</p>
      </div>

      <?php if ($error): ?>
        <div class="alert alert-error">
          <svg width="16" height="16" viewBox="0 0 16 16" fill="none"><circle cx="8" cy="8" r="7" stroke="currentColor" stroke-width="1.5"/><path d="M8 5v3.5M8 11h.01" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/></svg>
          <?= htmlspecialchars($error, ENT_QUOTES) ?>
        </div>
      <?php endif; ?>

      <form method="POST" action="login.php" class="login-form" novalidate>
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES) ?>">

        <div class="field-group">
          <label for="usuario">Usuario</label>
          <div class="input-wrap">
            <svg class="input-icon" width="16" height="16" viewBox="0 0 16 16" fill="none"><circle cx="8" cy="5" r="3" stroke="currentColor" stroke-width="1.5"/><path d="M2 14c0-3.314 2.686-5 6-5s6 1.686 6 5" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/></svg>
            <input type="text" id="usuario" name="usuario" placeholder="Tu nombre de usuario" autocomplete="username" required value="<?= htmlspecialchars($_POST['usuario'] ?? '', ENT_QUOTES) ?>">
          </div>
        </div>

        <div class="field-group">
          <label for="clave">Contraseña</label>
          <div class="input-wrap">
            <svg class="input-icon" width="16" height="16" viewBox="0 0 16 16" fill="none"><rect x="3" y="7" width="10" height="8" rx="2" stroke="currentColor" stroke-width="1.5"/><path d="M5 7V5a3 3 0 0 1 6 0v2" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/></svg>
            <input type="password" id="clave" name="clave" placeholder="••••••••" autocomplete="current-password" required>
          </div>
        </div>

        <button type="submit" class="btn-login">
          Ingresar al sistema
          <svg width="16" height="16" viewBox="0 0 16 16" fill="none"><path d="M3 8h10M9 4l4 4-4 4" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>
        </button>
      </form>
    </div>

    <p class="login-footer">Parqeo v2.0 &mdash; Proyecto de grado &middot; SENA &copy; <?= date('Y') ?></p>
  </main>

</body>
</html>
