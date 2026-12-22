import * as WebBrowser from 'expo-web-browser';
import { Platform } from 'react-native';

/**
 * Opens Stripe Checkout in the in-app browser (Apple Pay works there).
 * When payment finishes, the website sends the browser to roam365://order/<token> or
 * roam365://topup/<token>, which closes the browser and comes back here.
 * Returns the path after roam365:// ('order/abc…', 'topup/abc…'), or null if cancelled.
 */
export async function payInBrowser(checkoutUrl: string): Promise<string | null> {
  if (Platform.OS === 'web') {
    // Web preview only: the return page redirects to roam365://, which a desktop browser can't open.
    globalThis.open?.(checkoutUrl, '_blank');
    return null;
  }
  const r = await WebBrowser.openAuthSessionAsync(checkoutUrl, 'roam365://');
  if (r.type !== 'success') return null;
  const m = /^roam365:\/\/(order\/[a-f0-9]{32}|topup\/[a-f0-9]{32})/.exec(r.url);
  return m ? m[1] : null;
}
