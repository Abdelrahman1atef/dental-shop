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

localization.on("languageChanged", (language) => {
  try {
    window.localStorage.setItem(
      "kelancare.customer.language",
      language.split("-")[0] === "en" ? "en" : "ar",
    );
  } catch {
    // Changing language still works for this document.
  }
});
