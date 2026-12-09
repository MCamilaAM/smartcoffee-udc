<?php

namespace App\Services\Orquestadores;

use App\Models\Reserva;
use App\Services\Contracts\IAccesoDatos;
use App\Services\Contracts\IAuditoria;
use App\Services\Contracts\IComprobanteQR;
use App\Services\Contracts\IPagosReembolsos;
use App\Services\Contracts\IServicioReservas;
use App\Services\Contracts\ITiempoRealWSS;
use Illuminate\Support\Str;

/**
 * Nivel 3A: ServicioOrquestadorReservas (CUS-03, CUS-04, CUS-05 — RF-04, RF-05, RF-06, RDA-02, RDA-04, RNF-01, RNF-08).
 */
class ServicioOrquestadorReservas implements IServicioReservas
{
    public function __construct(
        private readonly IAccesoDatos $datos,
        private readonly IPagosReembolsos $pagos,
        private readonly IComprobanteQR $comprobantesQR,
        private readonly IAuditoria $auditoria,
        private readonly ITiempoRealWSS $ws,
    ) {}

    /**
     * CUS-03: Realizar Reserva Anticipada por Franja Horaria con control transaccional ACID
     * y retención temporal de cupo (por defecto 10 minutos).
     */
    public function crearReservaPendiente(int $idCliente, int $idPlato, int $idFranja): array
    {
        // Primero liberar cualquier reserva vencida para asegurar disponibilidad real
        $this->liberarReservasExpiradas();

        $hoy = now()->toDateString();
        $horaActual = now()->format('H:i:s');

        $persona = $this->datos->personaPersonal()->buscarPorId($idCliente);
        if (!$persona || !$persona->cliente || !$persona->cliente->estado_verificacion) {
            throw new \RuntimeException('Solo clientes autenticados con correo verificado pueden realizar reservas.');
        }

        $parametros = $this->datos->menuCatalogo()->consultarParametrosSistema();
        if ($parametros && $parametros->modo_contingencia_activo) {
            throw new \RuntimeException('No es posible crear nuevas reservas: el modo de contingencia se encuentra activo.');
        }

        $menu = $this->datos->menuCatalogo()->buscarMenuPublicado($hoy);
        if (!$menu) {
            throw new \RuntimeException('No existe un menú publicado para la fecha actual.');
        }

        // CUS-03 Paso 2 / Exc 2: Validar hora de corte
        if (!$menu->estaEnHorarioReserva($horaActual)) {
            throw new \RuntimeException('El horario habilitado para reservas ya finalizó (hora de corte: ' . \App\Models\FranjaHoraria::formatearHora12($menu->hora_corte) . ').');
        }

        $minutosRetencion = $parametros?->minutos_retencion ?? 10;
        $tipoCliente = $persona->cliente->tipo_cliente;

        // CUS-03 Pasos 3-5: Unicidad diaria + Bloqueo pesimista (SELECT ... FOR UPDATE) + Inserción atómica
        $resultado = $this->datos->ejecutarEnTransaccion(function () use (
            $idCliente,
            $idPlato,
            $idFranja,
            $menu,
            $tipoCliente,
            $minutosRetencion
        ) {
            if ($this->datos->reservaTransaccion()->tieneReservaActivaEnMenu($idCliente, $menu->id_menu)) {
                throw new \RuntimeException('Ya posee una reserva activa para el día de hoy. Solo se permite una reserva diaria por usuario.');
            }

            $bloqueo = $this->datos->menuCatalogo()->reservarCupoConBloqueo(
                $menu->id_menu,
                $idPlato,
                $idFranja,
                $tipoCliente
            );

            if (!$bloqueo['ok']) {
                throw new \RuntimeException($bloqueo['motivo']);
            }

            $codigoUnico = 'RES-' . now()->format('Ymd') . '-' . strtoupper(Str::random(6));
            $expira = now()->addMinutes($minutosRetencion);

            $reserva = $this->datos->reservaTransaccion()->insertarReservaPendiente([
                'codigo_unico' => $codigoUnico,
                'id_cliente' => $idCliente,
                'id_plato' => $idPlato,
                'id_franja' => $idFranja,
                'valor_total' => $bloqueo['valor_tarifa'],
                'fecha_expiracion_retencion' => $expira,
            ]);

            return [
                'reserva' => $reserva,
                'cupo_plato_restante' => $bloqueo['cupo_plato_restante'],
                'cupo_franja_restante' => $bloqueo['cupo_franja_restante'],
            ];
        });

        /** @var Reserva $reserva */
        $reserva = $this->datos->reservaTransaccion()->obtenerReservaConDetalle($resultado['reserva']->id_reserva);

        // CUS-03 Paso 20: Notificar cambio de disponibilidad en tiempo real (IC-02)
        $this->ws->emitirActualizacionCupos(
            $menu->id_menu,
            $idPlato,
            $resultado['cupo_plato_restante'],
            $idFranja,
            $resultado['cupo_franja_restante']
        );

        $entidad = $this->datos->reservaTransaccion()->obtenerEntidadFinancieraActiva();

        return [
            'mensaje' => "Reserva creada en estado Pendiente de Pago. Su cupo está retenido por {$minutosRetencion} minutos.",
            'reserva' => $this->formatearReservaResumen($reserva),
            'minutos_retencion' => $minutosRetencion,
            'medios_pago_locales' => $entidad ? $entidad->mediosDisponibles() : ['PSE', 'Nequi / Daviplata'],
            'entidad_disponible' => $entidad !== null,
        ];
    }

