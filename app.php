<?php
date_default_timezone_set("America/Bogota");
echo date("Y-m-d H:i:s");
session_start();
include 'conexion.php';

// ─── Autenticación ────────────────────────────────────────────────────────────
if (!isset($_SESSION['usuario'])) {
    header('Location: login.php');
    exit();
}

// ─── CSRF helper ─────────────────────────────────────────────────────────────
function csrf_token(): string {
    return $_SESSION['csrf'] ??= bin2hex(random_bytes(16));
}
function csrf_verify(): bool {
    return isset($_POST['csrf_token']) && hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf_token']);
}

// ─── Tarifas (COP) ───────────────────────────────────────────────────────────
const TARIFA_HORA_CARRO  = 3000;
const TARIFA_HORA_MOTO   = 1500;
const TARIFA_DIA_CARRO   = 20000;
const TARIFA_DIA_MOTO    = 10000;
const TARIFA_MES_CARRO   = 180000;
const TARIFA_MES_MOTO    = 90000;

// ─── Vista activa ─────────────────────────────────────────────────────────────
$vista = $_GET['vista'] ?? 'dashboard';
$vistas_validas = ['dashboard', 'ingreso', 'salida', 'historial'];
if (!in_array($vista, $vistas_validas, true)) $vista = 'dashboard';

// ═══════════════════════════════════════════════════════════════════════════════
// PROCESAMIENTO DE FORMULARIOS (POST)
// ═══════════════════════════════════════════════════════════════════════════════
$msg = ['tipo' => '', 'texto' => ''];

// ── Registrar ingreso ────────────────────────────────────────────────────────
if ($vista === 'ingreso' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify()) { $msg = ['tipo'=>'error','texto'=>'Token inválido.']; }
    else {
        $placa     = strtoupper(trim($_POST['placa'] ?? ''));
        $tipo      = $_POST['tipo'] ?? '';
        $modalidad = $_POST['modalidad'] ?? '';

        if (!preg_match('/^[A-Z0-9]{3,10}$/', $placa)) {
            $msg = ['tipo'=>'error','texto'=>'Placa inválida. Usa solo letras y números (3-10 caracteres).'];
        } elseif (!in_array($tipo, ['carro','moto'], true)) {
            $msg = ['tipo'=>'error','texto'=>'Tipo de vehículo no válido.'];
        } elseif (!in_array($modalidad, ['horas','días','mensual'], true)) {
            $msg = ['tipo'=>'error','texto'=>'Modalidad no válida.'];
        } else {
            $chk = $conn->prepare('SELECT id FROM vehiculos WHERE placa=? AND fecha_salida IS NULL LIMIT 1');
            $chk->bind_param('s', $placa);
            $chk->execute();
            if ($chk->get_result()->num_rows > 0) {
                $msg = ['tipo'=>'warning','texto'=>"El vehículo {$placa} ya está dentro del parqueadero."];
            } else {
                $fecha = date('Y-m-d H:i:s');
                $ins = $conn->prepare('INSERT INTO vehiculos (placa,tipo,modalidad,fecha_ingreso) VALUES (?,?,?,?)');
                $ins->bind_param('ssss', $placa, $tipo, $modalidad, $fecha);
                $msg = $ins->execute()
                    ? ['tipo'=>'success','texto'=>"Vehículo {$placa} registrado exitosamente."]
                    : ['tipo'=>'error',  'texto'=>'Error al registrar. Intenta de nuevo.'];
                $ins->close();
            }
            $chk->close();
        }
    }
}

