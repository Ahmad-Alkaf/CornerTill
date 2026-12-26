import { IBillTotals } from "@/Utilities/billTotals";
import Num from "@/Utilities/Num";
import { useTranslation } from "react-i18next";

const looks = {
  paid: { text: "Paid", className: "bg-green-50 text-green-800" },
  part: {
    text: "Partly paid",
    className: "bg-secondary-100 text-secondary-900",
  },
  unpaid: { text: "Unpaid", className: "bg-danger-100 text-danger-800" },
};

/** Paid, partly paid, or unpaid, with the change or the debt. */
export default function PaymentStatus({
  totals,
  currency,
}: {
  totals: IBillTotals;
  currency: string | undefined;
}) {
  const { t } = useTranslation();
  const { text, className } = looks[totals.status];
  return (
    <>
      <span
        className={`inline-block whitespace-nowrap rounded-full px-2 py-0.5 text-xs font-semibold ${className}`}
      >
        {t(text)}
      </span>
      {totals.owed > 0 ? (
        <span className="mt-1 block whitespace-nowrap text-gray-900">
          {t("Owes")}:{" "}
          <Num
            className="font-semibold"
            showCurrency
            currency={currency}
            amount={totals.owed}
          />
        </span>
      ) : (
        totals.change > 0 && (
          <span className="mt-1 block whitespace-nowrap text-gray-600">
            {t("Change", { context: "money" })}:{" "}
            <Num showCurrency currency={currency} amount={totals.change} />
          </span>
        )
      )}
    </>
  );
}
