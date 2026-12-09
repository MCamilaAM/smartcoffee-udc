<?php

namespace App\Services\Orquestadores;

use App\Models\Reserva;
use App\Services\Contracts\IAccesoDatos;
use App\Services\Contracts\IAuditoria;
use App\Services\Contracts\IComprobanteQR;
use App\Services\Contracts\IServicioEntrega;
use App\Services\Contracts\ITiempoRealWSS;

/**
 * Nivel 3A: ServicioOperacionEntrega (CUS-07, CUS-08, CUS-10 — RF-07, RF-08, RNF-02, RNF-04, RNF-08, RDA-01).
 */
class ServicioOperacionEntrega implements IServicioEntrega
{
    public function __construct(
        private readonly IAccesoDatos $datos,
        private readonly IComprobanteQR $comprobantesQR,
        private readonly IAuditoria $auditoria,
        private readonly ITiempoRealWSS $ws,
    ) {}

    /**
     * CUS-07: Validar Comprobante y Código QR en <= 2 segundos (RNF-02).
     * Verifica existencia, pago aprobado (CONFIRMADA), franja horaria vigente y no entrega previa.
     */
    public function verificarComprobanteParaEntrega(string $codigo, int $idDespachador): array
    {
        $inicio = microtime(true);
        $encontrado = $this->comprobantesQR->validarCodigo($codigo);
        $tiempoMs = round((microtime(true) - $inicio) * 1000, 2);

        if (!$encontrado) {
            return [
                'valido' => false,
                'codigo_motivo' => 'CODIGO_INEXISTENTE',
                'motivo' => 'Código inexistente o inválido: no corresponde a ninguna reserva registrada.',
                'tiempo_ms' => $tiempoMs,
            ];
        }

        /** @var \App\Models\ComprobanteQR $comprobante */
        $comprobante = $encontrado['comprobante'];
        /** @var Reserva $reserva */
        $reserva = $encontrado['reserva'];
        $datosReserva = $this->comprobantesQR->formatearComprobante($reserva);

        // Excepción 6: Reserva ya entregada previamente (mostrar fecha/hora previa e impedir reutilización)
        if ($reserva->estado === 'ENTREGADA') {
            $fechaEntrega = $reserva->fecha_hora_entrega?->format('d/m/Y H:i:s') ?? 'registrada previamente';
            return [
                'valido' => false,
                'codigo_motivo' => 'YA_ENTREGADA',
                'motivo' => "Reserva ya entregada previamente el {$fechaEntrega}. No se permite reutilizar el código QR.",
                'reserva' => $datosReserva,
                'tiempo_ms' => round((microtime(true) - $inicio) * 1000, 2),
            ];
        }

        // Excepción 4: Reserva no pagada o cancelada
        if ($reserva->estado === 'CANCELADA' || $reserva->estado === 'PENDIENTE_PAGO' || !$reserva->pago || $reserva->pago->estado_pago !== 'APROBADO') {
            return [
                'valido' => false,
                'codigo_motivo' => 'NO_PAGADA_O_CANCELADA',
                'motivo' => "Validación rechazada: la reserva no está pagada o fue cancelada (estado actual: {$reserva->estado}).",
                'reserva' => $datosReserva,
                'tiempo_ms' => round((microtime(true) - $inicio) * 1000, 2),
            ];
        }

        // Excepción 5: Reserva marcada como NO_RECOGIDA o fuera de fecha/franja horaria vigente
        if ($reserva->estado === 'NO_RECOGIDA') {
            return [
                'valido' => false,
                'codigo_motivo' => 'NO_RECOGIDA',
                'motivo' => 'Validación rechazada: la reserva venció y fue marcada como No Recogida.',
                'reserva' => $datosReserva,
                'tiempo_ms' => round((microtime(true) - $inicio) * 1000, 2),
            ];
        }

        $hoy = now()->toDateString();
        $fechaMenu = $reserva->franja->menu?->fecha?->format('Y-m-d');
        if ($fechaMenu !== $hoy) {
            return [
                'valido' => false,
                'codigo_motivo' => 'FECHA_DISTINTA',
                'motivo' => "Validación rechazada: la reserva corresponde a la fecha {$fechaMenu}, no a la jornada de hoy ({$hoy}).",
                'reserva' => $datosReserva,
                'tiempo_ms' => round((microtime(true) - $inicio) * 1000, 2),
            ];
        }

        $horaActual = now()->format('H:i:s');
        if (!$reserva->franja->estaVigente($horaActual)) {
            $etiqueta = $reserva->franja->etiqueta();
            $detalleTiempo = $reserva->franja->esAnticipada($horaActual)
                ? "llegada anticipada (su franja inicia a las " . \App\Models\FranjaHoraria::formatearHora12($reserva->franja->hora_inicio) . ")"
                : "franja horaria vencida (cerró a las " . \App\Models\FranjaHoraria::formatearHora12($reserva->franja->hora_fin) . ")";

            return [
                'valido' => false,
                'codigo_motivo' => 'FUERA_DE_FRANJA',
                'motivo' => "Reserva fuera de franja horaria vigente ({$etiqueta}): {$detalleTiempo}. Hora actual: " . \App\Models\FranjaHoraria::formatearHora12($horaActual) . ".",
                'reserva' => $datosReserva,
                'tiempo_ms' => round((microtime(true) - $inicio) * 1000, 2),
            ];
        }

        if (!$comprobante->valido) {
            return [
                'valido' => false,
                'codigo_motivo' => 'COMPROBANTE_INVALIDADO',
                'motivo' => 'El comprobante QR ya fue invalidado y no puede ser utilizado nuevamente.',
                'reserva' => $datosReserva,
                'tiempo_ms' => round((microtime(true) - $inicio) * 1000, 2),
            ];
        }

        $advertenciaCocina = null;
        if ($reserva->plato->esEspecial() && $reserva->estado_preparacion !== 'LISTO') {
            $estadoPrep = $reserva->estado_preparacion ?? 'PENDIENTE';
            $advertenciaCocina = "Pedido especial en cocina (estado actual: {$estadoPrep}). Verifique que cocina haya marcado como LISTO antes de entregar (CUS-08 Flujo 2a).";
        }

        return [
            'valido' => true,
            'codigo_motivo' => 'VALIDACION_APROBADA',
            'motivo' => 'Reserva Válida — Pagada y en Franja Horaria Vigente.',
            'advertencia_cocina' => $advertenciaCocina,
            'reserva' => $datosReserva,
            'tiempo_ms' => round((microtime(true) - $inicio) * 1000, 2),
        ];
    }

