# SmartCoffee UDC — Script de Arranque Integral (Procesos P1, P2, P3, P4 y P5 Móvil/Web)
$Root = Split-Path -Parent $MyInvocation.MyCommand.Path
Write-Host "=== Iniciando SmartCoffee UDC (Sede Piedra de Bolivar) ===" -ForegroundColor Yellow

# P4: MariaDB (XAMPP)
if (-not (Get-Process mysqld -ErrorAction SilentlyContinue)) {
    Write-Host "[P4] Iniciando MariaDB (puerto 3306)..." -ForegroundColor Cyan
    Start-Process -FilePath "C:\xampp\mysql\bin\mysqld.exe" -ArgumentList '--defaults-file="C:\xampp\mysql\bin\my.ini"' -WindowStyle Hidden
    Start-Sleep -Seconds 3
} else {
    Write-Host "[P4] MariaDB ya se encuentra en ejecucion." -ForegroundColor Green
}

# P2: Servidor WebSocket (WSS / IC-02)
Write-Host "[P2] Iniciando WebSocketServer (puerto 8080)..." -ForegroundColor Cyan
Start-Process -FilePath "node" -ArgumentList "server.js" -WorkingDirectory "$Root\smartcoffee-backend\websocket" -WindowStyle Minimized

# P1: Backend API RESTful + Panel Web Responsivo Blade (Laravel)
Write-Host "[P1] Iniciando Backend Laravel + Panel Web Blade (puerto 8000)..." -ForegroundColor Cyan
Start-Process -FilePath "php" -ArgumentList "artisan serve --host=0.0.0.0 --port=8000" -WorkingDirectory "$Root\smartcoffee-backend" -WindowStyle Minimized

# P3: MotorTareasProgramadas (Cron 10m retencion + archivado 6m)
Write-Host "[P3] Iniciando MotorTareasProgramadas..." -ForegroundColor Cyan
Start-Process -FilePath "php" -ArgumentList "artisan smartcoffee:tareas --daemon" -WorkingDirectory "$Root\smartcoffee-backend" -WindowStyle Minimized

# P5: App Movil React Native / Expo (Android Expo Go + Web Movil puerto 8081)
Write-Host "[P5] Iniciando App Movil React Native / Expo (puerto 8081)..." -ForegroundColor Cyan
Start-Process -FilePath "cmd.exe" -ArgumentList "/c set BROWSER=none && npx expo start --port 8081" -WorkingDirectory "$Root\smartcoffee-mobile" -WindowStyle Normal

Start-Sleep -Seconds 3
Write-Host ""
Write-Host "=== SmartCoffee UDC Desplegado ===" -ForegroundColor Green
Write-Host "  Panel Web (Admin / Cocina / Despacho / Cliente) : http://localhost:8000"
Write-Host "  App Movil (Expo Web / Android Expo Go LAN)      : http://localhost:8081"
Write-Host "  Servidor WebSocket (Tiempo Real IC-02)          : ws://localhost:8080"
Write-Host "  API RESTful Salud                               : http://localhost:8000/api/salud"
