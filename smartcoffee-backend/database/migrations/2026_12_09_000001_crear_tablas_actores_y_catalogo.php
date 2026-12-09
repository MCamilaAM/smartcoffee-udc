<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Migración 01: Tablas de Actores (Herencia ISA Table-Per-Subclass),
 * Parámetros del Sistema y Catálogo Diario (Sección 6.4 - Diccionario de Datos).
 */
return new class extends Migration
{
    public function up(): void
    {
        // 1. Tabla persona
        Schema::create('persona', function (Blueprint $table) {
            $table->increments('id_persona');
            $table->string('nombre', 120);
            $table->string('correo', 150)->unique();
            $table->string('contrasena_hash', 255);
            $table->enum('tipo_persona', ['CLIENTE', 'PERSONAL']);
            $table->dateTime('fecha_creacion');
            $table->engine = 'InnoDB';
        });

        // 2. Tabla cliente (especialización ISA 1:1 de persona)
        Schema::create('cliente', function (Blueprint $table) {
            $table->unsignedInteger('id_persona')->primary();
            $table->enum('tipo_cliente', ['ESTUDIANTE', 'DOCENTE', 'ADMINISTRATIVO', 'VISITANTE']);
            $table->string('codigo_estudiantil', 30)->nullable()->unique();
            $table->string('cedula', 20)->nullable()->unique();
            $table->boolean('estado_verificacion')->default(false);
            $table->boolean('aceptacion_habeas_data');
            $table->string('fcm_token', 255)->nullable();

            $table->foreign('id_persona')->references('id_persona')->on('persona')->onDelete('cascade');
            $table->engine = 'InnoDB';
        });

        // Auxiliar interno para verificación de correo (CUS-01 / IC-05)
        Schema::create('verificacion_correo', function (Blueprint $table) {
            $table->increments('id_verificacion');
            $table->unsignedInteger('id_persona');
            $table->string('correo', 150)->index();
            $table->string('codigo', 12);
            $table->dateTime('expira_en');
            $table->boolean('usado')->default(false);
            $table->dateTime('fecha_envio');

            $table->foreign('id_persona')->references('id_persona')->on('persona')->onDelete('cascade');
            $table->engine = 'InnoDB';
        });

        // 3. Tabla personal_cafeteria (especialización ISA 1:1 de persona)
        Schema::create('personal_cafeteria', function (Blueprint $table) {
            $table->unsignedInteger('id_persona')->primary();
            $table->enum('rol_interno', ['ADMINISTRADOR_GENERAL', 'CAJERO', 'DESPACHADOR', 'PERSONAL_COCINA']);
            $table->boolean('activo')->default(true);
            $table->date('fecha_aprovisionamiento');
            $table->string('nivel_autorizacion', 50)->nullable();
            $table->string('turno', 30)->nullable();
            $table->string('punto_asignado', 60)->nullable();
            $table->unsignedInteger('id_admin_creador')->nullable();

            $table->foreign('id_persona')->references('id_persona')->on('persona')->onDelete('cascade');
            $table->foreign('id_admin_creador')->references('id_persona')->on('personal_cafeteria')->onDelete('set null');
            $table->engine = 'InnoDB';
        });

        // 4. Tabla parametro_sistema (RNF-09)
        Schema::create('parametro_sistema', function (Blueprint $table) {
            $table->increments('id_parametro');
            $table->time('hora_corte');
            $table->integer('duracion_franja_min');
            $table->integer('minutos_retencion')->default(10);
            $table->integer('minutos_tolerancia')->default(15);
            $table->boolean('modo_contingencia_activo')->default(false);
            $table->unsignedInteger('id_admin_actualiza');
            $table->dateTime('fecha_actualizacion');

            $table->foreign('id_admin_actualiza')->references('id_persona')->on('personal_cafeteria');
            $table->engine = 'InnoDB';
        });
        DB::statement('ALTER TABLE parametro_sistema ADD CONSTRAINT chk_duracion_franja CHECK (duracion_franja_min > 0)');

        // 5. Tabla menu_diario (CUS-11, CUS-02)
        Schema::create('menu_diario', function (Blueprint $table) {
            $table->increments('id_menu');
            $table->date('fecha')->unique();
            $table->boolean('estado_publicacion')->default(false);
            $table->time('hora_corte');
            $table->integer('cupo_total_diario');
            $table->unsignedInteger('id_admin_publica');

            $table->foreign('id_admin_publica')->references('id_persona')->on('personal_cafeteria');
            $table->engine = 'InnoDB';
        });
        DB::statement('ALTER TABLE menu_diario ADD CONSTRAINT chk_cupo_total_diario CHECK (cupo_total_diario > 0)');

        // 6. Tabla plato
        Schema::create('plato', function (Blueprint $table) {
            $table->increments('id_plato');
            $table->string('nombre', 100);
            $table->string('descripcion', 255)->nullable();
            $table->enum('categoria', ['BUFFET', 'PEDIDO_ESPECIAL']);
            $table->boolean('activo')->default(true);
            $table->engine = 'InnoDB';
        });

        // 7. Tabla menu_plato (relación N:M «ofrece» con cupos RDA-04)
        Schema::create('menu_plato', function (Blueprint $table) {
            $table->unsignedInteger('id_menu');
            $table->unsignedInteger('id_plato');
            $table->integer('cupo_inicial');
            $table->integer('cupo_disponible');
            $table->integer('raciones_liberadas_caja')->default(0);

            $table->primary(['id_menu', 'id_plato']);
            $table->foreign('id_menu')->references('id_menu')->on('menu_diario')->onDelete('cascade');
            $table->foreign('id_plato')->references('id_plato')->on('plato');
            $table->engine = 'InnoDB';
        });
        DB::statement('ALTER TABLE menu_plato ADD CONSTRAINT chk_mp_cupo_inicial CHECK (cupo_inicial > 0)');
        DB::statement('ALTER TABLE menu_plato ADD CONSTRAINT chk_mp_cupo_disponible CHECK (cupo_disponible >= 0)');
        DB::statement('ALTER TABLE menu_plato ADD CONSTRAINT chk_mp_raciones_caja CHECK (raciones_liberadas_caja >= 0)');

        // 8. Tabla tarifa_plato (tarifa diferenciada por tipo_cliente)
        Schema::create('tarifa_plato', function (Blueprint $table) {
            $table->increments('id_tarifa');
            $table->unsignedInteger('id_plato');
            $table->enum('tipo_cliente', ['ESTUDIANTE', 'DOCENTE', 'ADMINISTRATIVO', 'VISITANTE']);
            $table->decimal('valor', 10, 2);

            $table->unique(['id_plato', 'tipo_cliente'], 'uk_tarifa_plato_tipo');
            $table->foreign('id_plato')->references('id_plato')->on('plato')->onDelete('cascade');
            $table->engine = 'InnoDB';
        });
        DB::statement('ALTER TABLE tarifa_plato ADD CONSTRAINT chk_tarifa_valor CHECK (valor > 0)');

        // 9. Tabla franja_horaria
        Schema::create('franja_horaria', function (Blueprint $table) {
            $table->increments('id_franja');
            $table->unsignedInteger('id_menu');
            $table->time('hora_inicio');
            $table->time('hora_fin');
            $table->integer('cupo_maximo');
            $table->integer('cupo_disponible');

            $table->foreign('id_menu')->references('id_menu')->on('menu_diario')->onDelete('cascade');
            $table->engine = 'InnoDB';
        });
        DB::statement('ALTER TABLE franja_horaria ADD CONSTRAINT chk_fh_cupo_maximo CHECK (cupo_maximo > 0)');
        DB::statement('ALTER TABLE franja_horaria ADD CONSTRAINT chk_fh_cupo_disponible CHECK (cupo_disponible >= 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('franja_horaria');
        Schema::dropIfExists('tarifa_plato');
        Schema::dropIfExists('menu_plato');
        Schema::dropIfExists('plato');
        Schema::dropIfExists('menu_diario');
        Schema::dropIfExists('parametro_sistema');
        Schema::dropIfExists('personal_cafeteria');
        Schema::dropIfExists('verificacion_correo');
        Schema::dropIfExists('cliente');
        Schema::dropIfExists('persona');
    }
};
