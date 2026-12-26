import { FormEvent, useEffect, useRef, useState } from "react";
import { router } from "@inertiajs/react";
import axios from "axios";
import { useTranslation } from "react-i18next";
import { IBill, IPaymentMethod } from "@/types";
import { IBillTotals } from "@/Utilities/billTotals";
import ID from "@/Utilities/ID";
import Num from "@/Utilities/Num";
import ulid from "@/Utilities/ulid";
import PrimaryMaterialBtn from "../Buttons/Material/PrimaryMaterialBtn";
import SecondaryMaterialBtn from "../Buttons/Material/SecondaryMaterialBtn";
import Input from "../Inputs/Input";
import TemplateModal from "./TemplateModal";

/**
 * The customer pays all or a part of what is still open on a bill. The bill keeps
 * its ID and its link; the server adds the payment to it.
 */
export default function ReceivePaymentModal({
  bill,
  totals,
  isOpen,
  requestClose,
}: {
  bill: Pick<IBill, "id" | "currency">;
  totals: IBillTotals;
  isOpen: boolean;
  requestClose: () => void;
}) {
  const { t } = useTranslation();
  const { owed } = totals;
  const currency = bill.currency ?? undefined;
  const amountRef = useRef<HTMLInputElement>(null);
  /** The text of the field, so that "12." is possible while typing. */
  const [amount, setAmount] = useState(String(owed));
  const [method, setMethod] = useState<IPaymentMethod>("cash");
  const [message, setMessage] = useState<string>();
  const [processing, setProcessing] = useState(false);
  /** One ID for one payment, also when the cashier sends it again after a lost answer. */
  const id = useRef(ulid());
  /** The last request had no answer: the payment can be saved. */
  const unconfirmed = useRef(false);

  //Each time the window opens, and when another person received money meanwhile: all
  //that is owed now. A payment without an answer stays as it was, to send it again.
  useEffect(() => {
    if (!isOpen || unconfirmed.current) return;
    id.current = ulid();
    setAmount(String(owed));
  }, [isOpen, owed]);
  useEffect(() => {
    if (isOpen && !unconfirmed.current) {
      setMethod("cash");
      setMessage(undefined);
    }
  }, [isOpen]);

  const entered = Number(amount);
  /** Money that the customer gave above the debt. The payment is only the debt. */
  const change = Number((entered - owed).toFixed(2));

  function refuse(text: string) {
    setMessage(text);
    amountRef.current?.focus();
    amountRef.current?.select();
  }

  function handleSubmit(e: FormEvent) {
    e.preventDefault();
    if (processing) return;
    if (!(entered > 0))
      return refuse(t("Enter the amount that the customer pays now."));
    if (method === "digital" && change > 0)
      return refuse(
        t("The amount is higher than the debt. Only cash can have change."),
      );

    const notConfirmed = () => {
      unconfirmed.current = true;
      setMessage(
        t(
          "The server did not answer. The payment can be saved already. Select “Save payment” again: the same payment is not saved two times.",
        ),
      );
    };
    //No answer (for example the connection was lost), or an error page of a proxy.
    const stopListening = [
      router.on("exception", ({ detail: { exception } }) => {
        if (axios.isAxiosError(exception) && !exception.response)
          notConfirmed();
      }),
      router.on("invalid", (event) => {
        if (event.detail.response.status < 500) return;
        event.preventDefault();
        notConfirmed();
      }),
    ];
    setMessage(undefined);
    router.post(
      route("bill.payment.store", bill.id),
      { id: id.current, amount: change > 0 ? owed : entered, method, owed },
      {
        preserveScroll: true,
        onStart: () => setProcessing(true),
        onSuccess: () => {
          unconfirmed.current = false;
          requestClose();
        },
        onError: (errors) => {
          //The answer is known: nothing was saved now, so the next payment is a new one.
          unconfirmed.current = false;
          id.current = ulid();
          const { id: _, ...others } = errors;
          refuse(others.amount ?? Object.values(others)[0]);
        },
        onFinish: () => {
          setProcessing(false);
          stopListening.forEach((stop) => stop());
        },
      },
    );
  }

  return (
    <TemplateModal
      title="Receive payment"
      open={isOpen}
      closeModal={() => !processing && requestClose()}
    >
      <form className="mt-1" onSubmit={handleSubmit} noValidate>
        <p className="text-gray-700">
          <ID id={bill.id} />
          <span className="mt-1 block text-lg">
            {t("Customer owes")}:{" "}
            <Num
              className="font-semibold text-gray-900"
              showCurrency
              currency={currency}
              amount={owed}
            />
          </span>
        </p>

        {owed > 0 && (
          <>
            <div className="mt-4">
              <Input
                ref={amountRef}
                id="payment-amount"
                name="amount"
                label={t("Amount received")}
                type="number"
                step="0.01"
                min="0"
                inputMode="decimal"
                enterKeyHint="done"
                autoFocus
                className="block w-full text-xl"
                value={amount}
                disabled={processing}
                required
                error={message !== undefined}
                aria-invalid={message !== undefined}
                aria-describedby="payment-message payment-result"
                errorMsg={undefined}
                hideError={undefined}
                onFocus={(e) => e.currentTarget.select()}
                onChange={(e) => {
                  setAmount(e.target.value);
                  setMessage(undefined);
                }}
              />
            </div>
            <p id="payment-result" className="ms-1 mt-1 text-lg text-gray-700">
              {change > 0 && method === "cash" ? (
                <>
                  {t("Change", { context: "money" })}:{" "}
                  <Amount currency={currency} amount={change} />
                </>
              ) : change < 0 && entered > 0 ? (
                <>
                  {t("The customer still owes")}:{" "}
                  <Amount currency={currency} amount={-change} />
                </>
              ) : (
                entered > 0 && t("The bill is then paid.")
              )}
            </p>

            <fieldset className="mt-3" disabled={processing}>
              <legend className="text-gray-700">{t("Payment method")}</legend>
              <div className="flex flex-wrap gap-x-6">
                {(["cash", "digital"] as const).map((value) => (
                  <label
                    key={value}
                    className="flex min-h-[48px] cursor-pointer items-center gap-2 text-lg text-gray-800"
                  >
                    <input
                      type="radio"
                      name="method"
                      value={value}
                      checked={method === value}
                      onChange={() => {
                        setMethod(value);
                        setMessage(undefined);
                      }}
                      className="h-5 w-5 border-gray-500 text-primary-600 focus:ring-primary-600"
                    />
                    {t(value === "cash" ? "Cash" : "Digital payment")}
                  </label>
                ))}
              </div>
            </fieldset>
          </>
        )}

        <p
          id="payment-message"
          role="alert"
          className={message ? "mt-2 text-danger-700" : ""}
        >
          {message}
        </p>

        <div className="mt-4 flex flex-col gap-4 sm:flex-row-reverse">
          {owed > 0 && (
            <PrimaryMaterialBtn type="submit" disabled={processing}>
              Save payment
            </PrimaryMaterialBtn>
          )}
          <SecondaryMaterialBtn onClick={requestClose} disabled={processing}>
            {owed > 0 ? "Cancel" : "Close"}
          </SecondaryMaterialBtn>
        </div>
      </form>
    </TemplateModal>
  );
}

const Amount = (props: { amount: number; currency?: string }) => (
  <Num className="font-semibold text-gray-900" showCurrency {...props} />
);
