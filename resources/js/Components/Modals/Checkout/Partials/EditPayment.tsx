import Checkbox from "@/Components/Checkbox";
import AmountInput from "@/Components/Inputs/AmountInput";
import CustomerNameInput from "@/Components/Inputs/CustomerNameInput";
import RadioOptions from "@/Components/Inputs/RadioOptions";
import { IBill, ICreateBill } from "@/types";
import {
  canHaveName,
  IEditPayment,
  IPaymentState,
  paymentOfSale,
} from "@/Utilities/billPayments";
import Num from "@/Utilities/Num";
import { UseBetterForm } from "@/Utilities/useBetterForm";
import { RefObject, useEffect, useRef } from "react";
import { useTranslation } from "react-i18next";

/**
 * The payment of an edited bill. The money that the customer paid does not change, so the
 * window says one thing: what the customer pays now, or what the shop gives back.
 */
export default function EditPayment({
  form,
  bill,
  before,
  payment,
  showUnpaid,
  focusRef,
}: {
  form: UseBetterForm<ICreateBill | IBill>;
  /** The bill before the edit. */
  bill: IBill;
  before: IPaymentState;
  payment: IEditPayment;
  /** The cashier did not select how the customer pays the difference. */
  showUnpaid: boolean;
  /** The first focus of the window. */
  focusRef: RefObject<HTMLInputElement>;
}) {
  const { t } = useTranslation();
  const { paid, difference, rest } = payment;
  const { salePayment } = form.data;
  const saleAmount = useRef<HTMLInputElement>(null);
  useEffect(() => {
    if (showUnpaid)
      document.querySelector<HTMLInputElement>("[name=rest]")?.focus();
  }, [showUnpaid]);

  return (
    <div className="mt-3 w-full space-y-2">
      <p className="text-lg text-gray-700">
        {t("Paid until now")}:{" "}
        <Num
          className="whitespace-nowrap font-semibold text-gray-900"
          showCurrency
          currency={bill.currency ?? undefined}
          amount={paid}
        />
      </p>
      <p id="edit-result" role="status" className="text-xl text-gray-900">
        {difference === 0 ? (
          t("The customer pays nothing more.")
        ) : (
          <>
            {t(
              difference > 0
                ? "The customer pays"
                : "Give back to the customer",
            )}
            :{" "}
            <Num
              className="whitespace-nowrap text-2xl font-bold"
              showCurrency
              currency={bill.currency ?? undefined}
              amount={Math.abs(difference)}
            />
          </>
        )}
      </p>
      {difference > 0 && (
        <RadioOptions
          legend="When does the customer pay?"
          name="rest"
          options={{
            cash: "Now, in cash",
            digital: "Now, digitally",
            later: "Later",
          }}
          value={rest}
          onChange={(value) => form.setData("rest", value)}
          disabled={form.processing}
          describedBy="rest-message"
          focusRef={focusRef}
        />
      )}
      {difference < 0 && (
        <RadioOptions
          legend="How do you give it back?"
          name="giveBack"
          options={{ cash: "In cash", digital: "Digitally" }}
          value={rest === "later" ? null : rest}
          onChange={(value) => form.setData("giveBack", value)}
          disabled={form.processing}
          focusRef={focusRef}
        />
      )}
      <p id="rest-message" role="alert" className="text-danger-700">
        {showUnpaid && t("Select when the customer pays.")}
      </p>
      {canHaveName(bill, payment) && (
        <CustomerNameInput
          className="pt-2"
          value={form.data.newName ?? bill.customerName ?? ""}
          onChange={(name) => form.setData("newName", name)}
          withoutBill={bill.id}
          disabled={form.processing}
        />
      )}

      <div className="border-t border-gray-200 pt-1">
        <Checkbox
          label={
            <span className="text-gray-600">
              {t("The payment at the sale was entered wrong")}
            </span>
          }
          id="correctSalePayment"
          className="h-5 w-5"
          checked={!!salePayment}
          disabled={form.processing}
          onChange={() => {
            form.setData(
              "salePayment",
              salePayment ? undefined : paymentOfSale(bill, before),
            );
            if (!salePayment)
              setTimeout(() => {
                saleAmount.current?.focus();
                saleAmount.current?.select();
              }, 100);
          }}
          errorMsg=""
        />
        {salePayment && (
          <div className="mt-2 space-y-2">
            <AmountInput
              ref={saleAmount}
              label="Paid at the sale, without the change"
              id="sale-amount"
              className="block w-full text-xl"
              value={salePayment.amount}
              onAmount={(amount) =>
                form.setData("salePayment", { ...salePayment, amount })
              }
              aria-describedby="edit-result"
              onClick={(e) => e.currentTarget.select()}
              disabled={form.processing}
              required
              errorMsg={undefined}
              hideError={undefined}
            />
            <RadioOptions
              legend="Payment method at the sale"
              name="saleMethod"
              options={{ cash: "Cash", digital: "Digital payment" }}
              value={salePayment.method}
              onChange={(method) =>
                form.setData("salePayment", { ...salePayment, method })
              }
              disabled={form.processing}
            />
          </div>
        )}
      </div>
    </div>
  );
}
