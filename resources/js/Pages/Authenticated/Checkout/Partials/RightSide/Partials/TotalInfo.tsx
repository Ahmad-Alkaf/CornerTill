import Num from "@/Utilities/Num";
import { ICreateBill } from "@/types";
import useSaleTaxPercent from "@/Utilities/useSaleTaxPercent";
import { saleTotals } from "@/Utilities/saleValues";
import { useTranslation } from "react-i18next";

/** Total of the cart without taxes. */
export function subTotalOf(bill: ICreateBill): number {
  return bill.bill_details.reduce(
    (sum, t) => (t.product.price ?? 0) * t.quantity + sum,
    0,
  );
}

export default function TotalInfo({ bill }: { bill: ICreateBill }) {
  const taxPercent = useSaleTaxPercent(bill);

  const totals = saleTotals(
    bill.bill_details.map((d) => ({
      price: d.product.price,
      quantity: d.quantity,
    })),
    taxPercent,
  );

  const { t } = useTranslation();
  return (
    <section className="rounded-lg border-y-2 border-gray-200 bg-gray-50 px-2 py-3 font-body text-gray-700 shadow-sm">
      <div className="flex justify-between">
        <div>
          { t( "Sub total" ) }:
          {" "}
          <Num
            className="text-xl font-semibold text-secondary-700"
            amount={totals.subTotal}
          />
        </div>
        <div>
          { t( "Taxes" ) }:
          {" "}
          <Num
            className="text-base font-semibold text-danger-700"
            amount={totals.tax}
          />
        </div>
      </div>
      <div className="mt-3 flex items-center">
        <span>
          { t( "Total" ) }:
          &nbsp;</span>
        <Num
          className="mx-auto text-4xl font-bold text-primary-700"
          amount={totals.total}
        />
      </div>
    </section>
  );
}
