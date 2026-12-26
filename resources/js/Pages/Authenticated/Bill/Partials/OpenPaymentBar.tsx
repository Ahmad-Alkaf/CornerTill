import PrimaryMaterialBtn from "@/Components/Buttons/Material/PrimaryMaterialBtn";
import ReceiveBillPaymentModal from "@/Components/Modals/ReceiveBillPaymentModal";
import { IReceipt } from "@/types";
import { IBillTotals } from "@/Utilities/billTotals";
import Num from "@/Utilities/Num";
import { useState } from "react";
import { useTranslation } from "react-i18next";

/** Only the staff of the shop sees this, on the screen, not on the paper. */
export default function OpenPaymentBar({
  bill,
  totals,
  currency,
}: {
  bill: IReceipt;
  totals: IBillTotals;
  currency: string;
}) {
  const { t } = useTranslation();
  const [isOpen, setOpen] = useState(false);
  return (
    <>
      {totals.owed > 0 && (
        <div className="mx-auto mt-6 flex w-full max-w-md flex-wrap items-center justify-between gap-3 bg-secondary-100 px-6 py-3 text-secondary-950 shadow-md sm:rounded-lg print:hidden">
          <p className="text-lg">
            {t("Customer owes")}:{" "}
            <Num
              className="whitespace-nowrap font-semibold"
              amount={totals.owed}
              currency={currency}
              showCurrency
            />
          </p>
          <PrimaryMaterialBtn
            className="min-h-[44px]"
            onClick={() => setOpen(true)}
          >
            Receive payment
          </PrimaryMaterialBtn>
        </div>
      )}
      <ReceiveBillPaymentModal
        bill={bill}
        totals={totals}
        isOpen={isOpen}
        requestClose={() => setOpen(false)}
      />
    </>
  );
}
