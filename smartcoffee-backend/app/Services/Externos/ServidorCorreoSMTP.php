<?php

namespace App\Services\Externos;

use App\Services\Contracts\IServicioCorreo;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Adaptador externo aislado: ServidorCorreoSMTP (servicios_externos — IC-05, DEP-03).
 * Invocado exclusivamente por ServicioNotificaciones (Nivel 3B).
 */
class ServidorCorreoSMTP implements IServicioCorreo
{
    private string $archivoBuzon;

    public function __construct()
    {
        $this->archivoBuzon = storage_path('logs/buzon_verificacion.json');
    }

    public function enviarCorreoVerificacion(string $correo, string $nombre, string $codigo): array
    {
        // Simulación controlada de rebote para probar Excepción 5 de CUS-01
        if (str_ends_with(strtolower($correo), '.invalid') || str_ends_with(strtolower($correo), '@inexistente.test')) {
            throw new \RuntimeException('No fue posible hallar la dirección de correo o el mensaje rebotó. Por favor ingrese otro correo electrónico.');
        }

        $asunto = 'SmartCoffee UDC — Código de verificación de cuenta';
        $cuerpo = "Hola {$nombre},\n\nGracias por registrarte en SmartCoffee UDC (Cafetería Sede Piedra de Bolívar).\nTu código de verificación es: {$codigo}\nEste código expira en 30 minutos.\n\nAutorización Ley 1581 de 2012 registrada.";

        $modoSandbox = (bool) config('smartcoffee.mail_sandbox', true);

        if (!$modoSandbox && config('mail.default') === 'smtp') {
            try {
                Mail::raw($cuerpo, function ($message) use ($correo, $asunto) {
                    $message->to($correo)->subject($asunto);
                });
            } catch (\Throwable $e) {
                Log::error('[SMTP/IC-05] Fallo en servicio de correo externo: ' . $e->getMessage());
                throw new \RuntimeException('El servicio de correo electrónico externo no está disponible temporalmente (DEP-03). Intente reenviar más tarde.');
            }
        }

        // Registrar en buzón local de pruebas/auditoría técnica para demostración inmediata
        $registro = [
            'correo' => strtolower($correo),
            'nombre' => $nombre,
            'asunto' => $asunto,
            'codigo' => $codigo,
            'cuerpo' => $cuerpo,
            'fecha_envio' => now()->toIso8601String(),
            'modo' => $modoSandbox ? 'SANDBOX_LOCAL' : 'SMTP_TLS',
        ];

        $lista = $this->leerBuzon();
        array_unshift($lista, $registro);
        $lista = array_slice($lista, 0, 50);
        @file_put_contents($this->archivoBuzon, json_encode($lista, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

        Log::info('[SMTP/IC-05] Correo de verificación enviado', [
            'correo' => $correo,
            'modo' => $registro['modo'],
        ]);

        return [
            'enviado' => true,
            'modo' => $registro['modo'],
            'codigo_sandbox' => $modoSandbox ? $codigo : null,
        ];
    }

    public function listarBuzonSandbox(?string $correo = null): array
    {
        $lista = $this->leerBuzon();
        if ($correo) {
            $buscado = strtolower(trim($correo));
            $lista = array_values(array_filter($lista, fn ($item) => ($item['correo'] ?? '') === $buscado));
        }
        return $lista;
    }

    private function leerBuzon(): array
    {
        if (!file_exists($this->archivoBuzon)) {
            return [];
        }
        $raw = @file_get_contents($this->archivoBuzon);
        $decoded = json_decode($raw ?: '[]', true);
        return is_array($decoded) ? $decoded : [];
    }
}
