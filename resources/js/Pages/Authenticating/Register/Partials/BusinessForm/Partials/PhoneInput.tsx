import flagUrl from "@/Utilities/flagUrl";
import {
  Input,
  Menu,
  MenuHandler,
  MenuList,
  MenuItem,
  Button,
} from "@material-tailwind/react";
import COUNTRIES from "./COUNTRIES";
import labelContrast from "@/Components/Inputs/labelContrast";
import { IBusiness, ICreateBusiness } from "@/types";
import { UseBetterForm } from "@/Utilities/useBetterForm";
import { useMemo, useState } from "react";
import { useTranslation } from "react-i18next";

/** The country that a shared phone code shows when no other country is known. */
const MAIN_COUNTRY_OF_CODE: Record<string, string> = {
  "+1": "United States",
  "+7": "Russia",
  "+39": "Italy",
  "+44": "United Kingdom",
  "+262": "Réunion",
  "+358": "Finland",
  "+590": "Guadeloupe",
  "+599": "Curaçao",
};

export function PhoneInput<
  T extends {
    phone: IBusiness["phone"];
    countryCallingCode: IBusiness["countryCallingCode"];
  },
>({ form }: { form: UseBetterForm<T> }) {
  const countries = useMemo(
    () =>
      COUNTRIES.filter((c) => c.countryCallingCode).sort((a, b) =>
        a.name > b.name ? 1 : a.name < b.name ? -1 : 0,
      ),
    [],
  );

  // No code yet (a business without a country): the button shows only "+", not the
  // first country of the list. Some codes are shared (+1, +7, +44, ...): the country
  // that the owner picked in this menu, then the country of the business, then the
  // main country of the code, so a shop in the United Kingdom does not see the flag
  // of Guernsey.
  const [picked, setPicked] = useState<string | null>(null);
  const businessCountry = (form.data as { country?: string | null }).country;
  const country = useMemo(() => {
    const code = form.data.countryCallingCode;
    if (!code) return undefined;
    const same = countries.filter((c) => c.countryCallingCode === code);
    return (
      same.find((c) => c.name === picked) ??
      same.find((c) => c.name === businessCountry) ??
      same.find((c) => c.name === MAIN_COUNTRY_OF_CODE[code]) ??
      same[0]
    );
  }, [form.data.countryCallingCode, picked, businessCountry]);

  const { t } = useTranslation();
  return (
    <>
      <div className="relative flex w-full">
        <Menu placement="bottom-start">
          <MenuHandler>
            <Button
              onPointerEnterCapture={undefined}
              onPointerLeaveCapture={undefined}
              placeholder={undefined}
              size="lg"
              ripple={false}
              disabled={form.processing}
              variant="text"
              color="blue-gray"
              className="flex h-11 items-center gap-2
        ltr:rounded-r-none rtl:rounded-l-none border ltr:border-r-0 rtl:border-l-0
        border-blue-gray-200 bg-blue-gray-500/10 ltr:pl-3 rtl:pr-3 focus:outline-none focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-600 focus-visible:ring-offset-1"
            >
              {country && (
                <img
                  src={flagUrl(country.flag)}
                  alt={country.name}
                  className="h-4 w-5 rounded object-cover"
                />
              )}
              {country?.countryCallingCode ?? (form.data.countryCallingCode || "+")}
            </Button>
          </MenuHandler>
          <MenuList
            className="max-h-[20rem] max-w-[18rem]"
            placeholder={undefined}
            onPointerEnterCapture={undefined}
            onPointerLeaveCapture={undefined}
          >
            {countries.map((c, i) => {
              return (
                <MenuItem
                  key={c.name}
                  value={c.name}
                  className="flex items-center gap-2"
                  onClick={() => {
                    setPicked(c.name);
                    form.setData("countryCallingCode", c.countryCallingCode);
                  }}
                  placeholder={undefined}
                  onPointerEnterCapture={undefined}
                  onPointerLeaveCapture={undefined}
                >
                  <img
                    src={flagUrl(c.flag)}
                    alt={c.name}
                    className="h-5 w-7 rounded object-cover"
                  />
                  {t(c.name)}{" "}
                  <span className="ms-auto">{c.countryCallingCode}</span>
                </MenuItem>
              );
            })}
          </MenuList>
        </Menu>
        <Input
          label={t("Phone Number")}
          // The floating <label> of Material Tailwind is not linked to the input.
          aria-label={t("Phone Number")}
          color="teal"
          size="lg"
          type="number"
          className="remove-arrow w-full ltr:rounded-l-none rtl:rounded-r-none ltr:focus:rounded-l-none rtl:focus:rounded-r-none focus:ring-0"
          value={form.data.phone ?? ""}
          error={!!form.errors.phone && !form.isDirty("phone")}
          labelProps={{
            className: labelContrast({
              variant: "outlined",
              color: "teal",
              error: !!form.errors.phone && !form.isDirty("phone"),
            }),
          }}
          onChange={(v) => form.setData("phone", v.target.value)}
          disabled={form.processing}
          required={false}
          crossOrigin={undefined}
          onPointerEnterCapture={undefined}
          onPointerLeaveCapture={undefined}
        />
      </div>
      {(form.errors.phone || form.errors.countryCallingCode) && (
        <p className="ms-2 mt-2 text-xs text-danger-600 ">
          {form.errors.phone || form.errors.countryCallingCode}
        </p>
      )}
    </>
  );
}
