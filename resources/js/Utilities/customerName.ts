/** The largest number of letters in the name of a customer. */
export const MAX_NAME = 100;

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
    //Accents, Arabic vowel marks and hamza, and characters that nobody sees.
    .replace(/[\p{Mn}\p{Cf}]/gu, "")
    .replace(/[ٱةىیکـ,،-]/g, (letter) => letters[letter])
    .replace(/[٠-٩]/g, (digit) => String(digit.charCodeAt(0) - 0x660))
    .replace(/[۰-۹]/g, (digit) => String(digit.charCodeAt(0) - 0x6f0))
    .replace(/[\p{Z}\p{Cc}]+/gu, " ")
    .trim();
  //A name can be only a hyphen.
  return [...(key || lower.trim())].slice(0, MAX_NAME).join("");
}

/**
 * The customers whose name has this text, those that start with it first.
 *
 * @param max the largest number of customers
 */
export function matchingCustomers<T extends { name: string }>(
  customers: T[],
  text: string,
  max: number,
): T[] {
  const key = nameKey(text);
  if (key === "") return [];
  const rank = ({ name }: T) => {
    const other = nameKey(name);
    if (other === key) return 0;
    if (other.startsWith(key)) return 1;
    return other.includes(key) ? 2 : 3;
  };
  return [0, 1, 2]
    .flatMap((r) => customers.filter((c) => rank(c) === r))
    .slice(0, max);
}
