@extends('layouts.app')

@section('titulo', 'SmartCoffee UDC — Cafetería Piedra de Bolívar')
@section('header_titulo', 'SmartCoffee UDC')
@section('header_subtitulo', 'Reserva anticipada, pago digital y retiro sin filas')

@section('contenido')
<div class="container" style="max-width:1120px;">
  <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(350px,1fr));gap:28px;align-items:start;">

    <!-- Columna Izquierda: Identidad de Marca SmartCoffee UDC + Personal RTR-02 + Buzón -->
    <div style="display:flex;flex-direction:column;gap:20px;">
      <div class="card-cream" style="text-align:center;position:relative;overflow:hidden;">
        <img src="/img/logo_smartcoffee.png" alt="Logo SmartCoffee UDC" style="max-width:210px;width:72%;height:auto;margin:4px auto 14px;display:block;" />
        <h1 style="font-size:28px;line-height:1.15;color:var(--tinta);margin-bottom:8px;">
          Tu almuerzo universitario, <span style="background:var(--miel-suave);padding:0 8px;border-radius:8px;border:1.5px solid var(--tinta);">sin filas</span>
        </h1>
        <p class="text-muted" style="max-width:410px;margin:0 auto 16px;font-size:14px;">
          Consulta las opciones diarias del buffet y nuestros patacones especiales recién hechos, elige tu franja de recogida (11:30 a.m. – 1:30 p.m.) y reclama con tu código QR.
        </p>

        <div style="display:flex;flex-wrap:wrap;gap:8px;justify-content:center;">
          <span class="badge badge-brown">Tarifa diferenciada UDC</span>
          <span class="badge badge-honey">PSE · Nequi / Daviplata</span>
          <span class="badge badge-green">Entrega QR &lt; 2 s</span>
        </div>
      </div>

      <!-- Cuentas Preaprovisionadas: ÚNICAMENTE Personal de Cafetería (RTR-02) -->
      <div class="card">
        <div class="card-header" style="margin-bottom:12px;padding-bottom:10px;">
          <div>
            <span class="card-title" style="font-size:17px;">Acceso Personal de Cafetería (RTR-02)</span>
            <p class="text-muted" style="font-size:12px;">Cuentas internas precreadas. Los clientes deben autorregistrarse.</p>
          </div>
          <span class="badge badge-brown">Solo Staff</span>
        </div>

        <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;">
          <button class="btn btn-outline btn-sm" style="justify-content:space-between;" onclick="cargarStaff('admin@smartcoffee.udc.edu.co','AdminUDC2026*')">
            <span>Admin General</span>
            <span class="badge badge-brown" style="font-size:10px;">Web</span>
          </button>
          <button class="btn btn-outline btn-sm" style="justify-content:space-between;" onclick="cargarStaff('cocina@smartcoffee.udc.edu.co','CocinaUDC2026*')">
            <span>Cocina</span>
            <span class="badge badge-amber" style="font-size:10px;">KDS</span>
          </button>
          <button class="btn btn-outline btn-sm" style="justify-content:space-between;" onclick="cargarStaff('despachador@smartcoffee.udc.edu.co','DespachoUDC2026*')">
            <span>Despachador</span>
            <span class="badge badge-green" style="font-size:10px;">QR</span>
          </button>
          <button class="btn btn-outline btn-sm" style="justify-content:space-between;" onclick="cargarStaff('cajero@smartcoffee.udc.edu.co','CajeroUDC2026*')">
            <span>Cajero</span>
            <span class="badge badge-gray" style="font-size:10px;">Caja</span>
          </button>
        </div>

        <div style="margin-top:12px;padding-top:12px;border-top:1.5px dashed var(--borde-suave);display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;">
          <span class="text-muted" style="font-size:12px;">¿Eres estudiante, docente, administrativo o visitante?</span>
          <button type="button" class="btn btn-primary btn-sm" onclick="cambiarTab('registro')">Autorregistrarme →</button>
        </div>
      </div>

      <!-- Buzón Sandbox SMTP (IC-05) -->
      <div class="card" style="padding:16px 20px;">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:8px;">
          <strong class="font-display" style="font-size:15px;">Buzón de Verificación SMTP (IC-05)</strong>
          <button class="btn btn-outline btn-sm" onclick="cargarBuzonSandbox()">Actualizar</button>
        </div>
        <div id="lista-buzon" class="text-muted" style="max-height:145px;overflow-y:auto;font-size:12.5px;">
          Consultando correos recientes...
        </div>
      </div>
    </div>

    <!-- Columna Derecha: Formulario de Autenticación y Autorregistro Exclusivo Clientes -->
    <div class="card">
      <div class="tabs">
        <button id="tab-login" class="tab-btn active" onclick="cambiarTab('login')">Iniciar Sesión</button>
        <button id="tab-registro" class="tab-btn" onclick="cambiarTab('registro')">Soy Cliente Nuevo</button>
      </div>

      <div id="alerta-auth" class="alert hidden"></div>

      <!-- Login Unificado -->
      <form id="form-login" onsubmit="enviarLogin(event)">
        <div style="display:flex;align-items:center;gap:14px;margin-bottom:16px;">
          <img src="/img/mascota_patitas.png" alt="Mascota SmartCoffee" style="width:62px;height:62px;object-fit:contain;" />
          <div>
            <h2 class="card-title" style="margin-bottom:2px;">¡Bienvenido de vuelta!</h2>
            <p class="text-muted" style="font-size:13px;">Ingresa con tu correo verificado o credenciales de personal.</p>
          </div>
        </div>

        <div class="form-group">
          <label class="form-label" for="login-correo">Correo electrónico</label>
          <input id="login-correo" type="email" class="form-control" placeholder="tu.correo@unicartagena.edu.co" required />
        </div>

        <div class="form-group">
          <label class="form-label" for="login-clave">Contraseña</label>
          <input id="login-clave" type="password" class="form-control" placeholder="••••••••" required />
        </div>

        <button id="btn-login" type="submit" class="btn btn-dark btn-block" style="padding:13px;font-size:15px;">
          Ingresar a SmartCoffee UDC
        </button>

        <div class="alert alert-info mt-2" style="margin-bottom:0;font-size:12.5px;border-style:dashed;">
          <strong>¿Primera vez como cliente?</strong> Todas las cuentas de clientes (estudiantes, docentes, administrativos y visitantes) se crean mediante autorregistro en la pestaña <strong>Soy Cliente Nuevo</strong>.
        </div>
      </form>

      <!-- Autorregistro Exclusivo Clientes (CUS-01 Parte A + Ley 1581) -->
      <form id="form-registro" class="hidden" onsubmit="enviarRegistro(event)">
        <div style="display:flex;align-items:center;gap:14px;margin-bottom:14px;">
          <img src="/img/mascota_crema.png" alt="Registro SmartCoffee" style="width:58px;height:58px;object-fit:contain;" />
          <div>
            <h2 class="card-title" style="margin-bottom:2px;">Crear Cuenta de Cliente</h2>
            <p class="text-muted" style="font-size:12.5px;">Valida tu perfil UDC para acceder a tu tarifa correspondiente.</p>
          </div>
        </div>

        <div class="form-group">
          <label class="form-label" for="reg-nombre">Nombre completo</label>
          <input id="reg-nombre" type="text" class="form-control" placeholder="Ej. Valentina Morales" required minlength="3" />
        </div>

        <div class="form-row">
          <div class="form-group">
            <label class="form-label" for="reg-correo">Correo electrónico</label>
            <input id="reg-correo" type="email" class="form-control" placeholder="correo@ejemplo.com" required />
          </div>
          <div class="form-group">
            <label class="form-label" for="reg-clave">Contraseña (mín. 6)</label>
            <input id="reg-clave" type="password" class="form-control" placeholder="••••••••" required minlength="6" />
          </div>
        </div>

        <div class="form-group">
          <label class="form-label" for="reg-tipo">Tipo de usuario (define tu tarifa)</label>
          <select id="reg-tipo" class="form-control" onchange="actualizarCampoValidacion()">
            <option value="ESTUDIANTE">Estudiante (requiere código estudiantil)</option>
            <option value="DOCENTE">Docente (requiere cédula de ciudadanía)</option>
            <option value="ADMINISTRATIVO">Personal Administrativo (requiere cédula)</option>
            <option value="VISITANTE">Visitante externo (sin validación institucional)</option>
          </select>
        </div>

        <div id="grupo-codigo-est" class="form-group">
          <label class="form-label" for="reg-codigo-est">Código estudiantil</label>
          <input id="reg-codigo-est" type="text" class="form-control" placeholder="Ej. 0222110085" />
          <span class="text-muted" style="font-size:12px;">Alfanumérico (5 a 30 caracteres). Sin credencial puedes elegir Visitante.</span>
        </div>

        <div id="grupo-cedula" class="form-group hidden">
          <label class="form-label" for="reg-cedula">Cédula de ciudadanía</label>
          <input id="reg-cedula" type="text" class="form-control" placeholder="Ej. 1047512398" />
          <span class="text-muted" style="font-size:12px;">Numérico (6 a 15 dígitos).</span>
        </div>

        <div class="alert alert-info" style="font-size:12px;margin-top:8px;">
          <strong>Aviso de Privacidad — Ley 1581 de 2012 (RNF-05):</strong>
          Recolectamos únicamente los datos estrictamente necesarios (nombre, correo, tipo de usuario y dato de validación) para gestionar tus reservas, pagos y entregas en la cafetería de la sede Piedra de Bolívar.
        </div>

        <div class="form-group" style="display:flex;align-items:flex-start;gap:10px;">
          <input id="reg-habeas" type="checkbox" style="margin-top:3px;width:18px;height:18px;accent-color:var(--tinta);" />
          <label for="reg-habeas" style="font-size:13px;cursor:pointer;font-weight:600;">
            Autorizo el tratamiento de mis datos personales (Ley 1581 de 2012) y acepto el aviso de privacidad.
          </label>
        </div>

        <button id="btn-registro" type="submit" class="btn btn-primary btn-block" style="padding:13px;font-size:15px;">
          Crear Cuenta y Enviar Verificación
        </button>
      </form>

      <!-- Paso 6 CUS-01: Confirmación de Correo Electrónico -->
      <div id="panel-verificacion" class="hidden" style="text-align:center;">
        <img src="/img/mascota_helado.png" alt="Verificar correo" style="width:92px;height:92px;object-fit:contain;margin:0 auto 10px;" />
        <h2 class="card-title mb-1">Confirma tu Correo</h2>
        <p class="text-muted mb-2">Ingresa el código de 6 dígitos enviado a <strong id="verif-correo-label"></strong> para activar tu cuenta.</p>

        <div id="caja-codigo-sandbox" class="alert alert-success hidden"></div>

        <form onsubmit="enviarVerificacion(event)">
          <div class="form-group">
            <input id="verif-codigo" type="text" class="form-control" placeholder="000000" maxlength="12" required style="font-size:24px;letter-spacing:6px;text-align:center;font-weight:800;" />
          </div>
          <button type="submit" class="btn btn-dark btn-block" style="padding:13px;">Confirmar y Activar Cuenta</button>
        </form>

        <div style="display:flex;gap:10px;margin-top:12px;">
          <button type="button" class="btn btn-outline btn-sm" style="flex:1;" onclick="reenviarCodigo()">Reenviar código</button>
          <button type="button" class="btn btn-outline btn-sm" style="flex:1;" onclick="volverAlLogin()">Volver</button>
        </div>
      </div>
    </div>

  </div>
