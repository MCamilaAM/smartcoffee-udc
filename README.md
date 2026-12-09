<p align="center">
  <img src="smartcoffee-backend/public/img/logo_smartcoffee.png" alt="SmartCoffee UDC" width="210" />
</p>

<h1 align="center">SmartCoffee UDC</h1>

<p align="center">
  <strong>Sistema de Gestión Digital de Almuerzos — Universidad de Cartagena (Sede Piedra de Bolívar)</strong><br />
  App Móvil Android/Web (React Native / Expo) · Panel Web Responsivo (Laravel 11 / Blade) · Tiempo Real (WebSockets) · MariaDB InnoDB
</p>

---

## Descripción del Proyecto

**SmartCoffee UDC** digitaliza el servicio de almuerzos en la cafetería de la sede Piedra de Bolívar, eliminando la doble fila en caja y punto de entrega. Permite a estudiantes, docentes, personal administrativo y visitantes consultar el menú diario con tarifas diferenciadas y cupos en tiempo real, reservar una franja de recogida (`11:30 a.m. - 1:30 p.m.`), pagar digitalmente (PSE y Nequi / Daviplata) y reclamar su almuerzo mediante un código QR único validado en milisegundos, coordinando en vivo a **Cocina** (exclusivamente *Patacones Especiales*) y **Despacho** (consolidado total).

### Alcance Funcional Implementado (100 % de los 9 CUS de Prioridad Alta)
- **CUS-01 (`RF-01`):** Autorregistro obligatorio de clientes con **Ley 1581 de 2012** y verificación SMTP (`IC-05`), más autenticación RBAC y aprovisionamiento de personal interno (`RTR-02`).
- **CUS-02 (`RF-03`):** Consulta del menú diario (Almuerzos Comunes rotativos + 3 Patacones Especiales) con tarifas por perfil y cupos en tiempo real vía WebSocket (`IC-02`).
- **CUS-03 (`RF-04`):** Reserva anticipada por franja `a.m./p.m.` con bloqueo pesimista `SELECT ... FOR UPDATE` (`RDA-04`), unicidad diaria y retención temporal de 10 minutos.
- **CUS-04 (`RF-05`):** Pago digital en línea (`PSE`, `Nequi / Daviplata`), webhook firmado **HMAC-SHA256** idempotente (`IC-03`, `RDA-02`) y liberación automática de cupos vencidos (`MotorTareasProgramadas`).
- **CUS-05 (`RF-06`):** Generación de comprobante electrónico con código QR de gran tamaño (`UI-06`) y código manual de respaldo (`SC-XXXX`).
- **CUS-07 y CUS-08 (`RF-07`):** Validación QR óptica (`expo-camera`, `IH-01`) o manual en `< 55 ms` (`RNF-02 ≤ 2 s`), confirmación de entrega, invalidación permanente del QR y auditoría inmutable (`RNF-08`).
- **CUS-10 (`RF-08`):** Panel de Cocina en tiempo real (solo *Patacón con Queso*, *Patacón con Salchichón* y *Patacón con Chorizo*) y Alistamiento consolidado para Despacho.
- **CUS-11 (`RF-02`, `RNF-09`):** Publicación de menú diario con selector del catálogo, validación de coherencia (`RDA-04`) y ajuste de parámetros operativos sin modificar código fuente.

*(Los 6 casos opcionales de prioridad Media/Baja — `CUS-06, 09, 12, 13, 14, 15` — quedan preparados para Fase 2 según `RTR-04`, conservando íntegramente las 17 tablas del DER y el esquema `smartcoffee_historico`.)*

---

## Arquitectura e Inventario del Repositorio

El sistema materializa la arquitectura **4+1** con **4 capas operativas estrictas + adaptadores externos aislados** y **5 procesos en ejecución (`P1`–`P5`)**:

