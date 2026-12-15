import { QueryClient, QueryClientProvider } from "@tanstack/react-query";
import { I18nextProvider } from "react-i18next";
import { useState, type PropsWithChildren } from "react";
import { getReadRetryDelay, shouldRetryRead } from "@/core/api/client";
import { localization } from "@/core/localization";
import { AdminSessionProvider } from "./AdminSessionProvider";
import { AuthContext } from "./AuthContext";

const initialAuth = { status: "unknown" } as const;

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
  return (
    <I18nextProvider i18n={localization}>
      <AuthContext.Provider value={initialAuth}>
        <QueryClientProvider client={queryClient}>
          <AdminSessionProvider>{children}</AdminSessionProvider>
        </QueryClientProvider>
      </AuthContext.Provider>
    </I18nextProvider>
  );
}
