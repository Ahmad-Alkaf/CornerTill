import { AuthPageProps, IBill, ICreateBill } from "@/types";
import { FormEvent, useEffect, useRef, useState } from "react";
import TemplateModal from "../TemplateModal";
import FormFields from "./Partials/FormFields";
import { UseBetterForm } from "@/Utilities/useBetterForm";
import PrimaryMaterialBtn from "@/Components/Buttons/Material/PrimaryMaterialBtn";
import SecondaryMaterialBtn from "@/Components/Buttons/Material/SecondaryMaterialBtn";
import axios from "axios";
import { router, usePage } from "@inertiajs/react";
import { useTranslation } from "react-i18next";
import { keepCart } from "@/Utilities/keptCart";
import ulid from "@/Utilities/ulid";
import cartTotal, { cartKey } from "@/Utilities/cartTotal";
import { paymentDifference } from "@/Utilities/billPayments";
import refreshCart from "@/Utilities/refreshCart";
import useSaleTaxPercent from "@/Utilities/useSaleTaxPercent";

export default function CheckoutModal({
  form,
  isShow,
  requestClose,
}: {
  form: UseBetterForm<ICreateBill | IBill>;
  isShow: boolean;
  requestClose: () => void;
}) {
  const taxPercent = useSaleTaxPercent(form.data);
  const linkRef = useRef<HTMLAnchorElement>(null);
  const page =
    usePage<AuthPageProps<{ createdUpdatedBillId?: string; bill?: IBill }>>()
      .props;
  const businessId = page.auth.business.id;
  //The bill of the last sale can still be in the URL of this page.
  const lastBillId = page.createdUpdatedBillId;
  /** The payments after the sale of the edited bill. */
  const laterPayments = page.bill?.payments ?? [];
  const total = cartTotal(form.data.bill_details, taxPercent);
  const [showUnpaid, setShowUnpaid] = useState(false);
  useEffect(
    () => setShowUnpaid(false),
    [isShow, form.data.cashReceived, form.data.payLater],
  );
  function printBillIfApplicable(billId: string) {
    const isApplicable = JSON.parse(
      localStorage.getItem("printOnSubmit") ?? "true",
    );
    if (isApplicable) {
      if (linkRef.current) {
        linkRef.current.href = route("bill.show", {
          bill: billId ?? "errorID",
          print: "true",
        });
        linkRef.current!.click();
      } else
        throw new Error(
          "Unexpected linkRef.current value. Got=" + linkRef.current,
        );
    }
  }
  function handleSubmit(e: FormEvent) {
    e.preventDefault();

    //A debt is a decision of the cashier, not a typing error.
    const { cashReceived, payLater } = form.data;
    if (
      cashReceived !== null &&
      !payLater &&
      paymentDifference(total, cashReceived, laterPayments) < 0
    )
      return setShowUnpaid(true);

    const notConfirmed = () =>
      alert(
        t(
          "The server did not confirm this bill. It can be saved already. Submit the same cart again (it is not saved two times), or look for the bill on the Bills page.",
        ),
      );
    //The sign-in had ended, and the assets changed (a new version of the app): Inertia
    //loads the login page again with a full page load, and `onSuccess` does not run.
    const loginReload = axios.interceptors.response.use(undefined, (error) => {
      const location = error.response?.headers["x-inertia-location"];
      if (
        location &&
        new URL(location, window.location.href).pathname ===
          new URL(route("login"), window.location.href).pathname
      )
        keepCart(form.data, businessId);
      throw error;
    });
    //No answer (for example the connection was lost): the server can have saved the bill.
    const stopListening = router.on("exception", ({ detail: { exception } }) => {
      if (axios.isAxiosError(exception) && !exception.response) notConfirmed();
    });
    //An error page, for example 502 or 504 of a proxy: also not an answer of the app.
    const stopListeningInvalid = router.on("invalid", (event) => {
      if (event.detail.response.status < 500) return;
      event.preventDefault();
      notConfirmed();
    });

    form.setData(
      "submittedCart",
      cartKey(form.data.bill_details, taxPercent),
    );
    //What this window shows: the server refuses the bill when a price or a payment
    //changed in another window.
    form.transform(
      (data) =>
        ({
          ...data,
          total,
          payments: laterPayments.map(({ id }) => ({ id })),
        }) as typeof data,
    );
    form.post(route(`bill.store`), {
      //A new, empty cart after a sale. When the server refuses the bill, the cart
      //stays, so that the cashier can correct it.
      preserveState: "errors",
      preserveScroll: false,
      //Replace this history entry: Back after a sale (or a bill update) must not
      //bring back the paid cart, which could be submitted again.
      replace: true,
      onSuccess: (e) => {
        //A saved bill always has its ID in the URL of the next page. No new ID: the
        //sale is not saved, so keep the cart, with no sound of a sale and no receipt.
        //(After a lost answer and a reload, this page can already have the ID of the cart.)
        const billId = e.props.createdUpdatedBillId as string | undefined;
        if (!billId || (billId === lastBillId && billId !== form.data.newId)) {
          keepCart(form.data, businessId);
          //The login page explains itself. The checkout page without an error does not.
          if (e.component === "Authenticated/Checkout/index") notConfirmed();
          return;
        }
        requestClose();
        form.clearErrors();
        form.reset();
        //The cart had a bill already: the page tells it (SavedBeforeModal). Not the
        //sound of a sale, because this Submit made no bill.
        if (e.props.savedBefore) return;
        new Audio("/assets/Audio/checkout-21.mp3").play();
        printBillIfApplicable(billId);
      },
      onError: (e) => {
        console.error(e);
        //The form shows only the error of Cash Received.
        const { cashReceived, newId, total, ...others } = e as Record<
          string,
          string
        >;
        //The ID has a bill already: the next Submit makes one more bill. (For an
        //edited bill, the server opens the Bills page.)
        if (newId) form.setData("newId", ulid());
        //A price changed: the cart shows the new prices, and the payment starts again.
        if (total) {
          refreshCart(form, page.bill);
          requestClose();
        }
        const message = others.serverError ?? Object.values(others)[0];
        if (message) alert(message);
      },
      //The request was sent: the server can save the bill also after a Cancel.
      onCancel: notConfirmed,
      onFinish: () => {
        axios.interceptors.response.eject(loginReload);
        stopListening();
        stopListeningInvalid();
      },
    });
  }

  const { t } = useTranslation();
  return (
    <>
      <a hidden={true} target="_blank" ref={linkRef} href=""></a>
      <TemplateModal
        key="checkoutTemplateModal"
        title={t("Checkout")}
        open={isShow}
        closeModal={() => requestClose()}
      >
        <form className="mt-3" onSubmit={handleSubmit}>
          <FormFields
            form={form}
            laterPayments={laterPayments}
            showUnpaid={showUnpaid}
          />

          <div className="mt-4 flex flex-col gap-4 sm:flex-row-reverse">
            <PrimaryMaterialBtn type="submit" disabled={form.processing}>
              {t((form.data as IBill).id === undefined ? "Proceed" : "Update")}
            </PrimaryMaterialBtn>

            <SecondaryMaterialBtn
              type="button"
              onClick={() => {
                form.cancel();
                requestClose();
                form.clearErrors();
              }}
            >
              {t("Cancel")}
            </SecondaryMaterialBtn>
          </div>
        </form>
      </TemplateModal>
    </>
  );
}