</div>
@endsection

@push('scripts')
<script>
  let correoEnVerificacion = '';

  (function verificarSesionPrevia() {
    const u = SmartCoffee.obtenerUsuario();
    if (u && SmartCoffee.obtenerToken()) {
      window.location.href = SmartCoffee.rutaPorRol(u.rol);
    }
  })();

  function mostrarAlerta(texto, tipo = 'danger') {
    const el = document.getElementById('alerta-auth');
    el.className = `alert alert-${tipo}`;
    el.textContent = texto;
    el.classList.remove('hidden');
  }

  function limpiarAlerta() {
    document.getElementById('alerta-auth').classList.add('hidden');
  }

  function cambiarTab(tab) {
    limpiarAlerta();
    document.getElementById('panel-verificacion').classList.add('hidden');
    document.getElementById('tab-login').classList.toggle('active', tab === 'login');
    document.getElementById('tab-registro').classList.toggle('active', tab === 'registro');
    document.getElementById('form-login').classList.toggle('hidden', tab !== 'login');
    document.getElementById('form-registro').classList.toggle('hidden', tab !== 'registro');
  }

  function actualizarCampoValidacion() {
    const tipo = document.getElementById('reg-tipo').value;
    document.getElementById('grupo-codigo-est').classList.toggle('hidden', tipo !== 'ESTUDIANTE');
    document.getElementById('grupo-cedula').classList.toggle('hidden', tipo !== 'DOCENTE' && tipo !== 'ADMINISTRATIVO');
  }

  function cargarStaff(correo, clave) {
    cambiarTab('login');
    document.getElementById('login-correo').value = correo;
    document.getElementById('login-clave').value = clave;
    SmartCoffee.mostrarToast('Credenciales de personal cargadas. Presiona "Ingresar".', 'info');
  }

  async function enviarLogin(e) {
    e.preventDefault();
    limpiarAlerta();
    const correo = document.getElementById('login-correo').value.trim();
    const clave = document.getElementById('login-clave').value;

    try {
      const resp = await SmartCoffee.api.post('/auth/login', { correo, clave });
      SmartCoffee.guardarSesion(resp.token, resp.usuario);
      SmartCoffee.mostrarToast(`Bienvenido, ${resp.usuario.nombre}`, 'success');
      window.location.href = SmartCoffee.rutaPorRol(resp.usuario.rol);
    } catch (err) {
      if (err.data && err.data.codigo_error === 'CORREO_NO_VERIFICADO') {
        correoEnVerificacion = err.data.correo || correo;
        abrirPanelVerificacion(correoEnVerificacion, null);
        mostrarAlerta(err.message, 'warning');
      } else {
        mostrarAlerta(err.message, 'danger');
      }
    }
  }

  async function enviarRegistro(e) {
    e.preventDefault();
    limpiarAlerta();
    if (!document.getElementById('reg-habeas').checked) {
      mostrarAlerta('Debe aceptar el aviso de privacidad y autorizar el tratamiento de datos (Ley 1581 de 2012).', 'warning');
      return;
    }

    const tipo = document.getElementById('reg-tipo').value;
    const payload = {
      nombre: document.getElementById('reg-nombre').value.trim(),
      correo: document.getElementById('reg-correo').value.trim(),
      clave: document.getElementById('reg-clave').value,
      tipo_cliente: tipo,
      codigo_estudiantil: tipo === 'ESTUDIANTE' ? document.getElementById('reg-codigo-est').value.trim() : null,
      cedula: (tipo === 'DOCENTE' || tipo === 'ADMINISTRATIVO') ? document.getElementById('reg-cedula').value.trim() : null,
      aceptacion_habeas_data: true,
    };

    try {
      const resp = await SmartCoffee.api.post('/auth/registro-cliente', payload);
      correoEnVerificacion = resp.correo;
      abrirPanelVerificacion(resp.correo, resp.codigo_sandbox);
      cargarBuzonSandbox();
    } catch (err) {
      mostrarAlerta(err.message, 'danger');
    }
  }

  function abrirPanelVerificacion(correo, codigoSandbox) {
    document.getElementById('form-login').classList.add('hidden');
    document.getElementById('form-registro').classList.add('hidden');
    document.getElementById('panel-verificacion').classList.remove('hidden');
    document.getElementById('verif-correo-label').textContent = correo;

    const caja = document.getElementById('caja-codigo-sandbox');
    if (codigoSandbox) {
      caja.innerHTML = `<strong>Buzón Sandbox SMTP (IC-05):</strong> Tu código de verificación es <span style="font-size:18px;letter-spacing:2px;"><strong>${SmartCoffee.escaparHtml(codigoSandbox)}</strong></span>`;
      caja.classList.remove('hidden');
      document.getElementById('verif-codigo').value = codigoSandbox;
    } else {
      caja.classList.add('hidden');
    }
  }

  async function enviarVerificacion(e) {
    e.preventDefault();
    limpiarAlerta();
    const codigo = document.getElementById('verif-codigo').value.trim();
    try {
      const resp = await SmartCoffee.api.post('/auth/verificar-correo', {
        correo: correoEnVerificacion,
        codigo_verificacion: codigo,
      });
      SmartCoffee.guardarSesion(resp.token, resp.usuario);
      SmartCoffee.mostrarToast('¡Cuenta activada exitosamente!', 'success');
      window.location.href = '/cliente';
    } catch (err) {
      mostrarAlerta(err.message, 'danger');
    }
  }

  async function reenviarCodigo() {
    limpiarAlerta();
    try {
      const resp = await SmartCoffee.api.post('/auth/reenviar-verificacion', { correo: correoEnVerificacion });
      abrirPanelVerificacion(correoEnVerificacion, resp.codigo_sandbox);
      SmartCoffee.mostrarToast(resp.mensaje, 'success');
      cargarBuzonSandbox();
    } catch (err) {
      mostrarAlerta(err.message, 'danger');
    }
  }

  function volverAlLogin() {
    cambiarTab('login');
  }

  async function cargarBuzonSandbox() {
    const cont = document.getElementById('lista-buzon');
    try {
      const resp = await SmartCoffee.api.get('/auth/buzon-sandbox');
      if (!resp.correos || resp.correos.length === 0) {
        cont.innerHTML = '<p>Aún no se han enviado códigos de verificación. Al registrar un cliente nuevo, su código aparecerá aquí.</p>';
        return;
      }
      cont.innerHTML = resp.correos.slice(0, 5).map((m) => `
        <div style="border-bottom:1px dashed var(--borde-suave);padding:7px 0;display:flex;justify-content:space-between;align-items:center;gap:8px;">
          <div>
            <strong>${SmartCoffee.escaparHtml(m.correo)}</strong><br />
            <span style="font-size:11.5px;">${new Date(m.fecha_envio).toLocaleTimeString('es-CO')}</span>
          </div>
          <span class="badge badge-green" style="font-size:13px;letter-spacing:1px;">${SmartCoffee.escaparHtml(m.codigo)}</span>
        </div>
      `).join('');
    } catch {
      cont.innerHTML = '<p>No se pudo consultar el buzón sandbox.</p>';
    }
  }

  cargarBuzonSandbox();
</script>
@endpush
