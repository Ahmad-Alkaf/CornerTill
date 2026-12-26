import { useTranslation } from "react-i18next";
import { NUMBER_LOCALE } from "./Num";

/** "1 unpaid bill", "3 unpaid bills", with the plural forms of the language. */
export default function useUnpaidBillsText(): (count: number) => string {
  const { t } = useTranslation();
  return (count) =>
    t("{{number}} unpaid bills", {
      count,
      number: count.toLocaleString(NUMBER_LOCALE),
      defaultValue_one: "{{number}} unpaid bill",
      defaultValue_other: "{{number}} unpaid bills",
    });
}
