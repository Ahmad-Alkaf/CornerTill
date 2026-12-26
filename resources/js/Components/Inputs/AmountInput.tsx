import { amountText, parseAmount } from "@/Utilities/amount";
import {
  forwardRef,
  useEffect,
  useImperativeHandle,
  useRef,
  useState,
} from "react";
import { useTranslation } from "react-i18next";
import Input, { InputProps } from "./Input";

/**
 * A field for an amount of money. Not `type="number"`: there, a browser ignores Arabic digits
 * and reads "3,5" as 35. A text that is not an amount gives 0, and the field is not valid
 * (setCustomValidity), so the browser does not submit the form and shows why.
 */
export default forwardRef<
  HTMLInputElement,
  Omit<InputProps, "type" | "value" | "onChange"> & {
    /** null: an empty field */
    value: number | null;
    onAmount: (amount: number) => void;
  }
>(function AmountInput({ value, onAmount, ...props }, ref) {
  const { t } = useTranslation();
  const input = useRef<HTMLInputElement>(null);
  useImperativeHandle(ref, () => input.current!);
  /** The text of the user, so that "12." is possible while typing. */
  const [text, setText] = useState(value === null ? "" : String(value));
  const isOwnText = value !== null && (parseAmount(text) ?? 0) === value;
  //A new value from the page replaces the text.
  const [shownValue, setShownValue] = useState(value);
  if (shownValue !== value) {
    setShownValue(value);
    if (!isOwnText) setText(value === null ? "" : String(value));
  }

  const isValid = parseAmount(text) !== null;
  useEffect(() => {
    input.current?.setCustomValidity(
      isValid
        ? ""
        : t(
            "Enter an amount up to 999,999,999 with at most 2 decimals, for example 12.50.",
          ),
    );
  }, [isValid]);

  return (
    <Input
      {...props}
      ref={input}
      type="text"
      inputMode="decimal"
      value={text}
      onChange={(e) => {
        const typed = amountText(e.target.value);
        setText(typed);
        const amount = parseAmount(typed) ?? 0;
        setShownValue(amount);
        onAmount(amount);
      }}
    />
  );
});
