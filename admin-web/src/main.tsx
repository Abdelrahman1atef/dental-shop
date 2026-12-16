import { StrictMode } from "react";
import "@fontsource-variable/inter";
import "@fontsource-variable/cairo";
import { createRoot } from "react-dom/client";
import { AppRouter } from "@/app/router";
import { AppProviders } from "@/app/providers/AppProviders";
import "@/core/theme/index.css";

createRoot(document.getElementById("root")!).render(
  <StrictMode>
    <AppProviders>
      <AppRouter />
    </AppProviders>
  </StrictMode>,
);
