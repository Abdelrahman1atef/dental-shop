import { BrowserRouter, Navigate, Route, Routes } from "react-router";
import App from "@/App";
import { SECTIONS } from "@/app/routes";

/**
 * One route per screen, built from the same table the sidebar reads.
 *
 * Nothing here names a screen: a section added to `routes.ts` is routed and listed by that act alone. The catch-all
 * sends an address nobody serves back to the index rather than showing a console with no screen in it.
 */
export function consoleRoutes() {
  return [
    ...SECTIONS.map((section) => (
      <Route
        key={section.id}
        path={section.path}
        element={<App section={section} />}
      />
    )),
    <Route key="unknown" path="*" element={<Navigate to="/" replace />} />,
  ];
}

export function AppRouter() {
  return (
    <BrowserRouter>
      <Routes>{consoleRoutes()}</Routes>
    </BrowserRouter>
  );
}