```text
SmartCoffee UDC/
├── iniciar_smartcoffee.ps1                  # Inicio automatizado de P1 a P5 (Windows PowerShell)
├── detener_smartcoffee.ps1                  # Detención limpia de procesos
├── smartcoffee-backend/                     # P1 (API REST + Web Blade), P2 (WebSocket Node), P3 (Planificador), P4 (Migraciones)
│   ├── app/
│   │   ├── Http/Middleware/ControlAccesoRBAC.php
│   │   ├── Http/Controllers/                # Capa 2: Auth, Menu, ReservaPago, DespachoCocina
│   │   ├── Services/Contracts/              # 12 interfaces DIP (enlazadas en AppServiceProvider.php)
│   │   ├── Services/Orquestadores/          # Capa 3A: Identidad, Menú, Reservas, Entrega
│   │   ├── Services/Especializados/         # Capa 3B: TiempoRealWS, ComprobantesQR, Auditoria, Notificaciones, Pagos
│   │   ├── Services/Externos/               # Adaptadores: PasarelaEntidadFinanciera y ServidorCorreoSMTP
│   │   ├── Console/Commands/MotorTareasProgramadas.php
│   │   ├── Repositories/                    # Capa 4: FachadaRepositoriosDAO, GestorConexionesDB y 4 DAOs
│   │   └── Models/                          # 18 modelos Eloquent (17 tablas DER + VerificacionCorreo)
│   ├── resources/views/                     # Capa 1B: Vistas Blade responsivas
│   ├── websocket/server.js                  # Proceso P2: WebSocketServer (Node.js + ws)
│   └── database/                            # Migraciones (smartcoffee_udc + smartcoffee_historico), Seeder RTR-02 y Backup
└── smartcoffee-mobile/                      # P5: App Móvil Android 10+ / Web (React Native / Expo SDK 58)
    └── src/
        ├── screens/                         # VistaAuthRegistro, VistaMenuYReserva, VistaDespachador
        ├── services/                        # apiClient.ts (autodetección LAN) y wsClient.ts
        └── components/LectorCamaraQR.tsx    # Cámara nativa QR (expo-camera — IH-01)
```

---

## Guía Rápida de Instalación y Ejecución Local

### Requisitos Previos
- **PHP 8.2+** con extensiones `pdo_mysql`, `mbstring`, `openssl`, `fileinfo` y **Composer**
- **MariaDB 10.4+** o **MySQL 8+** (ej. XAMPP)
- **Node.js 20+** y **npm**
- *(Opcional para probar en celular Android 10+)* App **Expo Go** instalada desde Google Play Store

### Pasos de Instalación

1. **Clonar el repositorio:**
   ```bash
   git clone <URL_DEL_REPOSITORIO>
   cd "SmartCoffee UDC"
   ```

2. **Configurar el Backend (Laravel + WebSocket + MariaDB):**
   ```bash
   cd smartcoffee-backend
   composer install
   cp .env.example .env
   php artisan key:generate
   ```
   Crear las bases de datos `smartcoffee_udc` y `smartcoffee_historico` en MariaDB/MySQL, ajustar `DB_USERNAME`/`DB_PASSWORD` en `.env` si aplica y ejecutar:
   ```bash
   php artisan migrate --seed
   cd websocket && npm install
   ```

3. **Instalar dependencias de la App Móvil (Expo):**
   ```bash
   cd ../../smartcoffee-mobile
   npm install
   ```

4. **Iniciar los 5 procesos del sistema:**
   - **En Windows (automático):** desde la raíz del repositorio ejecutar `.\iniciar_smartcoffee.ps1`.
   - **Manual (en terminales separadas):**
     - `P1` API + Web (`:8000`): `cd smartcoffee-backend && php artisan serve --host=0.0.0.0 --port=8000`
     - `P2` WebSocket (`:8080`): `cd smartcoffee-backend/websocket && node server.js`
     - `P3` Planificador: `cd smartcoffee-backend && php artisan smartcoffee:tareas --daemon`
     - `P5` App Móvil (`:8081`): `cd smartcoffee-mobile && npx expo start --port 8081 --host lan`

### URLs de Acceso
- **Panel Web Responsivo:** `http://localhost:8000`
- **App Móvil (Expo Web / Expo Go LAN):** `http://localhost:8081` (`exp://<IP_WIFI_PC>:8081`)
- **Servidor WebSocket:** `ws://localhost:8080`

### Credenciales Iniciales (`RTR-02`)
> Únicamente el **personal interno de cafetería** cuenta con usuarios precreados. **No existen cuentas de clientes precreadas**: todo estudiante, docente, administrativo o visitante se autorregistra desde **Soy Cliente Nuevo** (`CUS-01` + Ley 1581).

| Rol RBAC | Correo Electrónico | Contraseña | Módulo |
|---|---|---|---|
| **Administrador General** | `admin@smartcoffee.udc.edu.co` | `AdminUDC2026*` | `/admin` |
| **Personal de Cocina** | `cocina@smartcoffee.udc.edu.co` | `CocinaUDC2026*` | `/cocina` |
| **Despachador** | `despachador@smartcoffee.udc.edu.co` | `DespachoUDC2026*` | App Móvil y `/despacho` |
| **Cajero** | `cajero@smartcoffee.udc.edu.co` | `CajeroUDC2026*` | Cuenta aprovisionada `RTR-02` |
