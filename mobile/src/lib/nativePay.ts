import { initPaymentSheet, initStripe, presentPaymentSheet } from '@stripe/stripe-react-native';

export const MERCHANT_ID = 'merchant.merchant.uk.co.roam365.app';
let readyKey: string | null = null;

/**
 * Shows Stripe's payment sheet inside the app: Apple Pay (Face ID) or card.
 * Returns 'paid', 'cancelled', or throws with a message the customer can read.
 */
export async function payNative(p: { publishableKey: string; clientSecret: string; label: string; amount: string; email?: string }): Promise<'paid' | 'cancelled'> {
  if (readyKey !== p.publishableKey) {
    await initStripe({ publishableKey: p.publishableKey, merchantIdentifier: MERCHANT_ID, urlScheme: 'roam365' });
    readyKey = p.publishableKey;
  }
  const init = await initPaymentSheet({
    merchantDisplayName: 'Roam365',
    paymentIntentClientSecret: p.clientSecret,
    returnURL: 'roam365://stripe-redirect',
    applePay: { merchantCountryCode: 'GB', cartItems: [{ paymentType: 'Immediate', label: `Roam365 – ${p.label}`, amount: p.amount }] },
    defaultBillingDetails: p.email ? { email: p.email } : undefined,
    style: 'alwaysLight',
  });
  if (init.error) throw new Error(init.error.message || 'Payment could not start. Please try again.');
  const r = await presentPaymentSheet();
  if (r.error) {
    if (r.error.code === 'Canceled') return 'cancelled';
    throw new Error(r.error.message || 'Payment did not go through. Please try again.');
  }
  return 'paid';
}

export const nativePayAvailable = true;
