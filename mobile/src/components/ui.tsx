import { Ionicons } from '@expo/vector-icons';
import * as Clipboard from 'expo-clipboard';
import { Image } from 'expo-image';
import { useState, type ReactNode } from 'react';
import {
  ActivityIndicator,
  Linking,
  Platform,
  Pressable,
  RefreshControl,
  ScrollView,
  StyleSheet,
  Text,
  View,
  type StyleProp,
  type TextStyle,
  type ViewStyle,
} from 'react-native';
import type { DataBalance, Install } from '@/lib/api';
import { C, R } from '@/lib/theme';

export function Screen({ children, refreshing, onRefresh }: { children: ReactNode; refreshing?: boolean; onRefresh?: () => void }) {
  return (
    <ScrollView
      style={{ flex: 1, backgroundColor: C.bg }}
      contentContainerStyle={{ padding: 18, paddingBottom: 48, gap: 14 }}
      keyboardShouldPersistTaps="handled"
      refreshControl={onRefresh ? <RefreshControl refreshing={!!refreshing} onRefresh={onRefresh} tintColor={C.teal} /> : undefined}
    >
      {children}
    </ScrollView>
  );
}

export function Card({ children, style }: { children: ReactNode; style?: StyleProp<ViewStyle> }) {
  return <View style={[s.card, style]}>{children}</View>;
}

export function H1({ children }: { children: ReactNode }) {
  return <Text style={s.h1}>{children}</Text>;
}
export function H2({ children, style }: { children: ReactNode; style?: StyleProp<TextStyle> }) {
  return <Text style={[s.h2, style]}>{children}</Text>;
}
export function P({ children, muted, small, style }: { children: ReactNode; muted?: boolean; small?: boolean; style?: StyleProp<TextStyle> }) {
  return <Text style={[s.p, muted && { color: C.muted }, small && { fontSize: 13 }, style]}>{children}</Text>;
}

export function Button({
  title,
  onPress,
  loading,
  disabled,
  ghost,
  icon,
}: {
  title: string;
  onPress: () => void;
  loading?: boolean;
  disabled?: boolean;
  ghost?: boolean;
  icon?: keyof typeof Ionicons.glyphMap;
}) {
  const off = disabled || loading;
  return (
    <Pressable
      accessibilityRole="button"
      onPress={off ? undefined : onPress}
      style={({ pressed }) => [s.btn, ghost && s.btnGhost, off && { opacity: 0.55 }, pressed && !off && { opacity: 0.85 }]}
    >
      {loading ? (
        <ActivityIndicator color={ghost ? C.ink : '#fff'} />
      ) : (
        <View style={{ flexDirection: 'row', alignItems: 'center', gap: 8 }}>
          {icon ? <Ionicons name={icon} size={18} color={ghost ? C.ink : '#fff'} /> : null}
          <Text style={[s.btnText, ghost && { color: C.ink }]}>{title}</Text>
        </View>
      )}
    </Pressable>
  );
}

export function Notice({ kind = 'info', children }: { kind?: 'info' | 'ok' | 'err'; children: ReactNode }) {
  const bg = kind === 'ok' ? C.greenLight : kind === 'err' ? C.redLight : C.amberLight;
  const fg = kind === 'ok' ? C.green : kind === 'err' ? C.red : C.amber;
  return (
    <View style={[s.notice, { backgroundColor: bg }]}>
      <Text style={{ color: fg, fontSize: 15, lineHeight: 21 }}>{children}</Text>
    </View>
  );
}

export function Pill({ label, tone }: { label: string; tone?: 'on' | 'off' }) {
  const bg = tone === 'on' ? C.tealLight : tone === 'off' ? C.redLight : '#F1F5F9';
  const fg = tone === 'on' ? '#115E59' : tone === 'off' ? C.red : C.ink2;
  return (
    <View style={{ backgroundColor: bg, borderRadius: 999, paddingHorizontal: 10, paddingVertical: 4, alignSelf: 'flex-start' }}>
      <Text style={{ color: fg, fontSize: 12.5, fontWeight: '600' }}>{label}</Text>
    </View>
  );
}

export function Loading() {
  return (
    <View style={{ flex: 1, alignItems: 'center', justifyContent: 'center', padding: 40, backgroundColor: C.bg }}>
      <ActivityIndicator size="large" color={C.teal} />
    </View>
  );
}

