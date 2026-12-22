import { Redirect } from 'expo-router';

/** roam365://cancelled from an abandoned checkout: just go back to the app. */
export default function Cancelled() {
  return <Redirect href="/" />;
}