    /**
     * CUS-08: Confirmar y Registrar Entrega de Almuerzo.
     * Marca reserva como ENTREGADA, invalida QR definitivamente, registra auditoría (RNF-08) y retira de tablero WSS.
     */
    public function ejecutarEntrega(int $idReserva, int $idDespachador, ?string $observacionCambio = null): array
    {
        $infoRetiro = null;

        $reservaActualizada = $this->datos->ejecutarEnTransaccion(function () use ($idReserva, $idDespachador, $observacionCambio, &$infoRetiro) {
            $reserva = $this->datos->reservaTransaccion()->obtenerReservaConDetalle($idReserva);
            if (!$reserva) {
                throw new \RuntimeException('La reserva no existe.');
            }
            if ($reserva->estado === 'ENTREGADA') {
                throw new \RuntimeException('Esta reserva ya fue entregada previamente.');
            }
            if ($reserva->estado !== 'CONFIRMADA') {
                throw new \RuntimeException("No se puede registrar entrega para una reserva en estado {$reserva->estado}.");
            }

            $this->datos->reservaTransaccion()->marcarEntregada($idReserva, $idDespachador);
            $this->comprobantesQR->invalidar($idReserva);

            // RNF-08: Bitácora de auditoría con fecha, hora, cliente y despachador
            $this->auditoria->guardarEvento('ENTREGA_ALMUERZO', $idDespachador, [
                'id_reserva' => $reserva->id_reserva,
                'codigo_unico' => $reserva->codigo_unico,
                'id_cliente' => $reserva->id_cliente,
                'cliente' => $reserva->cliente->persona->nombre,
                'plato' => $reserva->plato->nombre,
                'categoria' => $reserva->plato->categoria,
                'franja' => $reserva->franja->etiqueta(),
                'observacion_cambio_opcion' => $observacionCambio,
            ]);

            $infoRetiro = [
                'id_reserva' => $reserva->id_reserva,
                'id_franja' => $reserva->id_franja,
                'categoria' => $reserva->plato->categoria,
            ];

            return $this->datos->reservaTransaccion()->obtenerReservaConDetalle($idReserva);
        });

        if ($infoRetiro) {
            $this->ws->retirarOrdenDeTableroPendientes(
                $infoRetiro['id_reserva'],
                $infoRetiro['id_franja'],
                $infoRetiro['categoria']
            );
        }

        return [
            'mensaje' => 'Entrega registrada exitosamente. El código QR y el código manual han sido invalidados definitivamente.',
            'reserva' => $this->comprobantesQR->formatearComprobante($reservaActualizada),
        ];
    }

