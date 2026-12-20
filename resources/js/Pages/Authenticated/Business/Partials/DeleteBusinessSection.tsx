import { useRef, useState, FormEventHandler } from "react";
import Modal from "@/Components/Modal";
import Input from "@/Components/Inputs/Input";
import DangerButton from "@/Components/Buttons/DangerButton";
import useBetterForm from "@/Utilities/useBetterForm";
import SecondaryMaterialBtn from "@/Components/Buttons/Material/SecondaryMaterialBtn";
import { IBusiness } from "@/types";
import SupportEmailLink from "@/Components/SupportEmailLink";
import { useTranslation } from "react-i18next";
import { Link, usePage } from "@inertiajs/react";
import { PageProps } from "@/types";

export default function DeleteBusinessSection({
  business,
}: {
  business: IBusiness;
}) {
  const [confirmingUserDeletion, setConfirmingUserDeletion] = useState(false);
  // An account that signed up with Google chooses a password in the profile first.
  const hasPassword = usePage<PageProps>().props.auth.user?.has_password !== false;
  const passwordInput = useRef<HTMLInputElement>(null);

  const {
    data,
    setData,
    delete: destroy,
    processing,
    reset,
    errors,
    isDirty,
  } = useBetterForm({
    password: "",
  });

  const confirmUserDeletion = () => {
    setConfirmingUserDeletion(true);
  };

  const submit: FormEventHandler = (e) => {
    e.preventDefault();

    destroy(route("business.destroy", business.id), {
      preserveScroll:true,
      onSuccess: () => closeModal(),
      onError: (e) => {
        passwordInput.current?.focus();
      },
      onFinish: () => reset(),
    });
  };

  const closeModal = () => {
    setConfirmingUserDeletion(false);

    reset();
  };

  const { t } = useTranslation();
  return (
    <section className=" bg-white p-4 shadow sm:rounded-lg sm:p-8">
      <div className="max-w-3xl space-y-6">
        <header>
          <h2 className="text-lg font-medium text-gray-900">{ t( "Delete Business" ) }</h2>

          <p className="text-normal mt-3 text-gray-600">
            {t(
              "When you delete your business, no account of the business can sign in any more, starting at once. CornerTill keeps all data of the business (accounts, products, bills, and business details) for 30 days. To restore the business in these 30 days, contact support@kaflabs.com. After 30 days, CornerTill deletes all the data permanently, and it cannot be restored.",
            )}
          </p>
          <p className="text-normal mt-3 text-gray-600">
            { t( "To prevent accidental deletion of large businesses, you must first delete all other accounts under your business. This is a safety measure to ensure that you are fully aware of the consequences of deleting your business." ) }
          </p>
          <p className="text-normal mt-3 text-gray-600">
            { t( "If you have any questions or concerns about deleting your business, please contact us at" ) }
            <SupportEmailLink />.{" "}
            { t( "We are happy to assist you with any issues you may have." ) }
          </p>
        </header>
        <DangerButton onClick={confirmUserDeletion}>
          { t( "Delete Business" ) }
        </DangerButton>
        <Modal show={confirmingUserDeletion} onClose={closeModal}>
          <form onSubmit={submit} className="p-6">
            <h2 className="text-lg font-medium text-gray-900">
              { t( "Are you sure you want to delete" ) }
              {" "}
              <span className="text-primary-800">{business.name}</span>
              { t( "business?" ) }
            </h2>

            <p className="mt-1 text-sm text-gray-600">
              {t(
                "No account of the business can sign in any more, starting at once. After 30 days, CornerTill deletes all data of the business permanently. To restore the business before that, contact support@kaflabs.com.",
              )}
                </p>

            {hasPassword ? (
            <div className="mt-6">
              <Input
                id="password"
                label="Password"
                type="password"
                name="password"
                ref={passwordInput}
                value={data.password}
                onChange={(e) => setData("password", e.target.value)}
                className="mt-1 block w-3/4"
                autoFocus
                required
                placeholder={ t( "Password"  )}
                errorMsg={
                  errors.password ||
                  (errors as any).serverError
                }
                hideError={!!(errors as any).serverError ||isDirty("password")}
                disabled={processing}
              />
            </div>
            ) : (
              <p className="mt-6 text-sm text-gray-800">
                {t("Your account has no password yet. To delete the business, first choose a password in your profile.")}{" "}
                <Link href={route("profile.edit")} className="text-primary-800 underline">
                  {t("Profile")}
                </Link>
              </p>
            )}

            <div className="mt-6 flex justify-end">
              <SecondaryMaterialBtn onClick={closeModal}>
                {t("Cancel")}
              </SecondaryMaterialBtn>

              <DangerButton
                type="submit"
                className="ms-3"
                disabled={processing || !hasPassword}
              >
                { t( "Delete Business" ) }
              </DangerButton>
            </div>
          </form>
        </Modal>
      </div>
    </section>
  );
}
