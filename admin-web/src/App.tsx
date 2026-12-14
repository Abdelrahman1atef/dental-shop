import { useEffect } from "react";
import { useTranslation } from "react-i18next";
import { IdentityPanel } from "@/app/IdentityPanel";

export default function App() {
  const { t, i18n } = useTranslation();
  const language = i18n.resolvedLanguage ?? "ar";
  useEffect(() => {
    document.documentElement.lang = language;
    document.documentElement.dir = i18n.dir(language);
  }, [i18n, language]);
  return (
    <div className="admin-app">
      <header className="admin-topbar">
        <div className="admin-brand">
          <img
            className="admin-brand-mark"
            src="/brand/kelancare-mark.svg"
            alt=""
            // The mark is the owner's file; if it is not there the name beside it carries the
            // brand, which is why this never renders a broken image into the top bar.
            onError={(event) => {
              event.currentTarget.style.display = "none";
            }}
          />
          <span className="admin-brand-name">
            <strong>{t("title")}</strong>
            <small>{t("tagline")}</small>
          </span>
        </div>
        <div className="admin-topbar-controls">
          <label className="sr-only" htmlFor="admin-language">
            {t("language")}
          </label>
          <select
            id="admin-language"
            className="language-control"
            value={language}
            onChange={(event) => void i18n.changeLanguage(event.target.value)}
          >
            <option value="en">English</option>
            <option value="ar">العربية</option>
          </select>
        </div>
      </header>
      {/* The workspace renders for whoever the identity panel has authenticated.
          It used to render only when VITE_ADMIN_IDENTITY_ENABLED was set, which
          meant a production build showed "not enabled" and no screen at all; the
          panels are gated by the session inside the identity panel, not by the
          build. */}
      <div className="admin-layout">
        <aside className="admin-sidebar">
          <p className="admin-sidebar-heading">
            {language === "ar" ? "مساحة العمل" : "Workspace"}
          </p>
          <nav
            aria-label={
              language === "ar" ? "التنقل الرئيسي" : "Primary navigation"
            }
            className="admin-nav"
          >
            <a
              className="admin-nav-item"
              aria-current="page"
              href="#identity-workspace"
            >
              <span aria-hidden="true">◈</span>
              {language === "ar" ? "الهوية والأمان" : "Identity & security"}
            </a>
            <a className="admin-nav-item" href="#catalog-drafts">
              <span aria-hidden="true">▤</span>
              {language === "ar" ? "المنتجات" : "Products"}
            </a>
            <a className="admin-nav-item" href="#orders">
              <span aria-hidden="true">▦</span>
              {language === "ar" ? "الطلبات" : "Orders"}
            </a>
            <a className="admin-nav-item" href="#stock-levels">
              <span aria-hidden="true">▣</span>
              {language === "ar" ? "المخزون" : "Stock"}
            </a>
            <a className="admin-nav-item" href="#storefront-text">
              <span aria-hidden="true">✎</span>
              {language === "ar" ? "نصوص المتجر" : "Storefront text"}
            </a>
            <a className="admin-nav-item" href="#delivery-coverage">
              <span aria-hidden="true">⌖</span>
              {language === "ar" ? "مناطق التوصيل" : "Delivery areas"}
            </a>
          </nav>
        </aside>
        <main className="admin-main">
          <div className="admin-content">
            <header className="admin-page-header">
              <div>
                <h1 className="admin-page-title">{t("title")}</h1>
                <p className="admin-page-description">
                  {language === "ar"
                    ? "إدارة الجلسة والكتالوج بحسب الصلاحيات الحالية."
                    : "Manage your session and catalog using current permissions."}
                </p>
              </div>
            </header>
            <IdentityPanel />
          </div>
        </main>
      </div>
    </div>
  );
}
