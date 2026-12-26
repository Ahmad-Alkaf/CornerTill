import { useTranslation } from "react-i18next";

/** One answer of a small number of answers, all of them visible. */
export default function RadioOptions<T extends string>({
  legend,
  name,
  options,
  value,
  onChange,
  disabled,
  describedBy,
}: {
  legend: string;
  name: string;
  /** The text of each value. */
  options: Partial<Record<T, string>>;
  value: T | null;
  onChange: (value: T) => void;
  disabled: boolean;
  describedBy?: string;
}) {
  const { t } = useTranslation();
  return (
    <fieldset disabled={disabled}>
      <legend className="text-gray-700">{t(legend)}</legend>
      <div className="flex flex-wrap gap-x-6">
        {(Object.entries(options) as [T, string][]).map(([option, text]) => (
          <label
            key={option}
            className="flex min-h-[48px] cursor-pointer items-center gap-2 text-lg text-gray-800"
          >
            <input
              type="radio"
              name={name}
              value={option}
              checked={value === option}
              aria-describedby={describedBy}
              onChange={() => onChange(option)}
              className="h-5 w-5 border-gray-500 text-primary-600 focus:ring-primary-600"
            />
            {t(text)}
          </label>
        ))}
      </div>
    </fieldset>
  );
}
