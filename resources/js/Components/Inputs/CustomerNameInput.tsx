import { KeyboardEvent, Ref, useEffect, useRef, useState } from "react";
import axios from "axios";
import { useTranslation } from "react-i18next";
import { IDebtor } from "@/types";
import {
  matchingCustomers,
  MAX_NAME,
  nameKey,
} from "@/Utilities/customerName";
import CurrencyAmounts from "../CurrencyAmounts";
import Input from "./Input";

const MAX_CUSTOMERS = 4;

/**
 * The name of a customer who pays later. While a person types, the field offers the customers
 * who owe money, so that one customer does not get two spellings.
 *
 * A name must not be in an `aria-label`, `title`, `alt`, or `name` of an element: an error
 * report from the browser has these attributes of the elements that a person clicked.
 */
export default function CustomerNameInput({
  value,
  onChange,
  withoutBill,
  className,
  disabled,
  autoFocus,
  inputRef,
}: {
  value: string;
  onChange: (name: string) => void;
  /** The ID of the bill that the page changes: its own debt is not an earlier debt. */
  withoutBill?: string;
  className?: string;
  disabled: boolean;
  autoFocus?: boolean;
  inputRef?: Ref<HTMLInputElement>;
}) {
  const { t } = useTranslation();
  const [customers, setCustomers] = useState<IDebtor[]>([]);
  const [isTyping, setTyping] = useState(false);
  const field = useRef<HTMLDivElement>(null);

  //Without an answer, the field works and offers nothing.
  useEffect(() => {
    const request = new AbortController();
    axios
      .get<IDebtor[]>(route("bill.customers", { without: withoutBill }), {
        signal: request.signal,
      })
      .then(({ data }) => Array.isArray(data) && setCustomers(data))
      .catch(() => {});
    return () => request.abort();
  }, [withoutBill]);

  const key = nameKey(value);
  const same = customers.find((c) => key !== "" && nameKey(c.name) === key);
  const others = isTyping
    ? matchingCustomers(customers, value, MAX_CUSTOMERS + 1)
        .filter((c) => c !== same)
        .slice(0, MAX_CUSTOMERS)
    : [];

  /** The arrow keys go from the field to the names and back. */
  function handleArrows(e: KeyboardEvent) {
    const step = { ArrowDown: 1, ArrowUp: -1 }[e.key];
    if (!step || others.length === 0) return;
    e.preventDefault();
    const stops = Array.from(
      field.current!.querySelectorAll<HTMLElement>("input, button"),
    );
    stops[stops.indexOf(document.activeElement as HTMLElement) + step]?.focus();
  }

  return (
    <div ref={field} onKeyDown={handleArrows} className={className}>
      <Input
        ref={inputRef}
        id="customer-name"
        name="customerName"
        label="Customer name (optional)"
        type="text"
        //The direction of the name, not of the page.
        dir={value ? "auto" : undefined}
        maxLength={MAX_NAME}
        autoFocus={autoFocus}
        autoCapitalize="words"
        spellCheck={false}
        enterKeyHint="done"
        className="block w-full !text-lg"
        value={value}
        disabled={disabled}
        required={false}
        aria-describedby="customer-name-debt customer-name-hint"
        errorMsg={undefined}
        hideError={undefined}
        onChange={(e) => {
          setTyping(true);
          onChange(e.target.value);
        }}
      />
      <p
        id="customer-name-debt"
        role="status"
        className={same ? "ms-1 mt-1 text-secondary-900" : ""}
      >
        {same && (
          <>
            {t("This customer already owes")}:{" "}
            <CurrencyAmounts
              className="font-semibold"
              amounts={same.amounts}
            />
          </>
        )}
      </p>
      {others.length > 0 && (
        <ul
          aria-label={t("Customers who owe money")}
          className="mt-1 divide-y divide-blue-gray-50 rounded-md border border-blue-gray-100"
        >
          {others.map((customer) => (
            <li key={customer.name}>
              <button
                type="button"
                disabled={disabled}
                onClick={(e) => {
                  onChange(customer.name);
                  setTyping(false);
                  //With the keyboard: Enter in the field saves. A touch phone hides its keyboard.
                  if (e.detail === 0) field.current?.querySelector("input")?.focus();
                }}
                className="flex min-h-[44px] w-full items-center justify-between gap-4 px-3 py-1 text-start text-gray-900 hover:bg-blue-gray-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-blue-600"
              >
                <bdi className="min-w-0 [overflow-wrap:anywhere]">
                  {customer.name}
                </bdi>
                <span className="shrink-0 text-sm text-gray-700">
                  {t("Owes")}: <CurrencyAmounts amounts={customer.amounts} />
                </span>
              </button>
            </li>
          ))}
        </ul>
      )}
      <p id="customer-name-hint" className="ms-1 mt-1 text-sm text-gray-600">
        {t("Only your shop sees it. It is not on the receipt.")}
      </p>
    </div>
  );
}
