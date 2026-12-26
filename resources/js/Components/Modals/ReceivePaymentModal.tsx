import { FormEvent, ReactNode, useEffect, useRef, useState } from "react";
import { router } from "@inertiajs/react";
import { useTranslation } from "react-i18next";
import { IPaymentMethod } from "@/types";
import Num from "@/Utilities/Num";
import onNoAnswer from "@/Utilities/onNoAnswer";
import ulid from "@/Utilities/ulid";
import PrimaryMaterialBtn from "../Buttons/Material/PrimaryMaterialBtn";
import SecondaryMaterialBtn from "../Buttons/Material/SecondaryMaterialBtn";
import AmountInput from "../Inputs/AmountInput";
import RadioOptions from "../Inputs/RadioOptions";
import TemplateModal from "./TemplateModal";

/** What a customer owes: one bill, or all bills of the customer. */
export interface IDebt {
  owed: number;
  currency: string | undefined;
  /** The address that saves the payment, and what it needs with the payment. */
  url: string;
  data?: Record<string, string>;
  /** When the payment is all that is owed. */
  paidText: string;
}

/** The customer pays all or a part of a debt. */
export default function ReceivePaymentModal({
  debt: { owed, currency, url, data, paidText },
  children,
  nameForm,
  isOpen,
  requestClose,
}: {
  debt: IDebt;
  /** What the customer pays. */
  children: ReactNode;
  /** The person changes the name of the customer: no payment is visible then. */
  nameForm?: ReactNode;
  isOpen: boolean;
  requestClose: () => void;
}) {
  const { t } = useTranslation();
  const amountRef = useRef<HTMLInputElement>(null);
  const [amount, setAmount] = useState(owed);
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
    setAmount(owed);
  }, [isOpen, owed]);
  useEffect(() => {
    if (isOpen && !unconfirmed.current) {
      setMethod("cash");
      setMessage(undefined);
    }
  }, [isOpen]);

  /** Money that the customer gave above the debt. The payment is only the debt. */
  const change = Number((amount - owed).toFixed(2));
  /** Shown while the cashier types, and not only after Save. */
  const isTooMuch = method === "digital" && change > 0;
  const problem = isTooMuch
    ? t("The amount is higher than the debt. Only cash can have change.")
    : message;

  function refuse(text?: string) {
    setMessage(text);
    amountRef.current?.focus();
    amountRef.current?.select();
  }

  function handleSubmit(e: FormEvent) {
    e.preventDefault();
    if (processing) return;
    //The form is `noValidate`: the message is in the window, not in a bubble of the browser.
    const input = amountRef.current;
    if (input?.validity.customError) return refuse(input.validationMessage);
    if (amount === 0)
      return refuse(t("Enter the amount that the customer pays now."));
    if (isTooMuch) return refuse();

    const notConfirmed = () => {
      unconfirmed.current = true;
      setMessage(
        t(
          "The server did not answer. The payment may already be saved. Select “Save payment” again: the same payment is not saved two times.",
        ),
      );
    };
    const notSignedIn = () =>
      alert(
        t(
          "Your sign-in ended, so the payment was not saved. Sign in, then enter the payment again.",
        ),
      );
    const stopListening = onNoAnswer(notConfirmed, notSignedIn);
    setMessage(undefined);
    router.post(
      url,
      {
        ...data,
        id: id.current,
        amount: change > 0 ? owed : amount,
        method,
        owed,
      },
      {
        preserveScroll: true,
        onStart: () => setProcessing(true),
        onSuccess: (page) => {
          unconfirmed.current = false;
          //The answer is another page (the sign-in), and not the list or the bill.
          if (!page.component.startsWith("Authenticated/Bill")) notSignedIn();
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
          stopListening();
        },
      },
    );
  }

  return (
    <TemplateModal
      title={nameForm ? "Customer name" : "Receive payment"}
      open={isOpen}
      closeModal={() => !processing && requestClose()}
    >
      {nameForm}
      <form
        className="mt-1"
        hidden={!!nameForm}
        onSubmit={handleSubmit}
        noValidate
      >
        <div className="text-gray-700">
          {children}
          <p className="mt-1 text-lg">
            {t("Customer owes")}: <Amount currency={currency} amount={owed} />
          </p>
        </div>

        {owed > 0 && (
          <>
            <div className="mt-4">
              <AmountInput
                ref={amountRef}
                id="payment-amount"
                name="amount"
                label={t("Amount received")}
                enterKeyHint="done"
                autoFocus
                className="block w-full text-xl"
                value={amount}
                disabled={processing}
                required
                error={problem !== undefined}
                aria-invalid={problem !== undefined}
                aria-describedby="payment-message payment-result"
                errorMsg={undefined}
                hideError={undefined}
                onFocus={(e) => e.currentTarget.select()}
                onAmount={(typed) => {
                  setAmount(typed);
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
              ) : change < 0 && amount > 0 ? (
                <>
                  {t("The customer still owes")}:{" "}
                  <Amount currency={currency} amount={-change} />
                </>
              ) : (
                amount > 0 &&
                !isTooMuch &&
                t(paidText)
              )}
            </p>

            <div className="mt-3">
              <RadioOptions
                legend="Payment method"
                name="method"
                options={{ cash: "Cash", digital: "Digital payment" }}
                value={method}
                onChange={(value) => {
                  setMethod(value);
                  setMessage(undefined);
                }}
                disabled={processing}
              />
            </div>
          </>
        )}

        <p
          id="payment-message"
          role="alert"
          className={problem ? "mt-2 text-danger-700" : ""}
        >
          {problem}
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
