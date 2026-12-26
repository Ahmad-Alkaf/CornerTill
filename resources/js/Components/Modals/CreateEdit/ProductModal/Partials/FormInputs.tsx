import Input from "@/Components/Inputs/Input";
import { AuthPageProps, ICreateProduct, IModalAction, IProduct } from "@/types";
import FormImage from "./FormImage";
import Checkbox from "@/Components/Checkbox";
import { useState } from "react";
import Num from "@/Utilities/Num";
import { usePage } from "@inertiajs/react";
import { UseBetterForm } from "@/Utilities/useBetterForm";
import TextArea from "@/Components/Inputs/TextArea";
import { useTranslation } from "react-i18next";

export default function FormInputs({
  formProps: form,
  modalAction,
}: {
  formProps: UseBetterForm<ICreateProduct>;
  modalAction: IModalAction<IProduct>;
}) {
  const [priceIncludeTax, setPriceIncludeTax] = useState<boolean>(false);
  const [inputPrice, setInputPrice] = useState<number | null>(form.data.price);
  //A price that was entered with the tax included is kept without the tax, with
  //4 decimals (12.00 at 15% is 10.4348). Until the owner types a price, the
  //field shows it with 2 decimals (the step of the field), and the form and the
  //"Tax is included" box use the kept price.
  const [priceTyped, setPriceTyped] = useState<boolean>(false);
  const taxPercent = usePage<AuthPageProps>().props.auth.business.taxPercent;

  function numbering(n: number | string | null) {
    return n == null || n === "" ? null : Number(Number(n).toFixed(8)); //database decimal type accept at most 8 fraction digits
  }

  const { t } = useTranslation();
  return (
    <div className="">
      <div className="w-full">
        <Input
          id="name"
          label={"Product Name"}
          name="name"
          type="text"
          value={form.data.name ?? undefined}
          className="mt-1 block w-full"
          autoComplete="off"
          autoFocus
          disabled={modalAction.state === "show" || form.processing}
          onChange={(e) => form.setData("name", e.target.value)}
          required
          errorMsg={form.errors.name}
          hideError={form.isDirty("name")}
        />
      </div>
      <div className="mt-4">
        <Input
          id="price"
          label="Price"
          type="number"
          //Without a step the browser accepts only whole numbers (step 1). The
          //database keeps 2 decimals.
          step="0.01"
          inputMode="decimal"
          autoComplete="off"
          name="price"
          value={
            inputPrice == null
              ? ""
              : priceTyped
                ? inputPrice
                : Number(Number(inputPrice).toFixed(2))
          }
          className="mt-1 block w-full"
          disabled={modalAction.state === "show" || form.processing}
          onChange={(e) => {
            const v = numbering(e.target.value);
            setPriceTyped(true);
            setInputPrice(v);
            form.setData(
              "price",
              numbering(
                priceIncludeTax && v != null ? v / (1 + taxPercent) : v,
              ),
            );
          }}
          errorMsg={form.errors.price}
          hideError={form.isDirty("price")}
          required={false}
          hint={
            modalAction.state === "edit" && (
              <span>
                {t(
                  "A new price applies only to new bills. The bills that were already issued keep the old price.",
                )}
              </span>
            )
          }
        />

        <div title={taxPercent === 0 ? "Tax is 0%" : ""}>
          <Checkbox
            label={
              <span>
                {t("Tax is included.")} (
                {<Num showCurrency amount={form.data.price ?? 0} />}{" "}
                {t("without tax")})
              </span>
            }
            checked={priceIncludeTax}
            errorMsg={undefined}
            disabled={form.processing || taxPercent === 0}
            onChange={(e) => {
              setPriceIncludeTax((v) => {
                form.setData(
                  "price",
                  numbering(
                    inputPrice != null && !v
                      ? inputPrice / (1 + taxPercent)
                      : inputPrice,
                  ),
                );
                return !v;
              });
            }}
          />
        </div>
      </div>
      <div className="mt-3">
        <Input
          id="stock"
          label="Stock"
          type="number"
          name="stock"
          value={form.data.stock ?? ""}
          className="mt-1 block w-full"
          disabled={modalAction.state === "show" || form.processing}
          //An empty field is a product without a stock count, not a stock of 0
          //(the checkout does not sell a product with a stock of 0).
          onChange={(e) =>
            form.setData(
              "stock",
              e.target.value === "" ? null : Number(e.target.value),
            )
          }
          errorMsg={form.errors.stock}
          hideError={form.isDirty("stock")}
          required={false}
        />
      </div>
      <div className="mt-4">
        <Input
          label="Barcode"
          type="number"
          name="barcode"
          value={form.data.barcode ?? undefined}
          className="remove-arrow mt-1 block w-full"
          disabled={modalAction.state === "show" || form.processing}
          onChange={(e) => form.setData("barcode", e.target.value)}
          errorMsg={form.errors.barcode}
          hideError={form.isDirty("barcode")}
          required={false}
        />
      </div>

      <div className="mt-4">
        <FormImage formProps={form} modalAction={modalAction} />
      </div>
      <div className="mt-4">
        <TextArea
          label="Description"
          value={form.data.description ?? undefined}
          onChange={(e) => form.setData("description", e.target.value)}
          disabled={modalAction.state === "show" || form.processing}
          required={false}
          errorMsg={form.errors.description}
          hideError={form.isDirty("description")}
        />
      </div>
    </div>
  );
}
