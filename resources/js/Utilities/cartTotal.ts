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
