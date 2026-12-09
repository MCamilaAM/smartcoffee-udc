import React, { useState } from 'react';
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
import { apiClient, ApiError, guardarSesion, UsuarioSesion } from '../../services/apiClient';
import { BRAND_IMAGES, COLORS } from '../../theme';

interface Props {
  onAutenticado: (usuario: UsuarioSesion) => void;
}

const TIPOS_CLIENTE = [
  { valor: 'ESTUDIANTE', etiqueta: 'Estudiante' },
  { valor: 'DOCENTE', etiqueta: 'Docente' },
  { valor: 'ADMINISTRATIVO', etiqueta: 'Administrativo' },
  { valor: 'VISITANTE', etiqueta: 'Visitante' },
] as const;

/**
 * Capa 1A (ui.movil): VistaAuthRegistro (CUS-01 Parte A y Parte B).
 * - Únicamente el personal de cafetería posee cuentas preaprovisionadas (RTR-02).
 * - Todos los clientes se autorregistran aceptando Ley 1581 de 2012 y verificando su correo.
 */
export function VistaAuthRegistro({ onAutenticado }: Props) {
  const [modo, setModo] = useState<'login' | 'registro' | 'verificar'>('login');
  const [cargando, setCargando] = useState(false);
  const [alerta, setAlerta] = useState<{ tipo: 'error' | 'ok' | 'info'; texto: string } | null>(null);

  const [correoLogin, setCorreoLogin] = useState('');
  const [claveLogin, setClaveLogin] = useState('');

  const [nombre, setNombre] = useState('');
  const [correoReg, setCorreoReg] = useState('');
  const [claveReg, setClaveReg] = useState('');
  const [tipoCliente, setTipoCliente] = useState<'ESTUDIANTE' | 'DOCENTE' | 'ADMINISTRATIVO' | 'VISITANTE'>('ESTUDIANTE');
  const [codigoEst, setCodigoEst] = useState('');
  const [cedula, setCedula] = useState('');
  const [habeasData, setHabeasData] = useState(false);

  const [correoVerif, setCorreoVerif] = useState('');
  const [codigoVerif, setCodigoVerif] = useState('');
  const [codigoSandbox, setCodigoSandbox] = useState<string | null>(null);

  async function manejarLogin() {
    setAlerta(null);
    if (!correoLogin.trim() || !claveLogin) {
      setAlerta({ tipo: 'error', texto: 'Ingresa tu correo electrónico y contraseña.' });
      return;
    }
    setCargando(true);
    try {
      const resp = await apiClient.post('/auth/login', {
        correo: correoLogin.trim(),
        clave: claveLogin,
      });
      await guardarSesion(resp.token, resp.usuario);
      onAutenticado(resp.usuario);
    } catch (err: any) {
      if (err instanceof ApiError && err.data?.codigo_error === 'CORREO_NO_VERIFICADO') {
        setCorreoVerif(err.data.correo || correoLogin.trim());
        setModo('verificar');
        setAlerta({ tipo: 'info', texto: err.message });
      } else {
        setAlerta({ tipo: 'error', texto: err.message || 'Error al iniciar sesión.' });
      }
    } finally {
      setCargando(false);
    }
  }

  async function manejarRegistro() {
    setAlerta(null);
    if (!nombre.trim() || !correoReg.trim() || !claveReg) {
      setAlerta({ tipo: 'error', texto: 'Completa todos los campos obligatorios.' });
      return;
    }
    if (!habeasData) {
      setAlerta({
        tipo: 'error',
        texto: 'Debes aceptar el aviso de privacidad y autorizar el tratamiento de datos (Ley 1581 de 2012).',
      });
      return;
    }

    setCargando(true);
    try {
      const resp = await apiClient.post('/auth/registro-cliente', {
        nombre: nombre.trim(),
        correo: correoReg.trim(),
        clave: claveReg,
        tipo_cliente: tipoCliente,
        codigo_estudiantil: tipoCliente === 'ESTUDIANTE' ? codigoEst.trim() : null,
        cedula: tipoCliente === 'DOCENTE' || tipoCliente === 'ADMINISTRATIVO' ? cedula.trim() : null,
        aceptacion_habeas_data: true,
      });
      setCorreoVerif(resp.correo);
      setCodigoSandbox(resp.codigo_sandbox || null);
      if (resp.codigo_sandbox) setCodigoVerif(resp.codigo_sandbox);
      setModo('verificar');
      setAlerta({ tipo: 'ok', texto: resp.mensaje });
    } catch (err: any) {
      setAlerta({ tipo: 'error', texto: err.message || 'No se pudo completar el registro.' });
    } finally {
      setCargando(false);
    }
  }

  async function manejarVerificacion() {
    setAlerta(null);
    if (!codigoVerif.trim()) {
      setAlerta({ tipo: 'error', texto: 'Ingresa el código de verificación enviado a tu correo.' });
      return;
    }
    setCargando(true);
    try {
      const resp = await apiClient.post('/auth/verificar-correo', {
        correo: correoVerif,
        codigo_verificacion: codigoVerif.trim(),
      });
      await guardarSesion(resp.token, resp.usuario);
      onAutenticado(resp.usuario);
    } catch (err: any) {
      setAlerta({ tipo: 'error', texto: err.message || 'Código inválido o expirado.' });
    } finally {
      setCargando(false);
    }
  }

  async function manejarReenvio() {
    setAlerta(null);
    setCargando(true);
    try {
      const resp = await apiClient.post('/auth/reenviar-verificacion', { correo: correoVerif });
      setCodigoSandbox(resp.codigo_sandbox || null);
      if (resp.codigo_sandbox) setCodigoVerif(resp.codigo_sandbox);
      setAlerta({ tipo: 'ok', texto: resp.mensaje });
    } catch (err: any) {
      setAlerta({ tipo: 'error', texto: err.message });
    } finally {
      setCargando(false);
    }
  }

  return (
    <ScrollView contentContainerStyle={styles.scroll} keyboardShouldPersistTaps="handled">
      {/* Encabezado Editorial con Logo Oficial SmartCoffee UDC */}
      <View style={styles.heroHeader}>
        <Image source={BRAND_IMAGES.logo} style={styles.logoImg} resizeMode="contain" />
        <Text style={styles.heroSub}>Cafetería Sede Piedra de Bolívar · Sin Filas</Text>
      </View>

      <View style={styles.body}>
        {modo !== 'verificar' && (
          <View style={styles.tabs}>
            <TouchableOpacity
              style={[styles.tabBtn, modo === 'login' && styles.tabBtnActive]}
              onPress={() => { setModo('login'); setAlerta(null); }}
            >
              <Text style={[styles.tabTxt, modo === 'login' && styles.tabTxtActive]}>Iniciar Sesión</Text>
            </TouchableOpacity>
            <TouchableOpacity
              style={[styles.tabBtn, modo === 'registro' && styles.tabBtnActive]}
              onPress={() => { setModo('registro'); setAlerta(null); }}
            >
              <Text style={[styles.tabTxt, modo === 'registro' && styles.tabTxtActive]}>Soy Cliente Nuevo</Text>
            </TouchableOpacity>
          </View>
        )}

        {alerta && (
          <View
            style={[
              styles.alerta,
              alerta.tipo === 'error'
                ? styles.alertaError
                : alerta.tipo === 'ok'
                ? styles.alertaOk
                : styles.alertaInfo,
            ]}
          >
            <Text style={styles.alertaTxt}>{alerta.texto}</Text>
          </View>
        )}

        {modo === 'login' && (
          <View style={styles.card}>
            <Text style={styles.tituloSeccion}>Iniciar Sesión</Text>

            <Text style={styles.label}>Correo electrónico</Text>
            <TextInput
              style={styles.input}
              placeholder="tu.correo@unicartagena.edu.co"
              autoCapitalize="none"
              keyboardType="email-address"
              value={correoLogin}
              onChangeText={setCorreoLogin}
            />

            <Text style={styles.label}>Contraseña</Text>
            <TextInput
              style={styles.input}
              placeholder="••••••••"
              secureTextEntry
              value={claveLogin}
              onChangeText={setClaveLogin}
            />

            <TouchableOpacity style={styles.btnDark} onPress={manejarLogin} disabled={cargando}>
              {cargando ? <ActivityIndicator color={COLORS.crema} /> : <Text style={styles.btnDarkTxt}>Ingresar</Text>}
            </TouchableOpacity>

            <TouchableOpacity
              style={styles.ctaRegistroBox}
              onPress={() => { setModo('registro'); setAlerta(null); }}
            >
              <Text style={styles.ctaRegistroTxt}>
                ¿Eres estudiante, docente, administrativo o visitante? <Text style={{ fontWeight: '800', textDecorationLine: 'underline' }}>Autorregístrate aquí</Text>
              </Text>
            </TouchableOpacity>

            {/* Solo acceso rápido de personal de cafetería (Despachador móvil — RTR-02) */}
            <View style={styles.staffBox}>
              <Text style={styles.staffTitle}>Personal de Cafetería preaprovisionado (RTR-02):</Text>
              <TouchableOpacity
                style={styles.staffChip}
                onPress={() => {
                  setCorreoLogin('despachador@smartcoffee.udc.edu.co');
                  setClaveLogin('DespachoUDC2026*');
                  setAlerta({ tipo: 'info', texto: 'Credenciales de Despachador cargadas. Presiona "Ingresar".' });
                }}
              >
                <Text style={styles.staffChipTxt}>Cargar acceso Modo Despachador QR</Text>
              </TouchableOpacity>
            </View>
          </View>
        )}

        {modo === 'registro' && (
          <View style={styles.card}>
            <View style={{ flexDirection: 'row', alignItems: 'center', gap: 10, marginBottom: 10 }}>
              <Image source={BRAND_IMAGES.crema} style={{ width: 46, height: 46 }} resizeMode="contain" />
              <View style={{ flex: 1 }}>
                <Text style={[styles.tituloSeccion, { textAlign: 'left', marginBottom: 0 }]}>Registro de Clientes</Text>
                <Text style={{ fontSize: 12, color: COLORS.textoSuave }}>Valida tu perfil UDC y obtén tu tarifa.</Text>
              </View>
            </View>

            <Text style={styles.label}>Nombre completo</Text>
            <TextInput style={styles.input} placeholder="Ej. Valentina Morales" value={nombre} onChangeText={setNombre} />

            <Text style={styles.label}>Correo electrónico</Text>
            <TextInput
              style={styles.input}
              placeholder="correo@ejemplo.com"
              autoCapitalize="none"
              keyboardType="email-address"
              value={correoReg}
              onChangeText={setCorreoReg}
            />

            <Text style={styles.label}>Contraseña (mínimo 6 caracteres)</Text>
            <TextInput
              style={styles.input}
              placeholder="Contraseña segura"
              secureTextEntry
              value={claveReg}
              onChangeText={setClaveReg}
            />

            <Text style={styles.label}>Tipo de usuario</Text>
            <View style={styles.tiposGrid}>
              {TIPOS_CLIENTE.map((t) => (
                <TouchableOpacity
                  key={t.valor}
                  style={[styles.tipoChip, tipoCliente === t.valor && styles.tipoChipActive]}
                  onPress={() => setTipoCliente(t.valor)}
                >
                  <Text style={[styles.tipoChipTxt, tipoCliente === t.valor && styles.tipoChipTxtActive]}>
                    {t.etiqueta}
                  </Text>
                </TouchableOpacity>
              ))}
            </View>

            {tipoCliente === 'ESTUDIANTE' && (
              <>
                <Text style={styles.label}>Código estudiantil</Text>
                <TextInput
                  style={styles.input}
                  placeholder="Ej. 0222110099"
                  value={codigoEst}
                  onChangeText={setCodigoEst}
                />
              </>
            )}

            {(tipoCliente === 'DOCENTE' || tipoCliente === 'ADMINISTRATIVO') && (
              <>
                <Text style={styles.label}>Cédula de ciudadanía</Text>
                <TextInput
                  style={styles.input}
                  placeholder="Ej. 1047512398"
                  keyboardType="numeric"
                  value={cedula}
                  onChangeText={setCedula}
                />
              </>
            )}

            <View style={styles.avisoPrivacidad}>
              <Text style={styles.avisoPrivacidadTxt}>
                Aviso de Privacidad (Ley 1581 de 2012): Recolectamos únicamente los datos mínimos necesarios para validar tu tarifa y gestionar tus reservas de almuerzo en la UDC Piedra de Bolívar.
              </Text>
            </View>

            <TouchableOpacity style={styles.checkRow} onPress={() => setHabeasData(!habeasData)}>
              <View style={[styles.checkbox, habeasData && styles.checkboxOn]}>
                {habeasData && <Text style={styles.checkboxMark}>✓</Text>}
              </View>
              <Text style={styles.checkLabel}>Autorizo el tratamiento de datos (Ley 1581 de 2012)</Text>
            </TouchableOpacity>

            <TouchableOpacity style={styles.btnPrimary} onPress={manejarRegistro} disabled={cargando}>
              {cargando ? <ActivityIndicator color={COLORS.tinta} /> : <Text style={styles.btnPrimaryTxt}>Crear Cuenta</Text>}
            </TouchableOpacity>
          </View>
        )}

        {modo === 'verificar' && (
          <View style={[styles.card, { alignItems: 'center' }]}>
            <Image source={BRAND_IMAGES.helado} style={{ width: 82, height: 82, marginBottom: 8 }} resizeMode="contain" />
            <Text style={styles.tituloSeccion}>Confirma tu Correo</Text>
            <Text style={styles.ayudaTexto}>
              Ingresa el código enviado a <Text style={{ fontWeight: '800' }}>{correoVerif}</Text>:
            </Text>

            {codigoSandbox && (
              <View style={[styles.alerta, styles.alertaOk, { width: '100%' }]}>
                <Text style={styles.alertaTxt}>
                  Buzón Sandbox SMTP — Código: <Text style={{ fontWeight: '800' }}>{codigoSandbox}</Text>
                </Text>
              </View>
            )}

            <TextInput
              style={[styles.input, { width: '100%', textAlign: 'center', fontSize: 22, letterSpacing: 6, fontWeight: '800' }]}
              placeholder="000000"
              keyboardType="numeric"
              maxLength={12}
              value={codigoVerif}
              onChangeText={setCodigoVerif}
            />

            <TouchableOpacity style={[styles.btnDark, { width: '100%' }]} onPress={manejarVerificacion} disabled={cargando}>
              {cargando ? <ActivityIndicator color={COLORS.crema} /> : <Text style={styles.btnDarkTxt}>Activar Cuenta</Text>}
            </TouchableOpacity>

            <View style={{ flexDirection: 'row', gap: 10, marginTop: 12, width: '100%' }}>
              <TouchableOpacity style={styles.btnOutline} onPress={manejarReenvio} disabled={cargando}>
                <Text style={styles.btnOutlineTxt}>Reenviar código</Text>
              </TouchableOpacity>
              <TouchableOpacity style={styles.btnOutline} onPress={() => setModo('login')}>
                <Text style={styles.btnOutlineTxt}>Volver</Text>
              </TouchableOpacity>
            </View>
          </View>
        )}
      </View>
    </ScrollView>
  );
}

