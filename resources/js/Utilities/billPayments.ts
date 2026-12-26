import type { IBill, IBillPayment } from "@/types";

/*
 * What a customer paid and still owes. All sums are in cents, as on the server
 * (App\Models\Bill), so 0.1 + 0.2 is 0.3.
 */
const inCents = (amount: number) => Math.round(amount * 100);

export interface IPaymentState {
  /** The money for the bill at the sale, without the change. */
  paidAtSale: number;
  change: number;
  /** All the money for the bill until now. */
  paid: number;
  owed: number;
  status: "paid" | "part" | "unpaid";
}

/** @param cashReceived null: the sale was paid digitally, in full. */
export function paymentState(
  total: number,
  cashReceived: number | null,
  laterPayments: Pick<IBillPayment, "amount">[] = [],
): IPaymentState {
  const due = inCents(total);
  const cash = cashReceived === null ? due : inCents(cashReceived);
  const paidAtSale = Math.min(cash, due);
  const paid =
    paidAtSale + laterPayments.reduce((sum, p) => sum + inCents(p.amount), 0);
  const owed = Math.max(0, due - paid);
  return {
    paidAtSale: paidAtSale / 100,
    change: (cash - paidAtSale) / 100,
    paid: paid / 100,
    owed: owed / 100,
    status: owed === 0 ? "paid" : paid > 0 ? "part" : "unpaid",
  };
}

/**
 * The payment window of a sale, or of the edit of a bill that has later payments.
 * Above 0: the shop gives this back. Below 0: this is not paid.
 */
export function paymentDifference(
  total: number,
  cashReceived: number,
  laterPayments: Pick<IBillPayment, "amount">[] = [],
): number {
  const paid = laterPayments.reduce(
    (sum, p) => sum + inCents(p.amount),
    inCents(cashReceived),
  );
  return (paid - inCents(total)) / 100;
}

/**
 * The payment window: the part of the total that is not paid. A digital payment pays a
 * new bill in full. On an edited bill it paid the total of that sale.
 *
 * @param cashReceived null: paid digitally
 * @param editedBill the bill before the edit
 */
export function unpaidRest(
  total: number,
  cashReceived: number | null,
  editedBill?: Pick<IBill, "cashReceived" | "total" | "payments"> | null,
): number {
  if (cashReceived !== null)
    return Math.max(
      0,
      -paymentDifference(total, cashReceived, editedBill?.payments),
    );
  if (!editedBill || editedBill.cashReceived !== null) return 0;
  return Math.max(0, inCents(total) - inCents(editedBill.total ?? total)) / 100;
}

/** Not a payment before money was given back: that amount was calculated with it. */
export function canRemovePayment(
  payment: IBillPayment,
  payments: IBillPayment[],
): boolean {
  return !payments.some(
    (p) => p.amount < 0 && p.created_at >= payment.created_at,
  );
}
