import Num from "@/Utilities/Num";
import {
  saleLineAmounts,
  saleProductName,
  saleUnitPrice,
} from "@/Utilities/saleValues";
import { IBillDetail } from "@/types";
import { useTranslation } from "react-i18next";

//The line can break before an amount, but not in it.
const amountClass = "inline-block whitespace-nowrap font-semibold";

/**
 * One line of the receipt on narrow paper (see "print-narrow" in
 * tailwind.config.js). It has all the values of BillDetailRow, and it wraps
 * between the values, so the paper cuts no amount.
 */
export default function BillDetailNarrowItem({
  transaction,
  amounts,
}: {
  transaction: IBillDetail;
  /** The amounts of this line (see saleLineAmounts); null: the line has no price. */
  amounts: ReturnType<typeof saleLineAmounts>[number];
}) {
  const { t } = useTranslation();
  const value = (label: string, amount: number | null, className = "") => (
    <span className={className}>
      {t(label)}:{" "}
      <Num className={amountClass} defaultNoAmount amount={amount} />
    </span>
  );
  return (
    <li className="break-inside-avoid border-b py-1">
      <p className="[overflow-wrap:anywhere]">
        <bdi>{saleProductName(transaction)}</bdi>
      </p>
      <p className="flex flex-wrap gap-x-2">
        <span>
          <Num className={amountClass} amount={transaction.quantity} />
          {" × "}
          <Num
            className={amountClass}
            defaultNoAmount
            amount={saleUnitPrice(transaction)}
          />
        </span>
        {value("Sub-total", amounts && amounts.subTotal, "ms-auto text-end")}
      </p>
      <p className="flex flex-wrap gap-x-2">
        {value("Tax", amounts && amounts.tax)}
        {value("Total", amounts && amounts.total, "ms-auto text-end")}
      </p>
    </li>
  );
}