    public function obtenerReservaActivaCliente(int $idCliente): ?array
    {
        $this->liberarReservasExpiradas();
        $reserva = $this->datos->reservaTransaccion()->obtenerReservaActualCliente($idCliente, now()->toDateString());
        if (!$reserva) {
            return null;
        }

        $entidad = $this->datos->reservaTransaccion()->obtenerEntidadFinancieraActiva();
        $resumen = $this->formatearReservaResumen($reserva);
        $resumen['medios_pago_locales'] = $entidad ? $entidad->mediosDisponibles() : ['PSE', 'Nequi / Daviplata'];

        if ($reserva->estado === 'CONFIRMADA' || $reserva->estado === 'ENTREGADA') {
            $resumen['comprobante'] = $reserva->comprobante
                ? $this->comprobantesQR->formatearComprobante($reserva)
                : null;
        }

        return $resumen;
    }

    public function listarHistorialCliente(int $idCliente): array
    {
        $this->liberarReservasExpiradas();
        return $this->datos->reservaTransaccion()->listarHistorialCliente($idCliente)
            ->map(fn (Reserva $r) => $this->formatearReservaResumen($r))
            ->values()
            ->all();
    }

    /**
     * CUS-04: Inicia el procesamiento de pago digital ante la Entidad Financiera.
     */
    public function ejecutarCobroDigital(int $idCliente, int $idReserva, string $medioPagoLocal): array
    {
        $this->liberarReservasExpiradas();

        $reserva = $this->datos->reservaTransaccion()->obtenerReservaConDetalle($idReserva);
        if (!$reserva || $reserva->id_cliente !== $idCliente) {
            throw new \RuntimeException('No se encontró la reserva solicitada para su cuenta.');
        }

        if ($reserva->estado !== 'PENDIENTE_PAGO') {
            throw new \RuntimeException("La reserva no se encuentra pendiente de pago (estado actual: {$reserva->estado}).");
        }

        if ($reserva->estaExpirada()) {
            $this->liberarReservasExpiradas();
            throw new \RuntimeException('El tiempo de retención de pago ha expirado y el cupo fue liberado automáticamente.');
        }

        $resultado = $this->pagos->iniciarTransaccion(
            $reserva->id_reserva,
            (float) $reserva->valor_total,
            $medioPagoLocal,
            [
                'codigo_unico' => $reserva->codigo_unico,
                'cliente' => $reserva->cliente->persona->nombre,
            ]
        );

        return [
            'mensaje' => 'Solicitud de cobro generada ante la Entidad Financiera. Autorice el pago en el medio seleccionado.',
            'id_transaccion' => $resultado['transaccion']->id_transaccion,
            'referencia_unica' => $resultado['transaccion']->referencia_unica,
            'metodo_pago_local' => $resultado['transaccion']->metodo_pago_local,
            'monto' => (float) $resultado['transaccion']->monto,
            'estado_pago' => $resultado['transaccion']->estado_pago,
            'entidad_financiera' => $resultado['entidad']->nombre,
            'url_autorizacion' => $resultado['pasarela']['url_autorizacion'],
            'firma_aprobacion' => $resultado['pasarela']['firma_aprobacion'],
            'firma_rechazo' => $resultado['pasarela']['firma_rechazo'],
            'fecha_expiracion_retencion' => $reserva->fecha_expiracion_retencion->toIso8601String(),
        ];
    }

