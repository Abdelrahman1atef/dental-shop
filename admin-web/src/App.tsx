import { ThemeSwitch } from "@/core/theme/ThemeSwitch";
import { useEffect } from "react";
import { useTranslation } from "react-i18next";
import { NavLink } from "react-router";
import { AdminNav } from "@/app/AdminNav";
import { IdentityPanel } from "@/app/IdentityPanel";
import { useAdminSession } from "@/app/providers/AdminSessionContext";
import type { ConsoleSection } from "@/app/routes";

/** The shell. `section` is the screen the current address asks for, and it is the only screen the page renders. */
export default function App({ section }: { section: ConsoleSection }) {
  const { t, i18n } = useTranslation();
  const { session } = useAdminSession();
  const language = i18n.resolvedLanguage ?? "ar";
  const onIdentity = section.id === "identity-workspace";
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
          {session && (
            <NavLink className="admin-profile-link" to="/">
              <span aria-hidden="true">◈</span>
              {session.user.display_name}
            </NavLink>
          )}
          <ThemeSwitch arabic={language === "ar"} />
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
      <div
        className={`admin-layout ${session ? "" : "admin-layout-signed-out"}`.trim()}
      >
        {session && (
          <aside className="admin-sidebar">
            <p className="admin-sidebar-heading">
              {language === "ar" ? "مساحة العمل" : "Workspace"}
            </p>
            <AdminNav session={session} />
          </aside>
        )}
        <main className="admin-main">
          <div className="admin-content">
            {!onIdentity && (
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
            )}
            <IdentityPanel section={section} />
          </div>
        </main>
      </div>
    </div>
  );
}
