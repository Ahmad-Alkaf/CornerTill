import i18n from "i18next";
import { initReactI18next } from "react-i18next";
import Backend from "i18next-http-backend";
import LanguageDetector from "i18next-browser-languagedetector";
import en from "../../public/locales/en/translation.json";

/**
 * The home page has one URL for each language (/ and /ar), so search engines
 * can index the Arabic page. The language of such a URL wins over the saved
 * choice, the same as on the server (SetLocale::PATH_LOCALES). Other URLs
 * have no language.
 *
 * A visit to /ar also saves Arabic as the choice (i18next saves the detected
 * language in `caches`). This is on purpose: the links of the page (login,
 * sign-up, logo) are Inertia visits that keep this language in the browser,
 * so the server must read the same language from the cookie (validation and
 * flash messages). A visitor from an Arabic search thus stays in Arabic; the
 * EN/AR switch changes the choice.
 */
export const HOME_URLS = { en: "/", ar: "/ar" } as const;

function pathLanguage(pathname: string): string | undefined {
  return pathname.replace(/\/+$/, "") === HOME_URLS.ar ? "ar" : undefined;
}

const languageDetector = new LanguageDetector();
// Not "path": that is a built-in detector, and init() adds the built-in
// detectors again, so a custom detector with the same name would be lost.
languageDetector.addDetector({
  name: "homeUrl",
  lookup: () => pathLanguage(window.location.pathname),
});

/**
 * Save the language for the next request or page load (the same localStorage
 * key and cookie that i18n.changeLanguage writes), with no change to this
 * page: before a full page load to the URL of that language, and before each
 * Inertia request (resources/js/app.tsx).
 */
export function saveLanguage(lng: string): void {
  languageDetector.cacheUserLanguage(lng);
}

i18n
  .use(Backend)
  .use(initReactI18next)
  .use(languageDetector)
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
      // "homeUrl": /ar is always Arabic (the detector above).
      order: ["homeUrl", "localStorage", "cookie", "navigator"],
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
// i18next saves a new language at the start of the change, but the page shows
// it only when its file is loaded. An Inertia request in that time saves the
// language that the page still shows (resources/js/app.tsx), so save the new
// language again when the change is complete.
i18n.on("languageChanged", (lng) => saveLanguage(i18n.resolvedLanguage ?? lng));
// English is in the bundle, so init can finish before this line, and the
// event above came too early. While another language still loads, init is not
// finished (resolvedLanguage is the English fallback): keep the lang and dir
// of the server until the languageChanged event.
if (i18n.isInitialized) applyLanguageToHtml(i18n.language);

export default i18n;
