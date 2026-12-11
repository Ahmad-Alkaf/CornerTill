import i18n from "i18next";
import { initReactI18next } from "react-i18next";
import Backend from "i18next-http-backend";
import LanguageDetector from "i18next-browser-languagedetector";
import en from "../../public/locales/en/translation.json";

i18n
  .use(Backend)
  .use(initReactI18next)
  .use(LanguageDetector)
  .init({
    // English is in the bundle (the English text is the key, so the file is
    // almost empty): an English page renders without a wait for a request
    // (LCP). Arabic still loads from /locales/ar/translation.json.
    resources: { en: { translation: en } },
    partialBundledLanguages: true,
    // English unless the browser asks for Arabic (or the user picked a language before).
    fallbackLng: "en",
    supportedLngs: ["en", "ar"],
    load: "languageOnly", // "ar-SA" -> "ar"
    detection: {
      order: ["localStorage", "cookie", "navigator"],
      caches: ["localStorage", "cookie"], // keep the user's language
    },
  });

// Keep <html lang> and dir (rtl for Arabic) in step with the selected
// language. The layouts use logical Tailwind classes (ms-, pe-, start-, ...),
// so the whole page follows <html dir>.
function applyLanguageToHtml(lng: string) {
  const lang = i18n.resolvedLanguage ?? lng;
  document.documentElement.lang = lang;
  document.documentElement.dir = i18n.dir(lang);
}
i18n.on("languageChanged", applyLanguageToHtml);
// English is in the bundle, so init can finish before this line (the event
// above came too early). While another language still loads, resolvedLanguage
// is the English fallback: keep the server's lang and dir until the
// languageChanged event.
if (i18n.isInitialized && i18n.resolvedLanguage)
  applyLanguageToHtml(i18n.resolvedLanguage);

export default i18n;
