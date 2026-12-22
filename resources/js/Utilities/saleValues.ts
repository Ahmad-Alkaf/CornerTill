import type { IBillDetail } from "@/types";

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

const cents = (n: number) => Number(n.toFixed(2));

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

/**
 * The amounts of each receipt line, in cents: each line adds up (sub-total + tax =
 * total), and each column adds up to its amount of saleTotals().
 *
 * Rounded one by one, three lines of 2.25 at 15% have a tax of 0.34 each (1.02), but
 * the tax of the sale is 1.01. The line totals are rounded, and the cents that are too
 * many or too few go to the lines whose rounding was the largest in that direction.
 * A line without a tax (a price of some cents at a low rate) gives no cent, as long as
 * another line can, because its tax would be -0.01.
 * A line without a price has no amounts (null).
 */
export function saleLineAmounts(
  lines: { price: number | null; quantity: number }[],
  taxPercent: number,
): ({ subTotal: number; tax: number; total: number } | null)[] {
  const exact = lines.map((l) => (l.price ?? 0) * l.quantity * (1 + taxPercent));
  const subTotals = lines.map((l) => cents((l.price ?? 0) * l.quantity));
  const totals = exact.map(cents);
  const gap = Math.round(
    (saleTotals(lines, taxPercent).total - totals.reduce((s, n) => s + n, 0)) *
      100,
  );
  const step = Math.sign(gap);
  const last = (i: number) => (step < 0 && totals[i] <= subTotals[i] ? 1 : 0);
  lines
    .map((_, i) => i)
    .filter((i) => lines[i].price !== null)
    .sort(
      (a, b) =>
        last(a) - last(b) ||
        step * (exact[b] - totals[b] - (exact[a] - totals[a])),
    )
    .slice(0, Math.abs(gap))
    .forEach((i) => (totals[i] = cents(totals[i] + step / 100)));
  return lines.map((l, i) => {
    if (l.price === null) return null;
    //With no tax, the sub-total is the total (as in saleTotals).
    const subTotal = taxPercent ? subTotals[i] : totals[i];
    return { subTotal, tax: cents(totals[i] - subTotal), total: totals[i] };
  });
}