    /**
     * Datos para desplegar la interfaz de autorización de la Pasarela Financiera (CUS-04 Paso 4).
     */
    public function obtenerDetallePasarela(string $referenciaUnica): array
    {
        $this->liberarReservasExpiradas();
        $pago = $this->datos->reservaTransaccion()->buscarPagoPorReferencia($referenciaUnica);
        if (!$pago || !$pago->reserva) {
            throw new \RuntimeException('Referencia de pago no encontrada.');
        }

        $reserva = $pago->reserva;

        return [
            'referencia_unica' => $pago->referencia_unica,
            'estado_pago' => $pago->estado_pago,
            'metodo_pago_local' => $pago->metodo_pago_local,
            'monto' => (float) $pago->monto,
            'entidad_financiera' => $pago->entidadFinanciera?->nombre,
            'codigo_reserva' => $reserva->codigo_unico,
            'estado_reserva' => $reserva->estado,
            'plato' => $reserva->plato->nombre,
            'franja' => $reserva->franja->etiqueta(),
            'cliente' => $reserva->cliente->persona->nombre,
            'expirada' => $reserva->estaExpirada() || $reserva->estado !== 'PENDIENTE_PAGO',
            'fecha_expiracion_retencion' => $reserva->fecha_expiracion_retencion->toIso8601String(),
            'firma_aprobacion' => $this->pagos->generarFirmaWebhook($pago->referencia_unica, 'APROBADO'),
            'firma_rechazo' => $this->pagos->generarFirmaWebhook($pago->referencia_unica, 'RECHAZADO'),
        ];
    }

