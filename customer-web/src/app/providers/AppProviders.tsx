import { QueryClient, QueryClientProvider } from "@tanstack/react-query";
import { I18nextProvider } from "react-i18next";
import {
  useCallback,
  useEffect,
  useRef,
  useState,
  type PropsWithChildren,
} from "react";
import { z } from "zod";
import {
  ApiError,
  api,
  getReadRetryDelay,
  readCustomerCsrfCookie,
  runCustomerCookieMutation,
  shouldRetryRead,
  success,
} from "@/core/api/client";
import { localization } from "@/core/localization";
import { AuthContext, type AuthState } from "./AuthContext";

const customerSchema = z.object({
  id: z.string(),
  mobile: z.string(),
  email: z.string().email(),
  display_name: z.string().nullable(),
  locale: z.enum(["ar", "en"]).nullable(),
  status: z.enum(["active", "disabled"]),
  version: z.number().int().positive(),
});

function logoutPending() {
  return document.cookie
    .split(";")
    .some((item) => item.trim() === "dental_logout_pending=1");
}

function setLogoutPending(value: boolean) {
  const secure = window.location.protocol === "https:" ? "; Secure" : "";
  document.cookie = value
    ? `dental_logout_pending=1; Path=/; Max-Age=604800; SameSite=Strict${secure}`
    : `dental_logout_pending=; Path=/; Max-Age=0; SameSite=Strict${secure}`;
}

export { setLogoutPending };

export function AppProviders({ children }: PropsWithChildren) {
  const [queryClient] = useState(
    () =>
      new QueryClient({
        defaultOptions: {
          queries: {
            staleTime: 30_000,
            gcTime: 5 * 60_000,
            refetchOnWindowFocus: true,
            refetchOnReconnect: true,
            retry: shouldRetryRead,
            retryDelay: getReadRetryDelay,
          },
          mutations: { retry: false, networkMode: "always" },
        },
      }),
  );
  const [state, setState] = useState<AuthState>({ status: "initializing" });
  const currentEpoch = useRef(0);
  const currentCustomerId = useRef<string | null>(null);
  const refresh = useCallback(async () => {
    const current = ++currentEpoch.current;
    if (logoutPending()) {
      setState({ status: "logout-unconfirmed" });
      return;
    }
    try {
      const result = await api.get("/me", success(customerSchema));
      if (current !== currentEpoch.current) return;
      if (
        currentCustomerId.current !== null &&
        currentCustomerId.current !== result.body.data.id
      )
        queryClient.clear();
      currentCustomerId.current = result.body.data.id;
      setState({
        status: "authenticated",
        customer: result.body.data,
        etag: result.etag,
      });
    } catch (error) {
      if (current !== currentEpoch.current) return;
      currentCustomerId.current = null;
      queryClient.clear();
      if (error instanceof ApiError && error.status === 401)
        setState({ status: "signed-out" });
      else if (
        error instanceof ApiError &&
        [403, 409].includes(error.status ?? 0)
      )
        setState({ status: "denied" });
      else setState({ status: "unavailable" });
    }
  }, [queryClient]);
  useEffect(() => {
    void refresh();
  }, [refresh]); // Restore only from the server cookie and canonical /me.
  const signOut = useCallback(async () => {
    setLogoutPending(true);
    currentEpoch.current += 1;
    const logoutEpoch = currentEpoch.current;
    currentCustomerId.current = null;
    setState({ status: "signed-out" });
    queryClient.clear();
    try {
      const result = await runCustomerCookieMutation(
        () => logoutEpoch === currentEpoch.current,
        async () => {
          let csrf = readCustomerCsrfCookie();
          if (!csrf) {
            await api.bootstrapCsrf();
            if (logoutEpoch !== currentEpoch.current) return undefined;
            csrf = readCustomerCsrfCookie();
          }
          if (!csrf) return false;
          return api.mutate(
            "DELETE",
            "/auth/session",
            success(z.object({ revoked: z.boolean() })),
            { customerCsrf: csrf },
          );
        },
      );
      if (result === undefined) return false;
      if (result === false) {
        if (logoutEpoch === currentEpoch.current)
          setState({ status: "logout-unconfirmed" });
        return false;
      }
      if (logoutEpoch !== currentEpoch.current) return false;
      setLogoutPending(false);
      setState({ status: "signed-out" });
      return true;
    } catch {
      if (logoutEpoch === currentEpoch.current)
        setState({ status: "logout-unconfirmed" });
      return false;
    }
  }, [queryClient]);
  return (
    <I18nextProvider i18n={localization}>
      <AuthContext.Provider value={{ state, refresh, signOut }}>
        <QueryClientProvider client={queryClient}>
          {children}
        </QueryClientProvider>
      </AuthContext.Provider>
    </I18nextProvider>
  );
}