export function Flag({ uri, size = 34 }: { uri: string | null | undefined; size?: number }) {
  return (
    <Image
      source={uri ? { uri } : undefined}
      style={{ width: size, height: size * 0.75, borderRadius: 5, backgroundColor: '#F1F5F9' }}
      contentFit="cover"
      accessibilityIgnoresInvertColors
    />
  );
}

export function UsageBar({ data }: { data: DataBalance }) {
  if (!data.total_bytes) return null;
  const left = Math.max(0, Math.min(1, data.left_bytes / data.total_bytes));
  return (
    <View style={{ gap: 8 }}>
      <View style={{ height: 12, backgroundColor: C.line, borderRadius: 999, overflow: 'hidden' }}>
        <View style={{ width: `${left * 100}%`, height: '100%', backgroundColor: C.teal, borderRadius: 999 }} />
      </View>
      <Text style={s.p}>
        <Text style={{ fontWeight: '700' }}>{data.left_label} left</Text>
        <Text style={{ color: C.muted }}> of {data.total_label}</Text>
      </Text>
    </View>
  );
}

/** One-tap install, QR code and activation code. */
export function InstallCard({ install, installed }: { install: Install; installed?: boolean }) {
  const [copied, setCopied] = useState(false);
  const ios = Platform.OS === 'ios';
  return (
    <Card style={{ gap: 12 }}>
      <H2>{installed ? 'Need to install it again?' : 'Install your eSIM'}</H2>
      {installed ? (
        <P muted small>
          It's already installed. An eSIM can usually only be installed once, so only reinstall it if we've asked you to.
        </P>
      ) : (
        <P muted small>
          Install it now while you're on Wi-Fi. Your plan only starts when you arrive and connect at your destination.
        </P>
      )}
      {ios && install.ios_url ? (
        <>
          <Button title="Install on this iPhone" icon="download-outline" onPress={() => void Linking.openURL(install.ios_url)} />
          <P muted small>
            Needs iOS 17.4 or later. Follow the steps on screen and label it Roam365.
          </P>
        </>
      ) : null}
      {install.qr_url ? (
        <View style={{ alignItems: 'center', gap: 6 }}>
          <Image source={{ uri: install.qr_url }} style={{ width: 200, height: 200, borderRadius: 12 }} contentFit="contain" />
          <P muted small>
            Or scan this from another phone's screen.
          </P>
        </View>
      ) : null}
      <View style={{ gap: 6 }}>
        <P small muted>
          Activation code (to enter by hand)
        </P>
        <Pressable
          onPress={async () => {
            await Clipboard.setStringAsync(install.activation_code);
            setCopied(true);
            setTimeout(() => setCopied(false), 2000);
          }}
          style={s.code}
        >
          <Text style={{ flex: 1, fontFamily: Platform.select({ ios: 'Menlo', default: 'monospace' }), fontSize: 12.5 }} selectable>
            {install.activation_code}
          </Text>
          <Text style={{ color: C.tealDark, fontWeight: '700' }}>{copied ? 'Copied' : 'Copy'}</Text>
        </Pressable>
      </View>
      <P small muted>
        ICCID {install.iccid}
      </P>
    </Card>
  );
}

export function Row({ children, onPress }: { children: ReactNode; onPress?: () => void }) {
  return (
    <Pressable onPress={onPress} style={({ pressed }) => [s.card, s.row, pressed && { borderColor: C.teal }]}>
      {children}
      {onPress ? <Ionicons name="chevron-forward" size={20} color="#94A3B8" /> : null}
    </Pressable>
  );
}

const s = StyleSheet.create({
  card: { backgroundColor: C.card, borderRadius: R, borderWidth: 1, borderColor: C.line, padding: 16 },
  row: { flexDirection: 'row', alignItems: 'center', gap: 12 },
  h1: { fontSize: 28, fontWeight: '800', color: C.ink, letterSpacing: -0.5 },
  h2: { fontSize: 18, fontWeight: '700', color: C.ink },
  p: { fontSize: 15.5, lineHeight: 22, color: C.ink2 },
  btn: { backgroundColor: C.teal, borderRadius: 12, paddingVertical: 15, paddingHorizontal: 18, alignItems: 'center', justifyContent: 'center', minHeight: 50 },
  btnGhost: { backgroundColor: '#fff', borderWidth: 1, borderColor: C.line },
  btnText: { color: '#fff', fontWeight: '700', fontSize: 16 },
  notice: { borderRadius: 12, padding: 12 },
  code: { flexDirection: 'row', alignItems: 'center', gap: 10, backgroundColor: '#F1F5F9', borderRadius: 10, padding: 12 },
});