    /**
     * CUS-04 (Pasos 5-8 y Flujo Alt 4a): Recepción asíncrona del webhook de la Entidad Financiera.
     * Si APROBADO -> confirma reserva, registra auditoría (RNF-08), incluye CUS-05 (QR) y difunde WSS.
     * Si RECHAZADO o expirado -> libera cupo automáticamente y difunde WSS.
     */
    public function procesarWebhookPago(string $referenciaUnica, string $estadoPago, string $firma): array
    {
        $estado = strtoupper(trim($estadoPago));
        if (!in_array($estado, ['APROBADO', 'RECHAZADO'], true)) {
            throw new \InvalidArgumentException('Estado de webhook inválido. Debe ser APROBADO o RECHAZADO.');
        }

        if (!$this->pagos->verificarWebhook($referenciaUnica, $estado, $firma)) {
            throw new \RuntimeException('Firma de webhook inválida. Operación rechazada por seguridad (IC-03).');
        }

        $eventosPostCommit = [];

        $respuesta = $this->datos->ejecutarEnTransaccion(function () use ($referenciaUnica, $estado, &$eventosPostCommit) {
            $pago = $this->datos->reservaTransaccion()->buscarPagoPorReferencia($referenciaUnica);
            if (!$pago || !$pago->reserva) {
                throw new \RuntimeException('Referencia de transacción no encontrada.');
            }

            $reserva = Reserva::with(['plato', 'franja', 'cliente.persona'])
                ->lockForUpdate()
                ->findOrFail($pago->id_reserva);

            // Idempotencia (RDA-02): evitar reprocesar transacciones ya resueltas
            if ($pago->estado_pago !== 'PENDIENTE') {
                return [
                    'idempotente' => true,
                    'estado_pago' => $pago->estado_pago,
                    'estado_reserva' => $reserva->estado,
                    'id_reserva' => $reserva->id_reserva,
                ];
            }

            // Verificar si expiró el tiempo de retención antes de aprobar
            $expirada = $reserva->estado !== 'PENDIENTE_PAGO' || $reserva->estaExpirada();

            if ($estado === 'APROBADO' && !$expirada) {
                $esEspecial = $reserva->plato->esEspecial();
                $this->datos->reservaTransaccion()->actualizarEstadoPagoYReservaConfirmada($pago, $reserva, $esEspecial);

                // RNF-08: Registro inmutable de no repudio
                $this->auditoria->guardarEvento('PAGO_APROBADO', $reserva->id_cliente, [
                    'id_reserva' => $reserva->id_reserva,
                    'codigo_unico' => $reserva->codigo_unico,
                    'referencia_unica' => $pago->referencia_unica,
                    'metodo_pago_local' => $pago->metodo_pago_local,
                    'monto' => (float) $pago->monto,
                ]);

                // «include» CUS-05: Generar Comprobante Electrónico y Código QR
                $comprobante = $this->comprobantesQR->generarComprobanteDeReserva($reserva->id_reserva);

                $eventosPostCommit['confirmada'] = [
                    'id_cliente' => $reserva->id_cliente,
                    'comprobante' => $comprobante,
                    'orden' => [
                        'id_reserva' => $reserva->id_reserva,
                        'codigo_unico' => $reserva->codigo_unico,
                        'codigo_manual' => $comprobante['codigo_manual'],
                        'cliente_nombre' => $reserva->cliente->persona->nombre,
                        'id_plato' => $reserva->id_plato,
                        'plato_nombre' => $reserva->plato->nombre,
                        'categoria' => $reserva->plato->categoria,
                        'id_franja' => $reserva->id_franja,
                        'franja_etiqueta' => $reserva->franja->etiqueta(),
                        'estado_preparacion' => $reserva->estado_preparacion,
                        'fecha_hora_creacion' => $reserva->fecha_hora_creacion?->format('Y-m-d H:i:s'),
                    ],
                ];

                return [
                    'idempotente' => false,
                    'estado_pago' => 'APROBADO',
                    'estado_reserva' => 'CONFIRMADA',
                    'id_reserva' => $reserva->id_reserva,
                    'comprobante' => $comprobante,
                ];
            }

            // Pago RECHAZADO o expirado -> liberar cupo automáticamente (CUS-04 Excepción 5)
            $this->datos->reservaTransaccion()->actualizarEstadoPagoYReservaRechazada($pago, $reserva);

            $cupos = $this->datos->menuCatalogo()->liberarCupoConBloqueo(
                $reserva->franja->id_menu,
                $reserva->id_plato,
                $reserva->id_franja
            );

            $motivo = $expirada
                ? 'Tiempo de retención de pago vencido (10 minutos sin confirmación).'
                : 'Pago rechazado por la Entidad Financiera.';

            $this->auditoria->guardarEvento('PAGO_RECHAZADO', $reserva->id_cliente, [
                'id_reserva' => $reserva->id_reserva,
                'referencia_unica' => $pago->referencia_unica,
                'motivo' => $motivo,
            ]);

            $eventosPostCommit['rechazada'] = [
                'id_cliente' => $reserva->id_cliente,
                'id_reserva' => $reserva->id_reserva,
                'id_menu' => $reserva->franja->id_menu,
                'id_plato' => $reserva->id_plato,
                'id_franja' => $reserva->id_franja,
                'cupo_plato' => $cupos['cupo_plato_restante'],
                'cupo_franja' => $cupos['cupo_franja_restante'],
                'motivo' => $motivo,
            ];

            return [
                'idempotente' => false,
                'estado_pago' => 'RECHAZADO',
                'estado_reserva' => 'CANCELADA',
                'id_reserva' => $reserva->id_reserva,
                'motivo' => $motivo,
            ];
        });

        // Difusión WebSocket (IC-02) fuera de la transacción SQL
        if (isset($eventosPostCommit['confirmada'])) {
            $ev = $eventosPostCommit['confirmada'];
            $this->ws->emitirNuevaReservaConfirmada($ev['orden']);
            $this->ws->emitirResultadoPagoCliente($ev['id_cliente'], [
                'estado_pago' => 'APROBADO',
                'estado_reserva' => 'CONFIRMADA',
                'comprobante' => $ev['comprobante'],
            ]);
        } elseif (isset($eventosPostCommit['rechazada'])) {
            $ev = $eventosPostCommit['rechazada'];
            $this->ws->emitirActualizacionCupos(
                $ev['id_menu'],
                $ev['id_plato'],
                $ev['cupo_plato'],
                $ev['id_franja'],
                $ev['cupo_franja']
            );
            $this->ws->emitirResultadoPagoCliente($ev['id_cliente'], [
                'estado_pago' => 'RECHAZADO',
                'estado_reserva' => 'CANCELADA',
                'motivo' => $ev['motivo'],
            ]);
        }

        return $respuesta;
    }

    /**
     * CUS-05 (Flujo Alt 5a): Consulta posterior del comprobante almacenado.
     */
    public function obtenerComprobanteReserva(int $idCliente, int $idReserva): array
    {
        $reserva = $this->datos->reservaTransaccion()->obtenerReservaConDetalle($idReserva);
        if (!$reserva || $reserva->id_cliente !== $idCliente) {
            throw new \RuntimeException('No se encontró la reserva solicitada.');
        }

        if ($reserva->comprobante) {
            return $this->comprobantesQR->formatearComprobante($reserva);
        }

        return $this->comprobantesQR->generarComprobanteDeReserva($reserva->id_reserva);
    }

