#!/usr/bin/env bash
# Prueba de punta a punta: inicia sesión y recorre el flujo de entrada,
# salida y mensualidad contra un servidor real con MySQL.
# Uso: BASE_URL=http://127.0.0.1:8000 bash tests/smoke.sh
set -eu

BASE="${BASE_URL:-http://127.0.0.1:8000}"
JAR="$(mktemp)"
trap 'rm -f "$JAR"' EXIT

pasos=0
ok()    { pasos=$((pasos + 1)); echo "  ✔ $1"; }
falla() { echo "  ✘ $1"; exit 1; }
token() { grep -o 'name="csrf_token" value="[^"]*"' | head -1 | sed 's/.*value="//; s/"$//'; }
get()   { curl -s -b "$JAR" -c "$JAR" "$BASE/$1"; }
post()  { curl -s -b "$JAR" -c "$JAR" --data-urlencode "csrf_token=$TOKEN" "${@:2}" "$BASE/$1"; }

# 1. Login con contraseña incorrecta
TOKEN="$(get login.php | token)"
post login.php --data-urlencode "usuario=admin" --data-urlencode "clave=mala" | grep -q "incorrectos" \
  && ok "Rechaza una contraseña incorrecta" || falla "No rechazó la contraseña incorrecta"

# 2. Login correcto con las credenciales de prueba del README
destino="$(curl -s -b "$JAR" -c "$JAR" -o /dev/null -w '%{redirect_url}' \
  --data-urlencode "csrf_token=$TOKEN" --data-urlencode "usuario=admin" --data-urlencode "clave=1234" "$BASE/login.php")"
[[ "$destino" == *app.php* ]] && ok "Inicia sesión como admin / 1234" || falla "No pudo iniciar sesión (destino: $destino)"

# 3. Dashboard con la alerta de mensualidad vencida de los datos de prueba
dash="$(get 'app.php?vista=dashboard')"
TOKEN="$(echo "$dash" | token)"
echo "$dash" | grep -q "JKL456" && ok "El dashboard muestra la mensualidad vencida" || falla "No aparece la alerta de JKL456"

# 4. Entrada y salida por horas
post 'app.php?vista=ingreso' --data-urlencode "placa=tst123" --data-urlencode "tipo=carro" --data-urlencode "modalidad=horas" \
  | grep -q "TST123 registrado" && ok "Registra la entrada por horas (y pasa la placa a mayúsculas)" || falla "No registró la entrada"
post 'app.php?vista=ingreso' --data-urlencode "placa=TST123" --data-urlencode "tipo=carro" --data-urlencode "modalidad=horas" \
  | grep -q "ya está dentro" && ok "Impide registrar dos veces el mismo vehículo" || falla "Permitió una entrada duplicada"
post 'app.php?vista=salida' --data-urlencode "placa=TST123" \
  | grep -qF 'Total a pagar: $3.000' && ok "Cobra 1 hora mínima al salir" || falla "El cobro por horas no coincide"

# 5. Mensualidad: cobra al entrar, no cobra al salir, reingresa sin cobro
post 'app.php?vista=ingreso' --data-urlencode "placa=MEN001" --data-urlencode "tipo=moto" --data-urlencode "modalidad=mensual" \
  | grep -qF 'Se cobró $90.000' && ok "Cobra la mensualidad de moto al ingresar" || falla "No cobró la mensualidad"
post 'app.php?vista=salida' --data-urlencode "placa=MEN001" \
  | grep -q "sin cobro adicional" && ok "El mensualista sale sin pagar" || falla "Cobró al mensualista en la salida"
post 'app.php?vista=ingreso' --data-urlencode "placa=MEN001" --data-urlencode "tipo=moto" --data-urlencode "modalidad=mensual" \
  | grep -q "Contrato vigente" && ok "Reconoce el contrato vigente al reingresar" || falla "No reconoció el contrato vigente"

# 6. Formularios sin token CSRF válido
TOKEN="token-falso"
post 'app.php?vista=ingreso' --data-urlencode "placa=CSRF01" --data-urlencode "tipo=carro" --data-urlencode "modalidad=horas" \
  | grep -q "Token inválido" && ok "Rechaza formularios sin token CSRF válido" || falla "Aceptó un token CSRF falso"

# 7. Historial
get 'app.php?vista=historial&placa=MEN' | grep -q "MEN001" && ok "El historial filtra por placa" || falla "El historial no encontró MEN001"

echo
echo "$pasos pasos verificados."
