import { useEffect, useState, type ReactNode } from "react";
import { useTranslation } from "react-i18next";
import { Link, useNavigate } from "react-router";
import { BRAND } from "@/core/brand";
import { BrandLogo } from "./BrandLogo";
/** The bar's words and the row's categories, as the feature that reads them hands
 * them over: the frame renders what it is given and reads nothing itself, because a
 * core component may not import a feature. */
export type ShellTopBar = { phone: string; hours: string; notice: string };
export type ShellCategory = { id: string; name_ar: string; name_en: string };

/**
 * The shop frame every storefront screen sits in: the utility bar, the header with
 * the search, the category row, and the footer.
 *
 * The words the shop says about itself are the owner's, read from F03-API-010: the
 * bar's phone, hours and notice, the footer's note and address. The categories in the
 * row and in the footer's first column come from the catalogue, so a speciality he adds
 * appears here without a deploy.
 *
 * The footer's two column headings and its three link labels are navigation, not his
 * words: "Catalogue", "Help", "All products", "My orders" and "Call us" name the app's
 * own destinations and live in this file beside them, so a route and the label that
 * points at it cannot drift apart. A failed read leaves the bar and the columns' rows
 * out rather than rendering empty boxes: the chrome is the frame, not the message.
 */
export function ShopShell({
  children,
  topbar,
  categories = [],
  footerNote,
  address,
}: {
  children: ReactNode;
  topbar?: ShellTopBar;
  categories?: ShellCategory[];
  footerNote?: string;
  address?: string | null;
}) {
  const { t, i18n } = useTranslation();
  const language = i18n.resolvedLanguage ?? "ar";
  const ar = language !== "en";
  const navigate = useNavigate();

  const [term, setTerm] = useState("");

  useEffect(() => {
    document.documentElement.lang = language;
    document.documentElement.dir = i18n.dir(language);
  }, [i18n, language]);

  return (
    <div className="shop-shell">
      {topbar !== undefined &&
        (topbar.phone !== "" ||
          topbar.hours !== "" ||
          topbar.notice !== "") && (
          <div className="shop-topbar">
            <div className="shop-topbar-inner">
              <span>{topbar.notice}</span>
              <span className="shop-topbar-contact">
                {topbar.phone !== "" && <span dir="ltr">{topbar.phone}</span>}
                {topbar.hours !== "" && <span>{topbar.hours}</span>}
              </span>
            </div>
          </div>
        )}

      <header className="shop-header">
        <div className="shop-header-inner">
          <Link className="shop-brand" to="/">
            {/* The lockup carries both languages, so the name is set beside it only when the
                file is missing: the slot falls back to the wordmark rather than to a gap. */}
            <BrandLogo src={BRAND.logoFull} variant="full" />
          </Link>

          <form
            className="shop-search"
            role="search"
            onSubmit={(event) => {
              event.preventDefault();
              const trimmed = term.trim();
              navigate(
                trimmed === ""
                  ? "/catalogue"
                  : `/catalogue?search=${encodeURIComponent(trimmed)}`,
              );
            }}
          >
            <input
              className="field-control"
              type="search"
              value={term}
              aria-label={ar ? "بحث" : "Search"}
              placeholder={
                ar ? "منتج أو ماركة أو رمز" : "Product, brand or code"
              }
              onChange={(event) => setTerm(event.target.value)}
            />
            <button className="button-primary" type="submit">
              {ar ? "بحث" : "Search"}
            </button>
          </form>

          <div className="shop-header-tools">
            <Link className="button-quiet" to="/cart">
              {ar ? "السلة" : "Cart"}
            </Link>
            <Link className="button-quiet" to="/orders">
              {ar ? "طلباتي" : "Orders"}
            </Link>
            <Link className="button-quiet" to="/account">
              {ar ? "حسابي" : "Account"}
            </Link>
            <label className="sr-only" htmlFor="shop-language">
              {t("language")}
            </label>
            <select
              id="shop-language"
              className="language-control"
              value={language}
              onChange={(event) => void i18n.changeLanguage(event.target.value)}
            >
              <option value="en">English</option>
              <option value="ar">العربية</option>
            </select>
          </div>
        </div>

        {categories.length > 0 && (
          <nav
            className="shop-depts"
            aria-label={ar ? "التخصصات" : "Specialities"}
          >
            <Link to="/catalogue">{ar ? "كل المنتجات" : "All products"}</Link>
            {categories.map((row) => (
              <Link key={row.id} to={`/catalogue?category_id=${row.id}`}>
                {ar ? row.name_ar : row.name_en}
              </Link>
            ))}
          </nav>
        )}
      </header>

      <main className="shop-main">{children}</main>

      <footer className="shop-footer">
        <div className="shop-footer-brand">
          <BrandLogo src={BRAND.logoFullLight} variant="full-light" />
          {/* The address is its own field, and an empty one is left out rather than shown as a
              blank line: the shop has not given one yet, and a placeholder would be a fact we
              invented. */}
          {address !== undefined && address !== null && address !== "" && (
            <span className="shop-footer-address" dir="auto">
              {address}
            </span>
          )}
        </div>
        {/*
         * Two columns of routes that already exist. Nothing here is a page we invented for the
         * footer: the catalogue and a speciality are the grid's own URLs, orders is the account's,
         * and contact is the shop's phone, which is the number in the bar above. The legal line the
         * prototype shows is left out until the owner has policy text to put in it.
         */}
        <div className="shop-footer-cols">
          <nav
            className="shop-footer-col"
            aria-label={ar ? "الكتالوج" : "Catalogue"}
          >
            <span className="shop-footer-heading">
              {ar ? "الكتالوج" : "Catalogue"}
            </span>
            <Link to="/catalogue">{ar ? "كل المنتجات" : "All products"}</Link>
            {categories.slice(0, 6).map((row) => (
              <Link key={row.id} to={`/catalogue?category_id=${row.id}`}>
                {ar ? row.name_ar : row.name_en}
              </Link>
            ))}
          </nav>
          <nav
            className="shop-footer-col"
            aria-label={ar ? "المساعدة" : "Help"}
          >
            <span className="shop-footer-heading">
              {ar ? "المساعدة" : "Help"}
            </span>
            <Link to="/orders">{ar ? "طلباتي" : "My orders"}</Link>
            {/* A number, not a page: the shop has no contact screen, and a link to one that does
                not exist is worse than no link. */}
            {topbar !== undefined && topbar.phone !== "" && (
              <a href={`tel:${topbar.phone}`}>{ar ? "اتصل بنا" : "Call us"}</a>
            )}
          </nav>
        </div>
        <div className="shop-footer-legal">
          <span>
            {footerNote !== undefined && footerNote !== ""
              ? footerNote
              : t("title")}
          </span>
          <span>{ar ? "الأسعار بالجنيه المصري" : "Prices in EGP"}</span>
        </div>
      </footer>
    </div>
  );
}
