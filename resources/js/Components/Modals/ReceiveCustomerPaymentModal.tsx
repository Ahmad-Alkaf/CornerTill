import { useTranslation } from "react-i18next";
import { IDebtor, IPaymentMethod } from "@/types";
import useUnpaidBillsText from "@/Utilities/useUnpaidBillsText";
import ReceivePaymentModal from "./ReceivePaymentModal";

/** One amount for all unpaid bills of a customer. The server pays the oldest bill first. */
export default function ReceiveCustomerPaymentModal({
  customer,
  startAmount,
  startMethod,
  isOpen,
  requestClose,
}: {
  customer: IDebtor;
  /** The amount and the method that the person entered already in the window of one bill. */
  startAmount?: number;
  startMethod?: IPaymentMethod;
  isOpen: boolean;
  requestClose: () => void;
}) {
  const { t } = useTranslation();
  const countText = useUnpaidBillsText();
  const { amount, currency } = customer.amounts[0];
  return (
    <ReceivePaymentModal
      debt={{
        owed: amount,
        currency: currency ?? undefined,
        url: route("bill.customers.payment.store"),
        data: { customerName: customer.name },
        owedText: "Customer owes",
        restText: "The customer still owes",
        paidText: "All bills of this customer are paid after this payment.",
      }}
      billsText={
        <>
          {countText(customer.count)}
          {customer.count > 1 && (
            <>. {t("The payment is for the oldest bill first.")}</>
          )}
        </>
      }
      startAmount={startAmount}
      startMethod={startMethod}
      isOpen={isOpen}
      requestClose={requestClose}
    >
      <p>
        <bdi className="text-lg font-semibold text-gray-900 [overflow-wrap:anywhere]">
          {customer.name}
        </bdi>
      </p>
    </ReceivePaymentModal>
  );
}
