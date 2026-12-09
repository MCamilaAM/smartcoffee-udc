export const COLORS = {
  crema: '#FDF6E7',
  cremaSuave: '#F6EBD5',
  cremaCard: '#FFFAF0',
  tinta: '#191512',
  tintaSuave: '#3A312B',
  miel: '#E59A38',
  mielSuave: '#FEF1D6',
  blanco: '#FFFFFF',
  borde: '#191512',
  bordeSuave: '#E5D7BE',
  texto: '#191512',
  textoSuave: '#655950',
  verdeBg: '#E3F5EA',
  verdeTxt: '#196B42',
  verdeBorde: '#7CC99C',
  ambarBg: '#FEF1D6',
  ambarTxt: '#9E5A10',
  rojoBg: '#FDECEB',
  rojoTxt: '#B92B21',
  grisBg: '#ECE6DC',
  grisTxt: '#524841',
};

export const BRAND_IMAGES = {
  logo: require('../assets/brand/logo_smartcoffee.png'),
  tazaAsomada: require('../assets/brand/mascota_taza_asomada.png'),
  crema: require('../assets/brand/mascota_crema.png'),
  patitas: require('../assets/brand/mascota_patitas.png'),
  helado: require('../assets/brand/mascota_helado.png'),
  clavadista: require('../assets/brand/mascota_clavadista.png'),
  ojosCafe: require('../assets/brand/mascota_ojos_cafe.png'),
  colaTaza: require('../assets/brand/mascota_cola_taza.png'),
};

export function formatoCOP(valor: number | string | undefined): string {
  const num = Number(valor || 0);
  return '$' + Math.round(num).toString().replace(/\B(?=(\d{3})+(?!\d))/g, '.');
}
