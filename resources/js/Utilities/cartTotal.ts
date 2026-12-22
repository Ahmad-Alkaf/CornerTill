import { ICreateBillDetail } from "@/types";

/** The total of a cart, tax included, in cents, as the page shows it. */
export default function cartTotal(
  lines: ICreateBillDetail[],
  taxPercent: number,
): number {
  const subTotal = lines.reduce(
    (sum, t) => (t.product.price ?? 0) * t.quantity + sum,
    0,
  );
  return Number((subTotal * (1 + taxPercent)).toFixed(2));
}

/** The same text for the same products, quantities, and total. */
export function cartKey(lines: ICreateBillDetail[], taxPercent: number): string {
  return [
    ...lines.map((t) => `${t.product_id}:${t.quantity}`).sort(),
    cartTotal(lines, taxPercent),
  ].join(" ");
}
