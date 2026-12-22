import { AuthPageProps } from "@/types";
import { usePage } from "@inertiajs/react";
import { HTMLAttributes } from "react";
import { useTranslation } from "react-i18next";
import { displaySymbol, isSymbolAlwaysLeft } from "./currency";

/**
 * Western digits (0-9) in all languages and on all browser locales, with one
 * format: 1,234.56. The browser locale (for example ar-SA) would give ١٬٢٣٤٫٥٦.
 */
export const NUMBER_LOCALE = "en-US";
export type NumProps = {
  className?: string;
  fixed?: number;
  showCurrency?: boolean;
  prefix?: string;
  suffix?: string;
  prefixProps?: HTMLAttributes<HTMLSpanElement>;
  suffixProps?: HTMLAttributes<HTMLSpanElement>;
  currency?: string;
  /**
   * compact will format large number such as 50000 to 50K
   */
  compact?: boolean;
} & ( //if amount is possibly null then you should declare either `defaultNoAmount` or specify custom `noAmount`. Typescript will help us force such specification.
  | { amount: number; noAmount?: string }
  | ({ amount: number | null } & (
      | { noAmount: string }
      | { noAmount?: undefined; defaultNoAmount: true }
    ))
);

export default function Num({
  className = "",
  amount,
  noAmount,
  showCurrency = false,
  currency: currencySymbol, //when user is not authorized then showCurrency will throw an exception in usePage hook. So, you should provide the currency symbol.
  //prefix will be shown even if amount is null
  prefix = "",
  suffix = "",
  prefixProps = {},
  suffixProps = {},
  fixed = 2,
  compact = false,
}: NumProps) {
  let number: string; //number is either number or noAmount. Ex: '1123' or 'N/A'
  const symbol =
    showCurrency && amount !== null
      ? displaySymbol(
          currencySymbol
            ? currencySymbol
            : usePage<AuthPageProps>().props.auth.business.currency,
        )
      : null;
  //SAMA rules for the Saudi riyal sign: always left of the number, with a space.
  const symbolLeft = symbol !== null && isSymbolAlwaysLeft(symbol);
  const currency =
    symbol !== null ? (
      <span>
        {symbol}
        {/* &nbsp; is a no-break space, &#8239; is a thin space */}
        {symbolLeft ? <>&nbsp;</> : <>&#8239;</>}
      </span>
    ) : (
      ""
    );

  const { t } = useTranslation();
  if (amount === null) number = (noAmount ? t(noAmount) : noAmount) ?? t("N/A");
  else if (compact && amount !== 0) {
    let formatter = new Intl.NumberFormat(NUMBER_LOCALE, {
      notation: "compact",
    });
    number = formatter.format(amount);
  } else {
    amount = Number(Number(amount).toFixed(fixed));

    //Welcome to javascript where (0 * -1 = -0) 😑
    //also (-0 === 0 is true)
    if (Object.is(amount, -0)) number = "0";
    else number = amount.toLocaleString(NUMBER_LOCALE);
  }

  //In Arabic a minus sign without a letter before it moves to the other side of
  //the number (5-). The left-to-right mark (U+200E) keeps it on the left (-5).
  //The mark is CSS content, so it is not in copied text.
  const value =
    amount !== null && number.startsWith("-") ? (
      <span className="before:content-['\200e']">{number}</span>
    ) : (
      number
    );

  return (
    <span className={className}>
      {/* &#8239; is thin space */}
      {prefix && <span {...prefixProps}>{prefix}&#8239;</span>}
      {symbolLeft ? (
        //dir="ltr" isolates the amount, so in Arabic the sign stays on the left.
        <span dir="ltr">
          {currency}
          {value}
        </span>
      ) : (
        <>
          {currency}
          {value}
        </>
      )}
      {suffix && <span {...suffixProps}>&#8239;{suffix}</span>}
    </span>
  );
}
