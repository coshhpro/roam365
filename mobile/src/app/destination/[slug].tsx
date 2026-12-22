import { Ionicons } from '@expo/vector-icons';
import { Stack, useLocalSearchParams, useRouter } from 'expo-router';
import { useCallback, useEffect, useState } from 'react';
import { Pressable, StyleSheet, Text, TextInput, View } from 'react-native';
import { Button, Card, Flag, H1, H2, Loading, Notice, P, Screen } from '@/components/ui';
import { api, type DestinationDetail, type PlanOption } from '@/lib/api';
import { useAuth } from '@/lib/auth';
import { nativePayAvailable, payNative } from '@/lib/nativePay';
import { payInBrowser } from '@/lib/pay';
import { C } from '@/lib/theme';

export default function DestinationScreen() {
  const { slug } = useLocalSearchParams<{ slug: string }>();
  const router = useRouter();
  const auth = useAuth();
  const [d, setD] = useState<DestinationDetail | null>(null);
  const [err, setErr] = useState<string | null>(null);
  const [kind, setKind] = useState<'data' | 'unlimited'>('data');
  const [pick, setPick] = useState<string | null>(null);
  const [email, setEmail] = useState(auth.email ?? auth.lastEmail);
  const [ok, setOk] = useState(false);
  const [code, setCode] = useState('');
  const [codeOpen, setCodeOpen] = useState(false);
  const [busy, setBusy] = useState(false);
  const [buyErr, setBuyErr] = useState<string | null>(null);

  const load = useCallback(
    (promo = '') => {
      api<DestinationDetail>(`/destinations/${slug}${promo ? `?code=${encodeURIComponent(promo)}` : ''}`).then(
        (r) => {
          setD(r);
          setPick((p) => p ?? r.plans[Math.min(2, r.plans.length - 1)]?.plan ?? r.unlimited[0]?.plan ?? null);
        },
        (e: Error) => setErr(e.message),
      );
    },
    [slug],
  );
  useEffect(() => load(), [load]);

  if (err) return <Screen><Notice kind="err">{err}</Notice></Screen>;
  if (!d) return <Loading />;

  const options: PlanOption[] = kind === 'data' ? d.plans : d.unlimited;
  const chosen = [...d.plans, ...d.unlimited].find((p) => p.plan === pick) ?? null;
  const emailOk = /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email.trim());

  async function buy() {
    if (!chosen) return;
    setBusy(true);
    setBuyErr(null);
    try {
      auth.rememberEmail(email.trim());
      const r = await api<{ order: string; checkout_url?: string; client_secret?: string; publishable_key?: string; amount_label?: string }>('/checkout', {
        method: 'POST',
        body: { plan: chosen.plan, email: email.trim(), compatible: ok, code: d?.code?.valid ? d.code.code : undefined, native: nativePayAvailable },
      });
      if (r.client_secret && r.publishable_key) {
        const res = await payNative({
          publishableKey: r.publishable_key,
          clientSecret: r.client_secret,
          label: `${d?.destination.name} ${chosen.label}`,
          amount: (r.amount_label ?? chosen.pay_label).replace(/[^0-9.]/g, ''),
          email: email.trim(),
        });
        if (res === 'paid') router.push(`/order/${r.order}`);
      } else if (r.checkout_url) {
        const back = await payInBrowser(r.checkout_url);
        if (back) router.push(`/${back}` as `/order/${string}`);
      }
    } catch (e) {
      setBuyErr((e as Error).message);
    } finally {
      setBusy(false);
    }
  }

  return (
    <Screen>
      <Stack.Screen options={{ title: d.destination.name }} />
      <View style={{ flexDirection: 'row', alignItems: 'center', gap: 12 }}>
        <Flag uri={d.destination.flag} size={44} />
        <View style={{ flex: 1 }}>
          <H1>{d.destination.name} eSIM</H1>
        </View>
      </View>
      <P muted>Delivered instantly. Install it before you go and it starts when you land.</P>

      {d.unlimited.length ? (
        <View style={s.seg}>
          {(['data', 'unlimited'] as const).map((k) => (
            <Pressable
              key={k}
              onPress={() => {
                setKind(k);
                const first = (k === 'data' ? d.plans : d.unlimited)[k === 'data' ? Math.min(2, d.plans.length - 1) : Math.min(2, d.unlimited.length - 1)];
                if (first) setPick(first.plan);
              }}
              style={[s.segBtn, kind === k && s.segOn]}
            >
              <Text style={[s.segText, kind === k && { color: C.ink }]}>{k === 'data' ? 'Data plans' : 'Unlimited'}</Text>
            </Pressable>
          ))}
        </View>
      ) : null}
      {kind === 'unlimited' && d.unlimited_note ? <P small muted>{d.unlimited_note}</P> : null}

      <View style={{ gap: 8 }}>
        {options.map((p) => {
          const on = p.plan === pick;
          return (
            <Pressable key={p.plan} onPress={() => setPick(p.plan)} style={[s.plan, on && s.planOn]} accessibilityRole="radio" accessibilityState={{ checked: on }}>
              <Ionicons name={on ? 'radio-button-on' : 'radio-button-off'} size={22} color={on ? C.teal : '#94A3B8'} />
              <View style={{ flex: 1 }}>
                <Text style={s.planName}>{kind === 'data' ? `${p.gb}GB` : `${p.days} days`}</Text>
                <Text style={s.planSub}>{kind === 'data' ? `${p.days} days${p.topup ? ' · can be topped up' : ''}` : 'Unlimited data'}</Text>
              </View>
              <View style={{ alignItems: 'flex-end' }}>
                {p.pay < p.price ? <Text style={s.was}>{p.price_label}</Text> : null}
                <Text style={s.price}>{p.pay_label}</Text>
              </View>
            </Pressable>
          );
        })}
      </View>

      <Card style={{ gap: 12 }}>
        <H2>Your details</H2>
        <View style={{ gap: 6 }}>
          <P small muted>Email for your eSIM and receipt</P>
          <TextInput
            value={email}
            onChangeText={setEmail}
            keyboardType="email-address"
            autoCapitalize="none"
            autoComplete="email"
            textContentType="emailAddress"
            placeholder="you@example.com"
            placeholderTextColor="#94A3B8"
            style={s.input}
          />
        </View>
        <Pressable onPress={() => setOk(!ok)} style={{ flexDirection: 'row', gap: 10, alignItems: 'flex-start' }} accessibilityRole="checkbox" accessibilityState={{ checked: ok }}>
          <Ionicons name={ok ? 'checkbox' : 'square-outline'} size={24} color={ok ? C.teal : '#94A3B8'} />
          <Text style={{ flex: 1, fontSize: 15, color: C.ink2, lineHeight: 21 }}>My phone supports eSIM and isn't locked to my network. (iPhone XR or newer usually does.)</Text>
        </Pressable>
        {codeOpen ? (
          <View style={{ flexDirection: 'row', gap: 8 }}>
            <TextInput value={code} onChangeText={setCode} autoCapitalize="characters" placeholder="Discount code" placeholderTextColor="#94A3B8" style={[s.input, { flex: 1 }]} />
            <Pressable onPress={() => load(code.trim())} style={s.apply}>
              <Text style={{ color: '#fff', fontWeight: '700' }}>Apply</Text>
            </Pressable>
          </View>
        ) : (
          <Pressable onPress={() => setCodeOpen(true)}>
            <Text style={{ color: C.tealDark, fontWeight: '600' }}>Have a discount code?</Text>
          </Pressable>
        )}
        {d.code ? <Notice kind={d.code.valid ? 'ok' : 'err'}>{d.code.valid ? `${d.code.code} applied.` : `${d.code.code} isn't valid or has expired.`}</Notice> : null}
        {buyErr ? <Notice kind="err">{buyErr}</Notice> : null}
        <Button title={chosen ? `Buy for ${chosen.pay_label}` : 'Choose a plan'} onPress={buy} loading={busy} disabled={!chosen || !emailOk || !ok} icon="lock-closed" />
        <P small muted style={{ textAlign: 'center' }}>Secure payment by Stripe. Apple Pay or card.</P>
      </Card>
    </Screen>
  );
}

