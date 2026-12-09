import React, { useEffect, useRef, useState } from 'react';
import {
  ActivityIndicator,
  Image,
  Modal,
  ScrollView,
  StyleSheet,
  Text,
  TouchableOpacity,
  View,
} from 'react-native';
import QRCode from 'react-native-qrcode-svg';
import { apiClient, UsuarioSesion } from '../../services/apiClient';
import { ClienteWebSocket } from '../../services/wsClient';
import { BRAND_IMAGES, COLORS, formatoCOP } from '../../theme';

interface Props {
  usuario: UsuarioSesion;
  onCerrarSesion: () => void;
}

/**
 * Capa 1A (ui.movil): VistaMenuYReserva — Rediseño SmartCoffee UDC (CUS-02, 03, 04 y 05).
 */
export function VistaMenuYReserva({ usuario, onCerrarSesion }: Props) {
  const [pestana, setPestana] = useState<'menu' | 'reserva'>('menu');
  const [wsConectado, setWsConectado] = useState(false);
  const [cargando, setCargando] = useState(true);
  const [procesando, setProcesando] = useState(false);
  const [mensaje, setMensaje] = useState<{ tipo: 'ok' | 'error' | 'info'; texto: string } | null>(null);

  const [menu, setMenu] = useState<any>(null);
  const [idPlatoSel, setIdPlatoSel] = useState<number | null>(null);
  const [idFranjaSel, setIdFranjaSel] = useState<number | null>(null);

  const [reservaActual, setReservaActual] = useState<any>(null);
  const [segundosRestantes, setSegundosRestantes] = useState<number>(0);
  const [medioPagoSel, setMedioPagoSel] = useState<string>('PSE');
  const [pasarelaModal, setPasarelaModal] = useState<any>(null);

  const wsRef = useRef<ClienteWebSocket | null>(null);

  async function cargarDatos() {
    try {
      const [respMenu, respRes] = await Promise.all([
        apiClient.get('/menu/hoy'),
        apiClient.get('/reservas/mia'),
      ]);
      setMenu(respMenu);
      setReservaActual(respRes.reserva_actual);
      if (respRes.reserva_actual?.estado === 'PENDIENTE_PAGO') {
        setSegundosRestantes(Number(respRes.reserva_actual.segundos_restantes || 0));
      }
      if (respRes.reserva_actual?.medios_pago_locales?.length) {
        setMedioPagoSel(respRes.reserva_actual.medios_pago_locales[0]);
      }
    } catch (err: any) {
      setMensaje({ tipo: 'error', texto: err.message || 'Error cargando información del menú.' });
    } finally {
      setCargando(false);
    }
  }

  useEffect(() => {
    cargarDatos();
    wsRef.current = new ClienteWebSocket(
      ['cupos', `cliente:${usuario.id_persona}`],
      (evento, datos) => {
        if (evento === 'cupos_actualizados') {
          setMenu((prev: any) => {
            if (!prev || !prev.disponible || prev.id_menu !== datos.id_menu) return prev;
            const platos = prev.platos.map((p: any) =>
              p.id_plato === datos.id_plato
                ? { ...p, cupo_disponible: datos.cupo_plato_disponible, agotado: datos.cupo_plato_disponible <= 0 }
                : p
            );
            const franjas = prev.franjas.map((f: any) =>
              f.id_franja === datos.id_franja
                ? { ...f, cupo_disponible: datos.cupo_franja_disponible, agotada: datos.cupo_franja_disponible <= 0 }
                : f
            );
            return { ...prev, platos, franjas };
          });
        } else if (evento === 'menu_publicado') {
          cargarDatos();
        } else if (evento === 'resultado_pago') {
          if (datos.estado_pago === 'APROBADO') {
            setMensaje({ tipo: 'ok', texto: '¡Pago aprobado! Tu ticket electrónico y código QR están listos.' });
            setPasarelaModal(null);
            cargarDatos().then(() => setPestana('reserva'));
          } else {
            setMensaje({ tipo: 'error', texto: datos.motivo || 'Pago rechazado. El cupo fue liberado.' });
            setPasarelaModal(null);
            cargarDatos();
          }
        }
      },
      setWsConectado
    );

    return () => wsRef.current?.cerrar();
  }, [usuario.id_persona]);

  useEffect(() => {
    if (reservaActual?.estado !== 'PENDIENTE_PAGO') return;
    const id = setInterval(() => {
      setSegundosRestantes((s) => {
        if (s <= 1) {
          clearInterval(id);
          cargarDatos();
          return 0;
        }
        return s - 1;
      });
    }, 1000);
    return () => clearInterval(id);
  }, [reservaActual?.id_reserva, reservaActual?.estado]);

  async function crearReserva() {
    if (!idPlatoSel || !idFranjaSel) return;
    setMensaje(null);
    setProcesando(true);
    try {
      const resp = await apiClient.post('/reservas', { id_plato: idPlatoSel, id_franja: idFranjaSel });
      setMensaje({ tipo: 'ok', texto: resp.mensaje });
      setIdPlatoSel(null);
      setIdFranjaSel(null);
      await cargarDatos();
      setPestana('reserva');
    } catch (err: any) {
      setMensaje({ tipo: 'error', texto: err.message });
      await cargarDatos();
    } finally {
      setProcesando(false);
    }
  }

  async function iniciarPago() {
    if (!reservaActual) return;
    setMensaje(null);
    setProcesando(true);
    try {
      const resp = await apiClient.post('/pagos/iniciar', {
        id_reserva: reservaActual.id_reserva,
        metodo_pago_local: medioPagoSel,
      });
      setPasarelaModal(resp);
    } catch (err: any) {
      setMensaje({ tipo: 'error', texto: err.message });
    } finally {
      setProcesando(false);
    }
  }

  async function responderPasarela(estado: 'APROBADO' | 'RECHAZADO') {
    if (!pasarelaModal) return;
    setProcesando(true);
    try {
      const firma = estado === 'APROBADO' ? pasarelaModal.firma_aprobacion : pasarelaModal.firma_rechazo;
      await apiClient.post('/pagos/webhook', {
        referencia_unica: pasarelaModal.referencia_unica,
        estado_pago: estado,
        firma,
      });
      setPasarelaModal(null);
      await cargarDatos();
      setPestana('reserva');
    } catch (err: any) {
      setMensaje({ tipo: 'error', texto: err.message });
    } finally {
      setProcesando(false);
    }
  }

  function simularWebhookAsincrono() {
    if (!pasarelaModal) return;
    const ref = pasarelaModal.referencia_unica;
    const firma = pasarelaModal.firma_aprobacion;
    setPasarelaModal(null);
    setMensaje({
      tipo: 'info',
      texto: 'Flujo Alternativo 4a: el webhook asíncrono llegará en 3 segundos...',
    });
    setTimeout(() => {
      apiClient.post('/pagos/webhook', { referencia_unica: ref, estado_pago: 'APROBADO', firma }).catch(() => {});
    }, 3000);
  }

  const mm = String(Math.floor(segundosRestantes / 60)).padStart(2, '0');
  const ss = String(segundosRestantes % 60).padStart(2, '0');
  const bloqueadoReserva = !menu?.habilitado_reserva || menu?.ya_tiene_reserva_hoy;
  const platosBuffet = (menu?.platos || []).filter((p: any) => p.categoria === 'BUFFET');
  const platosEspeciales = (menu?.platos || []).filter((p: any) => p.categoria === 'PEDIDO_ESPECIAL');

  return (
    <View style={styles.root}>
      {/* Encabezado Ink & Mascota */}
      <View style={styles.header}>
        <View style={styles.headerTop}>
          <View style={{ flexDirection: 'row', alignItems: 'center', gap: 10, flex: 1 }}>
            <View style={styles.avatarBox}>
              <Image source={BRAND_IMAGES.patitas} style={{ width: 38, height: 38 }} resizeMode="contain" />
            </View>
            <View style={{ flex: 1 }}>
              <Text style={styles.headerTitle} numberOfLines={1}>SmartCoffee UDC</Text>
              <Text style={styles.headerUser} numberOfLines={1}>Hola, {usuario.nombre}</Text>
            </View>
          </View>
          <TouchableOpacity style={styles.btnSalir} onPress={onCerrarSesion}>
            <Text style={styles.btnSalirTxt}>Salir</Text>
          </TouchableOpacity>
        </View>
        <View style={styles.headerBadges}>
          <View style={styles.tarifaBadge}>
            <Text style={styles.tarifaBadgeTxt}>Tarifa: {usuario.tipo_cliente || 'CLIENTE'}</Text>
          </View>
          {menu?.hora_corte_etiqueta && (
            <View style={styles.corteBadge}>
              <Text style={styles.corteBadgeTxt}>Corte: {menu.hora_corte_etiqueta}</Text>
            </View>
          )}
          <View style={[styles.wsBadge, wsConectado && styles.wsBadgeOn]}>
            <Text style={styles.wsBadgeTxt}>{wsConectado ? '● WSS Vivo' : '○ Reconectando'}</Text>
          </View>
        </View>
      </View>

      {/* Tabs */}
      <View style={styles.tabs}>
        <TouchableOpacity
          style={[styles.tabBtn, pestana === 'menu' && styles.tabBtnActive]}
          onPress={() => setPestana('menu')}
        >
          <Text style={[styles.tabTxt, pestana === 'menu' && styles.tabTxtActive]}>Menú del Día</Text>
        </TouchableOpacity>
        <TouchableOpacity
          style={[styles.tabBtn, pestana === 'reserva' && styles.tabBtnActive]}
          onPress={() => { setPestana('reserva'); cargarDatos(); }}
        >
          <Text style={[styles.tabTxt, pestana === 'reserva' && styles.tabTxtActive]}>
            Mi Ticket QR {reservaActual?.estado === 'CONFIRMADA' ? '✓' : ''}
          </Text>
        </TouchableOpacity>
      </View>

      <ScrollView contentContainerStyle={styles.scroll}>
        {mensaje && (
          <View style={[styles.alerta, mensaje.tipo === 'error' ? styles.alertaError : mensaje.tipo === 'ok' ? styles.alertaOk : styles.alertaInfo]}>
            <Text style={styles.alertaTxt}>{mensaje.texto}</Text>
          </View>
        )}

        {cargando ? (
          <ActivityIndicator size="large" color={COLORS.tinta} style={{ marginTop: 40 }} />
        ) : pestana === 'menu' ? (
          !menu?.disponible ? (
            <View style={[styles.card, { alignItems: 'center' }]}>
              <Image source={BRAND_IMAGES.clavadista} style={{ width: 96, height: 96, marginBottom: 8 }} resizeMode="contain" />
              <Text style={styles.cardTitle}>Menú no disponible</Text>
              <Text style={[styles.muted, { textAlign: 'center' }]}>{menu?.mensaje}</Text>
            </View>
          ) : (
            <View>
              {menu.aviso_corte && (
                <View style={[styles.alerta, styles.alertaInfo]}>
                  <Text style={styles.alertaTxt}>{menu.aviso_corte}</Text>
                </View>
              )}
              {menu.ya_tiene_reserva_hoy && (
                <View style={[styles.alerta, styles.alertaInfo]}>
                  <Text style={styles.alertaTxt}>
                    Ya tienes una reserva activa hoy (1 por día). Consulta "Mi Ticket QR".
                  </Text>
                </View>
              )}

              <Text style={styles.seccionTitulo}>
                Almuerzos Comunes del Día ({platosBuffet.length} {platosBuffet.length === 1 ? 'opción' : 'opciones'} · Buffet)
              </Text>
              {platosBuffet.map((p: any) => {
                const disabled = bloqueadoReserva || p.agotado;
                const sel = idPlatoSel === p.id_plato && !disabled;
                return (
                  <TouchableOpacity
                    key={p.id_plato}
                    disabled={disabled}
                    style={[styles.platoCard, sel && styles.platoSel, disabled && styles.disabled]}
                    onPress={() => setIdPlatoSel(p.id_plato)}
                  >
                    <View style={{ flex: 1 }}>
                      <Text style={styles.platoNombre}>{p.nombre}</Text>
                      <Text style={styles.mutedSmall}>{p.descripcion}</Text>
                    </View>
                    <View style={{ alignItems: 'flex-end', justifyContent: 'space-between' }}>
                      <View style={styles.pricePill}>
                        <Text style={styles.platoPrecio}>{formatoCOP(p.tarifa)}</Text>
                      </View>
                      <View style={[styles.pill, p.agotado ? styles.pillRed : styles.pillGreen]}>
                        <Text style={p.agotado ? styles.pillRedTxt : styles.pillGreenTxt}>
                          {p.agotado ? 'Agotado' : `${p.cupo_disponible} cupos`}
                        </Text>
                      </View>
                    </View>
                  </TouchableOpacity>
                );
              })}

              <Text style={styles.seccionTitulo}>Especiales — Patacones al Momento</Text>
              {platosEspeciales.map((p: any) => {
                const disabled = bloqueadoReserva || p.agotado;
                const sel = idPlatoSel === p.id_plato && !disabled;
                return (
                  <TouchableOpacity
                    key={p.id_plato}
                    disabled={disabled}
                    style={[styles.platoCard, styles.platoEspecial, sel && styles.platoSel, disabled && styles.disabled]}
                    onPress={() => setIdPlatoSel(p.id_plato)}
                  >
                    <View style={{ flex: 1 }}>
                      <Text style={styles.platoNombre}>{p.nombre}</Text>
                      <Text style={styles.mutedSmall}>{p.descripcion}</Text>
                    </View>
                    <View style={{ alignItems: 'flex-end', justifyContent: 'space-between' }}>
                      <View style={styles.pricePill}>
                        <Text style={styles.platoPrecio}>{formatoCOP(p.tarifa)}</Text>
                      </View>
                      <View style={[styles.pill, p.agotado ? styles.pillRed : styles.pillAmber]}>
                        <Text style={p.agotado ? styles.pillRedTxt : styles.pillAmberTxt}>
                          {p.agotado ? 'Agotado' : `Al momento (${p.cupo_disponible})`}
                        </Text>
                      </View>
                    </View>
                  </TouchableOpacity>
                );
              })}

              <Text style={styles.seccionTitulo}>Franjas Horarias (11:30 a.m. – 1:30 p.m.)</Text>
              {(menu.franjas || []).map((f: any) => {
                const disabled = bloqueadoReserva || f.agotada;
                const sel = idFranjaSel === f.id_franja && !disabled;
                return (
                  <TouchableOpacity
                    key={f.id_franja}
                    disabled={disabled}
                    style={[styles.franjaBtn, sel && styles.franjaSel, disabled && styles.disabled]}
                    onPress={() => setIdFranjaSel(f.id_franja)}
                  >
                    <Text style={[styles.franjaTxt, sel && styles.franjaSelTxt]}>{f.etiqueta}</Text>
                    <Text style={[styles.franjaSub, sel && { color: COLORS.miel }]}>
                      {f.agotada ? 'Agotada' : `${f.cupo_disponible} cupos disponibles`}
                    </Text>
                  </TouchableOpacity>
                );
              })}

              <TouchableOpacity
                style={[styles.btnDark, (!idPlatoSel || !idFranjaSel || bloqueadoReserva) && styles.disabled]}
                disabled={!idPlatoSel || !idFranjaSel || bloqueadoReserva || procesando}
                onPress={crearReserva}
              >
                {procesando ? <ActivityIndicator color={COLORS.crema} /> : <Text style={styles.btnDarkTxt}>Continuar con la Reserva →</Text>}
              </TouchableOpacity>
            </View>
          )
        ) : !reservaActual ? (
          <View style={[styles.card, { alignItems: 'center', paddingVertical: 28 }]}>
            <Image source={BRAND_IMAGES.clavadista} style={{ width: 105, height: 105, marginBottom: 10 }} resizeMode="contain" />
            <Text style={styles.cardTitle}>Sin reservas activas hoy</Text>
            <Text style={[styles.muted, { textAlign: 'center' }]}>Elige uno de los 3 almuerzos comunes o un patacón especial en el Menú del Día.</Text>
            <TouchableOpacity style={[styles.btnPrimary, { width: '100%' }]} onPress={() => setPestana('menu')}>
              <Text style={styles.btnPrimaryTxt}>Ver Menú del Día</Text>
            </TouchableOpacity>
          </View>
        ) : reservaActual.estado === 'PENDIENTE_PAGO' ? (
          <View style={styles.card}>
            <View style={styles.timerBar}>
              <Text style={styles.timerTxt}>⏱ Retención de cupo: {mm}:{ss} min</Text>
            </View>

            <View style={styles.resumenBox}>
              <Text style={styles.resumenLinea}><Text style={styles.bold}>Plato: </Text>{reservaActual.plato.nombre}</Text>
              <Text style={styles.resumenLinea}><Text style={styles.bold}>Franja: </Text>{reservaActual.franja.etiqueta}</Text>
              <Text style={[styles.resumenLinea, { fontSize: 18, marginTop: 4 }]}>
                <Text style={styles.bold}>Total: </Text>{formatoCOP(reservaActual.valor_total)}
              </Text>
            </View>

            <Text style={styles.seccionTitulo}>Medio de Pago Local (CUS-04)</Text>
            {(reservaActual.medios_pago_locales || ['PSE', 'Nequi / Daviplata']).map((m: string) => (
              <TouchableOpacity
                key={m}
                style={[styles.radioRow, medioPagoSel === m && styles.radioRowSel]}
                onPress={() => setMedioPagoSel(m)}
              >
                <View style={[styles.radioDot, medioPagoSel === m && styles.radioDotSel]} />
                <Text style={styles.radioLabel}>{m}</Text>
              </TouchableOpacity>
            ))}

            <TouchableOpacity style={styles.btnPrimary} onPress={iniciarPago} disabled={procesando}>
              {procesando ? <ActivityIndicator color={COLORS.tinta} /> : <Text style={styles.btnPrimaryTxt}>Pagar en Línea →</Text>}
            </TouchableOpacity>
          </View>
        ) : reservaActual.estado === 'CONFIRMADA' || reservaActual.estado === 'ENTREGADA' ? (
          <View style={styles.ticketCard}>
            <View style={styles.ticketTop}>
              <View>
                <Text style={{ color: COLORS.miel, fontSize: 10.5, fontWeight: '800', letterSpacing: 0.8 }}>SMARTCOFFEE UDC · TICKET</Text>
                <Text style={{ color: COLORS.crema, fontSize: 18, fontWeight: '800' }}>
                  {reservaActual.estado === 'ENTREGADA' ? 'Almuerzo Entregado' : 'Reserva Confirmada ✓'}
                </Text>
              </View>
              <View style={styles.ticketMascota}>
                <Image source={BRAND_IMAGES.helado} style={{ width: 40, height: 40 }} resizeMode="contain" />
              </View>
            </View>

            <View style={{ padding: 18, alignItems: 'center' }}>
              <View style={[styles.qrWrap, reservaActual.estado === 'ENTREGADA' && { opacity: 0.35 }]}>
                {reservaActual.comprobante?.codigo_qr_unico ? (
                  <QRCode value={reservaActual.comprobante.codigo_qr_unico} size={200} color={COLORS.tinta} backgroundColor={COLORS.blanco} />
                ) : (
                  <Text style={styles.muted}>Generando QR...</Text>
                )}
              </View>

              <Text style={styles.codigoManualTxt}>
                {reservaActual.comprobante?.codigo_manual || reservaActual.codigo_manual}
              </Text>
              <Text style={styles.mutedSmall}>Código manual · Franja {reservaActual.franja.etiqueta}</Text>

              <View style={[styles.resumenBox, { width: '100%', marginTop: 14 }]}>
                <Text style={styles.resumenLinea}><Text style={styles.bold}>Pedido: </Text>{reservaActual.codigo_unico}</Text>
                <Text style={styles.resumenLinea}><Text style={styles.bold}>Titular: </Text>{usuario.nombre} ({usuario.tipo_cliente})</Text>
                <Text style={styles.resumenLinea}><Text style={styles.bold}>Plato: </Text>{reservaActual.plato.nombre}</Text>
                {reservaActual.plato.es_especial && (
                  <Text style={styles.resumenLinea}><Text style={styles.bold}>Cocina: </Text>{reservaActual.estado_preparacion || 'PENDIENTE'}</Text>
                )}
                <Text style={styles.resumenLinea}><Text style={styles.bold}>Valor: </Text>{formatoCOP(reservaActual.valor_total)} · {reservaActual.pago?.metodo_pago_local}</Text>
                <Text style={styles.resumenLinea}><Text style={styles.bold}>Emitido: </Text>{reservaActual.fecha_hora_creacion}</Text>
              </View>
            </View>
          </View>
        ) : (
          <View style={styles.card}>
            <Text style={styles.cardTitle}>Reserva {reservaActual.estado}</Text>
            <Text style={styles.muted}>El cupo fue liberado. Puedes reservar nuevamente en el Menú del Día.</Text>
            <TouchableOpacity style={styles.btnPrimary} onPress={() => setPestana('menu')}>
              <Text style={styles.btnPrimaryTxt}>Ir al Menú del Día</Text>
            </TouchableOpacity>
          </View>
        )}
      </ScrollView>

      {/* Modal Pasarela Entidad Financiera */}
      <Modal visible={!!pasarelaModal} transparent animationType="slide">
        <View style={styles.modalBackdrop}>
          <View style={styles.modalCard}>
            <Text style={styles.cardTitle}>Entidad Financiera ({pasarelaModal?.metodo_pago_local})</Text>
            <Text style={styles.mutedSmall}>Ref: {pasarelaModal?.referencia_unica}</Text>
            <Text style={{ fontSize: 26, fontWeight: '800', color: COLORS.tinta, marginVertical: 10 }}>
              {formatoCOP(pasarelaModal?.monto)} COP
            </Text>

            <TouchableOpacity
              style={[styles.btnDark, { backgroundColor: COLORS.verdeTxt, borderColor: COLORS.tinta }]}
              onPress={() => responderPasarela('APROBADO')}
              disabled={procesando}
            >
              <Text style={styles.btnDarkTxt}>✓ Autorizar y Aprobar Pago</Text>
            </TouchableOpacity>

            <TouchableOpacity
              style={[styles.btnDark, { backgroundColor: COLORS.rojoTxt, borderColor: COLORS.tinta, marginTop: 8 }]}
              onPress={() => responderPasarela('RECHAZADO')}
              disabled={procesando}
            >
              <Text style={styles.btnDarkTxt}>✕ Simular Rechazo (Libera Cupo)</Text>
            </TouchableOpacity>

            <TouchableOpacity
              style={[styles.btnOutlineFull, { marginTop: 8 }]}
              onPress={simularWebhookAsincrono}
              disabled={procesando}
            >
              <Text style={{ color: COLORS.tinta, fontWeight: '800', fontSize: 13 }}>⏱ Simular Flujo Alt 4a (Webhook 3s)</Text>
            </TouchableOpacity>

            <TouchableOpacity style={{ marginTop: 12, alignItems: 'center' }} onPress={() => setPasarelaModal(null)}>
              <Text style={{ color: COLORS.textoSuave, fontWeight: '700' }}>Cerrar sin pagar</Text>
            </TouchableOpacity>
          </View>
        </View>
      </Modal>
    </View>
  );
}