    /**
     * CUS-10 (Personal de Cocina): Panel exclusivo de PEDIDOS ESPECIALES agrupados por franja y estado.
     */
    public function obtenerOrdenesCocina(?string $fecha = null): array
    {
        $fechaConsulta = $fecha ?: now()->toDateString();
        $ordenes = $this->datos->reservaTransaccion()->listarConfirmadasEspeciales($fechaConsulta);

        $agrupadasPorFranja = [];
        foreach ($ordenes as $r) {
            $idFranja = $r->id_franja;
            if (!isset($agrupadasPorFranja[$idFranja])) {
                $agrupadasPorFranja[$idFranja] = [
                    'id_franja' => $idFranja,
                    'etiqueta' => $r->franja->etiqueta(),
                    'hora_inicio' => $r->franja->hora_inicio,
                    'hora_fin' => $r->franja->hora_fin,
                    'vigente' => $r->franja->estaVigente(now()->format('H:i:s')),
                    'ordenes' => [],
                ];
            }

            $agrupadasPorFranja[$idFranja]['ordenes'][] = [
                'id_reserva' => $r->id_reserva,
                'codigo_unico' => $r->codigo_unico,
                'codigo_manual' => $r->comprobante?->codigo_manual ?? $r->codigo_unico,
                'plato_nombre' => $r->plato->nombre,
                'categoria' => $r->plato->categoria,
                'cliente_nombre' => $r->cliente->persona->nombre,
                'estado_preparacion' => $r->estado_preparacion ?? 'PENDIENTE',
                'cocinero' => $r->cocina?->persona?->nombre,
                'fecha_hora_creacion' => $r->fecha_hora_creacion?->format('H:i:s'),
            ];
        }

        return [
            'fecha' => $fechaConsulta,
            'hora_servidor' => now()->format('H:i:s'),
            'solo_pedidos_especiales' => true,
            'total_especiales_pendientes' => $ordenes->count(),
            'franjas' => array_values($agrupadasPorFranja),
        ];
    }

