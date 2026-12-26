import Checkbox from "@/Components/Checkbox";
import Input from "@/Components/Inputs/Input";
import TotalInfo from "@/Pages/Authenticated/Checkout/Partials/RightSide/Partials/TotalInfo";
import Num from "@/Utilities/Num";
import { UseBetterForm } from "@/Utilities/useBetterForm";
import { IBill, IBillPayment, ICreateBill } from "@/types";
import cartTotal, { cartKey } from "@/Utilities/cartTotal";
import useSaleTaxPercent from "@/Utilities/useSaleTaxPercent";
import { paymentDifference } from "@/Utilities/billPayments";
import { useEffect, useRef, useState } from "react";
import { useTranslation } from "react-i18next";

export default function FormFields({
  form,
  laterPayments,
  showUnpaid,
}: {
  form: UseBetterForm<ICreateBill | IBill>;
  /** The payments after the sale of an edited bill. */
  laterPayments: IBillPayment[];
  /** The cashier submitted less than the total, and "Customer pays later" is not selected. */
  showUnpaid: boolean;
}) {
  const isEdit = (form.data as Partial<IBill>).id !== undefined;
  const taxPercent = useSaleTaxPercent(form.data);
  //An edited bill keeps its payment. So does a cart that was submitted and comes
  //back (Cancel, a lost connection, a reload): the server can have saved it, and
  //the same cart must be sent again.
  const [keepPayment] = useState<boolean>(
    isEdit ||
      form.data.submittedCart === cartKey(form.data.bill_details, taxPercent),
  );
  //No cash: a digital payment.
  const [isDigitalPayment, setDigitalPayment] = useState<boolean>(
    keepPayment && form.data.cashReceived === null,
  );

  const total = cartTotal(form.data.bill_details, taxPercent);
  const paidLater = paymentDifference(0, 0, laterPayments);
  /** The cash that pays the bill in full. */
  const fullCash = Math.max(0, -paymentDifference(total, 0, laterPayments));
  const payLater = form.data.payLater ?? false;
  const difference = paymentDifference(
    total,
    form.data.cashReceived ?? 0,
    laterPayments,
  );

  const cashReceivedRef = useAutoSelectRef();
  const focusCash = () =>
    setTimeout(() => {
      cashReceivedRef.current?.focus();
      cashReceivedRef.current?.select();
    }, 100);

  useEffect(() => {
    if (!keepPayment) {
      form.setData("cashReceived", total);
      form.setData("payLater", false);
    } else if (form.data.payLater === undefined) {
      //The edited bill had a debt: the customer still pays later.
      const { total: saleTotal, cashReceived } = form.data as IBill;
      form.setData(
        "payLater",
        cashReceived !== null &&
          paymentDifference(saleTotal ?? total, cashReceived, laterPayments) <
            0,
      );
    }
  }, []);

  useEffect(() => {
    if (showUnpaid) document.getElementById("payLater")?.focus();
  }, [showUnpaid]);

  const { t } = useTranslation();
  return (
    <>
      <TotalInfo bill={form.data} />
      <div className="mt-3 w-full">
        {laterPayments.length > 0 && (
          <p className="mb-3 ms-1 text-lg text-gray-700">
            {t("Paid after the sale")}:{" "}
            <Num className="font-semibold text-gray-900" amount={paidLater} />
          </p>
        )}
        <Input
          ref={cashReceivedRef}
          label={t(
            laterPayments.length > 0
              ? "Cash Received at the sale"
              : "Cash Received",
          )}
          id="cash-received"
          name="cashReceived"
          type="number"
          //The total has cents: with the default step (1) the browser refuses
          //the value, and Enter does not submit the form.
          step="0.01"
          value={
            form.data.cashReceived === null
              ? ""
              : Number(form.data.cashReceived.toFixed(2))
          }
          className="mt-1 block w-full text-xl"
          //A phone keyboard with the decimal key: the cash can have cents.
          inputMode="decimal"
          autoFocus
          aria-describedby="cash-result"
          onClick={(e) => e.currentTarget.select()}
          disabled={form.processing || isDigitalPayment}
          onChange={(e) => form.setData("cashReceived", Number(e.target.value))}
          required={false}
          errorMsg={form.errors.cashReceived}
          hideError={form.isDirty("cashReceived")}
          hint={
            <span
              id="cash-result"
              style={{ visibility: !isDigitalPayment ? "visible" : "hidden" }}
              className={
                "ms-1 text-lg " +
                (difference < 0
                  ? payLater
                    ? "text-secondary-800"
                    : "text-danger-700"
                  : "text-gray-700")
              }
            >
              {difference >= 0 ? (
                <>
                  {laterPayments.length > 0 && difference > 0
                    ? t("Give back to the customer")
                    : t("Change", { context: "money" })}
                  :&nbsp;
                  <Num
                    className="font-semibold text-gray-900"
                    amount={difference}
                  />
                </>
              ) : payLater ? (
                <>
                  {t("Customer owes")}:&nbsp;
                  <Num className="font-semibold" amount={-difference} />
                </>
              ) : (
                <>
                  {t("Not paid")}:&nbsp;
                  <Num className="font-semibold" amount={-difference} />
                </>
              )}
            </span>
          }
        />

        <div className="mt-1 flex flex-wrap items-center gap-x-4">
          {/* Paid digitally means paid in full at the sale. */}
          {laterPayments.length === 0 && (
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
                form.setData("payLater", false);
                setDigitalPayment(!isDigitalPayment);
              }}
              errorMsg=""
            />
          )}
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
            aria-describedby="pay-later-message"
            onChange={() => {
              //Select it: nothing is paid now, or the part that the cashier typed.
              if (payLater) form.setData("cashReceived", fullCash);
              else if (isDigitalPayment || difference >= 0)
                form.setData("cashReceived", 0);
              setDigitalPayment(false);
              form.setData("payLater", !payLater);
              focusCash();
            }}
            errorMsg=""
          />
        </div>
        <p id="pay-later-message" role="alert" className="ms-1 text-danger-700">
          {showUnpaid &&
            difference < 0 &&
            !payLater &&
            t(
              "The cash is less than the total. Correct it, or select “Customer pays later”.",
            )}
        </p>
      </div>
    </>
  );
}

function useAutoSelectRef() {
  const ref = useRef<HTMLInputElement>(null);
  useEffect(() => {
    ref.current?.select();
  }, [ref.current]);
  return ref;
}
