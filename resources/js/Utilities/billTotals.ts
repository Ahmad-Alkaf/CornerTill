import type { IBill, IBillPayment, IReceipt } from "@/types";
import { IPaymentState, paymentState } from "./billPayments";
import { saleTotals, saleUnitPrice } from "./saleValues";

export interface IBillTotals extends IPaymentState {
  subTotal: number;
  tax: number;
  total: number;
}

/**
 * The amounts of a bill for the list: the same as on the receipt.
 *
 * @param taxPercent of the business, for a bill that has no stored tax rate yet
 */
export default function billTotals(
  bill: IBill,
  taxPercent: number,
): IBillTotals {
  return totalsOf(
    bill.bill_details.map((d) => ({
      price: saleUnitPrice(d),
      quantity: d.quantity,
    })),
    bill.taxPercent ?? taxPercent,
    bill,
  );
}

export function receiptTotals(receipt: IReceipt): IBillTotals {
  return totalsOf(receipt.bill_details, receipt.taxPercent, receipt);
}

function totalsOf(
  lines: { price: number | null; quantity: number }[],
  taxPercent: number,
  bill: {
    total: number | null;
    cashReceived: number | null;
    payments?: IBillPayment[];
  },
): IBillTotals {
  const totals = saleTotals(lines, taxPercent);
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
