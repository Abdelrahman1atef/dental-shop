import { BrowserRouter, Route, Routes } from "react-router";
import App from "@/App";
import { CatalogPage } from "@/features/catalog/CatalogPage";
import { NotFoundPage } from "@/features/catalog/NotFoundPage";
import { ProductPage } from "@/features/catalog/ProductPage";

export function AppRouter() {
  return (
    <BrowserRouter>
      <Routes>
        <Route path="/" element={<CatalogPage />} />
        <Route path="/product/:id" element={<ProductPage />} />
        <Route path="/account" element={<App />} />
        <Route path="*" element={<NotFoundPage />} />
      </Routes>
    </BrowserRouter>
  );
}
