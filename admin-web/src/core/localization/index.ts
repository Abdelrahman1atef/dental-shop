import i18next from "i18next";
import { initReactI18next } from "react-i18next";

export const localization = i18next.createInstance();
void localization.use(initReactI18next).init({
  lng: "ar",
  fallbackLng: "ar",
  interpolation: { escapeValue: false },
  resources: {
    en: {
      translation: {
        title: "Dental Shop Administration",
        language: "Language",
      },
    },
    ar: {
      translation: { title: "إدارة متجر مستلزمات الأسنان", language: "اللغة" },
    },
  },
});
