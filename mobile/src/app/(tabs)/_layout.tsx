import { Ionicons } from '@expo/vector-icons';
import { Tabs } from 'expo-router';
import { C } from '@/lib/theme';

export default function TabLayout() {
  return (
    <Tabs
      screenOptions={{
        tabBarActiveTintColor: C.tealDark,
        tabBarInactiveTintColor: '#94A3B8',
        headerTitleStyle: { color: C.ink, fontWeight: '700' },
        sceneStyle: { backgroundColor: C.bg },
      }}
    >
      <Tabs.Screen
        name="index"
        options={{ title: 'Shop', headerShown: false, tabBarIcon: ({ color, size }) => <Ionicons name="globe-outline" size={size} color={color as string} /> }}
      />
      <Tabs.Screen
        name="esims"
        options={{ title: 'My eSIMs', tabBarIcon: ({ color, size }) => <Ionicons name="card-outline" size={size} color={color as string} /> }}
      />
      <Tabs.Screen
        name="help"
        options={{ title: 'Help', tabBarIcon: ({ color, size }) => <Ionicons name="help-circle-outline" size={size} color={color as string} /> }}
      />
    </Tabs>
  );
}
