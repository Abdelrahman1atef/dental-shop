import { createContext, useContext } from "react";
import type { MutableRefObject } from "react";
import type { AdminSession } from "@/features/identity/identityApi";

/**
 * The admin session, held once and read by both the shell and the panel.
 *
 * The sidebar's items and the panels behind them are two halves of one fact: an item may only be offered when its
 * section is on the page. While the session lived inside the panel the shell could not see it, so the sidebar offered
 * six destinations to a visitor who had one, and five of those clicks did nothing. One owner for the session is what
 * lets the shell ask the same question the panel answers.
 */
export type AdminSessionState = {
  session: AdminSession | null;
  setSession: (value: AdminSession | null) => void;
  /** The session as callbacks see it, so a deferred operation never reads a stale one. */
  activeSession: MutableRefObject<AdminSession | null>;
};

export const AdminSessionContext = createContext<AdminSessionState | null>(
  null,
);

export function useAdminSession(): AdminSessionState {
  const state = useContext(AdminSessionContext);
  if (state === null) {
    throw new Error("useAdminSession was used outside AdminSessionProvider");
  }
  return state;
}
