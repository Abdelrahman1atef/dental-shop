import { useContext } from "react";
import { BrowserRouter, Route, Routes } from "react-router";
import { AuthContext } from "@/app/providers/AuthContext";
import App from "@/App";
import { CatalogPage } from "@/features/catalog/CatalogPage";
import { HomePage } from "@/features/catalog/HomePage";
import { NotFoundPage } from "@/features/catalog/NotFoundPage";
import { CartPage } from "@/features/cart/CartPage";
import { CheckoutPage } from "@/features/checkout/CheckoutPage";
import { OrdersPage } from "@/features/orders/OrdersPage";
import { OrderPage } from "@/features/orders/OrderPage";
import { addToCart } from "@/features/cart/cartApi";
import { ProductPage } from "@/features/catalog/ProductPage";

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
      <Routes>
        <Route path="/" element={<HomePage onAddToCart={addToCart} />} />
        <Route path="/catalogue" element={<CatalogPage />} />
        <Route
          path="/product/:id"
          element={<ProductPage onAddToCart={addToCart} />}
        />
        <Route path="/cart" element={<CartPage />} />
        <Route path="/checkout" element={<CheckoutRoute />} />
        <Route path="/orders" element={<OrdersRoute />} />
        <Route path="/orders/:orderId" element={<OrderRoute />} />
        <Route path="/account" element={<App />} />
        <Route path="*" element={<NotFoundPage />} />
      </Routes>
    </BrowserRouter>
  );
}
