import i18next from "i18next";
import { initReactI18next } from "react-i18next";

export const localization = i18next.createInstance();
void localization.use(initReactI18next).init({
  lng: document.documentElement.lang === "en" ? "en" : "ar",
  fallbackLng: "ar",
  interpolation: { escapeValue: false },
  resources: {
    en: {
      translation: {
        title: "KelanCare",
        tagline: "Dental Supplies & Equipment",
        language: "Language",
      },
    },
    ar: {
      translation: {
        title: "كيلان كير",
        tagline: "مستلزمات وتجهيزات طب الأسنان",
        language: "اللغة",
      },
    },
  },
});

export function rememberLanguage(language: string) {
  try {
    window.localStorage.setItem(
      "kelancare.customer.language",
      language === "en" ? "en" : "ar",
    );
  } catch {
    // The selected language remains active for this document.
  }
}