// ── Registrar salida ─────────────────────────────────────────────────────────
if ($vista === 'salida' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify()) { $msg = ['tipo'=>'error','texto'=>'Token inválido.']; }
    else {
        $placa = strtoupper(trim($_POST['placa'] ?? ''));
        $stmt  = $conn->prepare('SELECT id, tipo, modalidad, fecha_ingreso FROM vehiculos WHERE placa=? AND fecha_salida IS NULL LIMIT 1');
        $stmt->bind_param('s', $placa);
        $stmt->execute();
        $v = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$v) {
            $msg = ['tipo'=>'error','texto'=>"No se encontró {$placa} con entrada activa."];
        } else {
            $fechaSalida  = new DateTime();
            $fechaIngreso = new DateTime($v['fecha_ingreso']);
            $diff         = $fechaIngreso->diff($fechaSalida);
            $totalHoras   = ($diff->days * 24) + $diff->h + ($diff->i > 0 ? 1 : 0);
            $totalHoras   = max(1, $totalHoras);

            $esCarro = $v['tipo'] === 'carro';
            switch ($v['modalidad']) {
                case 'horas':
                    $monto = $totalHoras * ($esCarro ? TARIFA_HORA_CARRO : TARIFA_HORA_MOTO);
                    break;
                case 'días':
                    $dias  = max(1, $diff->days + ($diff->h > 0 || $diff->i > 0 ? 1 : 0));
                    $monto = $dias * ($esCarro ? TARIFA_DIA_CARRO : TARIFA_DIA_MOTO);
                    break;
                case 'mensual':
                    $monto = $esCarro ? TARIFA_MES_CARRO : TARIFA_MES_MOTO;
                    break;
                default:
                    $monto = 0;
            }

            $salida_str = $fechaSalida->format('Y-m-d H:i:s');
            $upd = $conn->prepare('UPDATE vehiculos SET fecha_salida=? WHERE id=?');
            $upd->bind_param('si', $salida_str, $v['id']);
            $upd->execute();
            $upd->close();

            $pag = $conn->prepare('INSERT INTO pagos (vehiculo_id, monto, fecha_pago) VALUES (?,?,?)');
            $pag->bind_param('ids', $v['id'], $monto, $salida_str);
            $pag->execute();
            $pag->close();

            $montoFmt = '$' . number_format($monto, 0, ',', '.');
            $msg = ['tipo'=>'success','texto'=>"Salida de {$placa} registrada. Total a pagar: {$montoFmt}",
                    'monto'=>$monto, 'placa'=>$placa, 'modalidad'=>$v['modalidad']];
        }
    }
}

// ═══════════════════════════════════════════════════════════════════════════════
// DATOS PARA VISTAS
// ═══════════════════════════════════════════════════════════════════════════════
$hoy = date('Y-m-d');

if ($vista === 'dashboard') {
    $r1 = $conn->query("SELECT COUNT(*) c FROM vehiculos WHERE DATE(fecha_ingreso)='$hoy'");
    $totalHoy = (int)$r1->fetch_assoc()['c'];

    $r2 = $conn->query("SELECT COUNT(*) c FROM vehiculos WHERE fecha_salida IS NULL");
    $activos = (int)$r2->fetch_assoc()['c'];

    $r3 = $conn->query("SELECT COALESCE(SUM(monto),0) s FROM pagos WHERE DATE(fecha_pago)='$hoy'");
    $totalPagado = (float)$r3->fetch_assoc()['s'];

    // Mensualidades vencidas
    $r4 = $conn->query("SELECT fecha_ingreso FROM vehiculos WHERE modalidad='mensual' AND fecha_salida IS NULL");
    $vencidas = 0;
    while ($row = $r4->fetch_assoc()) {
        $fi = new DateTime($row['fecha_ingreso']);
        if ($fi->diff(new DateTime())->days > 30) $vencidas++;
    }

    // Últimos 5 ingresos
    $r5 = $conn->query("SELECT placa, tipo, modalidad, fecha_ingreso, fecha_salida FROM vehiculos ORDER BY fecha_ingreso DESC LIMIT 5");
    $ultimos = $r5->fetch_all(MYSQLI_ASSOC);
}

if ($vista === 'historial') {
    $filtro_placa = strtoupper(trim($_GET['placa'] ?? ''));
    $filtro_fecha = $_GET['fecha'] ?? '';

    $where = '1=1';
    $params = [];
    $types  = '';

    if ($filtro_placa !== '') {
        $like = "%{$filtro_placa}%";
        $where .= ' AND v.placa LIKE ?';
        $params[] = $like; $types .= 's';
    }
    if ($filtro_fecha !== '') {
        $where .= ' AND DATE(v.fecha_ingreso) = ?';
        $params[] = $filtro_fecha; $types .= 's';
    }

    $sql = "SELECT v.placa, v.tipo, v.modalidad, v.fecha_ingreso, v.fecha_salida,
                   p.monto
            FROM vehiculos v
            LEFT JOIN pagos p ON v.id = p.vehiculo_id
            WHERE $where
            ORDER BY v.fecha_ingreso DESC
            LIMIT 100";

    if ($params) {
        $stmt = $conn->prepare($sql);
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $historial = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
    } else {
        $historial = $conn->query($sql)->fetch_all(MYSQLI_ASSOC);
    }
}

