import { FormEvent, useEffect, useRef, useState } from "react";
import { router, usePage } from "@inertiajs/react";
import { useTranslation } from "react-i18next";
import { IBill, IDebtor, IFilterBill } from "@/types";
import onNoAnswer from "@/Utilities/onNoAnswer";
import PrimaryMaterialBtn from "../Buttons/Material/PrimaryMaterialBtn";
import SecondaryMaterialBtn from "../Buttons/Material/SecondaryMaterialBtn";
import Checkbox from "../Checkbox";
import CustomerNameInput from "../Inputs/CustomerNameInput";
import { NUMBER_LOCALE } from "@/Utilities/Num";

/** Adds, changes, or removes the name of the customer on a bill, and nothing else. */
export default function CustomerNameForm({
  bill,
  onSaved,
  onCancel,
}: {
  bill: IBill;
  onSaved: (name: string | null) => void;
  onCancel: () => void;
}) {
  const { t } = useTranslation();
  const { customers, filter } = usePage<{
    customers: IDebtor[] | null;
    filter: IFilterBill;
  }>().props;
  const shown = bill.customerName ?? "";
  const [name, setName] = useState(shown);
  const [message, setMessage] = useState<string>();
  const [processing, setProcessing] = useState(false);
  /** The other bills with the old name. */
  const others = shown === "" ? 0 : (bill.customer?.bills ?? 1) - 1;
  const [isForAll, setForAll] = useState(false);
  const input = useRef<HTMLInputElement>(null);

  //Another person changed the name: the field shows the new one.
  useEffect(() => {
    setName(shown);
    setForAll(false);
  }, [shown]);
  //After the request, because a disabled field takes no focus.
  useEffect(() => {
    if (message && !processing) input.current?.focus();
  }, [message, processing]);

  function handleSubmit(e: FormEvent) {
    e.preventDefault();
    if (processing) return;
    const newName = name.trim() || null;
    const allBills = isForAll && newName !== null;
    if (newName === (bill.customerName ?? null) && !allBills) return onCancel();

    const notSignedIn = () =>
      alert(
        t(
          "Your sign-in ended, so the name was not saved. Sign in, then enter it again.",
        ),
      );
    const stopListening = onNoAnswer(
      () =>
        setMessage(t("The server did not answer. Select “Save name” again.")),
      notSignedIn,
    );
    //A search for the old name does not find the bill with the new name, and the list does not
    //have what this customer owes. So the window closes, and the list of this customer opens.
    const showCustomer = customers !== null && newName !== null;
    setMessage(undefined);
    router.patch(
      route("bill.update", bill.id),
      {
        customerName: newName,
        shownName: bill.customerName ?? null,
        allBills,
        showCustomer,
        unpaid: !!filter.unpaid,
      },
      {
        preserveScroll: true,
        preserveState: showCustomer ? "errors" : true,
        onStart: () => setProcessing(true),
        onSuccess: (page) => {
          //The answer is another page (the sign-in), and not the list.
          if (!page.component.startsWith("Authenticated/Bill")) notSignedIn();
          onSaved(newName);
        },
        onError: (errors) =>
          setMessage(errors.customerName ?? Object.values(errors)[0]),
        onFinish: () => {
          setProcessing(false);
          stopListening();
        },
      },
    );
  }

  return (
    <form onSubmit={handleSubmit}>
      <CustomerNameInput
        inputRef={input}
        autoFocus
        value={name}
        onChange={(typed) => {
          setName(typed);
          setMessage(undefined);
        }}
        withoutBill={bill.id}
        disabled={processing}
        saveWithEnter
      />
      {others > 0 && name.trim() !== "" && (
        <Checkbox
          label={
            <span className="text-base text-gray-700">
              {t("Also on the other bills of this customer ({{number}})", {
                number: others.toLocaleString(NUMBER_LOCALE),
              })}
            </span>
          }
          name="allBills"
          className="h-5 w-5"
          checked={isForAll}
          disabled={processing}
          onChange={() => setForAll(!isForAll)}
          errorMsg=""
        />
      )}
      {shown !== "" && (
        <p className="ms-1 mt-1 text-sm text-gray-600">
          {t("To remove the name, empty the field.")}
        </p>
      )}
      <p role="alert" className={message ? "mt-2 text-danger-700" : ""}>
        {message}
      </p>
      <div className="mt-4 flex flex-col gap-4 sm:flex-row-reverse">
        <PrimaryMaterialBtn type="submit" disabled={processing}>
          Save name
        </PrimaryMaterialBtn>
        <SecondaryMaterialBtn onClick={onCancel} disabled={processing}>
          Cancel
        </SecondaryMaterialBtn>
      </div>
    </form>
  );
}
