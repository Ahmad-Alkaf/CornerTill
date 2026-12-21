import { IBillDetail } from "@/types";

/*
 * The values stored with a sale. A bill that the old code wrote (for example
 * during a rolling deploy) has no stored values until
 * `php artisan bills:fill-sale-values` runs: then use the current values.
 * A bill detail is "not filled" when its productName is null.
 */

/** Unit price of the sale, tax not included. */
export function saleUnitPrice(detail: IBillDetail): number | null {
  return detail.productName === null ? detail.product.price : detail.price;
}

/** Product name at the time of the sale. */
export function saleProductName(detail: IBillDetail): string {
  return detail.productName ?? detail.product.name;
}

/**
 * The three amounts of a sale summary, rounded to cents: the total without the
 * tax, the tax, and the total that the customer pays.
 *
 * A price that was entered with the tax included is kept with 4 decimals (12.00
 * at 15% is 10.4348). The total without the tax is the sum of the line values
 * that the receipt shows (each in cents), the total is the sum of the exact line
 * values in cents, and the tax is the difference, so that the lines add up. With
 * prices in cents the amounts are the same as before.
 */
export function saleTotals(
  lines: { price: number | null; quantity: number }[],
  taxPercent: number,
): { subTotal: number; tax: number; total: number } {
  const cents = (n: number) => Number(n.toFixed(2));
  const subTotal = cents(
    lines.reduce((sum, l) => sum + cents((l.price ?? 0) * l.quantity), 0),
  );
  const total = cents(
    lines.reduce((sum, l) => sum + (l.price ?? 0) * l.quantity, 0) *
      (1 + taxPercent),
  );
  //With no tax, a rounding gap of the lines is not a tax: the two totals are
  //the same amount (the amount that the payment form asks for).
  if (!taxPercent) return { subTotal: total, tax: 0, total };
  return { subTotal, tax: cents(total - subTotal), total };
}
