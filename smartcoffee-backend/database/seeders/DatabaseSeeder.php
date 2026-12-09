<?php

namespace Database\Seeders;

use App\Models\EntidadFinanciera;
use App\Models\FranjaHoraria;
use App\Models\MenuDiario;
use App\Models\MenuPlato;
use App\Models\ParametroSistema;
use App\Models\Persona;
use App\Models\PersonalCafeteria;
use App\Models\Plato;
use App\Models\RegistroAuditoria;
use App\Models\TarifaPlato;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Carga inicial de datos operativos (RTR-02):
 * - EXCLUSIVAMENTE cuentas del personal de cafetería (Administrador General, Despachador, Personal de Cocina y Cajero).
 *   Ninguna cuenta de cliente viene precreada: todo cliente debe autorregistrarse (CUS-01 Parte A + Ley 1581).
 * - Catálogo de Almuerzos Comunes (BUFFET, 6 platos de los cuales el Admin selecciona 3 por día)
 *   y los 3 Almuerzos Especiales (PEDIDO_ESPECIAL): Patacón con Queso, Patacón con Salchichón y Patacón con Chorizo.
 * - Franjas horarias reales de almuerzo: 11:30 a.m. - 12:00 p.m., 12:00 p.m. - 12:30 p.m., 12:30 p.m. - 1:00 p.m. y 1:00 p.m. - 1:30 p.m.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $ahora = now();
        $hoy = $ahora->toDateString();

        // 1. Personal de Cafetería (ÚNICAS cuentas precreadas — RTR-02, CUS-01 Parte B)
        $adminPersona = Persona::create([
            'nombre' => 'Carlos Mendoza (Admin General)',
            'correo' => 'admin@smartcoffee.udc.edu.co',
            'contrasena_hash' => Hash::make('AdminUDC2026*'),
            'tipo_persona' => 'PERSONAL',
            'fecha_creacion' => $ahora,
        ]);
        PersonalCafeteria::create([
            'id_persona' => $adminPersona->id_persona,
            'rol_interno' => 'ADMINISTRADOR_GENERAL',
            'activo' => true,
            'fecha_aprovisionamiento' => $hoy,
            'nivel_autorizacion' => 'TOTAL',
            'turno' => 'Diurno (7:00am - 4:00pm)',
            'punto_asignado' => 'Administración Cafetería Piedra de Bolívar',
            'id_admin_creador' => null,
        ]);

        $despachadorPersona = Persona::create([
            'nombre' => 'Laura Torres (Despachadora)',
            'correo' => 'despachador@smartcoffee.udc.edu.co',
            'contrasena_hash' => Hash::make('DespachoUDC2026*'),
            'tipo_persona' => 'PERSONAL',
            'fecha_creacion' => $ahora,
        ]);
        PersonalCafeteria::create([
            'id_persona' => $despachadorPersona->id_persona,
            'rol_interno' => 'DESPACHADOR',
            'activo' => true,
            'fecha_aprovisionamiento' => $hoy,
            'nivel_autorizacion' => null,
            'turno' => 'Almuerzo (11:00am - 2:30pm)',
            'punto_asignado' => 'Punto de Entrega Principal',
            'id_admin_creador' => $adminPersona->id_persona,
        ]);

        $cocinaPersona = Persona::create([
            'nombre' => 'Miguel Castro (Personal Cocina)',
            'correo' => 'cocina@smartcoffee.udc.edu.co',
            'contrasena_hash' => Hash::make('CocinaUDC2026*'),
            'tipo_persona' => 'PERSONAL',
            'fecha_creacion' => $ahora,
        ]);
        PersonalCafeteria::create([
            'id_persona' => $cocinaPersona->id_persona,
            'rol_interno' => 'PERSONAL_COCINA',
            'activo' => true,
            'fecha_aprovisionamiento' => $hoy,
            'nivel_autorizacion' => null,
            'turno' => 'Almuerzo (10:30am - 2:30pm)',
            'punto_asignado' => 'Estación de Patacones Especiales',
            'id_admin_creador' => $adminPersona->id_persona,
        ]);

        $cajeroPersona = Persona::create([
            'nombre' => 'Ana Martínez (Cajera)',
            'correo' => 'cajero@smartcoffee.udc.edu.co',
            'contrasena_hash' => Hash::make('CajeroUDC2026*'),
            'tipo_persona' => 'PERSONAL',
            'fecha_creacion' => $ahora,
        ]);
        PersonalCafeteria::create([
            'id_persona' => $cajeroPersona->id_persona,
            'rol_interno' => 'CAJERO',
            'activo' => true,
            'fecha_aprovisionamiento' => $hoy,
            'nivel_autorizacion' => null,
            'turno' => 'Almuerzo (11:00am - 2:30pm)',
            'punto_asignado' => 'Caja Principal #1',
            'id_admin_creador' => $adminPersona->id_persona,
        ]);

        // 2. Parámetros Operativos del Sistema (RNF-09 — hora de corte oficial 11:00 a.m., configurable desde panel)
        ParametroSistema::create([
            'hora_corte' => '11:00:00',
            'duracion_franja_min' => 30,
            'minutos_retencion' => 10,
            'minutos_tolerancia' => 15,
            'modo_contingencia_activo' => false,
            'id_admin_actualiza' => $adminPersona->id_persona,
            'fecha_actualizacion' => $ahora,
        ]);

        // 3. Entidad Financiera Integrada (IC-03, >= 2 medios locales)
        EntidadFinanciera::create([
            'nombre' => 'Pasarela Financiera Local UDC (PSE / Nequi / Daviplata)',
            'endpoint_api' => rtrim((string) config('app.url'), '/') . '/pasarela',
            'medios_locales' => 'PSE,Nequi / Daviplata',
            'servicio_disponible' => true,
        ]);

        // 4. Catálogo de Platos (6 Almuerzos Comunes BUFFET + 3 Almuerzos Especiales Patacones)
        $catalogo = [
            // --- ALMUERZOS COMUNES (BUFFET): 3 opciones elegidas hoy + 3 adicionales disponibles en catálogo ---
            [
                'nombre' => 'Milanesa de Pollo',
                'descripcion' => 'Pechuga empanizada dorada, arroz blanco o de coco, sopa del día, ensalada fresca, tajada madura y jugo natural.',
                'categoria' => 'BUFFET',
                'en_menu_hoy' => true,
                'cupo_inicial' => 50,
                'tarifas' => ['ESTUDIANTE' => 9000, 'DOCENTE' => 11000, 'ADMINISTRATIVO' => 10500, 'VISITANTE' => 13500],
            ],
            [
                'nombre' => 'Filete de Pescado',
                'descripcion' => 'Filete fresco a la plancha, arroz con coco, sopa del día, patacón, ensalada criolla y jugo natural.',
                'categoria' => 'BUFFET',
                'en_menu_hoy' => true,
                'cupo_inicial' => 45,
                'tarifas' => ['ESTUDIANTE' => 9500, 'DOCENTE' => 11500, 'ADMINISTRATIVO' => 11000, 'VISITANTE' => 14000],
            ],
            [
                'nombre' => 'Carne Asada',
                'descripcion' => 'Corte de res asado al carbón, arroz blanco, sopa del día, yuca o tajada, ensalada fresca y jugo natural.',
                'categoria' => 'BUFFET',
                'en_menu_hoy' => true,
                'cupo_inicial' => 45,
                'tarifas' => ['ESTUDIANTE' => 9500, 'DOCENTE' => 11500, 'ADMINISTRATIVO' => 11000, 'VISITANTE' => 14000],
            ],
            [
                'nombre' => 'Lomo Salteado',
                'descripcion' => 'Tiras de lomo salteadas con cebolla y tomate, papas doradas, arroz blanco, sopa del día y bebida natural.',
                'categoria' => 'BUFFET',
                'en_menu_hoy' => false,
                'cupo_inicial' => 45,
                'tarifas' => ['ESTUDIANTE' => 9500, 'DOCENTE' => 11500, 'ADMINISTRATIVO' => 11000, 'VISITANTE' => 14000],
            ],
            [
                'nombre' => 'Pechuga a la Plancha',
                'descripcion' => 'Pechuga de pollo a la plancha con finas hierbas, arroz blanco, sopa del día, ensalada verde y jugo natural.',
                'categoria' => 'BUFFET',
                'en_menu_hoy' => false,
                'cupo_inicial' => 45,
                'tarifas' => ['ESTUDIANTE' => 9000, 'DOCENTE' => 11000, 'ADMINISTRATIVO' => 10500, 'VISITANTE' => 13500],
            ],
            [
                'nombre' => 'Sobrebarriga en Salsa Criolla',
                'descripcion' => 'Sobrebarriga tierna en salsa tradicional cartagenera, arroz de coco, papa cocida, ensalada y jugo natural.',
                'categoria' => 'BUFFET',
                'en_menu_hoy' => false,
                'cupo_inicial' => 45,
                'tarifas' => ['ESTUDIANTE' => 9500, 'DOCENTE' => 11500, 'ADMINISTRATIVO' => 11000, 'VISITANTE' => 14000],
            ],

            // --- ALMUERZOS ESPECIALES (PEDIDO_ESPECIAL): elaborados al momento en cocina ---
            [
                'nombre' => 'Patacón con Queso',
                'descripcion' => 'Patacón grande recién frito al momento con abundante queso costeño rallado, suero artesanal y bebida.',
                'categoria' => 'PEDIDO_ESPECIAL',
                'en_menu_hoy' => true,
                'cupo_inicial' => 20,
                'tarifas' => ['ESTUDIANTE' => 8500, 'DOCENTE' => 10000, 'ADMINISTRATIVO' => 9500, 'VISITANTE' => 12000],
            ],
            [
                'nombre' => 'Patacón con Salchichón',
                'descripcion' => 'Patacón grande recién frito con salchichón cervecero salteado al momento, queso costeño y salsas de la casa.',
                'categoria' => 'PEDIDO_ESPECIAL',
                'en_menu_hoy' => true,
                'cupo_inicial' => 20,
                'tarifas' => ['ESTUDIANTE' => 9500, 'DOCENTE' => 11000, 'ADMINISTRATIVO' => 10500, 'VISITANTE' => 13000],
            ],
            [
                'nombre' => 'Patacón con Chorizo',
                'descripcion' => 'Patacón grande recién frito con chorizo artesanal a la parrilla, queso costeño, limón y suero costeño.',
                'categoria' => 'PEDIDO_ESPECIAL',
                'en_menu_hoy' => true,
                'cupo_inicial' => 20,
                'tarifas' => ['ESTUDIANTE' => 10500, 'DOCENTE' => 12000, 'ADMINISTRATIVO' => 11500, 'VISITANTE' => 14500],
            ],
        ];

        $menu = MenuDiario::create([
            'fecha' => $hoy,
            'estado_publicacion' => true,
            'hora_corte' => '11:00:00',
            'cupo_total_diario' => 200,
            'id_admin_publica' => $adminPersona->id_persona,
        ]);

        foreach ($catalogo as $item) {
            $plato = Plato::create([
                'nombre' => $item['nombre'],
                'descripcion' => $item['descripcion'],
                'categoria' => $item['categoria'],
                'activo' => true,
            ]);

            foreach ($item['tarifas'] as $tipo => $valor) {
                TarifaPlato::create([
                    'id_plato' => $plato->id_plato,
                    'tipo_cliente' => $tipo,
                    'valor' => $valor,
                ]);
            }

            if ($item['en_menu_hoy']) {
                MenuPlato::create([
                    'id_menu' => $menu->id_menu,
                    'id_plato' => $plato->id_plato,
                    'cupo_inicial' => $item['cupo_inicial'],
                    'cupo_disponible' => $item['cupo_inicial'],
                    'raciones_liberadas_caja' => 0,
                ]);
            }
        }

        // 5. Franjas Horarias Reales de Servicio de Almuerzo (11:30 a.m. a 1:30 p.m., suma = 200)
        $franjas = [
            ['hora_inicio' => '11:30:00', 'hora_fin' => '12:00:00', 'cupo' => 50],
            ['hora_inicio' => '12:00:00', 'hora_fin' => '12:30:00', 'cupo' => 60],
            ['hora_inicio' => '12:30:00', 'hora_fin' => '13:00:00', 'cupo' => 50],
            ['hora_inicio' => '13:00:00', 'hora_fin' => '13:30:00', 'cupo' => 40],
        ];

        foreach ($franjas as $f) {
            FranjaHoraria::create([
                'id_menu' => $menu->id_menu,
                'hora_inicio' => $f['hora_inicio'],
                'hora_fin' => $f['hora_fin'],
                'cupo_maximo' => $f['cupo'],
                'cupo_disponible' => $f['cupo'],
            ]);
        }

        RegistroAuditoria::create([
            'id_persona' => $adminPersona->id_persona,
            'tipo_evento' => 'CARGA_INICIAL_RTR02',
            'fecha_hora' => $ahora,
            'detalle' => json_encode([
                'mensaje' => 'Carga inicial RTR-02 completada: personal de cafetería, catálogo (6 comunes + 3 patacones especiales), menú diario con 3 comunes y franjas 11:30 a.m. - 1:30 p.m.',
                'fecha_menu' => $hoy,
                'cupo_total_diario' => 200,
                'hora_corte' => '11:00 a.m.',
            ], JSON_UNESCAPED_UNICODE),
            'archivado' => false,
        ]);
    }
}
