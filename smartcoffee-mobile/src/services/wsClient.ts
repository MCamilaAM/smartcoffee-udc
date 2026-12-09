import { obtenerBaseWsUrl } from './apiClient';

/**
 * Paquete ui.comunicacion — ClienteWebSocket (IC-02).
 * Suscripción en tiempo real a WebSocketServer (P2) con reconexión automática.
 */
export class ClienteWebSocket {
  private ws: WebSocket | null = null;
  private detenido = false;
  private reintentos = 0;
  private timer: any = null;

  constructor(
    private canales: string[],
    private onEvento: (evento: string, datos: any, canal?: string) => void,
    private onEstado?: (conectado: boolean) => void
  ) {
    this.conectar();
  }

  private conectar() {
    if (this.detenido) return;
    const qs = this.canales.length ? `?canales=${encodeURIComponent(this.canales.join(','))}` : '';
    const url = `${obtenerBaseWsUrl()}${qs}`;

    try {
      this.ws = new WebSocket(url);
    } catch {
      this.programarReconexion();
      return;
    }

    this.ws.onopen = () => {
      this.reintentos = 0;
      this.onEstado?.(true);
      if (this.canales.length > 0 && this.ws?.readyState === 1) {
        this.ws.send(JSON.stringify({ tipo: 'suscribir', canales: this.canales }));
      }
    };

    this.ws.onmessage = (event) => {
      try {
        const msg = JSON.parse(String(event.data));
        if (msg.evento) {
          this.onEvento(msg.evento, msg.datos || {}, msg.canal);
        }
      } catch {}
    };

    this.ws.onclose = () => {
      this.onEstado?.(false);
      this.programarReconexion();
    };

    this.ws.onerror = () => {
      this.onEstado?.(false);
    };
  }

  private programarReconexion() {
    if (this.detenido) return;
    this.reintentos++;
    const espera = Math.min(8000, 1500 * this.reintentos);
    this.timer = setTimeout(() => this.conectar(), espera);
  }

  cerrar() {
    this.detenido = true;
    if (this.timer) clearTimeout(this.timer);
    if (this.ws) {
      try {
        this.ws.close();
      } catch {}
    }
  }
}
