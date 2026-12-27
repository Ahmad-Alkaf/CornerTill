import PrimaryMaterialBtn from "@/Components/Buttons/Material/PrimaryMaterialBtn";
import ReceiveBillPaymentModal from "@/Components/Modals/ReceiveBillPaymentModal";
import { IReceipt } from "@/types";
import { IBillTotals } from "@/Utilities/billTotals";
import Num from "@/Utilities/Num";
import { useState } from "react";
import { Link } from "@inertiajs/react";
import { ICustomerDebt } from "..";
import { useTranslation } from "react-i18next";

/** Only the staff of the shop sees this, on the screen, not on the paper. */
export default function OpenPaymentBar({
  bill,
  totals,
  currency,
  debt,
}: {
  bill: IReceipt;
  totals: IBillTotals;
  currency: string;
  debt: ICustomerDebt | null;
}) {
  const { t } = useTranslation();
  const [isOpen, setOpen] = useState(false);
  return (
    <>
      {totals.owed > 0 && (
        <div className="mx-auto mt-6 flex w-full max-w-md flex-wrap items-center justify-between gap-3 bg-secondary-100 px-6 py-3 text-secondary-950 shadow-md sm:rounded-lg print:hidden">
          <p className="text-lg">
            {t("Owed on this bill")}:{" "}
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
        totalOfCustomer={debt?.amounts}
        payAll={() => (
          <Link
            href={debt!.url}
            className="inline-flex min-h-[44px] items-center font-semibold underline underline-offset-4 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-600"
          >
            {t("Show all bills of this customer")}
          </Link>
        )}
        isOpen={isOpen}
        requestClose={() => setOpen(false)}
      />
    </>
  );
}
