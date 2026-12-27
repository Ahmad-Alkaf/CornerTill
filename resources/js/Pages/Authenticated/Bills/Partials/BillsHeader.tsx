import Input from "@/Components/Inputs/Input";
import { IFilterBill, PagePropsWithFilter } from "@/types";
import { router, usePage } from "@inertiajs/react";
import React, { useEffect, useState } from "react";
import { FaSearch } from "react-icons/fa";
import { usePrevious } from "react-use";
import { TotalResult } from "../../Inventory/Partials/InventoryHeader";
import { useTranslation } from "react-i18next";

export default function BillsHeader({ totalResult }: { totalResult: number }) {
  const { filter: filterProps } =
    usePage<PagePropsWithFilter<IFilterBill>>().props;

  const [filter, setFilter] = useState<IFilterBill>({
    search: filterProps.search ?? "",
    unpaid: filterProps.unpaid ? "1" : "",
    exact: filterProps.exact,
  });

  const prevFilter = usePrevious(filter);

  useEffect(() => {
    if (prevFilter) {
      const { search, unpaid, exact } = filter;
      const options = {
        replace: true,
        preserveState: true,
        preserveScroll: true,
      };
      //The text can be the name of a customer. An address goes to logs and to the
      //browser history, so the server makes an address that does not show the text.
      const showBills = () =>
        search.trim()
          ? router.post(
              route("bill.search"),
              { search, exact, ...(unpaid && { unpaid }) },
              options,
            )
          : router.get(route("bill.index"), unpaid ? { unpaid } : {}, options);
      //Not one request for each letter.
      const timer = setTimeout(
        showBills,
        search === prevFilter.search ? 0 : 250,
      );
      return () => {
        clearTimeout(timer);
        router.cancel();
      };
    }
  }, [filter]);

  const { t } = useTranslation();

  return (
    <div className="block justify-between py-2 md:flex">
      <div className="flex flex-wrap items-center gap-3 md:flex-nowrap">
        <h2 className="me-4 text-xl font-semibold leading-tight text-gray-800">
          {t("Bills")}
        </h2>

        <Input
          label={t("Search by customer or ID #...")}
          type="search"
          inputMode="search"
          size="md"
          icon={<FaSearch className="mt-[6px]" />}
          value={filter.search}
          //A tap on a customer opens this page too: a phone must not open its keyboard then.
          autoFocus={!filterProps.exact}
          className="mt-1 md:w-72"
          labelProps={{ className: "mt-1" }}
          onChange={(v) =>
            setFilter((p) => ({ ...p, search: v.target.value, exact: false }))
          }
          errorMsg={undefined}
          hideError={undefined}
          required={false}
          disabled={false}
        />

        <div
          role="group"
          aria-label={t("Show")}
          className="flex overflow-hidden rounded-md border border-blue-gray-200"
        >
          {["", "1"].map((unpaid) => (
            <button
              key={unpaid}
              type="button"
              aria-pressed={filter.unpaid === unpaid}
              onClick={() => setFilter((p) => ({ ...p, unpaid }))}
              className={`min-h-[44px] whitespace-nowrap px-4 text-sm font-semibold focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-blue-600 ${
                filter.unpaid === unpaid
                  ? "bg-stone-800 text-white"
                  : "bg-white text-gray-800 hover:bg-blue-gray-50"
              }`}
            >
              {t(unpaid ? "Unpaid" : "All bills")}
            </button>
          ))}
        </div>

        {filter.search && prevFilter?.search === filter.search && (
          <TotalResult
            className="hidden md:block"
            text={t("Result")}
            number={totalResult}
          />
        )}
      </div>
      {/* <div className="mt-3 flex items-center justify-end md:my-auto md:block"> */}
      {/* {!filter.search && prevFilter?.search === filter.search && (
          <TotalResult
            className="mt-1 md:mt-0"
            text="Total"
            number={totalResult}
          />
        )} */}
      {filter.search && prevFilter?.search === filter.search && (
        <TotalResult
          className="mt-1 block md:mt-0 md:hidden"
          text={t("Result")}
          number={totalResult}
        />
      )}
      {/* </div> */}
    </div>
  );
}
