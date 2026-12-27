import { FormEvent, ReactNode, useEffect, useRef, useState } from "react";
import { router } from "@inertiajs/react";
import { useTranslation } from "react-i18next";
import { ICurrencyAmount, IPaymentMethod } from "@/types";
import Num from "@/Utilities/Num";
import onNoAnswer from "@/Utilities/onNoAnswer";
import ulid from "@/Utilities/ulid";
import PrimaryMaterialBtn from "../Buttons/Material/PrimaryMaterialBtn";
import SecondaryMaterialBtn from "../Buttons/Material/SecondaryMaterialBtn";
import AmountInput from "../Inputs/AmountInput";
import RadioOptions from "../Inputs/RadioOptions";
import CurrencyAmounts from "../CurrencyAmounts";
import TemplateModal from "./TemplateModal";

/** What a customer owes: one bill, or all bills of the customer. */
export interface IDebt {
  owed: number;
  currency: string | undefined;
  /** The address that saves the payment, and what it needs with the payment. */
  url: string;
  data?: Record<string, string>;
  /** One bill: what the customer owes in total, when this bill is not all of it. */
  total?: ICurrencyAmount[];
  owedText: string;
  /** When the payment is a part of what is owed, and when it is all of it. */
  restText: string;
  paidText: string;
}

