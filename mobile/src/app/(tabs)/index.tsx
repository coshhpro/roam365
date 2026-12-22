import { Ionicons } from '@expo/vector-icons';
import { useRouter } from 'expo-router';
import { useCallback, useEffect, useMemo, useState } from 'react';
import { FlatList, Pressable, StyleSheet, Text, TextInput, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { Button, Flag, Loading, Notice } from '@/components/ui';
import { api, type AppConfig, type Destination } from '@/lib/api';
import { C, R } from '@/lib/theme';

type ListResp = { destinations: Destination[]; aliases: Record<string, string[]> };

const POPULAR_ORDER = ['spain', 'turkey', 'greece', 'united-states', 'europe', 'portugal', 'egypt', 'united-arab-emirates', 'thailand', 'italy'];

export default function Shop() {
  const router = useRouter();
  const insets = useSafeAreaInsets();
  const [data, setData] = useState<ListResp | null>(null);
  const [config, setConfig] = useState<AppConfig | null>(null);
  const [err, setErr] = useState<string | null>(null);
  const [q, setQ] = useState('');

  const load = useCallback(() => {
    setErr(null);
    api<ListResp>('/destinations').then(setData, (e: Error) => setErr(e.message));
    api<AppConfig>('/config').then(setConfig, () => undefined);
  }, []);
  useEffect(load, [load]);

  const list = useMemo(() => {
    if (!data) return [];
    const term = q.trim().toLowerCase();
    if (!term) {
      const pop = POPULAR_ORDER.map((s) => data.destinations.find((d) => d.slug === s)).filter(Boolean) as Destination[];
      return pop.concat(data.destinations.filter((d) => !POPULAR_ORDER.includes(d.slug)));
    }
    const hits = new Set<string>();
    for (const [slug, names] of Object.entries(data.aliases)) {
      if (names.some((n) => n.startsWith(term) || (term.length > 3 && n.includes(term)))) hits.add(slug);
    }
    return data.destinations.filter((d) => d.name.toLowerCase().includes(term) || hits.has(d.slug));
  }, [data, q]);

  const header = (
    <View style={{ gap: 14, paddingBottom: 6 }}>
      <View style={[s.hero, { paddingTop: insets.top + 18 }]}>
        <Text style={s.logo}>
          roam<Text style={s.logoBox}> 365 </Text>
        </Text>
        <Text style={s.heroTitle}>Travel data for {data ? data.destinations.length : '200+'} destinations</Text>
        <Text style={s.heroSub}>Instant eSIM, from £2.99. Keep your UK number for calls and texts.</Text>
        <View style={s.search}>
          <Ionicons name="search" size={18} color={C.muted} />
          <TextInput
            value={q}
            onChangeText={setQ}
            placeholder="Where are you going? e.g. Tenerife"
            placeholderTextColor="#94A3B8"
            style={s.searchInput}
            autoCorrect={false}
            returnKeyType="search"
            clearButtonMode="while-editing"
          />
        </View>
      </View>
      {config?.notice ? (
        <View style={{ paddingHorizontal: 18 }}>
          <Notice>{config.notice}</Notice>
        </View>
      ) : null}
      {config?.demo ? (
        <View style={{ paddingHorizontal: 18 }}>
          <Notice>Preview mode: no real eSIMs are issued.</Notice>
        </View>
      ) : null}
      <Text style={s.section}>{q ? `Results for “${q}”` : 'Popular destinations'}</Text>
    </View>
  );

  if (err && !data) {
    return (
      <View style={{ flex: 1, padding: 24, paddingTop: insets.top + 40, gap: 14, backgroundColor: C.bg }}>
        <Notice kind="err">{err}</Notice>
        <Button title="Try again" onPress={load} />
      </View>
    );
  }
  if (!data) return <Loading />;

  return (
    <FlatList
      style={{ backgroundColor: C.bg }}
      data={list}
      keyExtractor={(d) => d.slug}
      ListHeaderComponent={header}
      keyboardShouldPersistTaps="handled"
      contentContainerStyle={{ paddingBottom: 30 }}
      ListEmptyComponent={<Text style={[s.section, { color: C.muted, fontWeight: '400' }]}>No destinations match. Try the country name.</Text>}
      renderItem={({ item, index }) => (
        <>
          {!q && index === POPULAR_ORDER.length ? <Text style={s.section}>All destinations</Text> : null}
          <Pressable onPress={() => router.push(`/destination/${item.slug}`)} style={({ pressed }) => [s.row, pressed && { backgroundColor: C.tealWash }]}>
            <Flag uri={item.flag} />
            <Text style={s.rowName}>{item.name}</Text>
            {item.from !== null ? <Text style={s.rowFrom}>from £{item.from.toFixed(2)}</Text> : null}
            <Ionicons name="chevron-forward" size={18} color="#94A3B8" />
          </Pressable>
        </>
      )}
    />
  );
}

const s = StyleSheet.create({
  hero: { backgroundColor: C.ink, paddingHorizontal: 20, paddingBottom: 22, gap: 8, borderBottomLeftRadius: 24, borderBottomRightRadius: 24 },
  logo: { color: '#fff', fontSize: 24, fontWeight: '800', marginBottom: 10 },
  logoBox: { backgroundColor: C.teal, color: '#fff' },
  heroTitle: { color: '#fff', fontSize: 26, fontWeight: '800', letterSpacing: -0.4 },
  heroSub: { color: '#CBD5E1', fontSize: 15.5, lineHeight: 21 },
  search: { marginTop: 12, flexDirection: 'row', alignItems: 'center', gap: 8, backgroundColor: '#fff', borderRadius: 12, paddingHorizontal: 14 },
  searchInput: { flex: 1, paddingVertical: 14, fontSize: 16, color: C.ink },
  section: { fontSize: 13, fontWeight: '700', color: C.muted, textTransform: 'uppercase', letterSpacing: 0.6, paddingHorizontal: 20, paddingTop: 12, paddingBottom: 6 },
  row: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 12,
    backgroundColor: '#fff',
    marginHorizontal: 18,
    marginBottom: 8,
    padding: 14,
    borderRadius: R,
    borderWidth: 1,
    borderColor: C.line,
  },
  rowName: { flex: 1, fontSize: 16, fontWeight: '600', color: C.ink },
  rowFrom: { fontSize: 14, color: C.tealDark, fontWeight: '600' },
});
