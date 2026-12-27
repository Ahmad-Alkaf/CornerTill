import { ICurrencyAmount, IReceipt, IUser } from "@/types";
import BillInfo from "./Partials/BillInfo";
import { PageProps } from "@inertiajs/core";
import { Head } from "@inertiajs/react";
import BillHeader from "./Partials/BillHeader";
import GuestAuthLayout from "@/Layouts/GuestAuthLayout";
import { useEffect } from "react";
import { useTranslation } from "react-i18next";

export interface ICustomerDebt {
  amounts: ICurrencyAmount[];
  /** The list of the unpaid bills of the customer. */
  url: string;
}

export default function Bill({
  auth: { user },
  bill,
  can,
  debt,
}: PageProps & {
  bill: IReceipt;
  /** False for a customer, or another person with the link. */
  can: { receivePayment: boolean; removePayment: boolean };
  /** For the staff, when the customer has more unpaid bills than this one. */
  debt: ICustomerDebt | null;
  auth: { user: IUser | null };
}) {
  useEffect(() => {
    const params = new URLSearchParams(window.location.search);
    let printTimeout: ReturnType<typeof setTimeout> | undefined;
    let cancelled = false;
    if (params.get("print") === "true") {
      printTimeout = setTimeout(() => {
        //Print after the fonts load. The Saudi riyal sign font
        //(resources/css/app.css) uses font-display: block, so a receipt that
        //prints while it loads has no currency sign.
        document.fonts.ready.then(() => {
          if (!cancelled) print();
        });
      }, 800);
    }
    return () => {
      cancelled = true;
      if (printTimeout !== undefined) clearTimeout(printTimeout);
    };
  }, []);

  const { t } = useTranslation();
  return (
    <>
      <Head title={t("Simplified Invoice")} />
      <GuestAuthLayout user={user} header={<BillHeader bill={bill} />}>
        <BillInfo bill={bill} can={can} debt={debt} />
      </GuestAuthLayout>
    </>
  );
}
