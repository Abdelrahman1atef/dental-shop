import i18next from "i18next";
import { initReactI18next } from "react-i18next";

const STORAGE_KEY = "kelancare.language";

/**
 * The language the console was last left in, or Arabic when it has never been chosen.
 *
 * The choice was never stored, so every reload came back in Arabic whatever the reader had picked, and the direction
 * with it. A browser that refuses storage (private mode, a blocked origin) is not a reason to fail to boot: it reads
 * as Arabic, which is what the console showed before this.
 */
export function storedLanguage(): "ar" | "en" {
  try {
    return window.localStorage.getItem(STORAGE_KEY) === "en" ? "en" : "ar";
  } catch {
    return "ar";
  }
}

export const localization = i18next.createInstance();
void localization.use(initReactI18next).init({
  lng: storedLanguage(),
  fallbackLng: "ar",
  interpolation: { escapeValue: false },
  resources: {
    en: {
      translation: {
        title: "KelanCare",
        tagline: "Dental Supplies & Equipment · Administration",
        language: "Language",
      },
    },
    ar: {
      translation: {
        title: "كيلان كير",
        tagline: "مستلزمات وتجهيزات طب الأسنان · الإدارة",
        language: "اللغة",
      },
    },
  },
});

localization.on("languageChanged", (language) => {
  try {
    window.localStorage.setItem(STORAGE_KEY, language === "en" ? "en" : "ar");
  } catch {
    // The choice is a convenience; a browser that will not keep it still gets the switch for this page.
  }
});
