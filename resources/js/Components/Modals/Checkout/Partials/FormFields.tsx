import Checkbox from "@/Components/Checkbox";
import AmountInput from "@/Components/Inputs/AmountInput";
import CustomerNameInput from "@/Components/Inputs/CustomerNameInput";
import Num from "@/Utilities/Num";
import { UseBetterForm } from "@/Utilities/useBetterForm";
import { IBill, ICreateBill } from "@/types";
import cartTotal, { cartKey } from "@/Utilities/cartTotal";
import useSaleTaxPercent from "@/Utilities/useSaleTaxPercent";
import { useEffect, useRef, useState } from "react";
import { useTranslation } from "react-i18next";

/** The payment of a new bill. */
export default function FormFields({
  form,
  showUnpaid,
}: {
  form: UseBetterForm<ICreateBill | IBill>;
  /** The cashier submitted less than the total, and did not select "Customer pays later". */
  showUnpaid: boolean;
}) {
  const taxPercent = useSaleTaxPercent(form.data);
  //A cart that was submitted and comes back (Cancel, a lost connection, a reload) keeps
  //its payment: the server can have saved it, and the same cart must be sent again.
  const [keepPayment] = useState<boolean>(
    form.data.submittedCart === cartKey(form.data.bill_details, taxPercent),
  );
  const { cashReceived } = form.data;
  //No cash: a digital payment.
  const [isDigitalPayment, setDigitalPayment] = useState<boolean>(
    keepPayment && cashReceived === null,
  );

  const total = cartTotal(form.data.bill_details, taxPercent);
  const difference = Number(((cashReceived ?? total) - total).toFixed(2));
  const payLater = form.data.rest === "later";

  const cashReceivedRef = useAutoSelectRef();
  const focusCash = () =>
    setTimeout(() => {
      cashReceivedRef.current?.focus();
      cashReceivedRef.current?.select();
    }, 100);

  useEffect(() => {
    if (keepPayment) return;
    form.setData("cashReceived", total);
    form.setData("rest", null);
    form.setData("newName", undefined);
  }, []);

  useEffect(() => {
    if (showUnpaid) document.getElementById("payLater")?.focus();
  }, [showUnpaid]);

  const { t } = useTranslation();
  return (
    <div className="mt-3 w-full">
      <AmountInput
        ref={cashReceivedRef}
        label={t("Cash Received")}
        name="cashReceived"
        value={cashReceived === null ? null : Number(cashReceived.toFixed(2))}
        className="mt-1 block w-full text-xl"
        autoFocus
        aria-describedby="cash-result"
        onClick={(e) => e.currentTarget.select()}
        disabled={form.processing || isDigitalPayment}
        onAmount={(amount) => form.setData("cashReceived", amount)}
        required={false}
        errorMsg={form.errors.cashReceived}
        hideError={form.isDirty("cashReceived")}
        hint={
          <span
            id="cash-result"
            style={{ visibility: isDigitalPayment ? "hidden" : "visible" }}
            className={
              "ms-1 text-lg " +
              (difference >= 0
                ? "text-gray-700"
                : payLater
                  ? "text-secondary-800"
                  : "text-danger-700")
            }
          >
            {difference >= 0
              ? t("Change", { context: "money" })
              : t(payLater ? "Customer owes" : "Not paid")}
            :&nbsp;
            <Num
              className={
                "font-semibold " + (difference >= 0 ? "text-gray-900" : "")
              }
              amount={Math.abs(difference)}
            />
          </span>
        }
      />

      <div className="mt-1 flex flex-wrap items-center gap-x-4">
        <Checkbox
          label={
            <span className="text-lg text-gray-600">
              {t("Digital payment")}
            </span>
          }
          name="isDigitalPayment"
          className="h-5 w-5"
          checked={isDigitalPayment}
          disabled={form.processing}
          onChange={() => {
            if (isDigitalPayment) focusCash();
            form.setData("cashReceived", isDigitalPayment ? total : null);
            form.setData("rest", null);
            setDigitalPayment(!isDigitalPayment);
          }}
          errorMsg=""
        />
        <Checkbox
          label={
            <span className="text-lg text-gray-600">
              {t("Customer pays later")}
            </span>
          }
          id="payLater"
          name="payLater"
          className="h-5 w-5"
          checked={payLater}
          disabled={form.processing}
          aria-describedby="rest-message"
          onChange={() => {
            //Select it: nothing is paid now, or the part that the cashier typed.
            if (payLater) form.setData("cashReceived", total);
            else if (difference >= 0) form.setData("cashReceived", 0);
            setDigitalPayment(false);
            form.setData("rest", payLater ? null : "later");
            focusCash();
          }}
          errorMsg=""
        />
      </div>
      <p id="rest-message" role="alert" className="ms-1 text-danger-700">
        {showUnpaid &&
          t(
            "The cash is less than the total. Correct it, or select “Customer pays later”.",
          )}
      </p>
      {payLater && (
        <CustomerNameInput
          className="mt-3"
          value={form.data.newName ?? ""}
          onChange={(name) => form.setData("newName", name)}
          disabled={form.processing}
        />
      )}
    </div>
  );
}

function useAutoSelectRef() {
  const ref = useRef<HTMLInputElement>(null);
  useEffect(() => {
    ref.current?.select();
  }, [ref.current]);
  return ref;
}
