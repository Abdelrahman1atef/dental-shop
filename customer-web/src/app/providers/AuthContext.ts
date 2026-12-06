import { createContext } from "react";

export interface Customer {
  id: string;
  mobile: string;
  email: string;
  display_name: string | null;
  locale: "ar" | "en" | null;
  status: "active" | "disabled";
  version: number;
}

export type AuthState =
  | { status: "initializing" }
  | { status: "signed-out" }
  | { status: "authenticated"; customer: Customer; etag?: string }
  | { status: "unavailable" }
  | { status: "logout-unconfirmed" }
  | { status: "denied" };

export const AuthContext = createContext<{
  state: AuthState;
  refresh(): Promise<void>;
  signOut(): Promise<boolean>;
} | null>(null);