const s = StyleSheet.create({
  seg: { flexDirection: 'row', backgroundColor: '#E2E8F0', borderRadius: 12, padding: 4 },
  segBtn: { flex: 1, paddingVertical: 10, borderRadius: 9, alignItems: 'center' },
  segOn: { backgroundColor: '#fff' },
  segText: { fontWeight: '700', color: C.muted, fontSize: 15 },
  plan: { flexDirection: 'row', alignItems: 'center', gap: 12, backgroundColor: '#fff', borderWidth: 2, borderColor: C.line, borderRadius: 14, padding: 14 },
  planOn: { borderColor: C.teal, backgroundColor: C.tealWash },
  planName: { fontSize: 17, fontWeight: '700', color: C.ink },
  planSub: { fontSize: 13.5, color: C.muted, marginTop: 2 },
  price: { fontSize: 18, fontWeight: '800', color: C.ink },
  was: { fontSize: 13, color: C.muted, textDecorationLine: 'line-through' },
  input: { borderWidth: 1, borderColor: C.line, borderRadius: 10, paddingHorizontal: 12, paddingVertical: 12, fontSize: 16, color: C.ink, backgroundColor: '#fff' },
  apply: { backgroundColor: C.ink, borderRadius: 10, paddingHorizontal: 16, justifyContent: 'center' },
});
