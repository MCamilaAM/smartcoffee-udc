<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Migración 03: Repositorio Histórico de Solo Lectura (smartcoffee_historico)
 * para eliminación lógica y archivado > 6 meses (RNF-08).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::connection('historico')->hasTable('registro_auditoria_historico')) {
            Schema::connection('historico')->create('registro_auditoria_historico', function (Blueprint $table) {
                $table->unsignedBigInteger('id_evento')->primary();
                $table->unsignedInteger('id_persona');
                $table->string('tipo_evento', 60)->index();
                $table->dateTime('fecha_hora')->index();
                $table->text('detalle');
                $table->dateTime('fecha_archivado');
                $table->engine = 'InnoDB';
            });
        }
    }

    public function down(): void
    {
        Schema::connection('historico')->dropIfExists('registro_auditoria_historico');
    }
};
