import Constants from 'expo-constants';
import { Platform } from 'react-native';

/** The Roam365 website's app API. Override with EXPO_PUBLIC_API_URL for testing. */
export const API_URL: string =
  process.env.EXPO_PUBLIC_API_URL || (Constants.expoConfig?.extra as { apiUrl?: string } | undefined)?.apiUrl || 'https://roam365.co.uk/api/v1';

export class ApiError extends Error {
  status: number;
  code: string;
  constructor(message: string, status: number, code: string) {
    super(message);
    this.status = status;
    this.code = code;
  }
}

let authToken: string | null = null;
let onUnauthorised: (() => void) | null = null;

export function setApiToken(t: string | null) {
  authToken = t;
}
export function setUnauthorisedHandler(fn: (() => void) | null) {
  onUnauthorised = fn;
}

export async function api<T>(path: string, opts: { method?: string; body?: unknown } = {}): Promise<T> {
  const headers: Record<string, string> = { Accept: 'application/json' };
  if (opts.body !== undefined) headers['Content-Type'] = 'application/json';
  if (authToken) headers['X-Roam-Token'] = authToken;
  let res: Response;
  try {
    res = await fetch(API_URL + path, {
      method: opts.method ?? 'GET',
      headers,
      body: opts.body !== undefined ? JSON.stringify(opts.body) : undefined,
    });
  } catch {
    throw new ApiError("Can't reach Roam365. Check your internet connection and try again.", 0, 'offline');
  }
  const data = (await res.json().catch(() => ({}))) as { message?: string; error?: string };
  if (!res.ok) {
    if (res.status === 401 && authToken && onUnauthorised) onUnauthorised();
    throw new ApiError(data.message || 'Something went wrong. Please try again.', res.status, data.error || 'error');
  }
  return data as T;
}

export const deviceName = `${Platform.OS} ${Platform.Version}`;

/* ---------- types returned by the API ---------- */

export type Destination = { slug: string; name: string; region: boolean; popular: boolean; flag: string; from: number | null };

export type PlanOption = {
  plan: string;
  label: string;
  gb?: number;
  days: number;
  price: number;
  price_label: string;
  pay: number;
  pay_label: string;
  topup?: boolean;
  speed?: string;
  networks?: string;
};

export type DestinationDetail = {
  destination: Destination;
  code: { code: string; valid: boolean } | null;
  plans: PlanOption[];
  unlimited: PlanOption[];
  unlimited_note: string | null;
};

export type DataBalance = {
  used_bytes: number;
  total_bytes: number;
  left_bytes: number;
  left_label: string;
  total_label: string;
  expires: string | null;
  active: boolean;
  expired: boolean;
};

export type Install = { ios_url: string; qr_url: string | null; activation_code: string; iccid: string };

export type Esim = {
  token: string;
  ref: string;
  plan: string;
  destination: string;
  flag: string | null;
  status: string;
  status_label: string;
  unlimited: boolean;
  bought: string;
  data: DataBalance | null;
  install?: Install;
  email?: string;
  topup?: {
    available: boolean;
    reason: string | null;
    options: { package: string; label: string; gb: number; days: number; price: number; price_label: string }[];
    history: { ref: string; label: string; price_label: string; status: string; date: string }[];
  };
};

export type AppConfig = { min_version: string; notice: string; support_email: string; whatsapp: string; demo: boolean };