const styles = StyleSheet.create({
  root: { flex: 1, backgroundColor: COLORS.crema },
  header: { backgroundColor: COLORS.tinta, paddingTop: 36, paddingBottom: 14, paddingHorizontal: 16, borderBottomWidth: 3, borderBottomColor: COLORS.miel },
  headerTop: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', gap: 10 },
  avatarBox: { width: 44, height: 44, borderRadius: 13, backgroundColor: COLORS.crema, borderWidth: 2, borderColor: COLORS.miel, alignItems: 'center', justifyContent: 'center' },
  headerTitle: { color: COLORS.crema, fontSize: 18, fontWeight: '800' },
  headerUser: { color: '#E4D3B8', fontSize: 12.5 },
  headerBadges: { flexDirection: 'row', gap: 7, marginTop: 10, flexWrap: 'wrap' },
  tarifaBadge: { backgroundColor: COLORS.miel, paddingHorizontal: 10, paddingVertical: 4, borderRadius: 999 },
  tarifaBadgeTxt: { color: COLORS.tinta, fontSize: 11, fontWeight: '800' },
  corteBadge: { backgroundColor: 'rgba(253,246,231,0.16)', paddingHorizontal: 10, paddingVertical: 4, borderRadius: 999 },
  corteBadgeTxt: { color: COLORS.crema, fontSize: 11, fontWeight: '700' },
  wsBadge: { backgroundColor: 'rgba(255,255,255,0.14)', paddingHorizontal: 10, paddingVertical: 4, borderRadius: 999 },
  wsBadgeOn: { backgroundColor: 'rgba(34,197,94,0.28)' },
  wsBadgeTxt: { color: COLORS.crema, fontSize: 11, fontWeight: '700' },
  btnSalir: { backgroundColor: 'rgba(253,246,231,0.18)', paddingHorizontal: 12, paddingVertical: 6, borderRadius: 9 },
  btnSalirTxt: { color: COLORS.crema, fontWeight: '800', fontSize: 12 },
  tabs: { flexDirection: 'row', backgroundColor: COLORS.cremaSuave, margin: 12, borderRadius: 13, padding: 4, borderWidth: 2, borderColor: COLORS.tinta },
  tabBtn: { flex: 1, paddingVertical: 9, borderRadius: 9, alignItems: 'center' },
  tabBtnActive: { backgroundColor: COLORS.tinta },
  tabTxt: { fontWeight: '800', color: COLORS.textoSuave, fontSize: 13 },
  tabTxtActive: { color: COLORS.crema },
  scroll: { paddingHorizontal: 14, paddingBottom: 32 },
  seccionTitulo: { fontSize: 14, fontWeight: '800', color: COLORS.tinta, marginTop: 14, marginBottom: 8 },
  platoCard: {
    flexDirection: 'row',
    gap: 10,
    backgroundColor: COLORS.blanco,
    borderWidth: 2,
    borderColor: COLORS.tinta,
    borderRadius: 14,
    padding: 13,
    marginBottom: 9,
  },
  platoEspecial: { backgroundColor: COLORS.cremaCard },
  platoSel: { backgroundColor: COLORS.mielSuave, borderColor: COLORS.tinta },
  platoNombre: { fontSize: 15, fontWeight: '800', color: COLORS.tinta },
  pricePill: { backgroundColor: COLORS.crema, borderWidth: 1.5, borderColor: COLORS.tinta, paddingHorizontal: 9, paddingVertical: 2, borderRadius: 999, marginBottom: 6 },
  platoPrecio: { fontSize: 14.5, fontWeight: '800', color: COLORS.tinta },
  muted: { color: COLORS.textoSuave, fontSize: 13 },
  mutedSmall: { color: COLORS.textoSuave, fontSize: 11.8, marginTop: 3 },
  pill: { paddingHorizontal: 8, paddingVertical: 3, borderRadius: 999 },
  pillGreen: { backgroundColor: COLORS.verdeBg },
  pillGreenTxt: { color: COLORS.verdeTxt, fontSize: 10.5, fontWeight: '800' },
  pillAmber: { backgroundColor: COLORS.ambarBg },
  pillAmberTxt: { color: COLORS.ambarTxt, fontSize: 10.5, fontWeight: '800' },
  pillRed: { backgroundColor: COLORS.rojoBg },
  pillRedTxt: { color: COLORS.rojoTxt, fontSize: 10.5, fontWeight: '800' },
  franjaBtn: {
    backgroundColor: COLORS.blanco,
    borderWidth: 2,
    borderColor: COLORS.tinta,
    borderRadius: 12,
    paddingVertical: 11,
    paddingHorizontal: 14,
    marginBottom: 8,
    flexDirection: 'row',
    justifyContent: 'space-between',
    alignItems: 'center',
  },
  franjaSel: { backgroundColor: COLORS.tinta },
  franjaTxt: { fontWeight: '800', color: COLORS.tinta, fontSize: 13.5 },
  franjaSelTxt: { color: COLORS.crema },
  franjaSub: { fontSize: 11.5, fontWeight: '700', color: COLORS.textoSuave },
  disabled: { opacity: 0.48 },
  card: { backgroundColor: COLORS.blanco, borderRadius: 18, padding: 16, borderWidth: 2, borderColor: COLORS.tinta },
  cardTitle: { fontSize: 18, fontWeight: '800', color: COLORS.tinta, marginBottom: 6 },
  ticketCard: { backgroundColor: COLORS.blanco, borderRadius: 20, borderWidth: 2.5, borderColor: COLORS.tinta, overflow: 'hidden' },
  ticketTop: { backgroundColor: COLORS.tinta, padding: 15, flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' },
  ticketMascota: { width: 48, height: 48, borderRadius: 12, backgroundColor: COLORS.crema, borderWidth: 2, borderColor: COLORS.miel, alignItems: 'center', justifyContent: 'center' },
  timerBar: { backgroundColor: COLORS.miel, borderWidth: 2, borderColor: COLORS.tinta, borderRadius: 11, paddingVertical: 10, alignItems: 'center', marginBottom: 14 },
  timerTxt: { color: COLORS.tinta, fontWeight: '800', fontSize: 15 },
  resumenBox: { backgroundColor: COLORS.cremaCard, borderWidth: 1.5, borderColor: COLORS.bordeSuave, borderRadius: 12, padding: 13 },
  resumenLinea: { fontSize: 13, color: COLORS.texto, marginBottom: 4 },
  bold: { fontWeight: '800', color: COLORS.tinta },
  radioRow: { flexDirection: 'row', alignItems: 'center', gap: 10, borderWidth: 2, borderColor: COLORS.tinta, borderRadius: 11, padding: 12, marginBottom: 8, backgroundColor: COLORS.blanco },
  radioRowSel: { backgroundColor: COLORS.mielSuave },
  radioDot: { width: 18, height: 18, borderRadius: 9, borderWidth: 2, borderColor: COLORS.tinta },
  radioDotSel: { backgroundColor: COLORS.tinta },
  radioLabel: { fontSize: 14, fontWeight: '800', color: COLORS.tinta },
  btnDark: { backgroundColor: COLORS.tinta, borderWidth: 2, borderColor: COLORS.tinta, borderRadius: 12, paddingVertical: 14, alignItems: 'center', marginTop: 10 },
  btnDarkTxt: { color: COLORS.crema, fontWeight: '800', fontSize: 15 },
  btnPrimary: { backgroundColor: COLORS.miel, borderWidth: 2, borderColor: COLORS.tinta, borderRadius: 12, paddingVertical: 14, alignItems: 'center', marginTop: 12 },
  btnPrimaryTxt: { color: COLORS.tinta, fontWeight: '800', fontSize: 15 },
  btnOutlineFull: { borderWidth: 2, borderColor: COLORS.tinta, borderRadius: 12, paddingVertical: 12, alignItems: 'center' },
  qrWrap: { marginVertical: 12, padding: 14, backgroundColor: COLORS.blanco, borderRadius: 16, borderWidth: 2, borderColor: COLORS.tinta },
  codigoManualTxt: { fontSize: 22, fontWeight: '800', color: COLORS.tinta, letterSpacing: 1.5 },
  alerta: { padding: 11, borderRadius: 11, marginBottom: 10, borderWidth: 2 },
  alertaError: { backgroundColor: COLORS.rojoBg, borderColor: COLORS.rojoTxt },
  alertaOk: { backgroundColor: COLORS.verdeBg, borderColor: COLORS.verdeTxt },
  alertaInfo: { backgroundColor: COLORS.mielSuave, borderColor: COLORS.tinta },
  alertaTxt: { color: COLORS.texto, fontSize: 12.5, fontWeight: '700' },
  modalBackdrop: { flex: 1, backgroundColor: 'rgba(25,21,18,0.65)', justifyContent: 'center', padding: 20 },
  modalCard: { backgroundColor: COLORS.blanco, borderRadius: 18, padding: 20, borderWidth: 2.5, borderColor: COLORS.tinta },
});
