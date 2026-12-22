import { useLocalSearchParams, useRouter } from 'expo-router';
import { useEffect, useRef, useState } from 'react';
import { ActivityIndicator, View } from 'react-native';
import { Button, Card, H1, H2, InstallCard, Notice, P, Screen } from '@/components/ui';
import { api, type Esim } from '@/lib/api';
import { useAuth } from '@/lib/auth';
import { C } from '@/lib/theme';

/** After paying: waits for the eSIM, then shows how to install it. */
export default function OrderScreen() {
  const { token } = useLocalSearchParams<{ token: string }>();
  const router = useRouter();
  const auth = useAuth();
  const [o, setO] = useState<Esim | null>(null);
  const [err, setErr] = useState<string | null>(null);
  const tries = useRef(0);

  useEffect(() => {
    let stop = false;
    let timer: ReturnType<typeof setTimeout>;
    const tick = async () => {
      try {
        const r = await api<{ order: Esim }>(`/orders/${token}`);
        if (stop) return;
        setO(r.order);
        if (['ready', 'failed', 'refunded', 'cancelled'].includes(r.order.status)) return;
      } catch (e) {
        if (!stop) setErr((e as Error).message);
      }
      tries.current += 1;
      if (!stop && tries.current < 90) timer = setTimeout(tick, 2500);
    };
    void tick();
    return () => {
      stop = true;
      clearTimeout(timer);
    };
  }, [token]);

  const done = () => router.replace(auth.email ? '/esims' : '/');

  if (!o || !['ready', 'failed', 'refunded'].includes(o.status)) {
    return (
      <Screen>
        <Card style={{ alignItems: 'center', gap: 12, paddingVertical: 30 }}>
          <ActivityIndicator size="large" color={C.teal} />
          <H2>{o?.status === 'pending_payment' || !o ? 'Confirming your payment…' : 'Preparing your eSIM…'}</H2>
          <P muted style={{ textAlign: 'center' }}>This usually takes under a minute. We'll also email it to you.</P>
        </Card>
        {err ? <Notice kind="err">{err}</Notice> : null}
      </Screen>
    );
  }

  if (o.status !== 'ready' || !o.install) {
    return (
      <Screen>
        <H1>We're looking into this</H1>
        <Notice kind="err">Your order {o.ref} needs a quick check by our team. We've been alerted and will email you shortly.</Notice>
        <Button title="Done" onPress={done} ghost />
      </Screen>
    );
  }

  return (
    <Screen>
      <View style={{ gap: 4 }}>
        <H1>Your eSIM is ready</H1>
        <P muted>{o.plan} · {o.ref}</P>
      </View>
      <InstallCard install={o.install} />
      <Card style={{ gap: 6 }}>
        <H2>When you land</H2>
        <P>Turn on the Roam365 line, choose it for Mobile Data and switch on Data Roaming for it. Keep your UK line for calls and texts.</P>
      </Card>
      {auth.email ? null : (
        <Notice>Sign in to My eSIMs with {o.email ?? 'your email'} to see this eSIM again, check your data and top up.</Notice>
      )}
      <Button title="Done" onPress={done} ghost />
    </Screen>
  );
}
