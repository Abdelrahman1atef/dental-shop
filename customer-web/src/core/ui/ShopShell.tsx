import { useEffect, type ReactNode } from "react";
import { useTranslation } from "react-i18next";
import { Link } from "react-router";

/**
 * The shop frame both storefront screens sit in: the brand, the language switch
 * and the one line that says what the shop is.
 *
 * The language switch lives here rather than in the account page because a
 * visitor who never signs in still has to be able to read the shop in their own
 * language.
 */
export function ShopShell({ children }: { children: ReactNode }) {
  const { t, i18n } = useTranslation();
  const language = i18n.resolvedLanguage ?? "ar";

  useEffect(() => {
    document.documentElement.lang = language;
    document.documentElement.dir = i18n.dir(language);
  }, [i18n, language]);

  return (
    <div className="shop-shell">
      <header className="shop-header">
        <Link className="shop-brand" to="/">
          <span className="brand-mark" aria-hidden="true">
            DS
          </span>
          <span>
            <strong>{t("title")}</strong>
            <span className="shop-brand-line">
              {language === "ar"
                ? "مستلزمات وأجهزة طب الأسنان"
                : "Dental supplies and equipment"}
            </span>
          </span>
        </Link>
        <div className="shop-header-tools">
          <Link className="button-quiet" to="/cart">
            {language === "ar" ? "السلة" : "Cart"}
          </Link>
          <Link className="button-quiet" to="/orders">
            {language === "ar" ? "طلباتي" : "Orders"}
          </Link>
          <Link className="button-quiet" to="/account">
            {language === "ar" ? "حسابي" : "Account"}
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
      </header>
      <main className="shop-main">{children}</main>
      <footer className="shop-footer">
        <span>{t("title")}</span>
        <span>
          {language === "ar" ? "الأسعار بالجنيه المصري" : "Prices in EGP"}
        </span>
      </footer>
    </div>
  );
}
