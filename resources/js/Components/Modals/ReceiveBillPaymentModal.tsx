import { ReactNode } from "react";
import { IBill, ICurrencyAmount, IPaymentMethod, IReceipt } from "@/types";
import { IBillTotals } from "@/Utilities/billTotals";
import ID from "@/Utilities/ID";
import BillHint from "../BillHint";
import ReceivePaymentModal from "./ReceivePaymentModal";

/**
 * The customer pays all or a part of what is still open on a bill. The bill keeps
 * its ID and its link; the server adds the payment to it.
 */
export default function ReceiveBillPaymentModal({
  bill,
  totals,
  totalOfCustomer,
  payAll,
  children,
  nameForm,
  isOpen,
  requestClose,
}: {
  bill: IBill | IReceipt;
  totals: IBillTotals;
  /** What the customer owes for all bills, when the bill has a name. */
  totalOfCustomer?: ICurrencyAmount[];
  payAll?: (amount: number | undefined, method: IPaymentMethod) => ReactNode;
  /** Above the bill: the name of the customer. The page of the receipt does not have it. */
  children?: ReactNode;
  nameForm?: ReactNode;
  isOpen: boolean;
  requestClose: () => void;
}) {
  return (
    <ReceivePaymentModal
      debt={{
        owed: totals.owed,
        currency: bill.currency ?? undefined,
        url: route("bill.payment.store", bill.id),
        total: totalOfCustomer,
        owedText: "Owed on this bill",
        restText: "Still owed on this bill",
        paidText: "The bill is paid after this payment.",
      }}
      payAll={payAll}
      nameForm={nameForm}
      isOpen={isOpen}
      requestClose={requestClose}
    >
      {children}
      <ID id={bill.id} />
      <BillHint bill={bill} className="block" />
    </ReceivePaymentModal>
  );
}
