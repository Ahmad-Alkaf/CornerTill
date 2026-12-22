import { IBill } from "@/types";
import { saleLineAmounts, saleUnitPrice } from "@/Utilities/saleValues";
import React, { useMemo } from "react";
import BillDetailRow from "./BillDetailRow";
import BillDetailNarrowItem from "./BillDetailNarrowItem";
import { useTranslation } from "react-i18next";

export default function BillDetailsTable({ bill }: { bill: IBill }) {
  const { t } = useTranslation();
  const taxPercent = bill.taxPercent ?? bill.business?.taxPercent ?? 0;
  const amounts = useMemo(
    () =>
      saleLineAmounts(
        bill.bill_details.map((d) => ({
          price: saleUnitPrice(d),
          quantity: d.quantity,
        })),
        taxPercent,
      ),
    [bill.bill_details, taxPercent],
  );
  return (
    //print:[direction:ltr]: see "Receipt print" in app.css.
    <div className="relative h-full overflow-x-auto rounded-md shadow-sm print:overflow-visible print:[direction:ltr]">
      <table className="w-full table-auto text-sm ltr:text-left rtl:text-right rtl:[direction:rtl] sm:text-base print:text-xs print-narrow:hidden">
        <thead>
          <tr className="bg-blue-gray-50 text-gray-800">
            <th>
              <span className="mx-1">{t("Item")}</span>
            </th>
            <th className="text-center" title={t("Quantity")}>
              <span className="mx-1">{t("Qty")}</span>
            </th>
            <th title={t("Single item price (Tax not included)")}>
              <span className="mx-1">{t("Price")}</span>
            </th>
            <th title={t("Total items price (Tax not included)")}>
              <span className="mx-1">{t("Sub-total")}</span>
            </th>
            <th title={t("Total items tax price")}>
              <span className="mx-1">{t("Tax")}</span>
            </th>
            <th title={t("Total items price (Tax included)")}>
              <span className="mx-1">{t("Total")}</span>
            </th>
          </tr>
        </thead>
        <tbody>
          {bill.bill_details.map((d, i) => (
            <BillDetailRow key={d.id} transaction={d} amounts={amounts[i]} />
          ))}
        </tbody>
      </table>
      {/* The same lines for narrow receipt paper, where the table does not fit. */}
      <ul className="hidden border-t text-xs text-gray-800 rtl:[direction:rtl] print-narrow:block">
        {bill.bill_details.map((d, i) => (
          <BillDetailNarrowItem
            key={d.id}
            transaction={d}
            amounts={amounts[i]}
          />
        ))}
      </ul>
    </div>
  );
}
