import { useCallback, useMemo, useRef, useState } from "react";
import type { PropsWithChildren } from "react";
import type { AdminSession } from "@/features/identity/identityApi";
import { AdminSessionContext } from "./AdminSessionContext";

/**
 * One session for the shell and the panel. The panel still owns every write to it (sign-in, verification, refresh,
 * sign-out); this only moves where it is kept so the sidebar can read the same value.
 */
export function AdminSessionProvider({ children }: PropsWithChildren) {
  const [session, updateSession] = useState<AdminSession | null>(null);
  const activeSession = useRef<AdminSession | null>(null);
  const setSession = useCallback((value: AdminSession | null) => {
    activeSession.current = value;
    updateSession(value);
  }, []);
  const value = useMemo(
    () => ({ session, setSession, activeSession }),
    [session, setSession],
  );

  return (
    <AdminSessionContext.Provider value={value}>
      {children}
    </AdminSessionContext.Provider>
  );
}
