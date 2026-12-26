/** The largest amount that the server accepts: more is a scanned barcode. */
export const MAX_AMOUNT = 999_999_999;

/** What a person types in an amount field, without the letters. Arabic digits become 0-9, as
 * the pages show them. */
export function amountText(typed: string): string {
  return typed
    .replace(/[٠-٩]/g, (digit) => String(digit.charCodeAt(0) - 0x660))
    .replace(/[۰-۹]/g, (digit) => String(digit.charCodeAt(0) - 0x6f0))
    .replace(/٫/g, ".")
    .replace(/[٬،]/g, ",")
    .replace(/[^\d.,]/g, "");
}

/**
 * The number of an amountText(). "3,5" is 3.5, and "1,250" is 1250, as the pages show it.
 * An empty text is 0. Null: not an amount, too large, or more than 2 decimals.
 */
export function parseAmount(text: string): number | null {
  if (text === "") return 0;
  const plain = /^[1-9]\d{0,2}(,\d{3})+(\.\d*)?$/.test(text)
    ? text.replace(/,/g, "")
    : text.replace(",", ".");
  if (!/^(\d+\.?\d{0,2}|\.\d{1,2})$/.test(plain)) return null;
  const amount = Number(plain);
  return amount > MAX_AMOUNT ? null : amount;
}
