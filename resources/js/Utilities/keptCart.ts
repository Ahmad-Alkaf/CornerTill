import { IBill, ICreateBill } from "@/types";

/**
 * The cart of a sale that the server did not save because the sign-in had ended.
 * The checkout keeps it in this browser tab during the sign-in and shows it again.
 * One cart for a new bill, and one for each edited bill.
 */
const keyOf = (bill: Partial<IBill> | undefined) =>
  "cornertill-kept-cart:" + (bill?.id ?? "new");

export function keepCart(cart: ICreateBill | IBill, businessId: string): void {
  try {
    sessionStorage.setItem(
      keyOf(cart as Partial<IBill>),
      JSON.stringify({ businessId, cart }),
    );
  } catch {
    // no sessionStorage: the cart is not kept
  }
}

/** Only for the same business: another shop can sign in on this device. */
export function readKeptCart(
  bill: IBill | undefined,
  businessId: string,
): ICreateBill | IBill | null {
  try {
    const kept = JSON.parse(sessionStorage.getItem(keyOf(bill)) ?? "null");
    return kept?.businessId === businessId ? kept.cart : null;
  } catch {
    return null;
  }
}

export function forgetKeptCart(bill: IBill | undefined): void {
  try {
    sessionStorage.removeItem(keyOf(bill));
  } catch {
    // no sessionStorage
  }
}
