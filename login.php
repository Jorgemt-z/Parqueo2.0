<?php
session_start();
include 'conexion.php';

// ─── Logout ──────────────────────────────────────────────────────────────────
if (isset($_GET['logout'])) {
    session_destroy();
    header('Location: login.php');
    exit();
}

// ─── Ya está autenticado ──────────────────────────────────────────────────────
if (isset($_SESSION['usuario'])) {
    header('Location: app.php');
    exit();
}

// ─── Procesar login ───────────────────────────────────────────────────────────
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $usuario = trim($_POST['usuario'] ?? '');
    $clave   = $_POST['clave'] ?? '';

    if ($usuario === '' || $clave === '') {
        $error = 'Por favor completa todos los campos.';
    } else {
        $stmt = $conn->prepare('SELECT id, usuario, contrasena, rol FROM usuarios WHERE usuario = ? LIMIT 1');
        $stmt->bind_param('s', $usuario);
        $stmt->execute();
        $res  = $stmt->get_result();
        $fila = $res->fetch_assoc();

        // Soporta tanto password_hash como texto plano (migración progresiva)
        $ok = $fila && (
            password_verify($clave, $fila['contrasena']) ||
            $clave === $fila['contrasena']
        );

        if ($ok) {
            session_regenerate_id(true);
            $_SESSION['usuario']    = $fila['usuario'];
            $_SESSION['usuario_id'] = $fila['id'];
            $_SESSION['rol']        = $fila['rol'];
            header('Location: app.php');
            exit();
        } else {
            $error = 'Usuario o contraseña incorrectos.';
        }
        $stmt->close();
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
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf'] ??= bin2hex(random_bytes(16)), ENT_QUOTES) ?>">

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

    <p class="login-footer">Parqeo v2.0 &mdash; Proyecto de Grados - SENA &copy; <?= date('Y') ?></p>
  </main>

</body>
</html>
