import AlertModal from "@/Components/Modals/AlertModal";
import { IBillPayment, IReceipt } from "@/types";
import Num from "@/Utilities/Num";
import { router } from "@inertiajs/react";
import { useState } from "react";
import { useTranslation } from "react-i18next";

/** For a payment that was entered by mistake. */
export default function RemovePaymentModal({
  bill,
  payment,
  currency,
  isOpen,
  requestClose,
}: {
  bill: IReceipt;
  payment: IBillPayment;
  currency: string;
  isOpen: boolean;
  requestClose: () => void;
}) {
  const { t } = useTranslation();
  const [processing, setProcessing] = useState(false);
  return (
    <AlertModal
      icon="danger"
      title="Remove this payment?"
      paragraph={
        <span className="text-base">
          {t("Do this only if the payment was a mistake. The customer owes")}{" "}
          <Num
            className="font-semibold text-gray-900"
            amount={payment.amount}
            showCurrency
            currency={currency}
          />{" "}
          {t("again.")}
        </span>
      }
      isOpen={isOpen}
      requestClose={requestClose}
      buttons={[
        {
          type: "danger",
          text: "Remove payment",
          props: {
            disabled: processing,
            onClick: () =>
              router.delete(
                route("bill.payment.destroy", [bill.id, payment.id]),
                {
                  preserveScroll: true,
                  onStart: () => setProcessing(true),
                  onError: (errors) => alert(Object.values(errors)[0]),
                  onFinish: () => setProcessing(false),
                },
              ),
          },
        },
        { type: "secondary", text: "Cancel" },
      ]}
    />
  );
}
