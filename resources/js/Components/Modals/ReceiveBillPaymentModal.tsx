import { ReactNode } from "react";
import { IBill, IReceipt } from "@/types";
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
  children,
  nameForm,
  isOpen,
  requestClose,
}: {
  bill: IBill | IReceipt;
  totals: IBillTotals;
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
        paidText: "The bill is paid after this payment.",
      }}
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
