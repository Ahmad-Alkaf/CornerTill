import { IBillPayment, IPaymentMethod, IReceipt } from "@/types";
import { IBillTotals } from "@/Utilities/billTotals";
import { canRemovePayment } from "@/Utilities/billPayments";
import KeyValue from "@/Utilities/KeyValue";
import Num from "@/Utilities/Num";
import { useState } from "react";
import { useTranslation } from "react-i18next";
import RemovePaymentModal from "./RemovePaymentModal";

/** The payments of a bill: what the customer paid, when, how, and what is still open. */
export default function PaymentInfo({
  bill,
  totals,
  currency,
  can,
  amountClass,
}: {
  bill: IReceipt;
  totals: IBillTotals;
  currency: string;
  can: { receivePayment: boolean; removePayment: boolean };
  amountClass: string;
}) {
  const { t } = useTranslation();
  const [removed, setRemoved] = useState<{
    payment: IBillPayment;
    open: boolean;
  }>();
  const { payments } = bill;
  const money = (amount: number) => (
    <Num amount={amount} currency={currency} showCurrency />
  );
  const method = (value: IPaymentMethod) =>
    t(value === "cash" ? "Cash" : "Digital payment");
  const methodAtSale = method(bill.cashReceived === null ? "digital" : "cash");

  if (payments.length === 0 && totals.owed === 0)
    return bill.cashReceived !== null && totals.change > 0 ? (
      <section>
        <KeyValue
          k="Received"
          valueClassName={amountClass}
          v={
            <>
              {money(bill.cashReceived)} ({t("Cash")})
            </>
          }
        />
        <KeyValue
          k={t("Change", { context: "money" })}
          valueClassName={amountClass}
          v={money(totals.change)}
        />
      </section>
    ) : (
      <section>
        <KeyValue
          k={t("Paid", { context: "amount" })}
          valueClassName={amountClass}
          v={
            <>
              {money(totals.total)} ({methodAtSale})
            </>
          }
        />
      </section>
    );

  return (
    <section>
      {payments.length > 0 && (
        <>
          <h2 className="text-blue-gray-500">{t("Payments")}:</h2>
          <ul className="mb-1 ms-3">
            {totals.paidAtSale > 0 && (
              <PaymentLine date={bill.created_at} text={methodAtSale}>
                {money(totals.paidAtSale)}
              </PaymentLine>
            )}
            {payments.map((payment) => (
              <PaymentLine
                key={payment.id}
                date={payment.created_at}
                text={
                  payment.amount < 0
                    ? `${t("Given back")} (${method(payment.method)})`
                    : method(payment.method)
                }
              >
                {money(payment.amount)}
                {can.removePayment && canRemovePayment(payment, payments) && (
                  <button
                    type="button"
                    className="-my-2 ms-2 rounded px-2 py-2 text-sm font-semibold text-danger-700 underline hover:text-danger-900 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-600 print:hidden"
                    onClick={() => setRemoved({ payment, open: true })}
                  >
                    {t("Remove")}
                  </button>
                )}
              </PaymentLine>
            ))}
          </ul>
          {/* An account of the shop that cannot remove a payment. */}
          {can.receivePayment && !can.removePayment && (
            <p className="mb-2 ms-3 text-sm text-gray-600 print:hidden">
              {t(
                "Is a payment wrong? The owner, or the person who made this bill, can remove it.",
              )}
            </p>
          )}
        </>
      )}
      <KeyValue
        k={t("Paid", { context: "amount" })}
        valueClassName={amountClass}
        v={
          payments.length === 0 && totals.paid > 0 ? (
            <>
              {money(totals.paid)} ({methodAtSale})
            </>
          ) : (
            money(totals.paid)
          )
        }
      />
      {totals.owed > 0 && (
        <KeyValue
          k="Still to pay"
          className="text-lg font-semibold"
          keyClassName="!text-gray-900"
          valueClassName={amountClass}
          v={money(totals.owed)}
        />
      )}
      {removed && (
        <RemovePaymentModal
          bill={bill}
          payment={removed.payment}
          currency={currency}
          isOpen={removed.open}
          requestClose={() => setRemoved({ ...removed, open: false })}
        />
      )}
    </section>
  );
}

function PaymentLine({
  date,
  text,
  children,
}: {
  date: string;
  text: string;
  children: React.ReactNode;
}) {
  return (
    <li className="flex flex-wrap items-baseline gap-x-2">
      <bdi>{new Date(date).toLocaleDateString("en-ca")}</bdi>
      <span className="text-gray-700">{text}</span>
      <span className="ms-auto whitespace-nowrap text-gray-800">
        {children}
      </span>
    </li>
  );
}
