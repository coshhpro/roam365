import { useFocusEffect, useRouter } from 'expo-router';
import { useCallback, useState } from 'react';
import { StyleSheet, Text, TextInput, View } from 'react-native';
import { Button, Card, Flag, H1, H2, Loading, Notice, P, Pill, Row, Screen } from '@/components/ui';
import { api, type Esim } from '@/lib/api';
import { useAuth } from '@/lib/auth';
import { C } from '@/lib/theme';

export default function MyEsims() {
  const auth = useAuth();
  if (!auth.ready) return <Loading />;
  return auth.email ? <EsimList /> : <SignIn />;
}

function SignIn() {
  const auth = useAuth();
  const [email, setEmail] = useState(auth.lastEmail);
  const [code, setCode] = useState('');
  const [step, setStep] = useState<'email' | 'code'>('email');
  const [busy, setBusy] = useState(false);
  const [err, setErr] = useState<string | null>(null);

  async function send() {
    setBusy(true);
    setErr(null);
    try {
      await auth.sendCode(email.trim().toLowerCase());
      setStep('code');
    } catch (e) {
      setErr((e as Error).message);
    } finally {
      setBusy(false);
    }
  }
  async function verify() {
    setBusy(true);
    setErr(null);
    try {
      await auth.verify(email.trim().toLowerCase(), code);
    } catch (e) {
      setErr((e as Error).message);
    } finally {
      setBusy(false);
    }
  }

  return (
    <Screen>
      <H1>Your eSIMs</H1>
      <P muted>Sign in to get your QR code again, check how much data you have left and top up. No password: we'll email you a code.</P>
      <Card style={{ gap: 12 }}>
        {step === 'email' ? (
          <>
            <P small muted>The email you used to buy your eSIM</P>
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
              onSubmitEditing={send}
            />
            {err ? <Notice kind="err">{err}</Notice> : null}
            <Button title="Email me a code" onPress={send} loading={busy} disabled={!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email.trim())} />
          </>
        ) : (
          <>
            {err ? <Notice kind="err">{err}</Notice> : <Notice kind="ok">We've emailed a 6-digit code to {email.trim()}. Check your junk folder if it's not there in a minute.</Notice>}
            <TextInput
              value={code}
              onChangeText={(t) => setCode(t.replace(/\D/g, '').slice(0, 6))}
              keyboardType="number-pad"
              textContentType="oneTimeCode"
              autoComplete="one-time-code"
              placeholder="123456"
              placeholderTextColor="#94A3B8"
              style={[s.input, s.code]}
              autoFocus
              onSubmitEditing={verify}
            />
            <Button title="Sign in" onPress={verify} loading={busy} disabled={code.length !== 6} />
            <Button title="Use a different email" ghost onPress={() => { setStep('email'); setCode(''); setErr(null); }} />
          </>
        )}
      </Card>
    </Screen>
  );
}

function EsimList() {
  const auth = useAuth();
  const router = useRouter();
  const [list, setList] = useState<Esim[] | null>(null);
  const [err, setErr] = useState<string | null>(null);
  const [refreshing, setRefreshing] = useState(false);

  const load = useCallback(async () => {
    try {
      const r = await api<{ esims: Esim[] }>('/esims');
      setList(r.esims);
      setErr(null);
    } catch (e) {
      setErr((e as Error).message);
    }
  }, []);
  useFocusEffect(
    useCallback(() => {
      void load();
    }, [load]),
  );

  if (!list && !err) return <Loading />;
  return (
    <Screen
      refreshing={refreshing}
      onRefresh={async () => {
        setRefreshing(true);
        await load();
        setRefreshing(false);
      }}
    >
      <P muted small>Signed in as {auth.email}</P>
      {err ? <Notice kind="err">{err}</Notice> : null}
      {list && !list.length ? (
        <Card style={{ gap: 10 }}>
          <H2>No eSIMs yet</H2>
          <P muted>We couldn't find any eSIMs bought with {auth.email}. If you used another email, sign out in Help and sign in with that one.</P>
          <Button title="Find an eSIM" onPress={() => router.navigate('/')} />
        </Card>
      ) : null}
      {list?.map((e) => (
        <Row key={e.token} onPress={() => router.push(`/esim/${e.token}`)}>
          <Flag uri={e.flag} />
          <View style={{ flex: 1, gap: 4 }}>
            <Text style={{ fontSize: 16, fontWeight: '700', color: C.ink }}>{e.plan}</Text>
            <View style={{ flexDirection: 'row', alignItems: 'center', gap: 8, flexWrap: 'wrap' }}>
              <Pill label={e.status_label} tone={e.data?.expired ? 'off' : e.data?.active ? 'on' : undefined} />
              {e.data && !e.data.expired && e.data.total_bytes ? <Text style={{ color: C.muted, fontSize: 13.5 }}>{e.data.left_label} left</Text> : null}
            </View>
          </View>
        </Row>
      ))}
    </Screen>
  );
}

const s = StyleSheet.create({
  input: { borderWidth: 1, borderColor: C.line, borderRadius: 10, paddingHorizontal: 12, paddingVertical: 13, fontSize: 16, color: C.ink, backgroundColor: '#fff' },
  code: { fontSize: 28, letterSpacing: 8, textAlign: 'center', fontWeight: '700' },
});
