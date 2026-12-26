import { useMemo } from "react";
import {
  FaHandHoldingDollar,
  FaHourglassHalf,
  FaMoneyBills,
  FaReceipt,
  FaWallet,
  FaWarehouse,
} from "react-icons/fa6";
import { StatisticsCardProps } from "./StatisticsCard";
import { IDashboard } from "@/types";
import CurrencyAmounts from "@/Components/CurrencyAmounts";
import A from "@/Components/Typography/A";
import useUnpaidBillsText from "@/Utilities/useUnpaidBillsText";
import { useTranslation } from "react-i18next";

export function useStatisticsCardsData({
  sales,
  bills,
  cashPaymentPercentage,
  productsCount,
  credit,
}: IDashboard["cards"]): StatisticsCardProps[] {
  const { t, i18n } = useTranslation();
  const countText = useUnpaidBillsText();
  return useMemo(
    () => [
      {
        icon: <FaMoneyBills className="h-6 w-6 text-white" />,
        //Next to "Received today", the word "Sales" alone is not clear.
        title: credit ? "Sales today" : "Sales",
        tooltip: "Today Total Amount of Sales",
        value: sales.value,
        showCurrency: true,
        footer: {
          increase: sales.increase,
          label: "than yesterday",
        },
      },
      //Only for a shop that sells on credit: for each other shop, the money
      //received is the same as the sales.
      ...(credit
        ? [
            {
              icon: <FaHandHoldingDollar className="h-6 w-6 text-white" />,
              title: "Received today",
              tooltip:
                "The money that came in today: the payments of today's sales, and later payments for older bills",
              value: (
                <CurrencyAmounts
                  amounts={credit.receivedToday.map((row) => ({
                    currency: row.currency,
                    amount: Number((row.cash + row.digital).toFixed(2)),
                  }))}
                />
              ),
              //To compare the cash with the drawer.
              note: (
                <span className="flex flex-wrap justify-between gap-x-4">
                  {(["cash", "digital"] as const).map((method) => (
                    <span key={method}>
                      {t(method === "cash" ? "Cash" : "Digital payment")}:{" "}
                      <CurrencyAmounts
                        className="font-semibold text-gray-900"
                        amounts={credit.receivedToday.map((row) => ({
                          currency: row.currency,
                          amount: row[method],
                        }))}
                      />
                    </span>
                  ))}
                </span>
              ),
            },
            {
              icon: <FaHourglassHalf className="h-6 w-6 text-white" />,
              title: "Customers owe",
              tooltip: "The money of all bills that is not paid yet",
              value: <CurrencyAmounts amounts={credit.unpaid.amounts} />,
              note: credit.unpaid.count > 0 && (
                <A href={route("bill.index", { unpaid: 1 })}>
                  {countText(credit.unpaid.count)}
                </A>
              ),
            },
          ]
        : []),
      {
        icon: <FaReceipt className="h-6 w-6 text-white" />,
        title: "Bills",
        tooltip: "Bills Created in the Past 7 Days",
        value: bills.value,
        showCurrency: false,
        footer: {
          increase: bills.increase,
          label: "than last week",
        },
      },
      {
        icon: <FaWallet className="h-6 w-6 text-white" />,
        title: "Cash share of money received",
        tooltip:
          "The part of the money received in the past 7 days that was cash",
        value: cashPaymentPercentage,
        showCurrency: false,
        suffix: "%",
        note: t("In the past 7 days"),
      },
      {
        icon: <FaWarehouse className="h-6 w-6 text-white" />,
        title: "Total Products",
        value: productsCount,
        showCurrency: false,
      },
    ],
    [
      sales,
      bills,
      cashPaymentPercentage,
      productsCount,
      credit,
      i18n.resolvedLanguage,
    ],
  );
}
