import { useState } from "react";
import AlertModal from "../../AlertModal";
import { IBill } from "@/types";
import { router } from "@inertiajs/react";
import ID from "@/Utilities/ID";
import Num from "@/Utilities/Num";
import { IBillTotals } from "@/Utilities/billTotals";
import { useTranslation } from "react-i18next";

export default function DeleteConfirmBillModal({
  bill,
  totals,
  isOpen,
  requestClose,
}: {
  bill: IBill;
  totals: IBillTotals;
  isOpen: boolean;
  requestClose: (clickedButtonText?: string) => any;
}) {
  // const taxPercent = usePage<AuthPageProps>().props.auth.business.taxPercent;

  const [deleteProgress, setDeleteProgress] = useState<boolean>(false);

  // const subTotalPrice = useMemo(
  //   () =>
  //     bill.bill_details.reduce(
  //       (v, t) => v + (t.product.price ?? 0) * t.quantity,
  //       0,
  //     ),
  //   [bill.bill_details],
  // );

  // const totalPrice = subTotalPrice * (1 + taxPercent);

  const { t } = useTranslation();
  return (
    <AlertModal
      icon="danger"
      title="Are you sure?"
      paragraph={
        <span className="space-y-1">
          {t("You are about to delete the bill")} <ID id={bill.id} />
          {totals.owed > 0 && (
            <span className="block font-semibold text-gray-900">
              {t("Customer owes")}:{" "}
              <Num
                amount={totals.owed}
                showCurrency
                currency={bill.currency ?? undefined}
              />
              {". "}
              {t("This debt is deleted too.")}
            </span>
          )}
          {(bill.payments ?? []).length > 0 && (
            <span className="block">
              {t("The payments of this bill are deleted too.")}
            </span>
          )}
        </span>
      }
      buttons={[
        {
          type: "danger",
          text: "Delete",
          props: {
            onClick: () => {
              setDeleteProgress(true);
              router.delete(route("bill.destroy", bill.id), {
                preserveScroll: true,
                preserveState: true,
              });
            },
            disabled: deleteProgress,
          },
        },
        { type: "secondary", text: "Cancel" },
      ]}
      isOpen={isOpen}
      requestClose={(clickedButtonText) => requestClose(clickedButtonText)}
    />
  );
}
