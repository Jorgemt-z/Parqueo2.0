<?php
// ─── Tarifas y reglas de cobro ──────────────────────────────────────────────
// Aquí vive toda la lógica de negocio del cobro, separada de la base de datos
// y de las vistas. Así se puede probar de forma aislada (ver tests/).

// Valores en pesos colombianos (COP)
const TARIFA_HORA_CARRO = 3000;
const TARIFA_HORA_MOTO  = 1500;
const TARIFA_DIA_CARRO  = 20000;
const TARIFA_DIA_MOTO   = 10000;
const TARIFA_MES_CARRO  = 180000;
const TARIFA_MES_MOTO   = 90000;

// Duración de una mensualidad, en días
const DIAS_MENSUALIDAD = 30;

/**
 * Valor de la mensualidad según el tipo de vehículo.
 */
function tarifa_mensual(string $tipo): int
{
    return $tipo === 'carro' ? TARIFA_MES_CARRO : TARIFA_MES_MOTO;
}

/**
 * Horas a cobrar: toda fracción de hora se cobra como hora completa
 * y siempre se cobra mínimo 1 hora.
 */
function horas_a_cobrar(DateTimeInterface $ingreso, DateTimeInterface $salida): int
{
    $segundos = max(0, $salida->getTimestamp() - $ingreso->getTimestamp());
    return max(1, (int) ceil($segundos / 3600));
}

/**
 * Días a cobrar: toda fracción de día se cobra como día completo
 * y siempre se cobra mínimo 1 día.
 */
function dias_a_cobrar(DateTimeInterface $ingreso, DateTimeInterface $salida): int
{
    $segundos = max(0, $salida->getTimestamp() - $ingreso->getTimestamp());
    return max(1, (int) ceil($segundos / 86400));
}

/**
 * Valor a cobrar al registrar la salida de un vehículo.
 * Los mensualistas no pagan a la salida: su mensualidad se cobra al ingresar.
 */
function calcular_cobro(string $tipo, string $modalidad, DateTimeInterface $ingreso, DateTimeInterface $salida): int
{
    $esCarro = $tipo === 'carro';

    return match ($modalidad) {
        'horas'   => horas_a_cobrar($ingreso, $salida) * ($esCarro ? TARIFA_HORA_CARRO : TARIFA_HORA_MOTO),
        'días'    => dias_a_cobrar($ingreso, $salida) * ($esCarro ? TARIFA_DIA_CARRO : TARIFA_DIA_MOTO),
        'mensual' => 0,
        default   => throw new InvalidArgumentException("Modalidad no válida: {$modalidad}"),
    };
}

/**
 * Días que le quedan a un contrato mensual. Un valor de 0 o menos
 * significa que el contrato ya venció.
 */
function dias_restantes_contrato(DateTimeInterface $inicio, DateTimeInterface $hoy): int
{
    $transcurridos = (int) floor(($hoy->getTimestamp() - $inicio->getTimestamp()) / 86400);
    return DIAS_MENSUALIDAD - $transcurridos;
}
