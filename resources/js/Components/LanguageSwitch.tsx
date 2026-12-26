import { usePage } from "@inertiajs/react";
import { useTranslation } from "react-i18next";
import { HOME_URLS, saveLanguage } from "@/i18n";

/**
 * EN/AR switch. i18next saves the choice in the same localStorage key and
 * cookie that the language detector reads (see resources/js/i18n.ts), and
 * i18n.ts updates <html lang> and dir (rtl for Arabic).
 *
 * The home page has one URL for each language (/ and /ar). There the switch
 * is a link to the URL of the other language: a full page load, so the
 * server sends the title, description, and canonical of that language, and
 * search engines can follow the link. It stays a button when the page is
 * already at that URL (/ in Arabic, from the saved choice or the browser).
 */
export default function LanguageSwitch({ className = "" }: { className?: string }) {
  const { i18n } = useTranslation();
  const { url } = usePage();
  const isArabic = i18n.resolvedLanguage === "ar";
  const next = isArabic ? "en" : "ar";

  const path = url.split(/[?#]/)[0].replace(/\/+$/, "") || "/";
  const onHome = path === HOME_URLS.en || path === HOME_URLS.ar;
  const homeHref = onHome && HOME_URLS[next] !== path ? HOME_URLS[next] : undefined;

  const props = {
    lang: next,
    title: isArabic ? "English" : "العربية",
    "aria-label": isArabic ? "Switch to English" : "التبديل إلى العربية",
    "data-testid": "language-switch",
    // On an English page the label is the only Arabic text: the system font
    // shows it, so the page does not download an Arabic web font (46 KB)
    // for 4 letters.
    style: isArabic ? undefined : { fontFamily: "system-ui, sans-serif" },
    className:
      "rounded-md border border-gray-300 px-2 py-1 text-sm font-medium text-gray-600 transition hover:border-primary-800 hover:text-primary-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-600 " +
      className,
    children: isArabic ? "EN" : "عربي",
  };

  if (homeHref)
    // Only save the choice: the next page load reads it (and the URL), so
    // this page does not change its language before it unloads (and is not
    // restored from the back-forward cache in the other language).
    return <a {...props} href={homeHref} hrefLang={next} onClick={() => saveLanguage(next)} />;

  return <button {...props} type="button" onClick={() => i18n.changeLanguage(next)} />;
}
