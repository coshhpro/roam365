import * as SecureStore from 'expo-secure-store';
import { createContext, useCallback, useContext, useEffect, useMemo, useState, type ReactNode } from 'react';
import { Platform } from 'react-native';
import { api, deviceName, setApiToken, setUnauthorisedHandler } from './api';

const KEY = 'roam365.session';

/** SecureStore (iPhone Keychain) on devices; localStorage only in the web preview. */
const store = {
  async get(): Promise<string | null> {
    if (Platform.OS === 'web') return globalThis.localStorage?.getItem(KEY) ?? null;
    return SecureStore.getItemAsync(KEY);
  },
  async set(v: string) {
    if (Platform.OS === 'web') return globalThis.localStorage?.setItem(KEY, v);
    return SecureStore.setItemAsync(KEY, v);
  },
  async clear() {
    if (Platform.OS === 'web') return globalThis.localStorage?.removeItem(KEY);
    return SecureStore.deleteItemAsync(KEY);
  },
};

type Session = { token: string; email: string };
type Auth = {
  ready: boolean;
  email: string | null;
  sendCode: (email: string) => Promise<void>;
  verify: (email: string, code: string) => Promise<void>;
  signOut: () => Promise<void>;
  deleteAccount: () => Promise<void>;
  /** Email to prefill at checkout: the signed-in one, or the last one used. */
  lastEmail: string;
  rememberEmail: (e: string) => void;
};

const Ctx = createContext<Auth | null>(null);

export function AuthProvider({ children }: { children: ReactNode }) {
  const [session, setSession] = useState<Session | null>(null);
  const [ready, setReady] = useState(false);
  const [lastEmail, setLastEmail] = useState('');

  const clear = useCallback(async () => {
    setApiToken(null);
    setSession(null);
    await store.clear().catch(() => undefined);
  }, []);

  useEffect(() => {
    store
      .get()
      .then((raw) => {
        if (raw) {
          const s = JSON.parse(raw) as Session;
          setApiToken(s.token);
          setSession(s);
          setLastEmail(s.email);
        }
      })
      .catch(() => undefined)
      .finally(() => setReady(true));
    setUnauthorisedHandler(() => void clear());
    return () => setUnauthorisedHandler(null);
  }, [clear]);

  const value = useMemo<Auth>(
    () => ({
      ready,
      email: session?.email ?? null,
      lastEmail,
      rememberEmail: setLastEmail,
      async sendCode(email) {
        await api('/auth/code', { method: 'POST', body: { email } });
        setLastEmail(email);
      },
      async verify(email, code) {
        const r = await api<{ token: string; email: string }>('/auth/verify', { method: 'POST', body: { email, code, device: deviceName } });
        const s = { token: r.token, email: r.email };
        await store.set(JSON.stringify(s));
        setApiToken(s.token);
        setSession(s);
      },
      async signOut() {
        await api('/auth/logout', { method: 'POST' }).catch(() => undefined);
        await clear();
      },
      async deleteAccount() {
        await api('/me', { method: 'DELETE' });
        await clear();
      },
    }),
    [ready, session, lastEmail, clear],
  );

  return <Ctx.Provider value={value}>{children}</Ctx.Provider>;
}

export function useAuth(): Auth {
  const a = useContext(Ctx);
  if (!a) throw new Error('useAuth outside AuthProvider');
  return a;
}
