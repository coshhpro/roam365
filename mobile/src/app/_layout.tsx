import { Stack } from 'expo-router';
import { StatusBar } from 'expo-status-bar';
import { AuthProvider } from '@/lib/auth';
import { C } from '@/lib/theme';

export default function RootLayout() {
  return (
    <AuthProvider>
      <StatusBar style="dark" />
      <Stack
        screenOptions={{
          headerTintColor: C.tealDark,
          headerTitleStyle: { color: C.ink, fontWeight: '700' },
          headerBackButtonDisplayMode: 'minimal',
          contentStyle: { backgroundColor: C.bg },
        }}
      >
        <Stack.Screen name="(tabs)" options={{ headerShown: false, title: 'Back' }} />
        <Stack.Screen name="destination/[slug]" options={{ title: '' }} />
        <Stack.Screen name="order/[token]" options={{ title: 'Your eSIM', headerBackVisible: false, gestureEnabled: false }} />
        <Stack.Screen name="esim/[token]" options={{ title: 'eSIM' }} />
        <Stack.Screen name="topup/[token]" options={{ title: 'Top-up', headerBackVisible: false }} />
        <Stack.Screen name="cancelled" options={{ headerShown: false }} />
      </Stack>
    </AuthProvider>
  );
}
