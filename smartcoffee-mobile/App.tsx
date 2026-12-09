import React, { useEffect, useState } from 'react';
import {
  ActivityIndicator,
  Image,
  Linking,
  Platform,
  StyleSheet,
  Text,
  TouchableOpacity,
  View,
} from 'react-native';
import { StatusBar } from 'expo-status-bar';
import {
  limpiarSesion,
  obtenerBaseWebUrl,
  obtenerUsuarioGuardado,
  UsuarioSesion,
} from './src/services/apiClient';
import { VistaAuthRegistro } from './src/screens/VistaAuthRegistro';
import { VistaDespachador } from './src/screens/VistaDespachador';
import { VistaMenuYReserva } from './src/screens/VistaMenuYReserva';
import { BRAND_IMAGES, COLORS } from './src/theme';

export default function App() {
  const [cargando, setCargando] = useState(true);
  const [usuario, setUsuario] = useState<UsuarioSesion | null>(null);

  useEffect(() => {
    obtenerUsuarioGuardado()
      .then((u) => setUsuario(u))
      .finally(() => setCargando(false));
  }, []);

  async function cerrarSesion() {
    await limpiarSesion();
    setUsuario(null);
  }

  function renderContenido() {
    if (cargando) {
      return (
        <View style={styles.centro}>
          <Image source={BRAND_IMAGES.logo} style={{ width: 140, height: 140, marginBottom: 12 }} resizeMode="contain" />
          <ActivityIndicator size="large" color={COLORS.tinta} />
        </View>
      );
    }

    if (!usuario) {
      return <VistaAuthRegistro onAutenticado={setUsuario} />;
    }

    if (usuario.rol === 'CLIENTE') {
      return <VistaMenuYReserva usuario={usuario} onCerrarSesion={cerrarSesion} />;
    }

    if (usuario.rol === 'DESPACHADOR') {
      return <VistaDespachador usuario={usuario} onCerrarSesion={cerrarSesion} />;
    }

    const rutaWeb =
      usuario.rol === 'ADMINISTRADOR_GENERAL'
        ? '/admin'
        : usuario.rol === 'PERSONAL_COCINA'
        ? '/cocina'
        : '/';
    const urlDestino = `${obtenerBaseWebUrl()}${rutaWeb}`;

    return (
      <View style={styles.centro}>
        <View style={styles.portalCard}>
          <Image source={BRAND_IMAGES.logo} style={{ width: 120, height: 120, alignSelf: 'center', marginBottom: 10 }} resizeMode="contain" />
          <Text style={styles.portalTitle}>SmartCoffee UDC — Portal Web</Text>
          <Text style={styles.portalDesc}>
            Sesión iniciada como <Text style={{ fontWeight: '800' }}>{usuario.nombre}</Text> ({usuario.rol}).
            Las pantallas de Administración y Cocina operan en el Panel Web Responsivo.
          </Text>
          <TouchableOpacity style={styles.btnPrimary} onPress={() => Linking.openURL(urlDestino)}>
            <Text style={styles.btnTxt}>Abrir Panel Web ({rutaWeb})</Text>
          </TouchableOpacity>
          <TouchableOpacity style={styles.btnSecundario} onPress={cerrarSesion}>
            <Text style={styles.btnSecTxt}>Cerrar Sesión</Text>
          </TouchableOpacity>
        </View>
      </View>
    );
  }

  return (
    <View style={styles.outer}>
      <StatusBar style="dark" />
      <View style={Platform.OS === 'web' ? styles.phoneFrameWeb : styles.fullNative}>
        {renderContenido()}
      </View>
    </View>
  );
}

const styles = StyleSheet.create({
  outer: {
    flex: 1,
    backgroundColor: Platform.OS === 'web' ? '#191512' : COLORS.crema,
    alignItems: Platform.OS === 'web' ? 'center' : 'stretch',
    justifyContent: 'center',
  },
  fullNative: { flex: 1 },
  phoneFrameWeb: {
    flex: 1,
    width: '100%',
    maxWidth: 440,
    backgroundColor: COLORS.crema,
    overflow: 'hidden',
    borderLeftWidth: 2,
    borderRightWidth: 2,
    borderColor: COLORS.miel,
  } as any,
  centro: { flex: 1, alignItems: 'center', justifyContent: 'center', padding: 20, backgroundColor: COLORS.crema },
  portalCard: {
    backgroundColor: COLORS.blanco,
    borderRadius: 18,
    padding: 22,
    borderWidth: 2,
    borderColor: COLORS.tinta,
    width: '100%',
  },
  portalTitle: { fontSize: 18, fontWeight: '800', color: COLORS.tinta, marginBottom: 10, textAlign: 'center' },
  portalDesc: { fontSize: 13.5, color: COLORS.textoSuave, lineHeight: 20, marginBottom: 16, textAlign: 'center' },
  btnPrimary: { backgroundColor: COLORS.miel, borderWidth: 2, borderColor: COLORS.tinta, borderRadius: 11, paddingVertical: 13, alignItems: 'center' },
  btnTxt: { color: COLORS.tinta, fontWeight: '800', fontSize: 14.5 },
  btnSecundario: { marginTop: 10, paddingVertical: 10, alignItems: 'center' },
  btnSecTxt: { color: COLORS.tinta, fontWeight: '800' },
});
