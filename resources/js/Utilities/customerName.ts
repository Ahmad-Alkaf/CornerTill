/** The largest number of letters in the name of a customer. */
export const MAX_NAME = 100;

/**
 * Arabic vowel marks and hamza, which many people do not write, and characters that nobody
 * sees. The marks of other scripts stay, because they can make the name of another person
 * (राज and राजू, Hùng and Hưng).
 */
const notCompared =
  /[\u0610-\u061A\u064B-\u065F\u0670\u06D6-\u06DC\u06DF-\u06E4\u06E7\u06E8\u06EA-\u06ED\u08CA-\u08E1\u08E3-\u08FF\u034F\uFE00-\uFE0F\u{E0100}-\u{E01EF}\p{Cf}]/gu;

/** Letters that people write in more than one way. The marks (أ إ آ ؤ ئ) are removed before. */
const letters: Record<string, string> = {
  ٱ: "ا",
  ة: "ه",
  ى: "ي",
  ی: "ي",
  ک: "ك",
  ـ: "",
  ",": " ",
  "،": " ",
  "-": " ",
};

/**
 * The name for a comparison and for the search. Two names with the same key are one customer.
 * The server has the same function (App\Support\CustomerName::key);
 * tests/customer-names.json has the names for the tests of both.
 */
export function nameKey(name: string): string {
  const lower = name.toLowerCase();
  const key = lower
    .normalize("NFKD")
    .replace(notCompared, "")
    //İ in lower case.
    .replace(/i\u0307/g, "i")
    .replace(/[ٱةىیکـ,،-]/g, (letter) => letters[letter])
    .replace(/[٠-٩]/g, (digit) => String(digit.charCodeAt(0) - 0x660))
    .replace(/[۰-۹]/g, (digit) => String(digit.charCodeAt(0) - 0x6f0))
    .normalize("NFC")
    .replace(/[\p{Z}\p{Cc}]+/gu, " ")
    .trim();
  //A name can be only a hyphen.
  return [...(key || lower.trim())].slice(0, MAX_NAME).join("");
}

/**
 * The customers whose name has each word of this text, in any sequence: many people leave out
 * the name in the middle. Those that start with the text come first. The spaces of the name do
 * not count, because عبد الله and عبدالله are often one name. The search of the Bills page has
 * the same rule (App\Models\Bill::scopeOfCustomer).
 */
export function matchingCustomers<T extends { name: string }>(
  customers: T[],
  text: string,
): T[] {
  const withoutSpaces = (key: string) => key.replace(/ /g, "");
  const words = nameKey(text).split(" ");
  const key = words.join("");
  if (key === "") return [];
  const rank = ({ name }: T) => {
    const other = withoutSpaces(nameKey(name));
    if (other === key) return 0;
    if (other.startsWith(key)) return 1;
    if (other.includes(key)) return 2;
    return words.every((word) => other.includes(word)) ? 3 : 4;
  };
  return [0, 1, 2, 3].flatMap((r) => customers.filter((c) => rank(c) === r));
}
