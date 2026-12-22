import { Ionicons } from '@expo/vector-icons';
import { Stack, useFocusEffect, useLocalSearchParams, useRouter } from 'expo-router';
import { useCallback, useState } from 'react';
import { Pressable, Text, View } from 'react-native';
import { Button, Card, H1, H2, InstallCard, Loading, Notice, P, Pill, Screen, UsageBar } from '@/components/ui';
import { api, type Esim } from '@/lib/api';
import { nativePayAvailable, payNative } from '@/lib/nativePay';
import { payInBrowser } from '@/lib/pay';
import { C } from '@/lib/theme';

const HISTORY_LABEL: Record<string, string> = { done: 'Added', paid: 'Adding…', applying: 'Adding…', failed: 'Being checked', refunded: 'Refunded' };

export default function EsimScreen() {
  const { token } = useLocalSearchParams<{ token: string }>();
  const router = useRouter();
  const [e, setE] = useState<Esim | null>(null);
  const [err, setErr] = useState<string | null>(null);
  const [pick, setPick] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const [refreshing, setRefreshing] = useState(false);

  const load = useCallback(async () => {
    try {
      const r = await api<{ esim: Esim }>(`/esims/${token}`);
      setE(r.esim);
      setPick((p) => p ?? r.esim.topup?.options[0]?.package ?? null);
      setErr(null);
    } catch (x) {
      setErr((x as Error).message);
    }
  }, [token]);
  useFocusEffect(
    useCallback(() => {
      void load();
    }, [load]),
  );

  async function topup() {
    if (!pick) return;
    setBusy(true);
    setErr(null);
    try {
      const r = await api<{ topup: string; checkout_url?: string; client_secret?: string; publishable_key?: string; amount_label?: string; email?: string }>(
        `/esims/${token}/topup`,
        { method: 'POST', body: { package: pick, native: nativePayAvailable } },
      );
      if (r.client_secret && r.publishable_key) {
        const opt = e?.topup?.options.find((o) => o.package === pick);
        const res = await payNative({
          publishableKey: r.publishable_key,
          clientSecret: r.client_secret,
          label: `Top-up ${opt?.label ?? ''}`.trim(),
          amount: (r.amount_label ?? opt?.price_label ?? '').replace(/[^0-9.]/g, ''),
          email: r.email,
        });
        if (res === 'paid') router.push(`/topup/${r.topup}`);
      } else if (r.checkout_url) {
        const back = await payInBrowser(r.checkout_url);
        if (back) router.push(`/${back}` as `/topup/${string}`);
      }
    } catch (x) {
      setErr((x as Error).message);
    } finally {
      setBusy(false);
    }
  }

  if (!e) return err ? <Screen><Notice kind="err">{err}</Notice></Screen> : <Loading />;
  const installed = e.data ? !['Ready to install', 'Ready'].includes(e.status_label) : false;
  const chosen = e.topup?.options.find((o) => o.package === pick);

  return (
    <Screen
      refreshing={refreshing}
      onRefresh={async () => {
        setRefreshing(true);
        await load();
        setRefreshing(false);
      }}
    >
      <Stack.Screen options={{ title: e.ref }} />
      <View style={{ gap: 6 }}>
        <H1>{e.plan}</H1>
        <Pill label={e.status_label} tone={e.data?.expired ? 'off' : e.data?.active ? 'on' : undefined} />
      </View>
      {err ? <Notice kind="err">{err}</Notice> : null}

      {e.status !== 'ready' ? (
        <Notice>This eSIM is {e.status_label.toLowerCase()}. If you need help, contact us quoting {e.ref}.</Notice>
      ) : (
        <>
          {e.install && !installed ? <InstallCard install={e.install} /> : null}
          <Card style={{ gap: 10 }}>
            <H2>Data</H2>
            {e.data ? (
              <>
                <UsageBar data={e.data} />
                <P small muted>
                  {e.data.expires ? `${e.data.expired ? 'Expired' : 'Expires'} ${e.data.expires}. ` : e.data.expired ? '' : 'Your plan starts when you first connect at your destination. '}
                  Usage updates every few hours, so it can lag a little behind your phone. Pull down to refresh.
                </P>
              </>
            ) : (
              <P muted>We couldn't get the latest balance just now. Pull down to try again.</P>
            )}
          </Card>

          {e.topup ? (
            <Card style={{ gap: 12 }}>
              <H2>Top up</H2>
              {!e.topup.available ? (
                <P muted>{e.topup.reason}</P>
              ) : !e.topup.options.length ? (
                <P muted>No top-ups are available for this eSIM right now. Please try again later.</P>
              ) : (
                <>
                  <P muted small>Adds data and days to the eSIM already on your phone. Nothing new to install.</P>
                  <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 8 }}>
                    {e.topup.options.map((o) => {
                      const on = o.package === pick;
                      return (
                        <Pressable
                          key={o.package}
                          onPress={() => setPick(o.package)}
                          style={{ width: '31%', flexGrow: 1, borderWidth: 2, borderColor: on ? C.teal : C.line, backgroundColor: on ? C.tealWash : '#fff', borderRadius: 12, padding: 10, alignItems: 'center', gap: 2 }}
                        >
                          <Text style={{ fontWeight: '800', fontSize: 16, color: C.ink }}>{o.gb}GB</Text>
                          <Text style={{ color: C.muted, fontSize: 12.5 }}>{o.days} days</Text>
                          <Text style={{ fontWeight: '700', fontSize: 15, color: C.ink, marginTop: 2 }}>{o.price_label}</Text>
                        </Pressable>
                      );
                    })}
                  </View>
                  <Button title={chosen ? `Top up · ${chosen.price_label}` : 'Choose a top-up'} onPress={topup} loading={busy} disabled={!chosen} icon="add-circle-outline" />
                </>
              )}
              {e.topup.history.length ? (
                <View style={{ gap: 6, marginTop: 4 }}>
                  <Text style={{ fontWeight: '700', color: C.ink }}>Top-ups on this eSIM</Text>
                  {e.topup.history.map((h) => (
                    <View key={h.ref} style={{ flexDirection: 'row', alignItems: 'center', gap: 8 }}>
                      <Ionicons name={h.status === 'done' ? 'checkmark-circle' : 'time-outline'} size={18} color={h.status === 'done' ? C.teal : C.muted} />
                      <Text style={{ flex: 1, color: C.ink2 }}>{h.label} · {h.price_label}</Text>
                      <Text style={{ color: C.muted, fontSize: 13 }}>{HISTORY_LABEL[h.status] ?? h.status}</Text>
                    </View>
                  ))}
                </View>
              ) : null}
            </Card>
          ) : null}

          {e.install && installed ? <InstallCard install={e.install} installed /> : null}
          <Button title={`Buy another ${e.destination.replace(/-/g, ' ')} eSIM`} ghost onPress={() => router.push(`/destination/${e.destination}`)} />
        </>
      )}
    </Screen>
  );
}