    /**
     * CUS-10 (Despachador): Consolidado total de TODAS las reservas confirmadas (BUFFET + PEDIDO_ESPECIAL) por franja.
     */
    public function obtenerAlistamientoPorFranja(?string $fecha = null, ?int $idFranja = null): array
    {
        $fechaConsulta = $fecha ?: now()->toDateString();
        $menu = $this->datos->menuCatalogo()->buscarMenuPublicado($fechaConsulta);
        $reservas = $this->datos->reservaTransaccion()->listarTodasConfirmadasPorFecha($fechaConsulta, $idFranja);

        $franjasResultado = [];
        if ($menu) {
            foreach ($menu->franjas as $f) {
                if ($idFranja !== null && $f->id_franja !== $idFranja) {
                    continue;
                }
                $franjasResultado[$f->id_franja] = [
                    'id_franja' => $f->id_franja,
                    'etiqueta' => $f->etiqueta(),
                    'hora_inicio' => $f->hora_inicio,
                    'hora_fin' => $f->hora_fin,
                    'vigente' => $f->estaVigente(now()->format('H:i:s')),
                    'cupo_maximo' => $f->cupo_maximo,
                    'cupo_disponible' => $f->cupo_disponible,
                    'total_confirmadas' => 0,
                    'consolidado_platos' => [],
                    'pedidos_especiales_detalle' => [],
                ];
            }
        }

        foreach ($reservas as $r) {
            $fid = $r->id_franja;
            if (!isset($franjasResultado[$fid])) {
                $franjasResultado[$fid] = [
                    'id_franja' => $fid,
                    'etiqueta' => $r->franja->etiqueta(),
                    'hora_inicio' => $r->franja->hora_inicio,
                    'hora_fin' => $r->franja->hora_fin,
                    'vigente' => $r->franja->estaVigente(now()->format('H:i:s')),
                    'cupo_maximo' => $r->franja->cupo_maximo,
                    'cupo_disponible' => $r->franja->cupo_disponible,
                    'total_confirmadas' => 0,
                    'consolidado_platos' => [],
                    'pedidos_especiales_detalle' => [],
                ];
            }

            $franjasResultado[$fid]['total_confirmadas']++;
            $pid = $r->id_plato;
            if (!isset($franjasResultado[$fid]['consolidado_platos'][$pid])) {
                $franjasResultado[$fid]['consolidado_platos'][$pid] = [
                    'id_plato' => $pid,
                    'nombre' => $r->plato->nombre,
                    'categoria' => $r->plato->categoria,
                    'confirmados' => 0,
                    'listos_cocina' => 0,
                ];
            }
            $franjasResultado[$fid]['consolidado_platos'][$pid]['confirmados']++;

            if ($r->plato->esEspecial()) {
                if ($r->estado_preparacion === 'LISTO') {
                    $franjasResultado[$fid]['consolidado_platos'][$pid]['listos_cocina']++;
                }
                $franjasResultado[$fid]['pedidos_especiales_detalle'][] = [
                    'id_reserva' => $r->id_reserva,
                    'codigo_manual' => $r->comprobante?->codigo_manual,
                    'cliente_nombre' => $r->cliente->persona->nombre,
                    'plato_nombre' => $r->plato->nombre,
                    'estado_preparacion' => $r->estado_preparacion ?? 'PENDIENTE',
                ];
            }
        }

        foreach ($franjasResultado as &$fr) {
            $fr['consolidado_platos'] = array_values($fr['consolidado_platos']);
        }

        return [
            'fecha' => $fechaConsulta,
            'hora_servidor' => now()->format('H:i:s'),
            'total_pendientes_entrega' => $reservas->count(),
            'franjas' => array_values($franjasResultado),
        ];
    }

    /**
     * CUS-10 (Pasos 6-7): Personal de Cocina actualiza estado (EN_PREPARACION / LISTO) y sincroniza WSS con Despacho.
     */
    public function actualizarEstadoPreparacion(int $idReserva, string $estadoPrep, int $idCocina): array
    {
        $nuevoEstado = strtoupper(trim($estadoPrep));
        if (!in_array($nuevoEstado, Reserva::ESTADOS_PREPARACION, true)) {
            throw new \InvalidArgumentException('Estado de preparación inválido. Valores permitidos: PENDIENTE, EN_PREPARACION, LISTO.');
        }

        $reserva = $this->datos->ejecutarEnTransaccion(function () use ($idReserva, $nuevoEstado, $idCocina) {
            $actual = $this->datos->reservaTransaccion()->obtenerReservaConDetalle($idReserva);
            if (!$actual) {
                throw new \RuntimeException('La orden no existe.');
            }
            if (!$actual->plato->esEspecial()) {
                throw new \RuntimeException('Solo los pedidos especiales tienen seguimiento de estado de preparación en cocina.');
            }
            if ($actual->estado !== 'CONFIRMADA') {
                throw new \RuntimeException("La orden ya no está pendiente de preparación (estado actual: {$actual->estado}).");
            }

            return $this->datos->reservaTransaccion()->actualizarEstadoPrep($idReserva, $nuevoEstado, $idCocina);
        });

        $this->ws->emitirEstadoPreparacion($reserva->id_reserva, $nuevoEstado, [
            'codigo_manual' => $reserva->comprobante?->codigo_manual,
            'plato_nombre' => $reserva->plato->nombre,
            'cliente_nombre' => $reserva->cliente->persona->nombre,
            'id_franja' => $reserva->id_franja,
            'franja_etiqueta' => $reserva->franja->etiqueta(),
        ]);

        return [
            'mensaje' => "Estado de la orden actualizado a {$nuevoEstado} y sincronizado en tiempo real con Despacho.",
            'id_reserva' => $reserva->id_reserva,
            'estado_preparacion' => $reserva->estado_preparacion,
        ];
    }
}