const styles = StyleSheet.create({
  scroll: { flexGrow: 1, backgroundColor: COLORS.crema },
  heroHeader: {
    backgroundColor: COLORS.crema,
    paddingTop: 34,
    paddingBottom: 12,
    paddingHorizontal: 20,
    alignItems: 'center',
    borderBottomWidth: 2,
    borderBottomColor: COLORS.tinta,
  },
  logoImg: { width: 145, height: 145 },
  heroSub: { color: COLORS.textoSuave, fontSize: 12.5, fontWeight: '700', marginTop: 4 },
  body: { padding: 16 },
  tabs: {
    flexDirection: 'row',
    backgroundColor: COLORS.cremaSuave,
    borderWidth: 2,
    borderColor: COLORS.tinta,
    borderRadius: 14,
    padding: 4,
    marginBottom: 14,
  },
  tabBtn: { flex: 1, paddingVertical: 10, borderRadius: 10, alignItems: 'center' },
  tabBtnActive: { backgroundColor: COLORS.tinta },
  tabTxt: { fontWeight: '800', color: COLORS.textoSuave, fontSize: 13.5 },
  tabTxtActive: { color: COLORS.crema },
  card: {
    backgroundColor: COLORS.blanco,
    borderRadius: 18,
    padding: 18,
    borderWidth: 2,
    borderColor: COLORS.tinta,
  },
  tituloSeccion: { fontSize: 19, fontWeight: '800', color: COLORS.tinta, marginBottom: 12, textAlign: 'center' },
  label: { fontSize: 12.5, fontWeight: '800', color: COLORS.tinta, marginBottom: 5, marginTop: 8 },
  input: {
    borderWidth: 2,
    borderColor: '#D4C5AE',
    borderRadius: 11,
    paddingHorizontal: 12,
    paddingVertical: 10,
    fontSize: 14.5,
    backgroundColor: COLORS.blanco,
    color: COLORS.texto,
  },
  btnPrimary: {
    backgroundColor: COLORS.miel,
    borderWidth: 2,
    borderColor: COLORS.tinta,
    borderRadius: 12,
    paddingVertical: 13,
    alignItems: 'center',
    marginTop: 16,
  },
  btnPrimaryTxt: { color: COLORS.tinta, fontWeight: '800', fontSize: 15 },
  btnDark: {
    backgroundColor: COLORS.tinta,
    borderWidth: 2,
    borderColor: COLORS.tinta,
    borderRadius: 12,
    paddingVertical: 13,
    alignItems: 'center',
    marginTop: 16,
  },
  btnDarkTxt: { color: COLORS.crema, fontWeight: '800', fontSize: 15 },
  btnOutline: {
    flex: 1,
    borderWidth: 2,
    borderColor: COLORS.tinta,
    borderRadius: 10,
    paddingVertical: 10,
    alignItems: 'center',
    backgroundColor: COLORS.blanco,
  },
  btnOutlineTxt: { color: COLORS.tinta, fontWeight: '800', fontSize: 13 },
  ctaRegistroBox: {
    marginTop: 14,
    backgroundColor: COLORS.mielSuave,
    borderWidth: 1.5,
    borderColor: COLORS.tinta,
    borderRadius: 10,
    padding: 10,
  },
  ctaRegistroTxt: { fontSize: 12.5, color: COLORS.tinta, textAlign: 'center', lineHeight: 18 },
  staffBox: { marginTop: 14, paddingTop: 12, borderTopWidth: 1.5, borderTopColor: COLORS.bordeSuave },
  staffTitle: { fontSize: 11.5, fontWeight: '700', color: COLORS.textoSuave, marginBottom: 7 },
  staffChip: {
    backgroundColor: COLORS.cremaSuave,
    borderWidth: 1.5,
    borderColor: COLORS.tinta,
    paddingVertical: 9,
    paddingHorizontal: 12,
    borderRadius: 10,
    alignItems: 'center',
  },
  staffChipTxt: { fontSize: 12.5, fontWeight: '800', color: COLORS.tinta },
  alerta: { padding: 11, borderRadius: 11, marginBottom: 12, borderWidth: 2 },
  alertaError: { backgroundColor: COLORS.rojoBg, borderColor: COLORS.rojoTxt },
  alertaOk: { backgroundColor: COLORS.verdeBg, borderColor: COLORS.verdeTxt },
  alertaInfo: { backgroundColor: COLORS.mielSuave, borderColor: COLORS.tinta },
  alertaTxt: { color: COLORS.texto, fontSize: 13, fontWeight: '700' },
  tiposGrid: { flexDirection: 'row', flexWrap: 'wrap', gap: 8, marginTop: 4 },
  tipoChip: {
    paddingHorizontal: 12,
    paddingVertical: 8,
    borderRadius: 10,
    borderWidth: 1.5,
    borderColor: COLORS.tinta,
    backgroundColor: COLORS.cremaCard,
  },
  tipoChipActive: { backgroundColor: COLORS.tinta },
  tipoChipTxt: { fontSize: 12.5, fontWeight: '700', color: COLORS.tinta },
  tipoChipTxtActive: { color: COLORS.crema },
  avisoPrivacidad: {
    backgroundColor: COLORS.mielSuave,
    borderRadius: 10,
    padding: 10,
    marginTop: 14,
    borderWidth: 1.5,
    borderColor: COLORS.tinta,
  },
  avisoPrivacidadTxt: { fontSize: 11.5, color: COLORS.tinta, lineHeight: 16 },
  checkRow: { flexDirection: 'row', alignItems: 'center', gap: 10, marginTop: 12 },
  checkbox: {
    width: 22,
    height: 22,
    borderRadius: 6,
    borderWidth: 2,
    borderColor: COLORS.tinta,
    alignItems: 'center',
    justifyContent: 'center',
  },
  checkboxOn: { backgroundColor: COLORS.tinta },
  checkboxMark: { color: COLORS.crema, fontWeight: '800', fontSize: 14 },
  checkLabel: { flex: 1, fontSize: 12.5, fontWeight: '700', color: COLORS.texto },
  ayudaTexto: { fontSize: 13.5, color: COLORS.textoSuave, marginBottom: 12, textAlign: 'center' },
});
