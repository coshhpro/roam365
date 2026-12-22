// Web preview: the native payment sheet doesn't exist here, so the app falls back to Stripe Checkout.
export const MERCHANT_ID = '';
export const nativePayAvailable = false;
export async function payNative(_p: { publishableKey: string; clientSecret: string; label: string; amount: string; email?: string }): Promise<'paid' | 'cancelled'> {
  throw new Error('Not available on web');
}
