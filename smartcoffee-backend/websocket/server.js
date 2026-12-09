/**
 * Proceso P2: Servidor WebSocket (WebSocketServer — IC-02).
 * Mantiene conexiones persistentes con salas por canal:
 *   - cupos
 *   - cocina_especiales
 *   - despacho_franja
 *   - cliente:{idPersona}
 * Recibe eventos de ServicioTiempoRealWS (Laravel P1/P3) vía HTTP POST /emit.
 */
const http = require('http');
const { WebSocketServer } = require('ws');

const PORT = Number(process.env.WS_PORT || 8080);
const HOST = process.env.WS_HOST || '0.0.0.0';

// Mapa de canal -> Set<WebSocket>
const salas = new Map();

function suscribir(ws, canales) {
  if (!Array.isArray(canales)) return;
  for (const canal of canales) {
    const limpio = String(canal || '').trim();
    if (!limpio) continue;
    if (!salas.has(limpio)) salas.set(limpio, new Set());
    salas.get(limpio).add(ws);
    ws._canales.add(limpio);
  }
}

function limpiarCliente(ws) {
  for (const canal of ws._canales) {
    const conjunto = salas.get(canal);
    if (conjunto) {
      conjunto.delete(ws);
      if (conjunto.size === 0) salas.delete(canal);
    }
  }
  ws._canales.clear();
}

function difundir(canal, evento, datos) {
  const conjunto = salas.get(canal);
  if (!conjunto || conjunto.size === 0) return 0;

  const mensaje = JSON.stringify({
    canal,
    evento,
    datos,
    enviado_en: new Date().toISOString(),
  });

  let enviados = 0;
  for (const cliente of conjunto) {
    if (cliente.readyState === 1) {
      cliente.send(mensaje);
      enviados++;
    }
  }
  return enviados;
}

const httpServer = http.createServer((req, res) => {
  res.setHeader('Access-Control-Allow-Origin', '*');
  res.setHeader('Access-Control-Allow-Methods', 'GET, POST, OPTIONS');
  res.setHeader('Access-Control-Allow-Headers', 'Content-Type');

  if (req.method === 'OPTIONS') {
    res.writeHead(204);
    res.end();
    return;
  }

  if (req.method === 'GET' && req.url === '/salud') {
    const resumenSalas = {};
    for (const [canal, set] of salas.entries()) {
      resumenSalas[canal] = set.size;
    }
    res.writeHead(200, { 'Content-Type': 'application/json' });
    res.end(JSON.stringify({
      estado: 'ok',
      servicio: 'SmartCoffee UDC WebSocketServer (P2)',
      clientes_conectados: wss.clients.size,
      salas: resumenSalas,
    }));
    return;
  }

  if (req.method === 'POST' && req.url === '/emit') {
    let body = '';
    req.on('data', (chunk) => { body += chunk; });
    req.on('end', () => {
      try {
        const { canal, evento, datos } = JSON.parse(body || '{}');
        if (!canal || !evento) {
          res.writeHead(400, { 'Content-Type': 'application/json' });
          res.end(JSON.stringify({ error: true, mensaje: 'Faltan campos canal o evento' }));
          return;
        }
        const receptores = difundir(canal, evento, datos || {});
        console.log(`[WS-EMIT] canal=${canal} evento=${evento} receptores=${receptores}`);
        res.writeHead(200, { 'Content-Type': 'application/json' });
        res.end(JSON.stringify({ ok: true, canal, evento, receptores }));
      } catch (err) {
        res.writeHead(400, { 'Content-Type': 'application/json' });
        res.end(JSON.stringify({ error: true, mensaje: err.message }));
      }
    });
    return;
  }

  res.writeHead(404, { 'Content-Type': 'application/json' });
  res.end(JSON.stringify({ error: true, mensaje: 'Ruta no encontrada en WebSocketServer' }));
});

const wss = new WebSocketServer({ server: httpServer });

wss.on('connection', (ws, req) => {
  ws._canales = new Set();
  ws._vivo = true;

  // Permitir suscripción inicial por query string ?canales=cupos,despacho_franja
  try {
    const urlObj = new URL(req.url, `http://${req.headers.host || 'localhost'}`);
    const canalesParam = urlObj.searchParams.get('canales');
    if (canalesParam) {
      suscribir(ws, canalesParam.split(','));
    }
  } catch (_) {}

  ws.send(JSON.stringify({
    evento: 'conectado',
    datos: {
      servicio: 'SmartCoffee UDC WebSocketServer (IC-02)',
      canales: Array.from(ws._canales),
      timestamp: new Date().toISOString(),
    },
  }));

  ws.on('pong', () => { ws._vivo = true; });

  ws.on('message', (raw) => {
    try {
      const msg = JSON.parse(raw.toString());
      if (msg.tipo === 'suscribir') {
        suscribir(ws, msg.canales || (msg.canal ? [msg.canal] : []));
        ws.send(JSON.stringify({
          evento: 'suscripcion_confirmada',
          datos: { canales: Array.from(ws._canales) },
        }));
      } else if (msg.tipo === 'ping') {
        ws.send(JSON.stringify({ evento: 'pong', datos: { timestamp: new Date().toISOString() } }));
      }
    } catch (_) {}
  });

  ws.on('close', () => limpiarCliente(ws));
  ws.on('error', () => limpiarCliente(ws));
});

// Heartbeat cada 30 s para limpiar conexiones huérfanas
const intervalo = setInterval(() => {
  for (const ws of wss.clients) {
    if (ws._vivo === false) {
      limpiarCliente(ws);
      ws.terminate();
      continue;
    }
    ws._vivo = false;
    ws.ping();
  }
}, 30000);

wss.on('close', () => clearInterval(intervalo));

httpServer.listen(PORT, HOST, () => {
  console.log(`[SmartCoffee UDC] WebSocketServer (P2) escuchando en ws://${HOST}:${PORT}`);
});
