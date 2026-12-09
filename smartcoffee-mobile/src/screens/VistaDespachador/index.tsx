import React, { useEffect, useRef, useState } from 'react';
import {
  ActivityIndicator,
  Image,
  ScrollView,
  StyleSheet,
  Text,
  TextInput,
  TouchableOpacity,
  View,
} from 'react-native';
import { LectorCamaraQR } from '../../components/LectorCamaraQR';
import { apiClient, UsuarioSesion } from '../../services/apiClient';
import { ClienteWebSocket } from '../../services/wsClient';
import { BRAND_IMAGES, COLORS, formatoCOP } from '../../theme';

interface Props {
  usuario: UsuarioSesion;
  onCerrarSesion: () => void;
}

/**
 * Capa 1A (ui.movil): VistaDespachador — Rediseño SmartCoffee UDC (CUS-07, 08 y 10).
 */
export function VistaDespachador({ usuario, onCerrarSesion }: Props) {
  const [pestana, setPestana] = useState<'escaner' | 'alistamiento'>('escaner');
  const [camaraActiva, setCamaraActiva] = useState(false);
  const [codigoInput, setCodigoInput] = useState('');
  const [wsConectado, setWsConectado] = useState(false);
  const [validando, setValidando] = useState(false);
  const [resultado, setResultado] = useState<any>(null);
  const [alistamiento, setAlistamiento] = useState<any>(null);
  const [confirmando, setConfirmando] = useState(false);
  const [banner, setBanner] = useState<string | null>(null);

  const wsRef = useRef<ClienteWebSocket | null>(null);

  async function cargarAlistamiento() {
    try {
      const resp = await apiClient.get('/despacho/alistamiento');
      setAlistamiento(resp);
    } catch {}
  }

  useEffect(() => {
    cargarAlistamiento();
    wsRef.current = new ClienteWebSocket(
      ['despacho_franja'],
      (evento, datos) => {
        if (evento === 'estado_preparacion_actualizado' && datos.estado_preparacion === 'LISTO') {
          setBanner(`Cocina marcó LISTO: #${datos.codigo_manual} — ${datos.plato_nombre}`);
        } else if (evento === 'nueva_reserva_confirmada') {
          setBanner(`Nueva reserva confirmada: ${datos.plato_nombre} (${datos.franja_etiqueta})`);
        }
        cargarAlistamiento();
      },
      setWsConectado
    );
    return () => wsRef.current?.cerrar();
  }, []);

  async function validarCodigo(codigoArg?: string) {
    const cod = (codigoArg ?? codigoInput).trim();
    if (!cod) return;
    setValidando(true);
    setResultado(null);
    setCamaraActiva(false);
    try {
      const resp = await apiClient.post('/despacho/validar-qr', { codigo: cod });
      setResultado(resp);
    } catch (err: any) {
      setResultado({ valido: false, motivo: err.message });
    } finally {
      setValidando(false);
    }
  }

  async function confirmarEntrega(idReserva: number) {
    setConfirmando(true);
    try {
      const resp = await apiClient.post(`/despacho/entregar/${idReserva}`, {});
      setCodigoInput('');
      setResultado({ entregada_ok: true, motivo: resp.mensaje, reserva: resp.reserva });
      cargarAlistamiento();
    } catch (err: any) {
      setResultado({ valido: false, motivo: err.message });
    } finally {
      setConfirmando(false);
    }
  }

  return (
    <View style={styles.root}>
      <View style={styles.header}>
        <View style={styles.headerTop}>
          <View style={{ flexDirection: 'row', alignItems: 'center', gap: 10 }}>
            <View style={styles.avatarBox}>
              <Image source={BRAND_IMAGES.tazaAsomada} style={{ width: 36, height: 36 }} resizeMode="contain" />
            </View>
            <View>
              <Text style={styles.headerTitle}>Modo Despachador</Text>
              <Text style={styles.headerSub}>{usuario.nombre}</Text>
            </View>
          </View>
          <TouchableOpacity style={styles.btnSalir} onPress={onCerrarSesion}>
            <Text style={styles.btnSalirTxt}>Salir</Text>
          </TouchableOpacity>
        </View>
        <View style={[styles.wsBadge, wsConectado && styles.wsBadgeOn]}>
          <Text style={styles.wsBadgeTxt}>{wsConectado ? '● Canal Despacho WSS Activo' : '○ Reconectando...'}</Text>
        </View>
      </View>

      <View style={styles.tabs}>
        <TouchableOpacity
          style={[styles.tabBtn, pestana === 'escaner' && styles.tabBtnActive]}
          onPress={() => setPestana('escaner')}
        >
          <Text style={[styles.tabTxt, pestana === 'escaner' && styles.tabTxtActive]}>Escáner QR</Text>
        </TouchableOpacity>
        <TouchableOpacity
          style={[styles.tabBtn, pestana === 'alistamiento' && styles.tabBtnActive]}
          onPress={() => { setPestana('alistamiento'); cargarAlistamiento(); }}
        >
          <Text style={[styles.tabTxt, pestana === 'alistamiento' && styles.tabTxtActive]}>
            Alistamiento ({alistamiento?.total_pendientes_entrega ?? 0})
          </Text>
        </TouchableOpacity>
      </View>

      <ScrollView contentContainerStyle={styles.scroll} keyboardShouldPersistTaps="handled">
        {banner && (
          <View style={styles.bannerBox}>
            <Text style={styles.bannerTxt}>{banner}</Text>
          </View>
        )}

        {pestana === 'escaner' ? (
          <View style={styles.card}>
            <LectorCamaraQR
              activo={camaraActiva}
              onCodigoDetectado={(cod) => { setCodigoInput(cod); validarCodigo(cod); }}
            />

            <TouchableOpacity style={styles.btnOutline} onPress={() => setCamaraActiva(!camaraActiva)}>
              <Text style={styles.btnOutlineTxt}>
                {camaraActiva ? 'Detener Cámara QR' : 'Activar Cámara QR (IH-01)'}
              </Text>
            </TouchableOpacity>

            <View style={styles.manualRow}>
              <TextInput
                style={styles.inputManual}
                placeholder="Código manual (ej. SC-4829)"
                autoCapitalize="characters"
                value={codigoInput}
                onChangeText={setCodigoInput}
              />
              <TouchableOpacity style={styles.btnValidar} onPress={() => validarCodigo()} disabled={validando}>
                {validando ? <ActivityIndicator color={COLORS.tinta} /> : <Text style={styles.btnPrimaryTxt}>Validar</Text>}
              </TouchableOpacity>
            </View>

            {resultado && (
              <View style={{ marginTop: 14 }}>
                {resultado.entregada_ok ? (
                  <View style={[styles.resBox, styles.resOk]}>
                    <Text style={styles.resOkTitle}>✓ Entrega Registrada (CUS-08)</Text>
                    <Text style={styles.resBody}>{resultado.motivo}</Text>
                  </View>
                ) : resultado.valido ? (
                  <View>
                    <View style={[styles.resBox, styles.resOk]}>
                      <Text style={styles.resOkTitle}>✓ {resultado.motivo}</Text>
                      <Text style={styles.resMeta}>Tiempo: {resultado.tiempo_ms} ms (≤ 2000 ms RNF-02)</Text>
                      {resultado.advertencia_cocina && (
                        <Text style={styles.warnTxt}>{resultado.advertencia_cocina}</Text>
                      )}
                      <View style={{ marginTop: 8 }}>
                        <Text style={styles.resBody}><Text style={styles.bold}>Cliente: </Text>{resultado.reserva.cliente.nombre}</Text>
                        <Text style={styles.resBody}><Text style={styles.bold}>Plato: </Text>{resultado.reserva.plato.nombre} ({resultado.reserva.plato.es_especial ? 'Especial' : 'Común'})</Text>
                        <Text style={styles.resBody}><Text style={styles.bold}>Franja: </Text>{resultado.reserva.franja_horaria.etiqueta} · {formatoCOP(resultado.reserva.valor_total)}</Text>
                      </View>
                    </View>
                    <TouchableOpacity
                      style={styles.btnDark}
                      onPress={() => confirmarEntrega(resultado.reserva.id_reserva)}
                      disabled={confirmando}
                    >
                      {confirmando ? <ActivityIndicator color={COLORS.crema} /> : <Text style={styles.btnDarkTxt}>Confirmar Entrega</Text>}
                    </TouchableOpacity>
                  </View>
                ) : (
                  <View style={[styles.resBox, styles.resErr]}>
                    <Text style={styles.resErrTitle}>✕ Validación Rechazada</Text>
                    <Text style={styles.resBody}>{resultado.motivo}</Text>
                  </View>
                )}
              </View>
            )}
          </View>
        ) : (
          <View>
            {(alistamiento?.franjas || []).map((f: any) => (
              <View key={f.id_franja} style={styles.franjaCard}>
                <View style={styles.franjaHeader}>
                  <Text style={styles.franjaTitle}>{f.etiqueta}</Text>
                  <Text style={styles.franjaCount}>{f.total_confirmadas} confirmadas</Text>
                </View>

                {f.consolidado_platos.length === 0 ? (
                  <Text style={styles.muted}>Sin órdenes confirmadas pendientes.</Text>
                ) : (
                  f.consolidado_platos.map((p: any) => (
                    <View key={p.id_plato} style={styles.consolidadoRow}>
                      <Text style={styles.consolidadoNombre}>
                        {p.nombre} ({p.categoria === 'PEDIDO_ESPECIAL' ? 'Patacón Especial' : 'Común'})
                      </Text>
                      <Text style={styles.consolidadoNum}>{p.confirmados}</Text>
                    </View>
                  ))
                )}

                {f.pedidos_especiales_detalle?.length > 0 && (
                  <View style={{ marginTop: 8, gap: 6 }}>
                    <Text style={{ fontSize: 11.5, fontWeight: '800', color: COLORS.textoSuave }}>
                      Pedidos Especiales en Cocina (tocar para validar):
                    </Text>
                    {f.pedidos_especiales_detalle.map((esp: any) => (
                      <TouchableOpacity
                        key={esp.id_reserva}
                        style={styles.espChip}
                        onPress={() => {
                          setCodigoInput(esp.codigo_manual || '');
                          setPestana('escaner');
                          validarCodigo(esp.codigo_manual || '');
                        }}
                      >
                        <Text style={{ fontWeight: '800', color: COLORS.tinta, fontSize: 12.5 }}>
                          #{esp.codigo_manual} · {esp.plato_nombre}
                        </Text>
                        <Text style={{ fontWeight: '800', fontSize: 11.5, color: esp.estado_preparacion === 'LISTO' ? COLORS.verdeTxt : COLORS.ambarTxt }}>
                          {esp.estado_preparacion}
                        </Text>
                      </TouchableOpacity>
                    ))}
                  </View>
                )}
              </View>
            ))}
          </View>
        )}
      </ScrollView>
    </View>
  );
}