    /**
     * Proceso P3 (MotorTareasProgramadas): Libera reservas PENDIENTE_PAGO cuya retención expiró (10 min).
     */
    public function liberarReservasExpiradas(): int
    {
        $expiradas = $this->datos->reservaTransaccion()->obtenerReservasPendientesExpiradas();
        $liberadas = 0;

        foreach ($expiradas as $item) {
            $notificar = null;

            $this->datos->ejecutarEnTransaccion(function () use ($item, &$liberadas, &$notificar) {
                $reserva = Reserva::with(['franja', 'pago'])->lockForUpdate()->find($item->id_reserva);
                if (!$reserva || $reserva->estado !== 'PENDIENTE_PAGO' || !$reserva->estaExpirada()) {
                    return;
                }

                $this->datos->reservaTransaccion()->actualizarEstadoPagoYReservaRechazada($reserva->pago, $reserva);

                $cupos = $this->datos->menuCatalogo()->liberarCupoConBloqueo(
                    $reserva->franja->id_menu,
                    $reserva->id_plato,
                    $reserva->id_franja
                );

                $this->auditoria->guardarEvento('EXPIRACION_RETENCION', $reserva->id_cliente, [
                    'id_reserva' => $reserva->id_reserva,
                    'codigo_unico' => $reserva->codigo_unico,
                    'motivo' => 'Cupo liberado automáticamente tras vencer el tiempo de retención de pago.',
                ]);

                $liberadas++;
                $notificar = [
                    'id_cliente' => $reserva->id_cliente,
                    'id_menu' => $reserva->franja->id_menu,
                    'id_plato' => $reserva->id_plato,
                    'id_franja' => $reserva->id_franja,
                    'cupo_plato' => $cupos['cupo_plato_restante'],
                    'cupo_franja' => $cupos['cupo_franja_restante'],
                ];
            });

            if ($notificar) {
                $this->ws->emitirActualizacionCupos(
                    $notificar['id_menu'],
                    $notificar['id_plato'],
                    $notificar['cupo_plato'],
                    $notificar['id_franja'],
                    $notificar['cupo_franja']
                );
                $this->ws->emitirResultadoPagoCliente($notificar['id_cliente'], [
                    'estado_pago' => 'RECHAZADO',
                    'estado_reserva' => 'CANCELADA',
                    'motivo' => 'El tiempo de retención de 10 minutos venció sin completar el pago. Su cupo fue liberado.',
                ]);
            }
        }

        return $liberadas;
    }

    private function formatearReservaResumen(Reserva $reserva): array
    {
        $segundosRestantes = 0;
        if ($reserva->estado === 'PENDIENTE_PAGO' && $reserva->fecha_expiracion_retencion) {
            $segundosRestantes = max(0, now()->diffInSeconds($reserva->fecha_expiracion_retencion, false));
        }

        return [
            'id_reserva' => $reserva->id_reserva,
            'codigo_unico' => $reserva->codigo_unico,
            'estado' => $reserva->estado,
            'estado_preparacion' => $reserva->estado_preparacion,
            'cantidad' => $reserva->cantidad,
            'valor_total' => (float) $reserva->valor_total,
            'fecha_hora_creacion' => $reserva->fecha_hora_creacion?->format('Y-m-d H:i:s'),
            'fecha_expiracion_retencion' => $reserva->fecha_expiracion_retencion?->toIso8601String(),
            'segundos_restantes' => (int) $segundosRestantes,
            'fecha_hora_entrega' => $reserva->fecha_hora_entrega?->format('Y-m-d H:i:s'),
            'plato' => [
                'id_plato' => $reserva->plato->id_plato,
                'nombre' => $reserva->plato->nombre,
                'categoria' => $reserva->plato->categoria,
                'es_especial' => $reserva->plato->esEspecial(),
            ],
            'franja' => [
                'id_franja' => $reserva->franja->id_franja,
                'hora_inicio' => $reserva->franja->hora_inicio,
                'hora_fin' => $reserva->franja->hora_fin,
                'etiqueta' => $reserva->franja->etiqueta(),
                'fecha_menu' => $reserva->franja->menu?->fecha?->format('Y-m-d'),
            ],
            'pago' => $reserva->pago ? [
                'id_transaccion' => $reserva->pago->id_transaccion,
                'referencia_unica' => $reserva->pago->referencia_unica,
                'metodo_pago_local' => $reserva->pago->metodo_pago_local,
                'estado_pago' => $reserva->pago->estado_pago,
                'fecha_respuesta' => $reserva->pago->fecha_respuesta?->format('Y-m-d H:i:s'),
            ] : null,
            'codigo_manual' => $reserva->comprobante?->codigo_manual,
        ];
    }
}
