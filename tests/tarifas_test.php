<?php
// Pruebas de la lógica de cobro. No necesitan base de datos.
// Ejecutar con:  php tests/tarifas_test.php

require __DIR__ . '/../tarifas.php';

$fallas = 0;
$total  = 0;

function probar(string $nombre, $esperado, $obtenido): void {
    global $fallas, $total;
    $total++;
    if ($esperado === $obtenido) {
        echo "  ✔ {$nombre}\n";
    } else {
        $fallas++;
        echo "  ✘ {$nombre}: se esperaba " . var_export($esperado, true) . ', se obtuvo ' . var_export($obtenido, true) . "\n";
    }
}

$base = new DateTimeImmutable('2026-01-10 08:00:00');

echo "Cobro por horas\n";
probar('10 minutos se cobran como 1 hora',      TARIFA_HORA_CARRO,     calcular_cobro('carro', 'horas', $base, $base->modify('+10 minutes')));
probar('Exactamente 2 horas = 2 horas',          2 * TARIFA_HORA_CARRO, calcular_cobro('carro', 'horas', $base, $base->modify('+2 hours')));
probar('2 horas y 1 minuto = 3 horas',           3 * TARIFA_HORA_CARRO, calcular_cobro('carro', 'horas', $base, $base->modify('+2 hours +1 minute')));
probar('Moto 4 horas',                           4 * TARIFA_HORA_MOTO,  calcular_cobro('moto',  'horas', $base, $base->modify('+4 hours')));
probar('Salida en el mismo segundo = 1 hora',    TARIFA_HORA_MOTO,      calcular_cobro('moto',  'horas', $base, $base));
probar('Más de un día por horas (25 h)',         25 * TARIFA_HORA_CARRO, calcular_cobro('carro', 'horas', $base, $base->modify('+25 hours')));

echo "Cobro por días\n";
probar('3 horas se cobran como 1 día',           TARIFA_DIA_CARRO,      calcular_cobro('carro', 'días', $base, $base->modify('+3 hours')));
probar('Exactamente 2 días = 2 días',            2 * TARIFA_DIA_MOTO,   calcular_cobro('moto',  'días', $base, $base->modify('+2 days')));
probar('2 días y 18 horas = 3 días',             3 * TARIFA_DIA_CARRO,  calcular_cobro('carro', 'días', $base, $base->modify('+2 days +18 hours')));

echo "Mensualidades\n";
probar('El mensualista no paga a la salida',     0,                     calcular_cobro('carro', 'mensual', $base, $base->modify('+5 days')));
probar('Tarifa mensual carro',                   TARIFA_MES_CARRO,      tarifa_mensual('carro'));
probar('Tarifa mensual moto',                    TARIFA_MES_MOTO,       tarifa_mensual('moto'));
probar('Contrato nuevo: quedan 30 días',         30,                    dias_restantes_contrato($base, $base));
probar('Contrato de 10 días: quedan 20',         20,                    dias_restantes_contrato($base, $base->modify('+10 days +3 hours')));
probar('Contrato de 30 días: vencido (0)',       0,                     dias_restantes_contrato($base, $base->modify('+30 days')));
probar('Contrato de 32 días: vencido (-2)',      -2,                    dias_restantes_contrato($base, $base->modify('+32 days')));

echo "Validaciones\n";
try {
    calcular_cobro('carro', 'semanal', $base, $base);
    probar('Modalidad inválida lanza excepción', true, false);
} catch (InvalidArgumentException) {
    probar('Modalidad inválida lanza excepción', true, true);
}

echo "\n" . ($total - $fallas) . " de {$total} pruebas pasaron.\n";
exit($fallas > 0 ? 1 : 0);
