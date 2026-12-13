import SecondaryButton from "@/Components/Buttons/SecondaryButton";
import Num from "@/Utilities/Num";
import useSaleTaxPercent from "@/Utilities/useSaleTaxPercent";
import { IBill, ICreateBill } from "@/types";
import { MouseEvent } from "react";
import { useTranslation } from "react-i18next";
import { FaCartShopping } from "react-icons/fa6";
import { subTotalOf } from "./RightSide/Partials/TotalInfo";

/**
 * Phone widths only (below `md`): the cart as a bar at the bottom of the
 * screen, with the number of items, the total, and Submit. The bar and Submit
 * open the cart, where the cashier checks the lines and submits the bill.
 */
export default function PhoneCartBar({
  bill,
  onOpen,
}: {
  bill: ICreateBill | IBill;
  onOpen: () => void;
}) {
  const { t } = useTranslation();
  const taxPercent = useSaleTaxPercent(bill);
  const count = bill.bill_details.reduce((n, d) => n + d.quantity, 0);
  return (
    // A tap on the bar (also on a disabled Submit or between the buttons) does
    // not take the focus from the barcode field.
    <div
      onMouseDown={(e: MouseEvent) => e.preventDefault()}
      className="fixed inset-x-0 bottom-0 z-10 flex h-[60px] items-center gap-3 border-t border-gray-300 bg-white px-3 shadow-[0_-2px_6px_rgba(0,0,0,0.08)] md:hidden"
    >
      <button
        type="button"
        onClick={onOpen}
        className="flex min-w-0 grow items-center gap-4 rounded-md py-2 text-start text-gray-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-600"
      >
        <span className="relative ms-1 shrink-0">
          <FaCartShopping className="h-6 w-6" aria-hidden="true" />
          <span className="sr-only">{t("Cart")}</span>
          <span className="absolute -end-3 -top-2 min-w-[1.25rem] rounded-full bg-primary-700 px-1 text-center text-xs font-bold leading-5 text-white">
            {count}
          </span>
        </span>
        <span className="truncate">
          {t("Total")}:{" "}
          <Num
            className="text-xl font-bold text-primary-700"
            amount={subTotalOf(bill) * (1 + taxPercent)}
          />
        </span>
      </button>
      <SecondaryButton
        //  Some classes can not be overridden here so we use style attribute
        style={{ fontSize: "1rem", fontWeight: 800 }}
        // A disabled button gets no mouse events, but it still takes the focus:
        // the tap must reach the bar.
        className="h-11 shrink-0 px-6 disabled:pointer-events-none"
        disabled={bill.bill_details.length === 0}
        onClick={onOpen}
      >
        {t((bill as IBill).id === undefined ? "Submit" : "Update")}
      </SecondaryButton>
    </div>
  );
}
