import { IUnpaidBills } from "@/types";
import Num from "@/Utilities/Num";

/** One amount for each currency: a shop that changed its currency keeps the old debts in the old one. */
export default function OwedAmounts({
  amounts,
  className = "",
}: {
  amounts: IUnpaidBills["amounts"];
  className?: string;
}) {
  return (
    <span className={className}>
      {amounts.map(({ currency, amount }, i) => (
        <span key={currency} className="whitespace-nowrap">
          {i > 0 && " + "}
          <Num amount={amount} showCurrency currency={currency ?? undefined} />
        </span>
      ))}
    </span>
  );
}
