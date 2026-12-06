import { useEffect } from "react";
import { useTranslation } from "react-i18next";
import { IdentityPanel } from "@/features/identity/IdentityPanel";

export default function App() {
  const { t, i18n } = useTranslation();
  const language = i18n.resolvedLanguage ?? "ar";
  useEffect(() => {
    document.documentElement.lang = language;
    document.documentElement.dir = i18n.dir(language);
  }, [i18n, language]);
  return (
    <main className="mx-auto max-w-3xl p-8 text-foreground bg-background">
      <h1 className="text-2xl font-semibold">{t("title")}</h1>
      <label className="mt-4 block">
        {t("language")}{" "}
        <select
          value={language}
          onChange={(event) => void i18n.changeLanguage(event.target.value)}
        >
          <option value="en">English</option>
          <option value="ar">العربية</option>
        </select>
      </label>
      {import.meta.env.VITE_ADMIN_IDENTITY_SYNTHETIC === "true" && (
        <IdentityPanel />
      )}
    </main>
  );
}
