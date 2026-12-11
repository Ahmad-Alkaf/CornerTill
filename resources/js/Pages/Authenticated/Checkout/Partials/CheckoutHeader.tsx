import Input from "@/Components/Inputs/Input";
import { IFilterCheckout, IProduct, PagePropsWithFilter } from "@/types";
import { router, usePage } from "@inertiajs/react";
import { FormEvent, useEffect, useState } from "react";
import { flushSync } from "react-dom";
import { FaBarcode, FaSearch } from "react-icons/fa";
import { usePrevious } from "react-use";
import { BillOperations } from "..";
import OptionsMenu from "./OptionsMenu";

export default function CheckoutHeader({
  billOperations: { increaseQty, addByBarcode, pendingScans },
  products,
  productItemSize,
  setProductItemSize,
}: {
  billOperations: BillOperations;
  products: IProduct[];
  productItemSize: number;
  setProductItemSize: (px: number) => any;
}) {
  const { filter: filterProps } =
    usePage<PagePropsWithFilter<IFilterCheckout>>().props;

  const [filter, setFilter] = useState<IFilterCheckout>({
    search: filterProps.search ?? "",
    barcode: filterProps.barcode ?? "",
  });

  const prevFilter = usePrevious(filter);

  useEffect(() => {
    if (prevFilter) {
      //prevent empty query such as `/url?search=` so it will be `/url`
      const truthyKeys = Object.keys(filter).filter((k) => filter[k]);
      let query = {};
      for (const k of truthyKeys) query[k] = filter[k];

      // The path of this page: `/bill/create` or `/bill/{bill}/edit`. Ziggy's
      // `route(route().current())` has no `bill` parameter on the edit page
      // and throws, which stopped the page at the first character.
      router.get(window.location.pathname, query as any, {
        replace: true,
        preserveState: true,
        preserveScroll: true,
      });
      return () => router.cancel();
    }
  }, [filter]);

  async function submitBarcode(e: FormEvent<HTMLFormElement>) {
    e.preventDefault();
    const input = e.currentTarget.elements.namedItem(
      "barcode",
    ) as HTMLInputElement | null;
    const barcode = (input?.value ?? "").trim();
    if (barcode === "") {
      // A code that is not a number (for example "12-34") does not come here:
      // the browser stops the submit and shows its message (see onInvalid).
      // Enter with an empty field adds the one product on the screen (search),
      // but only when that list is the answer for the current search: after a
      // scan, the list can still be the one of the typed digits for some time.
      const listIsCurrent =
        !filterProps.barcode &&
        (filterProps.search ?? "").trim() === filter.search.trim();
      if (pendingScans === 0 && listIsCurrent && products.length === 1)
        increaseQty(products[0]);
      return;
    }
    // A scanner sends the digits and Enter at once, and then the next code,
    // before the filtered product list arrives. Thus empty the field at once,
    // and add the product that the server gives for this barcode.
    setFilter((p) => ({ ...p, barcode: "" }));
    if (await addByBarcode(barcode, filter.search)) return;
    // No product or more than one: show the code and its matches again, if the
    // cashier did not start the next code. The code stays selected, so that the
    // next scan replaces it and does not add to it.
    let shown = false;
    flushSync(() =>
      setFilter((p) => {
        if (p.barcode !== "") return p;
        shown = true;
        return { ...p, barcode };
      }),
    );
    // select() also moves the focus: do not take it from another field.
    const field = document.getElementById("barcode") as HTMLInputElement | null;
    const active = document.activeElement;
    if (
      shown &&
      field &&
      (active === field || active === document.body || !active)
    )
      field.select();
  }

  return (
    <header className="sticky top-0 z-10 my-0 bg-white shadow">
      <div className="flex w-full flex-col gap-4 p-2 md:flex-row">
        <div>
          <Input
            id="search"
            label="Search..."
            icon={<FaSearch />}
            type="search"
            name="search"
            size="md"
            autoComplete="on"
            className="w-full md:w-72"
            disabled={false}
            inputMode="search"
            value={filter.search}
            onChange={(v) => {
              setFilter((p) => ({ ...p, search: v.target.value }));
            }}
            required={false}
            errorMsg={undefined}
            hideError={undefined}
          />
        </div>
        {/* <form> to allow Submit behavior such as Submit when Enter pressed */}
        <div className="flex grow justify-between gap-4">
          <form className="" onSubmit={submitBarcode}>
            <Input
              id="barcode"
              label="Barcode"
              icon={<FaBarcode />}
              type="number"
              name="barcode"
              size="md"
              inputMode="numeric"
              autoFocus
              className="remove-arrow w-full md:w-52 "
              value={filter.barcode}
              // A code that is not a number stops the submit. Select it, so
              // that the next scan replaces it and does not add to it.
              onInvalid={(e) => e.currentTarget.select()}
              onChange={(v) => {
                setFilter((p) => ({ ...p, barcode: v.target.value }));
                // setTimeout(() => {
                //   if (products.length === 1 && filter.barcode.length > 3) {
                //     increaseQty(products[0]);
                //     setFilter((p) => ({ ...p, barcode: "" }));
                //   }
                // }, 100);
              }}
              errorMsg=""
              hideError={undefined}
              disabled={false}
              required={false}
            />
          </form>
          <OptionsMenu
            productItemSize={productItemSize}
            setProductItemSize={setProductItemSize}
          />
        </div>
      </div>
    </header>
  );
}
