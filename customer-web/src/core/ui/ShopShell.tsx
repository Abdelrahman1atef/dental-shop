import { rememberLanguage } from "@/core/localization";
import { ThemeSwitch } from "@/core/theme/ThemeSwitch";
import { useEffect, useState, type ReactNode } from "react";
import { useTranslation } from "react-i18next";
import { Link, useLocation, useNavigate } from "react-router";
import { BRAND } from "@/core/brand";
import { BrandLogo } from "./BrandLogo";
import { useMediaQuery } from "./useMediaQuery";
/** The bar's words and the row's categories, as the feature that reads them hands
 * them over: the frame renders what it is given and reads nothing itself, because a
 * core component may not import a feature. */
export type ShellTopBar = { phone: string; hours: string; notice: string };
export type ShellCategory = { id: string; name_ar: string; name_en: string };

/** The four glyphs the frame draws. Inline so the shell carries no icon dependency. */
const GLYPH = {
  grid: "M4 4h7v7H4zM13 4h7v7h-7zM4 13h7v7H4zM13 13h7v7h-7z",
  user: "M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM4 21c0-4 3.6-6 8-6s8 2 8 6",
  receipt: "M6 3h12v18l-3-2-3 2-3-2-3 2zM9 8h6M9 12h6",
  cart: "M3 4h2l2.4 11h10.2L20 7H6M9 20a1 1 0 1 0 0-2 1 1 0 0 0 0 2zM18 20a1 1 0 1 0 0-2 1 1 0 0 0 0 2z",
} as const;

function Glyph({ path }: { path: string }) {
  return (
    <svg
      viewBox="0 0 24 24"
      fill="none"
      stroke="currentColor"
      strokeWidth="1.7"
      aria-hidden="true"
    >
      <path d={path} strokeLinecap="round" strokeLinejoin="round" />
    </svg>
  );
}

