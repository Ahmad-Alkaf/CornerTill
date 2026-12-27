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
  });

  const prevFilter = usePrevious(filter);

  useEffect(() => {
    if (prevFilter) {
      //prevent empty query such as `/url?search=` so it will be `/url`
      const truthyKeys = Object.keys(filter).filter((k) => filter[k]);
      let query = {};
      for (const k of truthyKeys) query[k] = filter[k];

      router.get(route(route().current() ?? ""), query as any, {
        replace: true,
        preserveState: true,
        preserveScroll: true,
      });
      return () => router.cancel();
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
          label={t("Search by ID #...")}
          type="search"
          inputMode="search"
          size="md"
          autoComplete="on"
          icon={<FaSearch className="mt-[6px]" />}
          value={filter.search}
          autoFocus
          className="mt-1 md:w-72"
          labelProps={{ className: "mt-1" }}
          onChange={(v) => setFilter((p) => ({ ...p, search: v.target.value }))}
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