/** The customer pays all or a part of a debt. */
export default function ReceivePaymentModal({
  debt,
  children,
  billsText,
  nameForm,
  payAll,
  startAmount,
  startMethod = "cash",
  isOpen,
  requestClose,
}: {
  debt: IDebt;
  /** What the customer pays. */
  children: ReactNode;
  /** All bills of a customer: how many. Not visible when the list is older than the message. */
  billsText?: ReactNode;
  /** The person changes the name of the customer: no payment is visible then. */
  nameForm?: ReactNode;
  /** Below the total of the customer: a way to pay all bills. It gets the amount that the person
   * typed (undefined: none), and the method. */
  payAll?: (amount: number | undefined, method: IPaymentMethod) => ReactNode;
  /** The amount when the window opens. Undefined: all that is owed. */
  startAmount?: number;
  startMethod?: IPaymentMethod;
  isOpen: boolean;
  requestClose: () => void;
}) {
  const { t } = useTranslation();
  const { currency, url, data, total } = debt;
  const formRef = useRef<HTMLFormElement>(null);
  const amountRef = useRef<HTMLInputElement>(null);
  /** The amount that the person typed. It never changes by itself. Undefined: all that is owed,
   * also when another person receives money meanwhile. */
  const [typed, setTyped] = useState(startAmount);
  const [method, setMethod] = useState(startMethod);
  const [message, setMessage] = useState<string>();
  const [processing, setProcessing] = useState(false);
  /** What is owed now, from the message of the server. The list does not always have it: a
   * bill that was paid in another window is not in the list of the unpaid bills any more. */
  const [owedNow, setOwedNow] = useState<number>();
  /** One ID for one payment, also when the cashier sends it again after a lost answer. */
  const id = useRef(ulid());
  /** The last request had no answer: the payment can be saved. */
  const [isUnconfirmed, setUnconfirmed] = useState(false);

  //Each time the window opens. A payment without an answer stays as it was, to send it again.
  useEffect(() => {
    if (!isOpen || isUnconfirmed) return;
    id.current = ulid();
    setTyped(startAmount);
    setMethod(startMethod);
    setMessage(undefined);
    setOwedNow(undefined);
  }, [isOpen]);
  useEffect(() => setOwedNow(undefined), [debt.owed]);

  const owed = owedNow ?? debt.owed;
  const amount = typed ?? owed;
  /** The other bills of the customer. Not when the list is older than the message. */
  const others =
    owed === debt.owed
      ? (total ?? [])
          .map((sum) =>
            (sum.currency ?? undefined) === currency
              ? { ...sum, amount: Number((sum.amount - owed).toFixed(2)) }
              : sum,
          )
          .filter((sum) => sum.amount > 0)
      : [];

  /** Money that the customer gave above the debt. The payment is only the debt. */
  const change = Number((amount - owed).toFixed(2));
  /** Shown while the cashier types, and not only after Save. */
  const isTooMuch = method === "digital" && change > 0;
  const problem = isTooMuch
    ? t("The amount is higher than the debt. Only cash can have change.")
    : message;

  /** After a message: the amount, or the button that helps (send again, or close the window). */
  function focus() {
    if (owed > 0 && !isUnconfirmed) {
      amountRef.current?.focus();
      amountRef.current?.select();
      return;
    }
    Array.from(formRef.current?.querySelectorAll("button") ?? [])
      .filter((button) => owed === 0 || button.type === "submit")
      .pop()
      ?.focus();
  }
  //After the request, because a disabled field takes no focus.
  useEffect(() => {
    if (message && !processing) focus();
  }, [message, processing]);

  function refuse(text?: string) {
    setMessage(text);
    focus();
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
      setUnconfirmed(true);
      setTyped(amount);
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
          setUnconfirmed(false);
          //The answer is another page (the sign-in), and not the list or the bill.
          if (!page.component.startsWith("Authenticated/Bill")) notSignedIn();
          requestClose();
        },
        onError: (errors) => {
          //The answer is known: nothing was saved now, so the next payment is a new one.
          setUnconfirmed(false);
          id.current = ulid();
          const { id: _, debt: owedNow, ...messages } = errors;
          if (owedNow !== undefined) setOwedNow(Number(owedNow));
          setMessage(messages.amount ?? Object.values(messages)[0]);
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
      initialFocus={amountRef}
    >
      {nameForm}
      <form
        ref={formRef}
        className="mt-1"
        hidden={!!nameForm}
        onSubmit={handleSubmit}
        noValidate
      >
        <div className="text-gray-700">
          {children}
          {billsText && owed === debt.owed && <p>{billsText}</p>}
          <p className="mt-1 text-lg">
            {t(debt.owedText)}: <Amount currency={currency} amount={owed} />
          </p>
        </div>

        {owed > 0 && (
          <div className="mt-4">
            <AmountInput
              ref={amountRef}
              id="payment-amount"
              name="amount"
              label={t("Amount received")}
              enterKeyHint="done"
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
                setTyped(typed);
                setMessage(undefined);
              }}
            />
          </div>
        )}
        {/* Near the field, so that the keyboard of a phone does not hide it. */}
        <p
          id="payment-message"
          role="alert"
          className={problem ? "mt-2 text-danger-700" : ""}
        >
          {problem}
        </p>
        {owed > 0 && (
          <>
            <p id="payment-result" className="ms-1 mt-1 text-lg text-gray-700">
              {change > 0 && method === "cash" ? (
                <>
                  {t("Change", { context: "money" })}:{" "}
                  <Amount currency={currency} amount={change} />
                </>
              ) : change < 0 && amount > 0 ? (
                <>
                  {t(debt.restText)}:{" "}
                  <Amount currency={currency} amount={-change} />
                </>
              ) : (
                amount > 0 &&
                !isTooMuch &&
                t(debt.paidText)
              )}
            </p>
            {others.length > 0 && (
              //Near the change: the shop must not give back money that is owed on another bill.
              <div className="mt-2 rounded-md bg-secondary-100 px-3 py-2 text-secondary-950">
                <p>
                  {t("Owed on other bills")}:{" "}
                  <CurrencyAmounts className="font-semibold" amounts={others} />
                </p>
                <p>
                  {t("In total")}:{" "}
                  <CurrencyAmounts className="font-semibold" amounts={total!} />
                </p>
                {!isUnconfirmed && !processing && payAll?.(typed || undefined, method)}
              </div>
            )}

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
