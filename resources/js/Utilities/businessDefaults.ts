import COUNTRIES, {
  Country,
} from "@/Pages/Authenticating/Register/Partials/BusinessForm/Partials/COUNTRIES";
import timeZoneCountry from "./timeZoneCountry";

export type BusinessDefaults = {
  country: string;
  currency: string;
  countryCallingCode: string;
};

/** No country: the owner selects it in the business settings (the server defaults). */
const EMPTY: BusinessDefaults = { country: "", currency: "$", countryCallingCode: "" };

/** Codes that give a list entry by its name, not by its flag (IL: the +972 entry). */
const COUNTRY_OF_CODE: Record<string, string> = { IL: "Occupied Palestine" };

/** A country that the business settings can select: it has a currency with a symbol. */
function countryByCode(code: string | undefined): Country | undefined {
  if (!code) return undefined;
  const name = COUNTRY_OF_CODE[code.toUpperCase()];
  const flag = code.toLowerCase();
  return COUNTRIES.find(
    (c) =>
      (name ? c.name === name : c.flag === flag) &&
      c.currencies?.[0]?.name &&
      c.currencies?.[0]?.symbol,
  );
}

function browserTimeZone(): string | undefined {
  try {
    return Intl.DateTimeFormat().resolvedOptions().timeZone;
  } catch {
    return undefined;
  }
}

/**
 * The regions of the browser languages: first the regions that the languages give
 * (ar-SA gives SA), then the likely region of the first language (ar gives EG, en gives US).
 */
function languageRegions(languages: readonly string[]): string[] {
  const explicit: string[] = [];
  let likely: string | undefined;
  for (const language of languages) {
    try {
      const locale = new Intl.Locale(language);
      if (locale.region) explicit.push(locale.region);
      else likely ??= locale.maximize().region;
    } catch {
      // Not a valid language tag.
    }
  }
  return likely ? [...explicit, likely] : explicit;
}

/**
 * The country, currency, and phone code of a new business, from the browser: the time zone
 * first (a shop in Pakistan often has an en-US browser), then the browser languages,
 * then the United States. The owner changes them in the business settings.
 * Some territories are not in the list (for example Antarctica and Western Sahara): see EMPTY.
 */
export default function businessDefaults(
  timeZone: string | undefined = browserTimeZone(),
  languages: readonly string[] = navigator.languages?.length
    ? navigator.languages
    : [navigator.language],
): BusinessDefaults {
  const timeZoneCode = timeZoneCountry(timeZone);
  // The time zone names a country that the list does not have (for example Antarctica):
  // no guess, because the next signals would give an unrelated country.
  if (timeZoneCode && !countryByCode(timeZoneCode)) return EMPTY;
  const codes = [timeZoneCode, ...languageRegions(languages), "US"];
  for (const code of codes) {
    const country = countryByCode(code);
    if (country)
      return {
        country: country.name,
        currency: country.currencies[0].symbol ?? "$",
        countryCallingCode: country.countryCallingCode,
      };
  }
  return EMPTY;
}