/**
 * The shop frame every storefront screen sits in: the utility bar, the header with
 * the search, the category rail, the footer, and the phone's bottom tab bar.
 *
 * The words the shop says about itself are the owner's, read from F03-API-010: the
 * bar's phone, hours and notice, the footer's note and address. The categories in the
 * rail and in the footer's first column come from the catalogue, so a speciality he
 * adds appears here without a deploy.
 *
 * The footer's column headings and its link labels are navigation, not his words:
 * "Catalogue", "Help", "All products", "My orders" and "Call us" name the app's own
 * destinations and live in this file beside them, so a route and the label that points
 * at it cannot drift apart. A failed read leaves the bar and the columns' rows out
 * rather than rendering empty boxes: the chrome is the frame, not the message.
 *
 * The frame is three rows on a desktop (bar 38, header 76, rail 48) and two plus a
 * bottom tab bar on a phone, which is what took the storefront from 340px of header
 * before the first product to 108.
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
  const { pathname, search, hash } = useLocation();
  // The frame changes its markup at the phone breakpoint, not only its styling: one
  // "Account" link in the tree, not two. See useMediaQuery.
  const phone = useMediaQuery("(max-width: 720px)", false);

  const [term, setTerm] = useState("");

  useEffect(() => {
    document.documentElement.lang = language;
    document.documentElement.dir = i18n.dir(language);
  }, [i18n, language]);

  /** A rail link is current when the catalogue is open on that category. */
  const currentCategory = new URLSearchParams(search).get("category_id");
  const onCatalogue = /^(?:\/(?:ar|en))?\/catalogue$/.test(pathname);
  const isCurrent = (target: string) => pathname === target;

  const bar =
    topbar !== undefined &&
    (topbar.phone !== "" || topbar.hours !== "" || topbar.notice !== "");

  return (
    <div className="sf">
      {bar && (
        <div className="sf-topbar">
          <div className="wrap">
            <div className="l">
              {topbar.hours !== "" && <span>{topbar.hours}</span>}
              {topbar.hours !== "" && topbar.phone !== "" && (
                <span className="sep" />
              )}
              {topbar.phone !== "" && (
                <span dir="ltr" className="num">
                  {topbar.phone}
                </span>
              )}
            </div>
            <div className="r">
              {topbar.notice !== "" && <span>{topbar.notice}</span>}
              {topbar.notice !== "" && <span className="sep" />}
              <ThemeSwitch arabic={language === "ar"} />
              <label className="sr-only" htmlFor="shop-language">
                {t("language")}
              </label>
              <select
                id="shop-language"
                className="language-control"
                value={language}
                onChange={(event) => {
                  const next = event.target.value;
                  if (/^\/(ar|en)(?:\/|$)/.test(pathname)) {
                    navigate(
                      {
                        pathname: pathname.replace(/^\/(ar|en)/, "/" + next),
                        search,
                        hash,
                      },
                      { replace: true },
                    );
                  }
                  rememberLanguage(next);
                  void i18n.changeLanguage(event.target.value);
                }}
              >
                <option value="en">English</option>
                <option value="ar">العربية</option>
              </select>
            </div>
          </div>
        </div>
      )}

      <header className="sf-header">
        <div className="wrap">
          <Link className="sf-logo" to="/" aria-label={t("title")}>
            {/* The lockup carries both languages, so the name is set beside it only when the
                file is missing: the slot falls back to the wordmark rather than to a gap. */}
            <BrandLogo src={BRAND.logoFull} variant="full" />
          </Link>

          <form
            className="search sf-search"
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
              type="search"
              value={term}
              aria-label={ar ? "بحث" : "Search"}
              placeholder={
                ar ? "منتج أو ماركة أو رمز" : "Product, brand or code"
              }
              onChange={(event) => setTerm(event.target.value)}
            />
            <button type="submit">{ar ? "بحث" : "Search"}</button>
          </form>

          {!phone && (
            <div className="sf-actions">
              <Link
                className="sf-action"
                to="/catalogue"
                aria-current={onCatalogue ? "page" : undefined}
              >
                <Glyph path={GLYPH.grid} />
                {ar ? "الأقسام" : "Browse"}
              </Link>
              <Link
                className="sf-action"
                to="/orders"
                aria-current={isCurrent("/orders") ? "page" : undefined}
              >
                <Glyph path={GLYPH.receipt} />
                {ar ? "طلباتي" : "Orders"}
              </Link>
              <Link
                className="sf-action"
                to="/account"
                aria-current={isCurrent("/account") ? "page" : undefined}
              >
                <Glyph path={GLYPH.user} />
                {ar ? "حسابي" : "Account"}
              </Link>
              <Link
                className="sf-action is-cart"
                to="/cart"
                aria-current={isCurrent("/cart") ? "page" : undefined}
              >
                <Glyph path={GLYPH.cart} />
                {ar ? "السلة" : "Cart"}
              </Link>
            </div>
          )}
        </div>
      </header>

      {categories.length > 0 && (
        <nav className="sf-rail" aria-label={ar ? "التخصصات" : "Specialities"}>
          <div className="wrap">
            <Link
              to="/catalogue"
              aria-current={
                onCatalogue && currentCategory === null ? "page" : undefined
              }
            >
              {ar ? "كل المنتجات" : "All products"}
            </Link>
            {categories.map((row) => (
              <Link
                key={row.id}
                to={`/catalogue?category_id=${row.id}`}
                aria-current={
                  onCatalogue && currentCategory === row.id ? "page" : undefined
                }
              >
                {ar ? row.name_ar : row.name_en}
              </Link>
            ))}
          </div>
        </nav>
      )}

      <main className="sf-main">{children}</main>

      <footer className="sf-footer">
        <div className="wrap">
          <div className="cols">
            <div>
              <BrandLogo src={BRAND.logoFullLight} variant="full-light" />
              {/* The address is its own field, and an empty one is left out rather than shown
                  as a blank line: the shop has not given one yet, and a placeholder would be a
                  fact we invented. */}
              {address !== undefined && address !== null && address !== "" && (
                <span className="addr" dir="auto">
                  {address}
                </span>
              )}
            </div>
            {/*
             * Two columns of routes that already exist. Nothing here is a page we invented for
             * the footer: the catalogue and a speciality are the grid's own URLs, orders is the
             * account's, and contact is the shop's phone, which is the number in the bar above.
             */}
            <nav aria-label={ar ? "الكتالوج" : "Catalogue"}>
              <h4>{ar ? "الكتالوج" : "Catalogue"}</h4>
              <ul>
                <li>
                  <Link to="/catalogue">
                    {ar ? "كل المنتجات" : "All products"}
                  </Link>
                </li>
                {categories.slice(0, 6).map((row) => (
                  <li key={row.id}>
                    <Link to={`/catalogue?category_id=${row.id}`}>
                      {ar ? row.name_ar : row.name_en}
                    </Link>
                  </li>
                ))}
              </ul>
            </nav>
            <nav aria-label={ar ? "المساعدة" : "Help"}>
              <h4>{ar ? "المساعدة" : "Help"}</h4>
              <ul>
                <li>
                  <Link to="/orders">{ar ? "طلباتي" : "My orders"}</Link>
                </li>
                {/* A number, not a page: the shop has no contact screen, and a link to one
                    that does not exist is worse than no link. */}
                {topbar !== undefined && topbar.phone !== "" && (
                  <li>
                    <a href={`tel:${topbar.phone}`}>
                      {ar ? "اتصل بنا" : "Call us"}
                    </a>
                  </li>
                )}
              </ul>
            </nav>
          </div>
          <div className="bar">
            <span>
              {footerNote !== undefined && footerNote !== ""
                ? footerNote
                : t("title")}
            </span>
            <span>{ar ? "الأسعار بالجنيه المصري" : "Prices in EGP"}</span>
          </div>
        </div>
      </footer>

      {/* Phones only: the four destinations a thumb reaches, with the rail's categories a
          scroll away in the header. The desktop hides it in shell.css. */}
      {phone && (
        <nav className="tabbar" aria-label={ar ? "التنقل" : "Navigation"}>
          <Link to="/" aria-current={isCurrent("/") ? "page" : undefined}>
            <Glyph path={GLYPH.grid} />
            {ar ? "الرئيسية" : "Home"}
          </Link>
          <Link to="/catalogue" aria-current={onCatalogue ? "page" : undefined}>
            <Glyph path={GLYPH.receipt} />
            {ar ? "الأقسام" : "Browse"}
          </Link>
          <Link
            to="/cart"
            aria-current={isCurrent("/cart") ? "page" : undefined}
          >
            <Glyph path={GLYPH.cart} />
            {ar ? "السلة" : "Cart"}
          </Link>
          <Link
            to="/account"
            aria-current={isCurrent("/account") ? "page" : undefined}
          >
            <Glyph path={GLYPH.user} />
            {ar ? "حسابي" : "Account"}
          </Link>
        </nav>
      )}
    </div>
  );
}
