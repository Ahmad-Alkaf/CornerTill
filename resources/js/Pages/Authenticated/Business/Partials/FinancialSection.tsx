import PrimaryButton from "@/Components/Buttons/PrimaryButton";
import Input from "@/Components/Inputs/Input";
import { Transition } from "@headlessui/react";
import useBetterForm from "@/Utilities/useBetterForm";
import { IBusiness } from "@/types";
import { FormEventHandler, useState } from "react";
import TaxRateInput from "@/Pages/Authenticating/Register/Partials/BusinessForm/Partials/TaxRateInput";
import PrimaryMaterialBtn from "@/Components/Buttons/Material/PrimaryMaterialBtn";
import { useTranslation } from "react-i18next";
import { SAUDI_RIYAL_SIGN } from "@/Utilities/currency";

export default function FinancialSection({
  business,
}: {
  business: IBusiness;
}) {
  const form = useBetterForm<{
    currency: IBusiness["currency"];
    taxPercent: IBusiness["taxPercent"];
    taxIdentificationNumber: IBusiness["taxIdentificationNumber"];
  }>({
    currency: business.currency,
    taxPercent: business.taxPercent,
    taxIdentificationNumber: business.taxIdentificationNumber,
  });
  // The text of the tax rate field. The form keeps the rate as a fraction
  // (0.07), and 0.07 * 100 is 7.000000000000001 in JavaScript: the field showed
  // that text, and the next keys (".5") were lost.
  const [taxRateText, setTaxRateText] = useState(() =>
    String(Number((business.taxPercent * 100).toFixed(2))),
  );

  const submit: FormEventHandler = (e) => {
    e.preventDefault();
    form.patch(route("business.update", business.id), {
      preserveScroll: true,
    });
  };

  const { t } = useTranslation();
  return (
    <form
      onSubmit={submit}
      className="bg-white p-4 shadow sm:rounded-lg sm:p-8"
    >
      <section className="max-w-xl">
        <header>
          <h2 className="text-lg font-medium text-gray-900">
            {t("Financial Details")}
          </h2>

          <p className="text-normal mt-1 text-gray-600">
            {t("Currency and Tax")}
          </p>
        </header>
        <div className="mt-6 space-y-6">
          <Input
            id="currency"
            label="Currency Symbol"
            type="text"
            className="mt-1 block w-full"
            maxLength={5}
            value={form.data.currency}
            onChange={(e) => form.setData("currency", e.target.value)}
            disabled={form.processing}
            required
            autoComplete="off"
            errorMsg={form.errors.currency}
            hideError={form.isDirty("currency")}
            hint={
              <span>
                {t("You can use any Unicode symbol")}({" "}
                {/* A click puts the symbol in the input (most keyboards cannot type the riyal sign). */}
                {["$", "£", "¥", "€", SAUDI_RIYAL_SIGN].map((symbol) => (
                  <span key={symbol}>
                    <button
                      type="button"
                      className="font-semibold text-blue-gray-600 hover:text-primary-700"
                      onClick={() => form.setData("currency", symbol)}
                      disabled={form.processing}
                    >
                      {symbol}
                    </button>
                    ,{" "}
                  </span>
                ))}
                ...etc)
              </span>
            }
          />
          <TaxRateInput
            disabled={form.processing}
            errorMsg={form.errors.taxPercent}
            hideError={form.isDirty("taxPercent")}
            onChange={(e) => {
              setTaxRateText(e.target.value);
              form.setData(
                "taxPercent",
                Number((Number(e.target.value) / 100).toFixed(6)),
              );
            }}
            value={taxRateText}
            currency={form.data.currency ?? "$"}
          />
          <Input
            type="text"
            label="Tax Identification Number"
            value={form.data.taxIdentificationNumber ?? ""}
            onChange={(e) =>
              form.setData("taxIdentificationNumber", e.target.value)
            }
            disabled={form.processing}
            required={false}
            errorMsg={form.errors.taxIdentificationNumber}
            hideError={form.isDirty("taxIdentificationNumber")}
          />
          <div className="flex items-center gap-4">
            <PrimaryMaterialBtn type="submit" disabled={form.processing}>
              {t("Save")}
            </PrimaryMaterialBtn>

            <Transition
              show={form.recentlySuccessful}
              enter="transition ease-in-out"
              enterFrom="opacity-0"
              leaveTo="opacity-0"
              leave="transition ease-in-out"
            >
              <p className="text-sm text-green-500">{t("Saved")}</p>
            </Transition>
          </div>
        </div>
      </section>
    </form>
  );
}