const styles = StyleSheet.create({
  root: { flex: 1, backgroundColor: COLORS.crema },
  header: { backgroundColor: COLORS.tinta, paddingTop: 36, paddingBottom: 14, paddingHorizontal: 16, borderBottomWidth: 3, borderBottomColor: COLORS.miel },
  headerTop: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' },
  avatarBox: { width: 42, height: 42, borderRadius: 12, backgroundColor: COLORS.crema, borderWidth: 2, borderColor: COLORS.miel, alignItems: 'center', justifyContent: 'center' },
  headerTitle: { color: COLORS.crema, fontSize: 18, fontWeight: '800' },
  headerSub: { color: '#E4D3B8', fontSize: 12 },
  btnSalir: { backgroundColor: 'rgba(253,246,231,0.18)', paddingHorizontal: 12, paddingVertical: 6, borderRadius: 9 },
  btnSalirTxt: { color: COLORS.crema, fontWeight: '800', fontSize: 12 },
  wsBadge: { marginTop: 9, alignSelf: 'flex-start', backgroundColor: 'rgba(255,255,255,0.14)', paddingHorizontal: 10, paddingVertical: 4, borderRadius: 999 },
  wsBadgeOn: { backgroundColor: 'rgba(34,197,94,0.28)' },
  wsBadgeTxt: { color: COLORS.crema, fontSize: 11, fontWeight: '700' },
  tabs: { flexDirection: 'row', backgroundColor: COLORS.cremaSuave, margin: 12, borderRadius: 13, padding: 4, borderWidth: 2, borderColor: COLORS.tinta },
  tabBtn: { flex: 1, paddingVertical: 9, borderRadius: 9, alignItems: 'center' },
  tabBtnActive: { backgroundColor: COLORS.tinta },
  tabTxt: { fontWeight: '800', color: COLORS.textoSuave, fontSize: 13 },
  tabTxtActive: { color: COLORS.crema },
  scroll: { paddingHorizontal: 14, paddingBottom: 32 },
  card: { backgroundColor: COLORS.blanco, borderRadius: 18, padding: 16, borderWidth: 2, borderColor: COLORS.tinta },
  btnOutline: { marginTop: 10, borderWidth: 2, borderColor: COLORS.tinta, borderRadius: 11, paddingVertical: 10, alignItems: 'center', backgroundColor: COLORS.cremaCard },
  btnOutlineTxt: { color: COLORS.tinta, fontWeight: '800', fontSize: 13 },
  manualRow: { flexDirection: 'row', gap: 8, marginTop: 12 },
  inputManual: { flex: 1, borderWidth: 2, borderColor: '#D4C5AE', borderRadius: 11, paddingHorizontal: 12, paddingVertical: 10, fontSize: 14.5, fontWeight: '800', color: COLORS.texto },
  btnValidar: { backgroundColor: COLORS.miel, borderWidth: 2, borderColor: COLORS.tinta, borderRadius: 11, paddingHorizontal: 18, justifyContent: 'center' },
  btnPrimaryTxt: { color: COLORS.tinta, fontWeight: '800', fontSize: 14 },
  btnDark: { backgroundColor: COLORS.tinta, borderRadius: 12, paddingVertical: 14, alignItems: 'center', marginTop: 12 },
  btnDarkTxt: { color: COLORS.crema, fontWeight: '800', fontSize: 14.5 },
  resBox: { borderRadius: 13, padding: 14, borderWidth: 2 },
  resOk: { backgroundColor: COLORS.verdeBg, borderColor: COLORS.verdeTxt },
  resErr: { backgroundColor: COLORS.rojoBg, borderColor: COLORS.rojoTxt },
  resOkTitle: { fontWeight: '800', color: COLORS.verdeTxt, fontSize: 15 },
  resErrTitle: { fontWeight: '800', color: COLORS.rojoTxt, fontSize: 15, marginBottom: 4 },
  resMeta: { fontSize: 11.5, color: COLORS.verdeTxt, marginTop: 2, fontWeight: '700' },
  warnTxt: { marginTop: 6, color: COLORS.ambarTxt, fontWeight: '700', fontSize: 12.5 },
  resBody: { fontSize: 13, color: COLORS.texto, marginTop: 2 },
  bold: { fontWeight: '800', color: COLORS.tinta },
  franjaCard: { backgroundColor: COLORS.blanco, borderRadius: 15, padding: 14, borderWidth: 2, borderColor: COLORS.tinta, marginBottom: 12 },
  franjaHeader: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', marginBottom: 8 },
  franjaTitle: { fontWeight: '800', fontSize: 14.5, color: COLORS.tinta },
  franjaCount: { fontWeight: '800', color: COLORS.ambarTxt, fontSize: 12.5 },
  consolidadoRow: { flexDirection: 'row', justifyContent: 'space-between', paddingVertical: 8, borderTopWidth: 1, borderTopColor: COLORS.bordeSuave },
  consolidadoNombre: { fontSize: 13, fontWeight: '700', color: COLORS.texto, flex: 1 },
  consolidadoNum: { fontSize: 14, fontWeight: '800', color: COLORS.tinta },
  espChip: { flexDirection: 'row', justifyContent: 'space-between', backgroundColor: COLORS.cremaCard, borderWidth: 1.5, borderColor: COLORS.tinta, borderRadius: 10, paddingHorizontal: 10, paddingVertical: 8 },
  bannerBox: { backgroundColor: COLORS.mielSuave, borderWidth: 2, borderColor: COLORS.tinta, borderRadius: 11, padding: 10, marginBottom: 10 },
  bannerTxt: { color: COLORS.tinta, fontWeight: '800', fontSize: 12.5 },
  muted: { color: COLORS.textoSuave, fontSize: 13 },
});
