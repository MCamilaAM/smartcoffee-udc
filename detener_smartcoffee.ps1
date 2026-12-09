# SmartCoffee UDC — Detener servicios locales
Write-Host "Deteniendo procesos de SmartCoffee UDC..." -ForegroundColor Yellow

Get-CimInstance Win32_Process | Where-Object {
    ($_.Name -eq 'php.exe' -and ($_.CommandLine -like '*artisan serve*' -or $_.CommandLine -like '*smartcoffee:tareas*')) -or
    ($_.Name -eq 'node.exe' -and ($_.CommandLine -like '*websocket*server.js*' -or $_.CommandLine -like '*expo*start*'))
} | ForEach-Object {
    Write-Host "Deteniendo PID $($_.ProcessId): $($_.Name)"
    Stop-Process -Id $_.ProcessId -Force -ErrorAction SilentlyContinue
}

Write-Host "Servicios de aplicacion detenidos (MariaDB permanece activo si otros proyectos lo usan)." -ForegroundColor Green
