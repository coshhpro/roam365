# Roam365 iPhone app

Expo (React Native) app for roam365.co.uk. It talks to the website's API at `https://roam365.co.uk/api/v1`
(code in `app/api.php`), so prices, plans, orders and top-ups always match the website.

- **Shop:** search destinations (holiday spots like "Tenerife" work), pick a data or Unlimited plan, pay with
  Stripe Checkout in the in-app browser (Apple Pay works there). eSIMs are a service used outside the app, so
  Apple in-app purchase isn't used.
- **My eSIMs:** sign in with a 6-digit code by email (same as the website), see every eSIM, data left and
  expiry, one-tap install on iPhone (iOS 17.4+), QR and activation code, and top up data plans.
- **Help:** install steps, WhatsApp and email, sign out, delete account (an App Store requirement).

## Build and submit (no Mac needed)

1. Apple Developer Program membership (Hosts365 Web Services Limited as an organisation needs a D-U-N-S number).
2. A free Expo account at expo.dev.
3. On any computer with Node.js: `cd mobile && npm install && npx eas-cli@latest login`
4. `npx eas-cli@latest build --platform ios --profile production` (EAS signs it with your Apple account).
5. `npx eas-cli@latest submit --platform ios` sends it to App Store Connect for TestFlight and review.

Bundle ID: `uk.co.roam365.app`. Deep link scheme: `roam365://` (Stripe returns to the app through
`https://roam365.co.uk/app/return`).

## Develop

`npm install`, then `npx expo start` and open in Expo Go, or `npm run web` for a browser preview.
Point at a test server with `EXPO_PUBLIC_API_URL=http://.../api/v1`.
