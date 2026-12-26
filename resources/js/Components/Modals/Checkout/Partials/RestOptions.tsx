import { ICreateBill } from "@/types";
import { useTranslation } from "react-i18next";

type Rest = NonNullable<ICreateBill["rest"]>;
const LABELS: Record<Rest, string> = {
  cash: "Now, in cash",
  digital: "Now, digitally",
  later: "Later",
  sale: "Paid at the sale",
};

/**
 * An edited bill costs more than the customer paid. Money received now counts for today,
 * and not for the day of the sale.
 */
export default function RestOptions({
  value,
  withSale,
  disabled,
  onChange,
}: {
  value: Rest | null;
  withSale: boolean;
  disabled: boolean;
  onChange: (value: Rest) => void;
}) {
  const { t } = useTranslation();
  const options: Rest[] = ["cash", "digital", "later"];
  if (withSale) options.push("sale");
  return (
    <fieldset className="ms-1 mt-1" disabled={disabled}>
      <legend className="text-gray-700">
        {t("When does the customer pay the rest?")}
      </legend>
      <div className="grid grid-cols-2 gap-x-4">
        {options.map((option) => (
          <label
            key={option}
            className="flex min-h-[44px] cursor-pointer items-center gap-2 text-lg text-gray-800"
          >
            <input
              type="radio"
              name="rest"
              value={option}
              checked={value === option}
              aria-describedby="rest-message"
              onChange={() => onChange(option)}
              className="h-5 w-5 border-gray-500 text-primary-600 focus:ring-primary-600"
            />
            {t(LABELS[option])}
          </label>
        ))}
      </div>
    </fieldset>
  );
}
