import type { IBill } from "@/types";
import { IPaymentState, paymentState } from "./billPayments";
import { saleTotals, saleUnitPrice } from "./saleValues";

export interface IBillTotals extends IPaymentState {
  subTotal: number;
  tax: number;
  total: number;
}

/**
 * The amounts of a bill for the list and the receipt.
 *
 * @param taxPercent of the business, for a bill that has no stored tax rate yet
 */
export default function billTotals(
  bill: IBill,
  taxPercent: number,
): IBillTotals {
  const totals = saleTotals(
    bill.bill_details.map((d) => ({
      price: saleUnitPrice(d),
      quantity: d.quantity,
    })),
    bill.taxPercent ?? taxPercent,
  );
  return {
    ...totals,
    //The stored total: the server compares the debt with it.
    ...paymentState(
      bill.total ?? totals.total,
      bill.cashReceived,
      bill.payments,
    ),
  };
}
