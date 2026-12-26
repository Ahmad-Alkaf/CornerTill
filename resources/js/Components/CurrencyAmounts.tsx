import { ICurrencyAmount } from "@/types";
import Num from "@/Utilities/Num";
import { Fragment } from "react";

/** One amount for each currency: a shop that changed its currency has bills in the old and in the new one. */
export default function CurrencyAmounts({
  amounts: all,
  className = "",
}: {
  amounts: ICurrencyAmount[];
  className?: string;
}) {
  const amounts = all.filter(({ amount }) => amount !== 0);
  if (amounts.length === 0)
    return <Num className={className} amount={0} showCurrency />;
  return (
    <span className={className}>
      {amounts.map(({ currency, amount }, i) => (
        <Fragment key={currency}>
          {i > 0 && " + "}
          <span className="whitespace-nowrap">
            <Num
              amount={amount}
              showCurrency
              currency={currency ?? undefined}
            />
          </span>
        </Fragment>
      ))}
    </span>
  );
}
