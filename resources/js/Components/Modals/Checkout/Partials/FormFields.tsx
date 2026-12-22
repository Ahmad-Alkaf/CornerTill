import Checkbox from "@/Components/Checkbox";
import Input from "@/Components/Inputs/Input";
import TotalInfo from "@/Pages/Authenticated/Checkout/Partials/RightSide/Partials/TotalInfo";
import Num from "@/Utilities/Num";
import { UseBetterForm } from "@/Utilities/useBetterForm";
import { IBill, ICreateBill } from "@/types";
import cartTotal, { cartKey } from "@/Utilities/cartTotal";
import useSaleTaxPercent from "@/Utilities/useSaleTaxPercent";
import { useEffect, useRef, useState } from "react";
import { useTranslation } from "react-i18next";

export default function FormFields({
  form,
}: {
  form: UseBetterForm<ICreateBill | IBill>;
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
  const [remaining, setRemaining] = useState<number>(0);

  function total(): number {
    return cartTotal(form.data.bill_details, taxPercent);
  }

  const cashReceivedRef = useAutoSelectRef();

  useEffect(() => {
    if (isDigitalPayment) return;
    if (keepPayment) setRemaining((form.data.cashReceived ?? 0) - total());
    else form.setData("cashReceived", total());
  }, []);

  const { t } = useTranslation();
  return (
    <>
      <TotalInfo bill={form.data} />
      <div className="mt-3 w-full">
        <Input
          ref={cashReceivedRef}
          label={t("Cash Received")}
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
          onClick={(e) => e.currentTarget.select()}
          disabled={form.processing || isDigitalPayment}
          onChange={(e) => {
            const v = Number(e.target.value);
            form.setData("cashReceived", v);
            setRemaining(Number(Number((v ?? 0) - total()).toFixed(2)));
          }}
          required={false}
          errorMsg={form.errors.cashReceived}
          hideError={form.isDirty("cashReceived")}
          hint={
            <span
              style={{ visibility: !isDigitalPayment ? "visible" : "hidden" }}
              className="ms-1 text-lg text-gray-700"
            >
              {t("Remaining")}:&nbsp;
              <Num className="font-semibold text-gray-900" amount={remaining} />
            </span>
          }
        />

        <div className="mt-1 flex items-center">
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
            onChange={(e) => {
              if (isDigitalPayment) {
                setTimeout(() => {
                  cashReceivedRef.current?.focus();
                  cashReceivedRef.current?.select();
                }, 100);
              }
              setDigitalPayment((v) => {
                form.setData("cashReceived", v ? total() : null);
                setRemaining(0);
                return !v;
              });
            }}
            errorMsg=""
          />
        </div>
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
