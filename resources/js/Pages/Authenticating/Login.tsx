import { useTranslation } from "react-i18next";
import { useEffect, FormEventHandler } from "react";
import Checkbox from "@/Components/Checkbox";
import PrimaryButton from "@/Components/Buttons/PrimaryButton";
import Input from "@/Components/Inputs/Input";
import { Head, Link, usePage } from "@inertiajs/react";
import GuestFormLayout from "@/Layouts/GuestLayout/GuestFormLayout";
import { AuthPageProps, PageProps } from "@/types";
import useBetterForm from "@/Utilities/useBetterForm";
import useFeatures from "@/Utilities/useFeatures";
import Divider from "@/Components/Typography/Divider";

export default function Login({
  status,
  canResetPassword,
  auth,
}: AuthPageProps<{
  status?: string;
  canResetPassword: boolean;
}>) {
  const { t } = useTranslation();
  const { social } = useFeatures();
  // Why "Continue with Google" did not sign in (OAuthRegister); it comes with the page.
  const googleError = usePage<PageProps>().props.errors.google;
  const { data, setData, post, processing, errors, reset, isDirty } =
    useBetterForm({
      email: "",
      password: "",
      remember: false,
    });

  useEffect(() => {
    return () => {
      reset("password");
    };
  }, []);

  const submit: FormEventHandler = (e) => {
    e.preventDefault();

    post(route("login"));
  };

  return (
    <GuestFormLayout>
      <Head title="Log in" />

      {status && (
        <div className="mb-4 text-sm font-medium text-green-600">{status}</div>
      )}

      {googleError && (
        <p
          role="alert"
          className="mb-4 rounded-md bg-danger-50 p-3 text-sm text-danger-800"
        >
          {googleError}
        </p>
      )}

      {social.google && (
        // An account with this Google email signs in; a new email goes to the sign-up form.
        <>
          <a
            href={route("register.OAuth", ["google"])}
            className="group block h-12 items-center rounded-full border-2 !border-gray-300 bg-white px-6 py-2 text-center transition duration-200 ease-in-out hover:!border-primary-800 hover:bg-white focus:outline-none focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-600 focus-visible:ring-offset-2 active:scale-95"
          >
            <div className="relative mt-0.5 flex items-center justify-center">
              <img
                src="/assets/google-icon.png"
                className="absolute start-0 w-5"
                alt=""
              />
              <span className="block w-max text-sm font-semibold tracking-wide text-gray-700 transition duration-300 group-hover:text-primary-800 sm:text-base">
                {t("Continue with Google")}
              </span>
            </div>
          </a>
          <div className="relative mb-2">
            <Divider>{t("or")}</Divider>
          </div>
        </>
      )}

      <form onSubmit={submit}>
        <div>
          <Input
            type="email"
            name="email"
            label="Email"
            value={data.email}
            errorMsg={errors.email}
            hideError={isDirty("email")}
            disabled={processing}
            className="mt-1 block w-full"
            autoComplete="email"
            onChange={(e) => setData("email", e.target.value)}
            autoFocus
            required
          />
        </div>

        <div className="mt-4">
          <Input
            type="password"
            name="password"
            label="Password"
            value={data.password}
            errorMsg={errors.password}
            disabled={processing}
            className="mt-1 block w-full"
            autoComplete="current-password"
            onChange={(e) => setData("password", e.target.value)}
            required
            hideError={isDirty("password")}
          />
        </div>

          <Checkbox
            label={<p className="text-sm text-gray-600">{t("Remember me")}</p>}
            errorMsg=""
            disabled={processing}
            name="remember"
            checked={data.remember}
            onChange={(e) => setData("remember", e.target.checked)}
          />

        <div className="mt-3 flex items-center justify-end">
          {canResetPassword && (
            <Link
              href={route("password.request")}
              className="rounded-md text-sm text-gray-600 underline hover:text-gray-900 focus:outline-none "
            >
              {t("Forgot your password?")}
            </Link>
          )}

          <PrimaryButton type="submit" className="ms-4" disabled={processing}>
            {t("Log in")}
          </PrimaryButton>
        </div>
      </form>
    </GuestFormLayout>
  );
}
