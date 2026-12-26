import { useEffect, useRef, useState } from "react";
import { useTranslation } from "react-i18next";
import { IBill } from "@/types";
import { IBillTotals } from "@/Utilities/billTotals";
import CustomerNameForm from "@/Components/Modals/CustomerNameForm";
import ReceiveBillPaymentModal from "@/Components/Modals/ReceiveBillPaymentModal";

/** The payment window of the list: with the name of the customer, which the person can change there. */
export default function ReceivePayment({
  bill,
  totals,
  onNamed,
  isOpen,
  requestClose,
}: {
  bill: IBill;
  totals: IBillTotals;
  onNamed: (name: string | null) => void;
  isOpen: boolean;
  requestClose: () => void;
}) {
  const { t } = useTranslation();
  const [isNaming, setNaming] = useState(false);
  useEffect(() => setNaming(false), [isOpen]);
  //The name form had the focus.
  const nameButton = useRef<HTMLButtonElement>(null);
  const endNaming = () => {
    setNaming(false);
    setTimeout(() => nameButton.current?.focus());
  };

  return (
    <ReceiveBillPaymentModal
      bill={bill}
      totals={totals}
      nameForm={
        isNaming && (
          <CustomerNameForm
            bill={bill}
            onSaved={(name) => {
              onNamed(name);
              endNaming();
            }}
            onCancel={endNaming}
          />
        )
      }
      isOpen={isOpen}
      requestClose={requestClose}
    >
      {totals.owed > 0 && (
        <p className="mb-1 flex flex-wrap items-center gap-x-4">
          {bill.customerName && (
            <bdi className="text-lg font-semibold text-gray-900 [overflow-wrap:anywhere]">
              {bill.customerName}
            </bdi>
          )}
          <button
            ref={nameButton}
            type="button"
            onClick={() => setNaming(true)}
            className="min-h-[44px] text-sm font-semibold text-primary-800 underline underline-offset-4 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-600"
          >
            {t(bill.customerName ? "Change name" : "Add customer name")}
          </button>
        </p>
      )}
    </ReceiveBillPaymentModal>
  );
}
