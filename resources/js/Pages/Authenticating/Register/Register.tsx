import { FormEventHandler, useEffect, useRef, useState } from "react";
import GuestFormLayout from "@/Layouts/GuestLayout/GuestFormLayout";
import { Head, router } from "@inertiajs/react";
import UserForm, { RegisterUser } from "./Partials/UserForm";
import useBetterForm from "@/Utilities/useBetterForm";
import RegisterAction from "./Partials/RegisterAction";
import { useTranslation } from "react-i18next";
import Input from "@/Components/Inputs/Input";
import type { BusinessDefaults } from "@/Utilities/businessDefaults";

/**
 * The country, currency, and phone code of the new business. The module (with the country
 * list) loads after the form is visible. If it does not load, the server uses its defaults.
 */
function loadBusinessDefaults(): Promise<Partial<BusinessDefaults>> {
  return import("@/Utilities/businessDefaults")
    .then((m) => m.default())
    .catch(() => ({}));
}

/** The defaults, but the sign-up does not wait more than 3 s for them (slow connection). */
function withTimeout(
  defaults: Promise<Partial<BusinessDefaults>>,
): Promise<Partial<BusinessDefaults>> {
  return Promise.race([
    defaults,
    new Promise<Partial<BusinessDefaults>>((resolve) =>
      setTimeout(() => resolve({}), 3000),
    ),
  ]);
}

/**
 * `oauth`: the name and email from Google, GitHub, or X (kept in the server session, not in the URL),
 * and the name of the provider. `confirmed`: the provider confirmed the email (missing: true).
 * `passwordless`: Google confirmed the email, so the form asks no password.
 */
export default function Register({
  oauth,
}: {
  oauth: {
    name: string | null;
    email: string | null;
    provider?: string | null;
    confirmed?: boolean;
    passwordless?: boolean;
  } | null;
}) {
  const params = new URLSearchParams(window.location.search);
  // The provider gave a confirmed email: the field cannot change, and a message says so.
  const emailFromProvider = !!oauth?.email && oauth.confirmed !== false;
  const passwordless = emailFromProvider && !!oauth?.passwordless;
  // After Google with a name, the form asks only for the shop name.
  const [onlyShopName] = useState(
    () => passwordless && (oauth?.name ?? "").trim() !== "",
  );

  const userForm = useBetterForm<RegisterUser>({
    name: oauth?.name ?? "",
    email: oauth?.email ?? "",
    password: "",
    role: "Owner",
  });

  // Only the name. The city, address, phone, and tax rate are in the business settings.
  const businessForm = useBetterForm<{ name: string }>({ name: "" });
  // Errors of the business fields that are not on this form (country, currency, phone code).
  const [otherErrors, setOtherErrors] = useState<string[]>([]);

  const defaults = useRef<Promise<Partial<BusinessDefaults>> | null>(null);
  // Start the download at the first input in the form (also a browser autofill),
  // or 1 s after the form is visible, so that it is not part of the page load
  // (LCP). A submit before both loads it.
  const startDefaults = () => {
    defaults.current ??= loadBusinessDefaults();
  };
  useEffect(() => {
    const timeout = window.setTimeout(startDefaults, 1000);
    return () => clearTimeout(timeout);
  }, []);

  const submit: FormEventHandler = async (e) => {
    e.preventDefault();
    if (userForm.processing) return;
    userForm.setProcessing(true);
    businessForm.setProcessing(true);
    const business = await withTimeout(
      (defaults.current ??= loadBusinessDefaults()),
    );
    router.post(
      route("register", {
        plan: params.get("plan") ?? "",
        period: params.get("period") ?? "",
      }),
      {
        ...userForm.data,
        business: { ...business, name: businessForm.data.name },
      } as any,
      {
        onStart: () => {
          businessForm.clearErrors();
          userForm.clearErrors();
          setOtherErrors([]);
        },
        onFinish: () => {
          userForm.setProcessing(false);
          businessForm.setProcessing(false);
        },
        onError: (e) => {
          const other: string[] = [];
          for (let k in e) {
            if (k === "business.name") businessForm.setError("name", e[k]);
            else if (k.startsWith("business.")) other.push(e[k]);
            else userForm.setError(k as any, e[k]);
          }
          setOtherErrors(other);
        },
      },
    );
  };
  const { t } = useTranslation();
  return (
    <GuestFormLayout>
      <Head title={t("Register")} />
      <main className="space-y-4">
        <header>
          <h1 className="mx-3 text-center text-3xl font-extrabold">
            {t("Register")}
          </h1>
        </header>
        <section className="space-y-4">
          {emailFromProvider && (
            // After Google, GitHub, or X: the visitor sees that the provider step worked,
            // and what is still necessary.
            <p
              role="status"
              className="rounded-md bg-teal-50 p-3 text-sm text-teal-900"
            >
              {passwordless
                ? t(
                    "{{provider}} confirmed your email address. Enter the name of your shop to finish.",
                    { provider: oauth?.provider || "Google" },
                  )
                : oauth?.provider
                  ? t(
                      "{{provider}} confirmed your email address. To finish, choose a password for your CornerTill login and enter the name of your shop.",
                      { provider: oauth.provider },
                    )
                  : t(
                      "Your email address is confirmed. To finish, choose a password for your CornerTill login and enter the name of your shop.",
                    )}
            </p>
          )}
          <form
            className="space-y-4"
            onSubmit={submit}
            onInput={startDefaults}
            onPointerDown={startDefaults}
          >
            <UserForm
              form={userForm}
              emailFromProvider={emailFromProvider}
              passwordless={passwordless}
            />
            <Input
              label="Business Name"
              autoFocus={onlyShopName}
              type="text"
              value={businessForm.data.name}
              errorMsg={businessForm.errors.name}
              hideError={businessForm.isDirty("name")}
              className="mt-1 block w-full"
              autoComplete="organization"
              maxLength={50}
              onChange={(e) => businessForm.setData("name", e.target.value)}
              required
              disabled={businessForm.processing}
              hint="You can add the address, phone, and tax rate later in the business settings."
              hintProps={{ className: "!text-blue-gray-600" }}
            />
            {otherErrors.map((message) => (
              <p key={message} className="ms-2 text-xs text-danger-600">
                {message}
              </p>
            ))}
            <footer>
              <RegisterAction processing={userForm.processing} />
            </footer>
          </form>
        </section>
      </main>
    </GuestFormLayout>
  );
}
