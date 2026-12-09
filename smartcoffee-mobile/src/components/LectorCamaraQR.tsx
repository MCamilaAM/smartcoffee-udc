import React, { useState } from 'react';
import { Image, Platform, StyleSheet, Text, TouchableOpacity, View } from 'react-native';
import { CameraView, useCameraPermissions } from 'expo-camera';
import { BRAND_IMAGES, COLORS } from '../theme';

interface Props {
  activo: boolean;
  onCodigoDetectado: (codigo: string) => void;
}

/**
 * Componente LectorCamaraQR (IH-01 — API nativa de cámara Android vía expo-camera).
 */
export function LectorCamaraQR({ activo, onCodigoDetectado }: Props) {
  const [permission, requestPermission] = useCameraPermissions();
  const [bloqueado, setBloqueado] = useState(false);

  if (!activo) {
    return (
      <View style={styles.placeholder}>
        <View style={styles.mascotaBadge}>
          <Image source={BRAND_IMAGES.ojosCafe} style={styles.mascotaImg} resizeMode="contain" />
        </View>
        <Text style={styles.ayuda}>
          Presiona "Activar Cámara QR" para lectura óptica (IH-01) o digita el código manual de respaldo abajo.
        </Text>
      </View>
    );
  }

  if (Platform.OS === 'web') {
    return (
      <View style={styles.placeholder}>
        <View style={styles.mascotaBadge}>
          <Image source={BRAND_IMAGES.ojosCafe} style={styles.mascotaImg} resizeMode="contain" />
        </View>
        <Text style={styles.ayuda}>
          La cámara nativa (expo-camera) opera en dispositivos Android con Expo Go. En navegador web usa el código manual de respaldo (CUS-07 Flujo 2a).
        </Text>
      </View>
    );
  }

  if (!permission) {
    return (
      <View style={styles.placeholder}>
        <Text style={styles.ayuda}>Consultando permisos de cámara...</Text>
      </View>
    );
  }

  if (!permission.granted) {
    return (
      <View style={styles.placeholder}>
        <Text style={styles.ayuda}>Se requiere permiso de cámara para escanear el código QR del comprobante.</Text>
        <TouchableOpacity style={styles.btnPermiso} onPress={requestPermission}>
          <Text style={styles.btnPermisoTxt}>Conceder Permiso de Cámara</Text>
        </TouchableOpacity>
      </View>
    );
  }

  return (
    <View style={styles.camaraWrap}>
      <CameraView
        style={styles.camara}
        facing="back"
        barcodeScannerSettings={{ barcodeTypes: ['qr'] }}
        onBarcodeScanned={({ data }) => {
          if (bloqueado || !data) return;
          setBloqueado(true);
          onCodigoDetectado(data);
          setTimeout(() => setBloqueado(false), 2000);
        }}
      />
      <View style={styles.overlay}>
        <View style={styles.reticula} />
      </View>
    </View>
  );
}

const styles = StyleSheet.create({
  placeholder: {
    backgroundColor: COLORS.tinta,
    borderRadius: 16,
    borderWidth: 2,
    borderColor: COLORS.tinta,
    padding: 20,
    alignItems: 'center',
    justifyContent: 'center',
    minHeight: 190,
  },
  mascotaBadge: {
    width: 82,
    height: 82,
    borderRadius: 18,
    backgroundColor: COLORS.crema,
    borderWidth: 2,
    borderColor: COLORS.miel,
    alignItems: 'center',
    justifyContent: 'center',
    padding: 6,
    marginBottom: 12,
  },
  mascotaImg: {
    width: '100%',
    height: '100%',
  },
  ayuda: {
    color: '#EDE0CB',
    fontSize: 12.5,
    textAlign: 'center',
    lineHeight: 18,
  },
  btnPermiso: {
    marginTop: 12,
    backgroundColor: COLORS.miel,
    paddingHorizontal: 16,
    paddingVertical: 10,
    borderRadius: 10,
  },
  btnPermisoTxt: {
    color: COLORS.tinta,
    fontWeight: '800',
  },
  camaraWrap: {
    height: 230,
    borderRadius: 16,
    overflow: 'hidden',
    position: 'relative',
    backgroundColor: '#000',
    borderWidth: 2,
    borderColor: COLORS.tinta,
  },
  camara: { flex: 1 },
  overlay: {
    position: 'absolute',
    top: 0,
    left: 0,
    right: 0,
    bottom: 0,
    alignItems: 'center',
    justifyContent: 'center',
  },
  reticula: {
    width: 155,
    height: 155,
    borderWidth: 3,
    borderColor: COLORS.miel,
    borderRadius: 16,
  },
});
