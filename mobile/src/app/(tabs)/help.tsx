import Constants from 'expo-constants';
import * as WebBrowser from 'expo-web-browser';
import { useState } from 'react';
import { Alert, Linking, Platform, Text, View } from 'react-native';
import { Button, Card, H2, P, Screen } from '@/components/ui';
import { useAuth } from '@/lib/auth';
import { C } from '@/lib/theme';

const SITE = 'https://roam365.co.uk';
const WHATSAPP = '447356071397';
const EMAIL = 'hello@roam365.co.uk';

const STEPS = [
  ['Before you go', 'Install your eSIM at home on Wi-Fi. Tap “Install on this iPhone”, or scan the QR code from another screen.'],
  ['Label it', 'Call the new line Roam365. Keep your UK line as the default for calls and texts so people can still reach you.'],
  ['When you land', 'Turn on the Roam365 line, choose it for Mobile Data and switch on Data Roaming for it. Your plan starts now.'],
  ['Running low?', 'Top up from My eSIMs. The data goes straight onto the same eSIM, with nothing new to install.'],
];

function confirm(title: string, msg: string, action: string): Promise<boolean> {
  if (Platform.OS === 'web') return Promise.resolve(globalThis.confirm?.(`${title}\n\n${msg}`) ?? false);
  return new Promise((res) =>
    Alert.alert(title, msg, [
      { text: 'Cancel', style: 'cancel', onPress: () => res(false) },
      { text: action, style: 'destructive', onPress: () => res(true) },
    ]),
  );
}

export default function Help() {
  const auth = useAuth();
  const [busy, setBusy] = useState(false);
  const open = (path: string) => void WebBrowser.openBrowserAsync(SITE + path);

  return (
    <Screen>
      <Card style={{ gap: 12 }}>
        <H2>How it works</H2>
        {STEPS.map(([t, d], i) => (
          <View key={t} style={{ flexDirection: 'row', gap: 12 }}>
            <View style={{ width: 26, height: 26, borderRadius: 13, backgroundColor: C.tealLight, alignItems: 'center', justifyContent: 'center' }}>
              <Text style={{ color: C.tealDark, fontWeight: '800' }}>{i + 1}</Text>
            </View>
            <View style={{ flex: 1, gap: 2 }}>
              <Text style={{ fontWeight: '700', color: C.ink, fontSize: 15.5 }}>{t}</Text>
              <P small muted>{d}</P>
            </View>
          </View>
        ))}
        <Button title="Full installation guide" ghost onPress={() => open('/help')} />
        <Button title="Does my phone support eSIM?" ghost onPress={() => open('/compatible-phones')} />
      </Card>

      <Card style={{ gap: 10 }}>
        <H2>Talk to us</H2>
        <P muted small>We're a small UK team. Quote your order number (R365-…) and we'll sort it out.</P>
        <Button title="WhatsApp us" icon="logo-whatsapp" onPress={() => void Linking.openURL(`https://wa.me/${WHATSAPP}`)} />
        <Button title={`Email ${EMAIL}`} icon="mail-outline" ghost onPress={() => void Linking.openURL(`mailto:${EMAIL}`)} />
      </Card>

      <Card style={{ gap: 10 }}>
        <H2>Account</H2>
        {auth.email ? (
          <>
            <P muted small>Signed in as {auth.email}</P>
            <Button title="Sign out" ghost onPress={() => void auth.signOut()} />
            <Button
              title="Delete my account"
              ghost
              loading={busy}
              onPress={async () => {
                const yes = await confirm(
                  'Delete your account?',
                  'This signs you out on every device and deletes your Roam365 account. Your eSIMs keep working, and we keep order records for accounting as our privacy policy explains.',
                  'Delete',
                );
                if (!yes) return;
                setBusy(true);
                try {
                  await auth.deleteAccount();
                } finally {
                  setBusy(false);
                }
              }}
            />
          </>
        ) : (
          <P muted small>Sign in from My eSIMs to see your eSIMs and top up.</P>
        )}
      </Card>

      <View style={{ flexDirection: 'row', justifyContent: 'center', gap: 18, flexWrap: 'wrap' }}>
        {[
          ['Terms', '/terms'],
          ['Refunds', '/refunds'],
          ['Privacy', '/privacy'],
        ].map(([l, p]) => (
          <Text key={p} onPress={() => open(p)} style={{ color: C.tealDark, fontWeight: '600' }}>
            {l}
          </Text>
        ))}
      </View>
      <P small muted style={{ textAlign: 'center' }}>
        Roam365 is a service of Hosts365 Web Services Limited, County Durham, UK.{'\n'}Version {Constants.expoConfig?.version ?? '1.0.0'}
      </P>
    </Screen>
  );
}
