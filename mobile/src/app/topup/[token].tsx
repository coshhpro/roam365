import { useLocalSearchParams, useRouter } from 'expo-router';
import { useEffect, useState } from 'react';
import { ActivityIndicator } from 'react-native';
import { Button, Card, H1, H2, Notice, P, Screen } from '@/components/ui';
import { api } from '@/lib/api';
import { C } from '@/lib/theme';

type T = { status: string; label: string; esim: string };

/** After paying for a top-up: waits until the data has been added. */
export default function TopupScreen() {
  const { token } = useLocalSearchParams<{ token: string }>();
  const router = useRouter();
  const [t, setT] = useState<T | null>(null);
  const [err, setErr] = useState<string | null>(null);

  useEffect(() => {
    let stop = false;
    let n = 0;
    let timer: ReturnType<typeof setTimeout>;
    const tick = async () => {
      try {
        const r = await api<T>(`/topups/${token}`);
        if (stop) return;
        setT(r);
        if (['done', 'failed', 'refunded'].includes(r.status)) return;
      } catch (e) {
        if (!stop) setErr((e as Error).message);
      }
      if (!stop && ++n < 40) timer = setTimeout(tick, 2500);
    };
    void tick();
    return () => {
      stop = true;
      clearTimeout(timer);
    };
  }, [token]);

  const back = () => (t ? router.replace(`/esim/${t.esim}`) : router.replace('/esims'));

  if (!t || ['pending_payment', 'paid', 'applying'].includes(t.status)) {
    return (
      <Screen>
        <Card style={{ alignItems: 'center', gap: 12, paddingVertical: 30 }}>
          <ActivityIndicator size="large" color={C.teal} />
          <H2>Adding your data…</H2>
          <P muted style={{ textAlign: 'center' }}>This only takes a few seconds.</P>
        </Card>
        {err ? <Notice kind="err">{err}</Notice> : null}
      </Screen>
    );
  }
  return (
    <Screen>
      {t.status === 'done' ? (
        <>
          <H1>Top-up added</H1>
          <Notice kind="ok">{t.label} has been added to your eSIM. There's nothing new to install.</Notice>
        </>
      ) : (
        <>
          <H1>We're checking this</H1>
          <Notice kind="err">Your payment went through, but we couldn't add the data straight away. We've been alerted and will sort it out shortly.</Notice>
        </>
      )}
      <Button title="Back to my eSIM" onPress={back} />
    </Screen>
  );
}
