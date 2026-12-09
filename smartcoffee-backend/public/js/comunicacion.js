/**
 * Paquete ui.comunicacion (Capa 1: Presentación Web).
 * - ClienteAPIRest: Consumo exclusivo de API RESTful (HTTPS/JSON + JWT Bearer — IC-01).
 * - ClienteWebSocket: Suscripción bidireccional en tiempo real con reconexión automática (IC-02).
 */

window.SmartCoffee = (() => {
  const TOKEN_KEY = 'smartcoffee_jwt_token';
  const USER_KEY = 'smartcoffee_usuario';

  function formatoCOP(valor) {
    return new Intl.NumberFormat('es-CO', {
      style: 'currency',
      currency: 'COP',
      maximumFractionDigits: 0,
    }).format(Number(valor || 0));
  }

  function formatearHora12(hora24) {
    if (!hora24) return '--';
    const [hRaw, mRaw] = String(hora24).split(':');
    const h24 = Number(hRaw || 0);
    const min = String(Number(mRaw || 0)).padStart(2, '0');
    const sufijo = h24 >= 12 ? 'p.m.' : 'a.m.';
    const h12 = h24 % 12 === 0 ? 12 : h24 % 12;
    return `${h12}:${min} ${sufijo}`;
  }

  function mostrarToast(mensaje, tipo = 'info', duracionMs = 4000) {
    const cont = document.getElementById('toast-container');
    if (!cont) return;
    const el = document.createElement('div');
    el.className = `toast ${tipo}`;
    el.textContent = mensaje;
    cont.appendChild(el);
    setTimeout(() => el.remove(), duracionMs);
  }

  function guardarSesion(token, usuario) {
    localStorage.setItem(TOKEN_KEY, token);
    localStorage.setItem(USER_KEY, JSON.stringify(usuario));
  }

  function obtenerToken() {
    return localStorage.getItem(TOKEN_KEY);
  }

  function obtenerUsuario() {
    try {
      const raw = localStorage.getItem(USER_KEY);
      return raw ? JSON.parse(raw) : null;
    } catch {
      return null;
    }
  }

  function cerrarSesion() {
    localStorage.removeItem(TOKEN_KEY);
    localStorage.removeItem(USER_KEY);
    window.location.href = '/';
  }

  function rutaPorRol(rol) {
    switch (rol) {
      case 'ADMINISTRADOR_GENERAL': return '/admin';
      case 'PERSONAL_COCINA': return '/cocina';
      case 'DESPACHADOR': return '/despacho';
      case 'CLIENTE': return '/cliente';
      default: return '/';
    }
  }

  function exigirRol(rolesPermitidos) {
    const token = obtenerToken();
    const usuario = obtenerUsuario();
    if (!token || !usuario) {
      window.location.href = '/';
      return null;
    }
    if (rolesPermitidos && rolesPermitidos.length > 0 && !rolesPermitidos.includes(usuario.rol)) {
      mostrarToast(`Acceso restringido por RBAC (rol actual: ${usuario.rol}). Redirigiendo...`, 'error');
      setTimeout(() => {
        window.location.href = rutaPorRol(usuario.rol);
      }, 900);
      return null;
    }
    const pill = document.getElementById('topbar-user-area');
    if (pill) {
      pill.innerHTML = `
        <span class="user-pill">
          <span>${escaparHtml(usuario.nombre)}</span>
          <span class="role-chip">${escaparHtml(usuario.rol)}</span>
        </span>
        <button class="btn btn-ghost btn-sm" onclick="SmartCoffee.cerrarSesion()">Cerrar Sesión</button>
      `;
    }
    return usuario;
  }

  function escaparHtml(str) {
    return String(str ?? '')
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#39;');
  }

  class ClienteAPIRest {
    async request(metodo, ruta, cuerpo = null) {
      const headers = {
        'Accept': 'application/json',
        'Content-Type': 'application/json',
      };
      const token = obtenerToken();
      if (token) {
        headers['Authorization'] = `Bearer ${token}`;
      }

      const opciones = { method: metodo, headers };
      if (cuerpo !== null && metodo !== 'GET') {
        opciones.body = JSON.stringify(cuerpo);
      }

      const resp = await fetch(`/api${ruta}`, opciones);
      let data = {};
      try {
        data = await resp.json();
      } catch {
        data = { mensaje: 'Respuesta inválida del servidor.' };
      }

      if (!resp.ok) {
        const primerError = data.errors || data.errores
          ? Object.values(data.errors || data.errores).flat()[0]
          : null;
        const err = new Error(primerError || data.mensaje || data.message || `Error HTTP ${resp.status}`);
        err.status = resp.status;
        err.data = data;
        throw err;
      }

      return data;
    }

    get(ruta) { return this.request('GET', ruta); }
    post(ruta, cuerpo = {}) { return this.request('POST', ruta, cuerpo); }
    put(ruta, cuerpo = {}) { return this.request('PUT', ruta, cuerpo); }
    patch(ruta, cuerpo = {}) { return this.request('PATCH', ruta, cuerpo); }
  }

  class ClienteWebSocket {
    constructor(canales, onEvento) {
      this.canales = canales || [];
      this.onEvento = onEvento;
      this.ws = null;
      this.reintentos = 0;
      this.detenido = false;
      this.conectar();
    }

    obtenerUrlWS() {
      const proto = window.location.protocol === 'https:' ? 'wss:' : 'ws:';
      const host = window.location.hostname || 'localhost';
      const qs = this.canales.length ? `?canales=${encodeURIComponent(this.canales.join(','))}` : '';
      return `${proto}//${host}:8080${qs}`;
    }

    actualizarIndicador(online) {
      const badge = document.getElementById('ws-status-badge');
      if (!badge) return;
      badge.className = online ? 'badge-ws online' : 'badge-ws';
      badge.innerHTML = `<span class="dot"></span> ${online ? 'Tiempo Real (WSS) Activo' : 'Reconectando WSS...'}`;
    }

    conectar() {
      if (this.detenido) return;
      try {
        this.ws = new WebSocket(this.obtenerUrlWS());
      } catch {
        this.programarReconexion();
        return;
      }

      this.ws.onopen = () => {
        this.reintentos = 0;
        this.actualizarIndicador(true);
        if (this.canales.length > 0) {
          this.ws.send(JSON.stringify({ tipo: 'suscribir', canales: this.canales }));
        }
      };

      this.ws.onmessage = (e) => {
        try {
          const msg = JSON.parse(e.data);
          if (msg.evento && this.onEvento) {
            this.onEvento(msg.evento, msg.datos || {}, msg.canal || null);
          }
        } catch {}
      };

      this.ws.onclose = () => {
        this.actualizarIndicador(false);
        this.programarReconexion();
      };

      this.ws.onerror = () => {
        this.actualizarIndicador(false);
      };
    }

    programarReconexion() {
      if (this.detenido) return;
      this.reintentos++;
      const espera = Math.min(8000, 1500 * this.reintentos);
      setTimeout(() => this.conectar(), espera);
    }

    cerrar() {
      this.detenido = true;
      if (this.ws) this.ws.close();
    }
  }

  return {
    api: new ClienteAPIRest(),
    conectarWS: (canales, cb) => new ClienteWebSocket(canales, cb),
    formatoCOP,
    formatearHora12,
    mostrarToast,
    guardarSesion,
    obtenerToken,
    obtenerUsuario,
    cerrarSesion,
    rutaPorRol,
    exigirRol,
    escaparHtml,
  };
})();
