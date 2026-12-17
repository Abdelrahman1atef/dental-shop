import { lazy, Suspense, useContext, useLayoutEffect } from "react";
import { BrowserRouter, Route, Routes, useLocation } from "react-router";
import { AuthContext } from "@/app/providers/AuthContext";
import { useTranslation } from "react-i18next";
import { CatalogPage } from "@/features/catalog/CatalogPage";
import { HomePage } from "@/features/catalog/HomePage";
import { NotFoundPage } from "@/features/catalog/NotFoundPage";
import { CartPage } from "@/features/cart/CartPage";
import { CheckoutPage } from "@/features/checkout/CheckoutPage";
import { OrdersPage } from "@/features/orders/OrdersPage";
import { OrderPage } from "@/features/orders/OrderPage";
import { addToCart } from "@/features/cart/cartApi";
import { ProductPage } from "@/features/catalog/ProductPage";

const App = lazy(() => import("@/App"));

function StoreRoutes() {
  const { pathname } = useLocation();
  const { i18n } = useTranslation();
  const explicit = pathname.match(/^\/(ar|en)(?:\/|$)/)?.[1];
  useLayoutEffect(() => {
    if (explicit && explicit !== i18n.resolvedLanguage)
      void i18n.changeLanguage(explicit);
  }, [explicit, i18n]);
  const ar = i18n.resolvedLanguage !== "en";
  const publicPage =
    /^(?:\/(?:ar|en))?\/(?:catalogue\/?)?$/.test(pathname) ||
    /^\/(?:ar|en)$/.test(pathname) ||
    /^\/(?:product|(?:ar|en)\/products)\/[^/]+\/?$/.test(pathname);
  return (
    <>
      {!publicPage && <meta name="robots" content="noindex, nofollow" />}
      <Suspense
        fallback={<p role="status">{ar ? "جارٍ التحميل…" : "Loading…"}</p>}
      >
        <Routes>
          {["", "/ar", "/en"].map((prefix) => (
            <Route key={prefix} path={prefix || "/"}>
              <Route index element={<HomePage onAddToCart={addToCart} />} />
              <Route path="catalogue" element={<CatalogPage />} />
              <Route
                path={prefix ? "products/:id" : "product/:id"}
                element={<ProductPage onAddToCart={addToCart} />}
              />
            </Route>
          ))}
          <Route path="/cart" element={<CartPage />} />
          <Route path="/checkout" element={<CheckoutRoute />} />
          <Route path="/orders" element={<OrdersRoute />} />
          <Route path="/orders/:orderId" element={<OrderRoute />} />
          <Route path="/account" element={<App />} />
          <Route path="*" element={<NotFoundPage />} />
        </Routes>
      </Suspense>
    </>
  );
}

/** The app layer knows the session; a feature only needs the answer. */
function useSignedIn() {
  const auth = useContext(AuthContext);
  return auth?.state.status === "authenticated";
}

function CheckoutRoute() {
  return <CheckoutPage signedIn={useSignedIn()} />;
}

function OrdersRoute() {
  return <OrdersPage signedIn={useSignedIn()} />;
}

function OrderRoute() {
  return <OrderPage signedIn={useSignedIn()} />;
}

export function AppRouter() {
  return (
    <BrowserRouter>
      <StoreRoutes />
    </BrowserRouter>
  );
}
