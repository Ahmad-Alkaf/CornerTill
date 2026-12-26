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
import OwedAmounts from "@/Components/OwedAmounts";
import useUnpaidBillsText from "@/Utilities/useUnpaidBillsText";
import { useTranslation } from "react-i18next";

export function useStatisticsCardsData({
  sales,
  bills,
  cashPaymentPercentage,
  productsCount,
  credit,
}: IDashboard["cards"]): StatisticsCardProps[] {
  const { i18n } = useTranslation();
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
              value: credit.receivedToday,
              showCurrency: true,
            },
            {
              icon: <FaHourglassHalf className="h-6 w-6 text-white" />,
              title: "Customers owe",
              tooltip: "The money of all bills that is not paid yet",
              value:
                credit.unpaid.count === 0 ? (
                  0
                ) : (
                  <OwedAmounts amounts={credit.unpaid.amounts} />
                ),
              showCurrency: true,
              link:
                credit.unpaid.count === 0
                  ? undefined
                  : {
                      href: route("bill.index", { unpaid: 1 }),
                      text: countText(credit.unpaid.count),
                    },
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
