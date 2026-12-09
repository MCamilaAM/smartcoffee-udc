<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Migración 02: Tablas Operativas, Pagos, Comprobante QR, Reembolsos,
 * Operación Manual, Notificaciones y Auditoría de No Repudio (Sección 6.4).
 */
return new class extends Migration
{
    public function up(): void
    {
        // 10. Tabla reserva (RDA-01, RDA-02)
        Schema::create('reserva', function (Blueprint $table) {
            $table->increments('id_reserva');
            $table->string('codigo_unico', 40)->unique();
            $table->unsignedInteger('id_cliente');
            $table->unsignedInteger('id_plato');
            $table->unsignedInteger('id_franja');
            $table->unsignedInteger('id_despachador')->nullable();
            $table->unsignedInteger('id_cocina')->nullable();
            $table->dateTime('fecha_hora_creacion');
            $table->integer('cantidad')->default(1);
            $table->decimal('valor_total', 10, 2);
            $table->enum('estado', ['PENDIENTE_PAGO', 'CONFIRMADA', 'ENTREGADA', 'CANCELADA', 'NO_RECOGIDA']);
            $table->enum('estado_preparacion', ['PENDIENTE', 'EN_PREPARACION', 'LISTO'])->nullable();
            $table->dateTime('fecha_expiracion_retencion');
            $table->dateTime('fecha_hora_entrega')->nullable();

            $table->index(['id_cliente', 'estado'], 'idx_reserva_cliente_estado');
            $table->index(['id_franja', 'estado'], 'idx_reserva_franja_estado');
            $table->index(['estado', 'fecha_expiracion_retencion'], 'idx_reserva_expiracion');

            $table->foreign('id_cliente')->references('id_persona')->on('cliente');
            $table->foreign('id_plato')->references('id_plato')->on('plato');
            $table->foreign('id_franja')->references('id_franja')->on('franja_horaria');
            $table->foreign('id_despachador')->references('id_persona')->on('personal_cafeteria');
            $table->foreign('id_cocina')->references('id_persona')->on('personal_cafeteria');
            $table->engine = 'InnoDB';
        });

        // 11. Tabla entidad_financiera (IC-03)
        Schema::create('entidad_financiera', function (Blueprint $table) {
            $table->increments('id_entidad');
            $table->string('nombre', 100);
            $table->string('endpoint_api', 255);
            $table->string('medios_locales', 150);
            $table->boolean('servicio_disponible')->default(true);
            $table->engine = 'InnoDB';
        });

        // 12. Tabla pago_transaccion (RDA-02, CUS-04)
        Schema::create('pago_transaccion', function (Blueprint $table) {
            $table->increments('id_transaccion');
            $table->unsignedInteger('id_reserva')->unique();
            $table->unsignedInteger('id_entidad');
            $table->string('referencia_unica', 64)->unique();
            $table->string('metodo_pago_local', 40);
            $table->decimal('monto', 10, 2);
            $table->enum('estado_pago', ['PENDIENTE', 'APROBADO', 'RECHAZADO']);
            $table->dateTime('fecha_intento');
            $table->dateTime('fecha_respuesta')->nullable();

            $table->foreign('id_reserva')->references('id_reserva')->on('reserva');
            $table->foreign('id_entidad')->references('id_entidad')->on('entidad_financiera');
            $table->engine = 'InnoDB';
        });
        DB::statement('ALTER TABLE pago_transaccion ADD CONSTRAINT chk_pago_monto CHECK (monto > 0)');

        // 13. Tabla comprobante_qr (indexado para RNF-02 <= 2s, CUS-05, CUS-07, CUS-08)
        Schema::create('comprobante_qr', function (Blueprint $table) {
            $table->increments('id_comprobante');
            $table->unsignedInteger('id_reserva')->unique();
            $table->string('codigo_qr_unico', 128)->unique();
            $table->string('codigo_manual', 20)->unique();
            $table->dateTime('fecha_emision');
            $table->boolean('valido')->default(true);

            $table->foreign('id_reserva')->references('id_reserva')->on('reserva');
            $table->engine = 'InnoDB';
        });

        // 14. Tabla solicitud_reembolso (esquema completo DER - RDA-05)
        Schema::create('solicitud_reembolso', function (Blueprint $table) {
            $table->increments('id_reembolso');
            $table->unsignedInteger('id_reserva')->unique();
            $table->unsignedInteger('id_transaccion')->unique();
            $table->dateTime('fecha_solicitud');
            $table->string('motivo', 255);
            $table->enum('estado_reembolso', ['REGISTRADA', 'EN_TRAMITE', 'PROCESADA', 'RECHAZADA']);

            $table->foreign('id_reserva')->references('id_reserva')->on('reserva');
            $table->foreign('id_transaccion')->references('id_transaccion')->on('pago_transaccion');
            $table->engine = 'InnoDB';
        });

        // 15. Tabla operacion_manual (esquema completo DER)
        Schema::create('operacion_manual', function (Blueprint $table) {
            $table->increments('id_operacion');
            $table->unsignedInteger('id_cajero');
            $table->unsignedInteger('id_admin_concilia')->nullable();
            $table->unsignedInteger('id_plato');
            $table->unsignedInteger('id_reserva')->nullable();
            $table->enum('tipo_operacion', ['VENTA_RACION_LIBERADA', 'VENTA_CONTINGENCIA', 'ENTREGA_CONTINGENCIA']);
            $table->dateTime('fecha_hora');
            $table->integer('cantidad');
            $table->decimal('monto_cobrado', 10, 2);
            $table->string('observacion', 255)->nullable();

            $table->foreign('id_cajero')->references('id_persona')->on('personal_cafeteria');
            $table->foreign('id_admin_concilia')->references('id_persona')->on('personal_cafeteria');
            $table->foreign('id_plato')->references('id_plato')->on('plato');
            $table->foreign('id_reserva')->references('id_reserva')->on('reserva');
            $table->engine = 'InnoDB';
        });
        DB::statement('ALTER TABLE operacion_manual ADD CONSTRAINT chk_om_cantidad CHECK (cantidad > 0)');
        DB::statement('ALTER TABLE operacion_manual ADD CONSTRAINT chk_om_monto CHECK (monto_cobrado >= 0)');

        // 16. Tabla notificacion_push (esquema completo DER)
        Schema::create('notificacion_push', function (Blueprint $table) {
            $table->increments('id_notificacion');
            $table->unsignedInteger('id_cliente');
            $table->unsignedInteger('id_reserva')->nullable();
            $table->string('titulo', 100);
            $table->string('mensaje', 255);
            $table->dateTime('fecha_envio');
            $table->boolean('entregada')->default(false);

            $table->foreign('id_cliente')->references('id_persona')->on('cliente');
            $table->foreign('id_reserva')->references('id_reserva')->on('reserva');
            $table->engine = 'InnoDB';
        });

        // 17. Tabla registro_auditoria (RNF-08: no repudio inmutable, ventana activa 6 meses)
        Schema::create('registro_auditoria', function (Blueprint $table) {
            $table->bigIncrements('id_evento');
            $table->unsignedInteger('id_persona');
            $table->string('tipo_evento', 60)->index();
            $table->dateTime('fecha_hora')->index();
            $table->text('detalle');
            $table->boolean('archivado')->default(false);

            $table->foreign('id_persona')->references('id_persona')->on('persona');
            $table->engine = 'InnoDB';
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('registro_auditoria');
        Schema::dropIfExists('notificacion_push');
        Schema::dropIfExists('operacion_manual');
        Schema::dropIfExists('solicitud_reembolso');
        Schema::dropIfExists('comprobante_qr');
        Schema::dropIfExists('pago_transaccion');
        Schema::dropIfExists('entidad_financiera');
        Schema::dropIfExists('reserva');
    }
};
