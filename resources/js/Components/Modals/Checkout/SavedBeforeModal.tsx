import { useState } from "react";
import { router } from "@inertiajs/react";
import { useTranslation } from "react-i18next";
import moment from "moment";
import AlertModal from "../AlertModal";
import FromDate from "@/Utilities/FromDate";
import ID from "@/Utilities/ID";
import Num from "@/Utilities/Num";

export interface ISavedBefore {
  id: string;
  total: number;
  currency: string | null;
  cashReceived: number | null;
  /** What the customer still has to pay. */
  owed: number;
  customerName: string | null;
  created_at: string;
  /** false: the bill has another payment than the cart that was submitted again. */
  samePayment: boolean;
  /** false: the bill has another customer name than the cart, or none. */
  sameName: boolean;
}

/**
 * The cart that the cashier submitted has a bill already (the answer of the first
 * Submit was lost), so the server made no new bill. The cashier must see this: the
 * cart can also be the one of the next customer, with the same items.
 */
export default function SavedBeforeModal({ bill }: { bill: ISavedBefore }) {
  const { t, i18n } = useTranslation();
  const [isOpen, setOpen] = useState(true);

  function close(clickedButton?: string) {
    setOpen(false);
    //Both replace the URL of this window: a reload or Back does not show it again.
    if (clickedButton === "Edit bill")
      router.get(route("bill.edit", bill.id), {}, { replace: true });
    else
      router.get(
        route("bill.create"),
        {},
        { replace: true, preserveState: true, preserveScroll: true },
      );
  }

  return (
    <AlertModal
      icon="info"
      focusTitle
      title="No new bill was made"
      isOpen={isOpen}
      requestClose={close}
      paragraph={
        <span className="block space-y-3 text-base">
          <span className="block">
            {t("This cart was saved before, as this bill:")} <ID id={bill.id} />
          </span>
          <span className="block font-semibold text-gray-900">
            <span className="block">
              {t("Total")}:{" "}
              <Num
                amount={bill.total}
                showCurrency
                currency={bill.currency ?? undefined}
              />
            </span>
            <span className="block">
              {bill.cashReceived === null ? (
                t("Digital payment")
              ) : (
                <>
                  {t("Cash Received")}:{" "}
                  <Num
                    amount={bill.cashReceived}
                    showCurrency
                    currency={bill.currency ?? undefined}
                  />
                </>
              )}
            </span>
            {bill.owed > 0 && (
              <span className="block">
                {t("Customer owes")}:{" "}
                <Num
                  amount={bill.owed}
                  showCurrency
                  currency={bill.currency ?? undefined}
                />
              </span>
            )}
            {bill.customerName && (
              <span className="block">
                {t("Customer name")}:{" "}
                <bdi className="[overflow-wrap:anywhere]">
                  {bill.customerName}
                </bdi>
              </span>
            )}
            <span className="block">
              {moment(bill.created_at)
                .locale(i18n.resolvedLanguage === "ar" ? "ar" : "en")
                .format("LT")}{" "}
              (<FromDate date={bill.created_at} />)
            </span>
          </span>
          {!bill.samePayment && (
            <span className="block">
              {t(
                "The payment of the cart was different. To change the payment, edit the bill.",
              )}
            </span>
          )}
          {!bill.sameName && (
            <span className="block">
              {t(
                "The customer name of the cart was different. To change it, edit the bill.",
              )}
            </span>
          )}
          <span className="block">
            {t(
              "The cart is empty now. For the sale of another customer, add the items again.",
            )}
          </span>
        </span>
      }
      buttons={[
        { type: "primary", text: "New sale" },
        {
          type: "secondary",
          text: "Print",
          props: {
            onClick: () =>
              window.open(route("bill.show", { bill: bill.id, print: "true" })),
          },
        },
        { type: "secondary", text: "Edit bill" },
      ]}
    />
  );
}
