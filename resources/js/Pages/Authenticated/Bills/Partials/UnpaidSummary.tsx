import { IUnpaidBills } from "@/types";
import FromDate from "@/Utilities/FromDate";
import CurrencyAmounts from "@/Components/CurrencyAmounts";
import useUnpaidBillsText from "@/Utilities/useUnpaidBillsText";
import { useTranslation } from "react-i18next";

/** What all customers owe, above the list. A shop with no debt does not see it. */
export default function UnpaidSummary({ unpaid }: { unpaid: IUnpaidBills }) {
  const { t } = useTranslation();
  const countText = useUnpaidBillsText();
  if (unpaid.count === 0 || unpaid.oldest === null) return null;
  return (
    <p className="mb-4 flex flex-wrap items-baseline gap-x-6 px-4 text-gray-700 md:px-0">
      <span>
        {t("Customers owe")}:{" "}
        <CurrencyAmounts
          className="text-lg font-semibold text-gray-900"
          amounts={unpaid.amounts}
        />
      </span>
      <span>{countText(unpaid.count)}</span>
      <span>
        {t("Oldest")}: <FromDate date={unpaid.oldest} />
      </span>
    </p>
  );
}
