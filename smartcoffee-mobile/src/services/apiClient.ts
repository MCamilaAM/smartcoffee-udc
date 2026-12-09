import AsyncStorage from '@react-native-async-storage/async-storage';
import { NativeModules, Platform } from 'react-native';

/**
 * Paquete ui.comunicacion — ClienteAPIRest (Capa 1A Móvil Android / Web).
 * Consume exclusivamente EnrutadorAPI_Gateway (IAPI_MovilREST — IC-01).
 */

const TOKEN_KEY = 'smartcoffee_mobile_jwt';
const USER_KEY = 'smartcoffee_mobile_user';
const DEFAULT_LAN_HOST = '192.168.1.44';

export interface UsuarioSesion {
  id_persona: number;
  nombre: string;
  correo: string;
  tipo_persona: 'CLIENTE' | 'PERSONAL';
  rol: 'CLIENTE' | 'ADMINISTRADOR_GENERAL' | 'DESPACHADOR' | 'PERSONAL_COCINA' | 'CAJERO';
  tipo_cliente?: 'ESTUDIANTE' | 'DOCENTE' | 'ADMINISTRATIVO' | 'VISITANTE';
  codigo_estudiantil?: string | null;
  cedula?: string | null;
  permisos?: string[];
}

export function resolverHostBackend(): string {
  if (Platform.OS === 'web' && typeof window !== 'undefined' && window.location?.hostname) {
    return window.location.hostname;
  }
  // En Expo Go (Android/iOS), detecta automáticamente la IP Wi-Fi del PC que sirve el bundle Metro
  try {
    const scriptURL: string | undefined = NativeModules?.SourceCode?.scriptURL;
    if (scriptURL) {
      const match = scriptURL.match(/^https?:\/\/([^:/]+)/i);
      if (match?.[1] && match[1] !== 'localhost' && match[1] !== '127.0.0.1') {
        return match[1];
      }
    }
  } catch {}
  return DEFAULT_LAN_HOST;
}

export function obtenerBaseApiUrl(): string {
  return `http://${resolverHostBackend()}:8000/api`;
}

export function obtenerBaseWebUrl(): string {
  return `http://${resolverHostBackend()}:8000`;
}

export function obtenerBaseWsUrl(): string {
  return `ws://${resolverHostBackend()}:8080`;
}

export async function guardarSesion(token: string, usuario: UsuarioSesion): Promise<void> {
  await AsyncStorage.setItem(TOKEN_KEY, token);
  await AsyncStorage.setItem(USER_KEY, JSON.stringify(usuario));
}

export async function obtenerToken(): Promise<string | null> {
  return AsyncStorage.getItem(TOKEN_KEY);
}

export async function obtenerUsuarioGuardado(): Promise<UsuarioSesion | null> {
  const raw = await AsyncStorage.getItem(USER_KEY);
  if (!raw) return null;
  try {
    return JSON.parse(raw) as UsuarioSesion;
  } catch {
    return null;
  }
}

export async function limpiarSesion(): Promise<void> {
  await AsyncStorage.removeItem(TOKEN_KEY);
  await AsyncStorage.removeItem(USER_KEY);
}

export class ApiError extends Error {
  status: number;
  data: any;
  constructor(message: string, status: number, data: any) {
    super(message);
    this.status = status;
    this.data = data;
  }
}

class ClienteAPIRest {
  async request<T = any>(metodo: string, ruta: string, cuerpo?: any): Promise<T> {
    const token = await obtenerToken();
    const headers: Record<string, string> = {
      Accept: 'application/json',
      'Content-Type': 'application/json',
    };
    if (token) {
      headers.Authorization = `Bearer ${token}`;
    }

    const resp = await fetch(`${obtenerBaseApiUrl()}${ruta}`, {
      method: metodo,
      headers,
      body: cuerpo !== undefined && metodo !== 'GET' ? JSON.stringify(cuerpo) : undefined,
    });

    let data: any = {};
    try {
      data = await resp.json();
    } catch {
      data = { mensaje: 'Respuesta no válida del servidor.' };
    }

    if (!resp.ok) {
      const erroresObj = data.errors || data.errores;
      const primerError = erroresObj
        ? (Object.values(erroresObj).flat()[0] as string)
        : null;
      throw new ApiError(
        primerError || data.mensaje || data.message || `Error HTTP ${resp.status}`,
        resp.status,
        data
      );
    }

    return data as T;
  }

  get<T = any>(ruta: string) {
    return this.request<T>('GET', ruta);
  }

  post<T = any>(ruta: string, cuerpo?: any) {
    return this.request<T>('POST', ruta, cuerpo);
  }

  put<T = any>(ruta: string, cuerpo?: any) {
    return this.request<T>('PUT', ruta, cuerpo);
  }

  patch<T = any>(ruta: string, cuerpo?: any) {
    return this.request<T>('PATCH', ruta, cuerpo);
  }
}

export const apiClient = new ClienteAPIRest();
