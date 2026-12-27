import { AuthPageProps, IBill } from "@/types";
import BillOptions from "./BillOptions";
import FromDate from "@/Utilities/FromDate";
import Num from "@/Utilities/Num";
import billTotals from "@/Utilities/billTotals";
import PaymentStatus from "@/Components/PaymentStatus";
import BillHint from "@/Components/BillHint";
import SecondaryMaterialBtn from "@/Components/Buttons/Material/SecondaryMaterialBtn";
import ID from "@/Utilities/ID";
import { ID_LENGTH } from "@/Utilities/Constant";
import { PropsWithChildren, useMemo, useState } from "react";
import { usePage } from "@inertiajs/react";
import { Tooltip } from "@material-tailwind/react";
import { useTranslation } from "react-i18next";
type PropsProduct = {
  bill: IBill;
  onReceivePayment: () => void;
  onShowCustomer: (name: string) => void;
};
export default function Product({
  bill,
  onReceivePayment,
  onShowCustomer,
}: PropsProduct) {
  const auth = usePage<AuthPageProps>().props.auth;
  //The values of the sale, not the current tax rate, prices, and currency.
  const currency = bill.currency ?? undefined;
  const loggedInId = auth.user.id;

  //The same amounts as the receipt.
  const totals = useMemo(
    () => billTotals(bill, auth.business.taxPercent),
    [bill, auth.business.taxPercent],
  );

  /** All of it, at the sale. */
  const isPaidDigitally =
    bill.cashReceived === null && !bill.payments?.length && totals.owed === 0;

  const [isCopy, setCopy] = useState<boolean>(false);

  const { t } = useTranslation();
  const status = (
    <span className="flex flex-col items-start gap-2 xl:flex-row xl:items-center xl:justify-between xl:gap-4">
      <span>
        <PaymentStatus totals={totals} currency={currency} />
      </span>
      {totals.owed > 0 && (
        <SecondaryMaterialBtn
          className="min-h-[40px] whitespace-nowrap"
          aria-label={t("Receive payment, bill {{number}}", {
            number: "#" + bill.id.slice(-ID_LENGTH),
          })}
          onClick={onReceivePayment}
        >
          Receive payment
        </SecondaryMaterialBtn>
      )}
    </span>
  );

  return (
    <tr className="even:bg-blue-gray-50/50">
      <TD>
        {bill.customerName && (
          <button
            type="button"
            onClick={() => onShowCustomer(bill.customerName!)}
            //No `title` and no `aria-label` with the name (CustomerNameInput).
            className="mb-1 block min-h-[44px] max-w-[15rem] text-start text-base font-semibold text-gray-900 underline decoration-blue-gray-200 underline-offset-4 [overflow-wrap:anywhere] hover:decoration-gray-900 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-600 lg:min-h-0"
          >
            <bdi>{bill.customerName}</bdi>
            <span className="sr-only">
              , {t("show all bills of this customer")}
            </span>
          </button>
        )}
        <Tooltip content={t(isCopy ? "Copied" : "Copy")}>
          <button
            className="dev-style"
            onClick={() => {
              navigator.clipboard.writeText(bill.id).then(() => setCopy(true));
            }}
          >
            <ID id={bill.id} />
          </button>
        </Tooltip>
        {/* On a phone or a small tablet the other columns are outside the screen. */}
        <span className="mt-2 block lg:hidden">
          {totals.owed > 0 && <BillHint bill={bill} className="mb-2 block" />}
          {status}
        </span>
      </TD>
      <TD>
        {bill.createdBy_id === loggedInId ? (
          <span className="select-none text-gray-600">{t("You")}</span>
        ) : (
          bill.created_by?.name ?? t("N/A")
        )}
      </TD>
      <TD>
        <FromDate date={bill.created_at} />
        {totals.owed > 0 && (
          <BillHint bill={bill} className="mt-1 hidden lg:block" />
        )}
      </TD>
      <TD>
        <Num
          className="text-secondary-700"
          showCurrency
          currency={currency}
          amount={totals.subTotal}
        />
      </TD>
      <TD>
        <Num
          className="text-primary-700"
          showCurrency
          currency={currency}
          amount={totals.total}
        />
      </TD>
      <TD>
        <Num
          className={isPaidDigitally ? "text-primary-700" : ""}
          showCurrency
          currency={currency}
          amount={
            isPaidDigitally
              ? null
              : Number((totals.paid + totals.change).toFixed(2))
          }
          noAmount={t("Digital Payment")}
        />
      </TD>
      <TD className="hidden lg:table-cell">{status}</TD>
      <TD>
        <Num amount={bill.bill_details.reduce((v, t) => v + t.quantity, 0)} />
      </TD>
      <td>
        <BillOptions bill={bill} totals={totals} user={auth.user} />
      </td>
    </tr>
  );
}

function TD({
  children,
  className = "",
}: PropsWithChildren<{ className?: string }>) {
  return (
    <td className={"p-3 " + className}>
      <div className="text-sm font-normal text-blue-gray-800">{children}</div>
    </td>
  );
}
