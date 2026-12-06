import {
  connectAuthEmulator,
  getAuth,
  inMemoryPersistence,
  setPersistence,
} from "firebase/auth";
import { initializeApp } from "firebase/app";

const config = {
  apiKey: import.meta.env.VITE_FIREBASE_API_KEY ?? "",
  authDomain: import.meta.env.VITE_FIREBASE_AUTH_DOMAIN ?? "",
  projectId: import.meta.env.VITE_FIREBASE_PROJECT_ID ?? "",
  appId: import.meta.env.VITE_FIREBASE_APP_ID ?? "",
};

export const firebaseConfigured = Object.values(config).every(Boolean);
const app = firebaseConfigured ? initializeApp(config, "customer-auth") : null;
export const firebaseAuth = app ? getAuth(app) : null;

let configured = false;
export async function configureFirebaseAuth() {
  if (!firebaseAuth || configured) return firebaseAuth;
  await setPersistence(firebaseAuth, inMemoryPersistence);
  const emulator = import.meta.env.VITE_FIREBASE_AUTH_EMULATOR;
  if (emulator && import.meta.env.DEV) {
    const endpoint = new URL(emulator);
    if (
      !(
        endpoint.hostname === "127.0.0.1" || endpoint.hostname === "localhost"
      ) ||
      endpoint.protocol !== "http:"
    ) {
      throw new Error("Firebase Auth Emulator must use a local HTTP endpoint.");
    }
    connectAuthEmulator(firebaseAuth, emulator, { disableWarnings: true });
  }
  configured = true;
  return firebaseAuth;
}
