import type {
  IBill,
  IBillPayment,
  ICreateBill,
  IPaymentMethod,
  ISalePayment,
} from "@/types";

/*
 * What a customer paid and still owes. All sums are in cents, as on the server
 * (App\Models\Bill), so 0.1 + 0.2 is 0.3.
 */
const inCents = (amount: number) => Math.round(amount * 100);

export interface IPaymentState {
  /** The money for the bill at the sale, without the change. */
  paidAtSale: number;
  /** Of the sale. A bill with a debt or a later payment shows only the money for the bill. */
  change: number;
  /** All the money for the bill until now. */
  paid: number;
  owed: number;
  status: "paid" | "part" | "unpaid";
}

export function paymentState(
  total: number,
  bill: {
    /** null: the sale was paid digitally */
    cashReceived: number | null;
    /** Only an edited bill has this amount. Before an edit it comes from the total. */
    paidAtSale?: number | null;
    payments?: Pick<IBillPayment, "amount">[];
  },
): IPaymentState {
  const { cashReceived, payments = [] } = bill;
  const due = inCents(total);
  const cash = cashReceived === null ? null : inCents(cashReceived);
  const paidAtSale =
    typeof bill.paidAtSale === "number"
      ? inCents(bill.paidAtSale)
      : Math.min(cash ?? due, due);
  const paid = payments.reduce((sum, p) => sum + inCents(p.amount), paidAtSale);
  const owed = Math.max(0, due - paid);
  const hasChange = cash !== null && owed === 0 && payments.length === 0;
  return {
    paidAtSale: paidAtSale / 100,
    change: hasChange ? (cash - paidAtSale) / 100 : 0,
    paid: paid / 100,
    owed: owed / 100,
    status: owed === 0 ? "paid" : paid > 0 ? "part" : "unpaid",
  };
}

export interface IEditPayment {
  /** All the money that the shop has for the bill. */
  paid: number;
  /** Above 0: the customer pays this. Below 0: the shop gives it back. */
  difference: number;
  /** How the difference moves. Null: there is none, or the cashier must select it. */
  rest: IPaymentMethod | "later" | null;
}

/**
 * The payment of an edited bill. The money that the shop has does not change when the total
 * changes, so there is one difference: what the customer pays, or what the shop gives back.
 *
 * @param bill the bill before the edit
 * @param before the payments of the bill before the edit
 */
export function editPayment(
  total: number,
  bill: Pick<IBill, "cashReceived" | "payments">,
  before: IPaymentState,
  data: Pick<ICreateBill, "rest" | "giveBack" | "salePayment">,
): IEditPayment {
  const { salePayment } = data;
  const paid =
    inCents(before.paid) +
    (salePayment
      ? inCents(salePayment.amount) - inCents(before.paidAtSale)
      : 0);
  const difference = inCents(total) - paid;
  let rest: IEditPayment["rest"] = null;
  //The bill had a debt: the customer still pays later.
  if (difference > 0) rest = data.rest ?? (before.owed > 0 ? "later" : null);
  //The money goes back the way the last money came.
  else if (difference < 0)
    rest =
      data.giveBack ??
      bill.payments?.filter((p) => p.amount > 0).pop()?.method ??
      (salePayment ?? paymentOfSale(bill, before)).method;
  return { paid: paid / 100, difference: difference / 100, rest };
}

/** A bill gets the name of a customer only while the customer owes money. A name that it has can change or go away. */
export function canHaveName(
  bill: Pick<IBill, "customerName">,
  { rest }: IEditPayment,
): boolean {
  return rest === "later" || !!bill.customerName;
}

/** The payment at the sale, to correct it. */
export function paymentOfSale(
  bill: Pick<IBill, "cashReceived">,
  { paidAtSale }: IPaymentState,
): ISalePayment {
  return {
    amount: paidAtSale,
    method: bill.cashReceived === null ? "digital" : "cash",
  };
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
