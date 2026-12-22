import { ICreateProduct, IModalAction, IProduct } from "@/types";
import React, { FormEvent } from "react";
import FormInputs from "./FormInputs";
import FormActions from "./FormActions";
import useBetterForm from "@/Utilities/useBetterForm";
import { VisitOptions } from "@inertiajs/core";

export default function Form({
  modalAction,
  setModalAction,
}: {
  modalAction: IModalAction<IProduct>;
  setModalAction: React.Dispatch<React.SetStateAction<IModalAction<IProduct>>>;
}) {
  const form = useBetterForm<IProduct | ICreateProduct>(
    modalAction.state === "create"
      ? {
          name: "", //name is required
          barcode: null,
          description: null,
          imageFile: null,
          img: null,
          price: null,
          stock: null,
        }
      : ({ ...modalAction.data, _method: "patch" } as IProduct), //`method spoofing` is a workaround because image can only be submitted on `post` method so we send a hint to laravel that it should consider it `patch`
  );

  function handleSubmit(e: FormEvent) {
    e.preventDefault();

    //Send the stock only when the owner changed it. The page can be older than
    //the last sales: the old number would put the sold items back in the stock.
    form.transform((data) => {
      if (modalAction.state !== "edit" || data.stock !== modalAction.data.stock)
        return data;
      const { stock, ...withoutStock } = data;
      return withoutStock as IProduct;
    });
    form.post(
      route(
        `product.${modalAction.state === "edit" ? "update" : "store"}`,
        modalAction.state === "edit" ? modalAction.data.id : undefined,
      ),
      {
        preserveScroll: true,
        onSuccess: () => {
          form.clearErrors();
          form.reset();
          setModalAction(() => ({
            state: "create",
            data: null,
            open: false,
          }));
        },
      } as VisitOptions,
    );
  }

  return (
    <form className="mt-3" onSubmit={handleSubmit}>
      <FormInputs formProps={form} modalAction={modalAction} />
      <FormActions
        modalAction={modalAction}
        setModalAction={setModalAction}
        form={form}
      />
    </form>
  );
}
