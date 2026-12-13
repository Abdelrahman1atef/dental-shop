import { useContext } from "react";
import { BrowserRouter, Route, Routes } from "react-router";
import { AuthContext } from "@/app/providers/AuthContext";
import App from "@/App";
import { CatalogPage } from "@/features/catalog/CatalogPage";
import { NotFoundPage } from "@/features/catalog/NotFoundPage";
import { CartPage } from "@/features/cart/CartPage";
import { CheckoutPage } from "@/features/checkout/CheckoutPage";
import { addToCart } from "@/features/cart/cartApi";
import { ProductPage } from "@/features/catalog/ProductPage";

/** The app layer knows the session; the checkout screen only needs the answer. */
function CheckoutRoute() {
  const auth = useContext(AuthContext);
  return <CheckoutPage signedIn={auth?.state.status === "authenticated"} />;
}

export function AppRouter() {
  return (
    <BrowserRouter>
      <Routes>
        <Route path="/" element={<CatalogPage />} />
        <Route
          path="/product/:id"
          element={<ProductPage onAddToCart={addToCart} />}
        />
        <Route path="/cart" element={<CartPage />} />
        <Route path="/checkout" element={<CheckoutRoute />} />
        <Route path="/account" element={<App />} />
        <Route path="*" element={<NotFoundPage />} />
      </Routes>
    </BrowserRouter>
  );
}
