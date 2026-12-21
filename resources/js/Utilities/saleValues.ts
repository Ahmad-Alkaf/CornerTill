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
 * tax, the tax, and the total that the customer pays. The tax is the difference
 * of the two totals, so that the lines add up. A price that was entered with
 * the tax included is kept with 4 decimals (12.00 at 15% is 10.4348), so the
 * total without the tax can have parts of a cent.
 */
export function saleTotals(
  subTotal: number,
  taxPercent: number,
): { subTotal: number; tax: number; total: number } {
  const total = Number((subTotal * (1 + taxPercent)).toFixed(2));
  const net = Number(subTotal.toFixed(2));
  return { subTotal: net, tax: Number((total - net).toFixed(2)), total };
}