// Alertas para el sidebar
$r_alertas = $conn->query("SELECT placa, fecha_ingreso FROM vehiculos WHERE modalidad='mensual' AND fecha_salida IS NULL");
$alertas = [];
while ($row = $r_alertas->fetch_assoc()) {
    $dias = (new DateTime($row['fecha_ingreso']))->diff(new DateTime())->days;
    if ($dias > 30) $alertas[] = ['placa' => $row['placa'], 'dias' => $dias];
}

// ─── Helper de escape ────────────────────────────────────────────────────────
function e(string $s): string {
    return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Parqeo — <?= ucfirst($vista) ?></title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Syne:wght@400;600;700;800&family=JetBrains+Mono:wght@400;500&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="estilo.css">
</head>
<body class="app-page">

<!-- ═══ SIDEBAR ══════════════════════════════════════════════════════════════ -->
<aside class="sidebar">
  <div class="sidebar-brand">
    <div class="brand-icon">
      <svg width="22" height="22" viewBox="0 0 28 28" fill="none">
        <rect x="2" y="8" width="24" height="16" rx="3" stroke="currentColor" stroke-width="2"/>
        <path d="M8 8V6a6 6 0 0 1 12 0v2" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
        <circle cx="9" cy="16" r="2" fill="currentColor"/>
        <circle cx="19" cy="16" r="2" fill="currentColor"/>
        <path d="M9 18v2M19 18v2" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
      </svg>
    </div>
    <span>PARQEO</span>
  </div>

  <nav class="sidebar-nav">
    <a href="app.php?vista=dashboard" class="nav-item <?= $vista==='dashboard'?'active':'' ?>">
      <svg width="18" height="18" viewBox="0 0 18 18" fill="none"><rect x="1" y="1" width="7" height="7" rx="1.5" stroke="currentColor" stroke-width="1.5"/><rect x="10" y="1" width="7" height="7" rx="1.5" stroke="currentColor" stroke-width="1.5"/><rect x="1" y="10" width="7" height="7" rx="1.5" stroke="currentColor" stroke-width="1.5"/><rect x="10" y="10" width="7" height="7" rx="1.5" stroke="currentColor" stroke-width="1.5"/></svg>
      Dashboard
    </a>
    <a href="app.php?vista=ingreso" class="nav-item <?= $vista==='ingreso'?'active':'' ?>">
      <svg width="18" height="18" viewBox="0 0 18 18" fill="none"><circle cx="9" cy="9" r="7.5" stroke="currentColor" stroke-width="1.5"/><path d="M6 9h6M9 6l3 3-3 3" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>
      Registrar entrada
    </a>
    <a href="app.php?vista=salida" class="nav-item <?= $vista==='salida'?'active':'' ?>">
      <svg width="18" height="18" viewBox="0 0 18 18" fill="none"><circle cx="9" cy="9" r="7.5" stroke="currentColor" stroke-width="1.5"/><path d="M12 9H6M9 12l-3-3 3-3" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>
      Registrar salida
    </a>
    <a href="app.php?vista=historial" class="nav-item <?= $vista==='historial'?'active':'' ?>">
      <svg width="18" height="18" viewBox="0 0 18 18" fill="none"><path d="M3 4h12M3 9h8M3 14h10" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/></svg>
      Historial
    </a>
  </nav>

  <?php if ($alertas): ?>
  <div class="sidebar-alerts">
    <span class="alerts-label">Alertas activas</span>
    <?php foreach(array_slice($alertas,0,3) as $a): ?>
      <div class="alert-pill">
        <span class="alert-dot"></span>
        <span><?= e($a['placa']) ?> — <?= $a['dias'] ?>d</span>
      </div>
    <?php endforeach; ?>
    <?php if(count($alertas)>3): ?>
      <span class="alerts-more">+<?= count($alertas)-3 ?> más</span>
    <?php endif; ?>
  </div>
  <?php endif; ?>

  <div class="sidebar-footer">
    <div class="user-pill">
      <div class="user-avatar"><?= strtoupper(substr($_SESSION['usuario'],0,1)) ?></div>
      <div class="user-info">
        <span class="user-name"><?= e($_SESSION['usuario']) ?></span>
        <span class="user-role"><?= e($_SESSION['rol'] ?? 'operador') ?></span>
      </div>
    </div>
    <a href="login.php?logout=1" class="btn-logout" title="Cerrar sesión">
      <svg width="16" height="16" viewBox="0 0 16 16" fill="none"><path d="M6 2H3a1 1 0 0 0-1 1v10a1 1 0 0 0 1 1h3M11 11l3-3-3-3M14 8H6" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>
    </a>
  </div>
</aside>

<!-- ═══ MAIN CONTENT ══════════════════════════════════════════════════════════ -->
<main class="main-content">

  <!-- Topbar -->
  <header class="topbar">
    <div class="topbar-left">
      <button class="menu-toggle" onclick="document.body.classList.toggle('sidebar-open')" aria-label="Menú">
        <svg width="20" height="20" viewBox="0 0 20 20" fill="none"><path d="M3 5h14M3 10h14M3 15h14" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/></svg>
      </button>
      <h1 class="page-title">
        <?php $titulos = ['dashboard'=>'Dashboard','ingreso'=>'Registrar entrada','salida'=>'Registrar salida','historial'=>'Historial'];
              echo $titulos[$vista]; ?>
      </h1>
    </div>
    <div class="topbar-right">
      <span class="topbar-date"><?= date('d M Y, H:i') ?></span>
    </div>
  </header>

  <!-- Contenido de vista -->
  <div class="view-content">

<?php if ($msg['texto']): ?>
  <div class="alert alert-<?= e($msg['tipo']) ?> alert-toast">
    <?php if($msg['tipo']==='success'): ?>
      <svg width="16" height="16" viewBox="0 0 16 16" fill="none"><circle cx="8" cy="8" r="7" stroke="currentColor" stroke-width="1.5"/><path d="M5 8l2.5 2.5L11 6" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>
    <?php else: ?>
      <svg width="16" height="16" viewBox="0 0 16 16" fill="none"><circle cx="8" cy="8" r="7" stroke="currentColor" stroke-width="1.5"/><path d="M8 5v3.5M8 11h.01" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/></svg>
    <?php endif; ?>
    <?= e($msg['texto']) ?>
  </div>
<?php endif; ?>

<!-- ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━ DASHBOARD ━━━━━━━━━━━━━━━━━━━━━━ -->
<?php if ($vista === 'dashboard'): ?>

  <div class="metrics-grid">
    <div class="metric-card">
      <div class="metric-icon metric-icon--blue">
        <svg width="20" height="20" viewBox="0 0 20 20" fill="none"><path d="M10 2a8 8 0 1 0 0 16A8 8 0 0 0 10 2zm0 4v4l3 3" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>
      </div>
      <div class="metric-body">
        <span class="metric-label">Registrados hoy</span>
        <span class="metric-value"><?= $totalHoy ?></span>
      </div>
    </div>

    <div class="metric-card">
      <div class="metric-icon metric-icon--amber">
        <svg width="20" height="20" viewBox="0 0 20 20" fill="none"><rect x="2" y="6" width="16" height="11" rx="2" stroke="currentColor" stroke-width="1.5"/><path d="M6 6V5a4 4 0 0 1 8 0v1" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/></svg>
      </div>
      <div class="metric-body">
        <span class="metric-label">Vehículos activos</span>
        <span class="metric-value"><?= $activos ?></span>
      </div>
    </div>

    <div class="metric-card">
      <div class="metric-icon metric-icon--green">
        <svg width="20" height="20" viewBox="0 0 20 20" fill="none"><path d="M10 2v16M6 6h6a2 2 0 0 1 0 4H8a2 2 0 0 0 0 4h7" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/></svg>
      </div>
      <div class="metric-body">
        <span class="metric-label">Ingresos del día</span>
        <span class="metric-value">$<?= number_format($totalPagado, 0, ',', '.') ?></span>
      </div>
    </div>

    <div class="metric-card <?= $vencidas > 0 ? 'metric-card--alert' : '' ?>">
      <div class="metric-icon metric-icon--red">
        <svg width="20" height="20" viewBox="0 0 20 20" fill="none"><path d="M10 3L2 16h16L10 3z" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round"/><path d="M10 9v3M10 14h.01" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/></svg>
      </div>
      <div class="metric-body">
        <span class="metric-label">Mensualidades vencidas</span>
        <span class="metric-value"><?= $vencidas ?></span>
      </div>
    </div>
  </div>

  <?php if (!empty($alertas)): ?>
  <div class="section-block">
    <h2 class="section-heading">Alertas de mensualidad</h2>
    <div class="alerts-list">
      <?php foreach($alertas as $a): ?>
        <div class="alert-row">
          <span class="alert-badge">VENCIDA</span>
          <span class="alert-placa"><?= e($a['placa']) ?></span>
          <span class="alert-msg">Mensualidad vencida hace <strong><?= $a['dias'] ?> días</strong></span>
          <a href="app.php?vista=salida" class="btn btn-sm btn-ghost">Registrar salida →</a>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
  <?php endif; ?>

  <div class="section-block">
    <h2 class="section-heading">Últimos ingresos</h2>
    <div class="table-wrap">
      <table class="data-table">
        <thead>
          <tr><th>Placa</th><th>Tipo</th><th>Modalidad</th><th>Ingreso</th><th>Estado</th></tr>
        </thead>
        <tbody>
          <?php foreach($ultimos as $u): ?>
          <tr>
            <td><span class="mono"><?= e($u['placa']) ?></span></td>
            <td><?= ucfirst(e($u['tipo'])) ?></td>
            <td><span class="badge badge-<?= $u['modalidad']==='mensual'?'purple':($u['modalidad']==='días'?'blue':'default') ?>"><?= ucfirst(e($u['modalidad'])) ?></span></td>
            <td class="mono text-muted"><?= e($u['fecha_ingreso']) ?></td>
            <td>
              <?php if ($u['fecha_salida']): ?>
                <span class="status-dot status-done"></span> Completado
              <?php else: ?>
                <span class="status-dot status-active"></span> Activo
              <?php endif; ?>
            </td>
          </tr>
          <?php endforeach; ?>
          <?php if(empty($ultimos)): ?>
            <tr><td colspan="5" class="empty-row">Sin registros hoy.</td></tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>

<!-- ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━ INGRESO ━━━━━━━━━━━━━━━━━━━━━━━ -->
<?php elseif ($vista === 'ingreso'): ?>

  <div class="form-container">
    <div class="form-card">
      <div class="form-card-header">
        <h2>Nuevo ingreso</h2>
        <p>Completa los datos del vehículo que entra al parqueadero.</p>
      </div>

      <form method="POST" action="app.php?vista=ingreso" class="app-form" novalidate>
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">

        <div class="field-group">
          <label for="placa">Número de placa</label>
          <div class="input-wrap">
            <svg class="input-icon" width="16" height="16" viewBox="0 0 16 16" fill="none"><rect x="1" y="4" width="14" height="8" rx="2" stroke="currentColor" stroke-width="1.5"/><path d="M4 8h8" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/></svg>
            <input type="text" id="placa" name="placa" placeholder="Ej: ABC123" maxlength="10"
                   style="text-transform:uppercase" required
                   value="<?= e($_POST['placa'] ?? '') ?>">
          </div>
          <span class="field-hint">Solo letras y números, sin espacios.</span>
        </div>

        <div class="fields-row">
          <div class="field-group">
            <label for="tipo">Tipo de vehículo</label>
            <div class="select-wrap">
              <select id="tipo" name="tipo" required>
                <option value="">Seleccionar...</option>
                <option value="carro"  <?= ($_POST['tipo']??'')==='carro'?'selected':'' ?>>🚗 Carro</option>
                <option value="moto"   <?= ($_POST['tipo']??'')==='moto' ?'selected':'' ?>>🏍 Moto</option>
              </select>
            </div>
          </div>
          <div class="field-group">
            <label for="modalidad">Modalidad de pago</label>
            <div class="select-wrap">
              <select id="modalidad" name="modalidad" required>
                <option value="">Seleccionar...</option>
                <option value="horas"  <?= ($_POST['modalidad']??'')==='horas' ?'selected':'' ?>>Por horas</option>
                <option value="días"   <?= ($_POST['modalidad']??'')==='días'  ?'selected':'' ?>>Por días</option>
                <option value="mensual"<?= ($_POST['modalidad']??'')==='mensual'?'selected':'' ?>>Mensual</option>
              </select>
            </div>
          </div>
        </div>

        <div class="tariff-info" id="tariff-info" style="display:none">
          <span class="tariff-label">Tarifa estimada</span>
          <span class="tariff-value" id="tariff-value">—</span>
        </div>

        <button type="submit" class="btn btn-primary btn-full">
          <svg width="16" height="16" viewBox="0 0 16 16" fill="none"><path d="M8 3v10M3 8h10" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
          Registrar ingreso
        </button>
      </form>
    </div>

    <div class="info-panel">
      <h3>Tarifas vigentes</h3>
      <div class="tariff-table">
        <div class="tariff-row"><span>Carro / hora</span><span class="mono">$<?= number_format(TARIFA_HORA_CARRO,0,',','.') ?></span></div>
        <div class="tariff-row"><span>Moto / hora</span><span class="mono">$<?= number_format(TARIFA_HORA_MOTO,0,',','.') ?></span></div>
        <div class="tariff-row"><span>Carro / día</span><span class="mono">$<?= number_format(TARIFA_DIA_CARRO,0,',','.') ?></span></div>
        <div class="tariff-row"><span>Moto / día</span><span class="mono">$<?= number_format(TARIFA_DIA_MOTO,0,',','.') ?></span></div>
        <div class="tariff-row"><span>Carro / mes</span><span class="mono">$<?= number_format(TARIFA_MES_CARRO,0,',','.') ?></span></div>
        <div class="tariff-row"><span>Moto / mes</span><span class="mono">$<?= number_format(TARIFA_MES_MOTO,0,',','.') ?></span></div>
      </div>
    </div>
  </div>

<!-- ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━ SALIDA ━━━━━━━━━━━━━━━━━━━━━━━ -->
<?php elseif ($vista === 'salida'): ?>

  <div class="form-container">
    <div class="form-card">
      <div class="form-card-header">
        <h2>Registrar salida</h2>
        <p>Ingresa la placa del vehículo para calcular y registrar el cobro.</p>
      </div>

      <form method="POST" action="app.php?vista=salida" class="app-form" novalidate>
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">

        <div class="field-group">
          <label for="placa_salida">Número de placa</label>
          <div class="input-wrap">
            <svg class="input-icon" width="16" height="16" viewBox="0 0 16 16" fill="none"><rect x="1" y="4" width="14" height="8" rx="2" stroke="currentColor" stroke-width="1.5"/><path d="M4 8h8" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/></svg>
            <input type="text" id="placa_salida" name="placa" placeholder="Ej: ABC123" maxlength="10"
                   style="text-transform:uppercase" required
                   value="<?= e($_POST['placa'] ?? '') ?>">
          </div>
        </div>

        <button type="submit" class="btn btn-primary btn-full">
          <svg width="16" height="16" viewBox="0 0 16 16" fill="none"><path d="M10 3l5 5-5 5M15 8H4M1 8h1" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>
          Calcular y registrar salida
        </button>
      </form>

      <?php if (!empty($msg['monto'])): ?>
      <div class="receipt">
        <div class="receipt-header">Comprobante de pago</div>
        <div class="receipt-row"><span>Placa</span><span class="mono"><?= e($msg['placa']) ?></span></div>
        <div class="receipt-row"><span>Modalidad</span><span><?= ucfirst(e($msg['modalidad'])) ?></span></div>
        <div class="receipt-row receipt-total"><span>Total cobrado</span><span class="mono">$<?= number_format($msg['monto'],0,',','.') ?></span></div>
      </div>
      <?php endif; ?>
    </div>

    <div class="info-panel">
      <h3>Vehículos activos</h3>
      <?php
        $activos_list = $conn->query("SELECT placa, tipo, modalidad, fecha_ingreso FROM vehiculos WHERE fecha_salida IS NULL ORDER BY fecha_ingreso DESC LIMIT 10");
        $rows = $activos_list->fetch_all(MYSQLI_ASSOC);
      ?>
      <?php if($rows): ?>
        <div class="active-list">
          <?php foreach($rows as $r): ?>
            <div class="active-item" onclick="document.getElementById('placa_salida').value='<?= e($r['placa']) ?>'">
              <span class="mono active-placa"><?= e($r['placa']) ?></span>
              <span class="text-muted"><?= ucfirst(e($r['tipo'])) ?></span>
            </div>
          <?php endforeach; ?>
        </div>
        <p class="hint-click">Haz clic en una placa para autocompletar.</p>
      <?php else: ?>
        <p class="text-muted">No hay vehículos activos.</p>
      <?php endif; ?>
    </div>
  </div>

<!-- ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━ HISTORIAL ━━━━━━━━━━━━━━━━━━━━━━ -->
<?php elseif ($vista === 'historial'): ?>

  <div class="filter-bar">
    <form method="GET" action="app.php" class="filter-form">
      <input type="hidden" name="vista" value="historial">
      <div class="input-wrap filter-input">
        <svg class="input-icon" width="16" height="16" viewBox="0 0 16 16" fill="none"><circle cx="7" cy="7" r="5" stroke="currentColor" stroke-width="1.5"/><path d="M11 11l3 3" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/></svg>
        <input type="text" name="placa" placeholder="Buscar placa..." value="<?= e($filtro_placa) ?>">
      </div>
      <input type="date" name="fecha" class="date-input" value="<?= e($filtro_fecha) ?>">
      <button type="submit" class="btn btn-primary">Filtrar</button>
      <?php if($filtro_placa||$filtro_fecha): ?>
        <a href="app.php?vista=historial" class="btn btn-ghost">Limpiar</a>
      <?php endif; ?>
    </form>
  </div>

  <div class="table-wrap">
    <table class="data-table">
      <thead>
        <tr><th>Placa</th><th>Tipo</th><th>Modalidad</th><th>Ingreso</th><th>Salida</th><th>Monto</th><th>Estado</th></tr>
      </thead>
      <tbody>
        <?php foreach($historial as $h): ?>
        <tr>
          <td><span class="mono"><?= e($h['placa']) ?></span></td>
          <td><?= ucfirst(e($h['tipo'])) ?></td>
          <td><span class="badge badge-<?= $h['modalidad']==='mensual'?'purple':($h['modalidad']==='días'?'blue':'default') ?>"><?= ucfirst(e($h['modalidad'])) ?></span></td>
          <td class="mono text-muted"><?= e($h['fecha_ingreso']) ?></td>
          <td class="mono text-muted"><?= $h['fecha_salida'] ? e($h['fecha_salida']) : '—' ?></td>
          <td class="mono"><?= $h['monto'] !== null ? '$'.number_format($h['monto'],0,',','.') : '—' ?></td>
          <td>
            <?php if($h['fecha_salida']): ?>
              <span class="status-dot status-done"></span> Completado
            <?php else: ?>
              <span class="status-dot status-active"></span> Activo
            <?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
        <?php if(empty($historial)): ?>
          <tr><td colspan="7" class="empty-row">No se encontraron registros.</td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>

<?php endif; ?>

  </div><!-- /view-content -->
</main>

<script>
// Mostrador de tarifas en ingreso
const tarifas = {
  carro: { horas: <?= TARIFA_HORA_CARRO ?>, días: <?= TARIFA_DIA_CARRO ?>, mensual: <?= TARIFA_MES_CARRO ?> },
  moto:  { horas: <?= TARIFA_HORA_MOTO  ?>, días: <?= TARIFA_DIA_MOTO  ?>, mensual: <?= TARIFA_MES_MOTO  ?> }
};
const unidades = { horas: '/hora', días: '/día', mensual: '/mes' };

function updateTariff() {
  const tipo = document.getElementById('tipo')?.value;
  const mod  = document.getElementById('modalidad')?.value;
  const info = document.getElementById('tariff-info');
  const val  = document.getElementById('tariff-value');
  if (!info) return;
  if (tipo && mod && tarifas[tipo]?.[mod]) {
    const n = tarifas[tipo][mod].toLocaleString('es-CO');
    val.textContent = '$' + n + ' ' + unidades[mod];
    info.style.display = 'flex';
  } else {
    info.style.display = 'none';
  }
}
document.getElementById('tipo')?.addEventListener('change', updateTariff);
document.getElementById('modalidad')?.addEventListener('change', updateTariff);

// Placa a mayúsculas en tiempo real
document.querySelectorAll('input[name="placa"]').forEach(i => {
  i.addEventListener('input', () => i.value = i.value.toUpperCase());
});
</script>
</body>
</html>