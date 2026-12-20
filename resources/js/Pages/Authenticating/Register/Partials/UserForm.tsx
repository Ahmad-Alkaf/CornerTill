import Input from "@/Components/Inputs/Input";
import { UseBetterForm } from "@/Utilities/useBetterForm";
import { ICreateUser } from "@/types";
import { useEffect, useState } from "react";

/** The account fields of the sign-up form (no password confirmation). */
export type RegisterUser = Omit<ICreateUser, "password_confirmation">;

export default function UserForm({
  form,
  emailFromProvider = false,
  passwordless = false,
}: {
  form: UseBetterForm<RegisterUser>;
  /** The email came from Google, GitHub, or X: it is confirmed, so it cannot change here. */
  emailFromProvider?: boolean;
  /** Google confirmed the email: no password field, and no name field when Google gave the name. */
  passwordless?: boolean;
}) {
  useEffect(() => {
    return () => {
      form.reset("password");
    };
  }, []);

  const [nameFromProvider] = useState(
    () => emailFromProvider && form.data.name.trim() !== "",
  );
  // The provider gave the name and the email: the focus starts in the password,
  // the first field that is still empty.
  const focusPassword = nameFromProvider && !passwordless;
  // A field that the server refuses shows again, so that the visitor can correct it.
  const showName = !(passwordless && nameFromProvider) || !!form.errors.name;
  const showPassword = !passwordless || !!form.errors.password;

  return (
    <>
      {showName && (
        <div>
          <Input
            label="Your Name"
            name="name"
            type="text"
            autoFocus={!focusPassword}
            value={form.data.name}
            errorMsg={form.errors.name}
            hideError={form.isDirty("name")}
            disabled={form.processing}
            className="mt-1 block w-full"
            autoComplete="name"
            onChange={(e) => form.setData("name", e.target.value)}
            required
          />
        </div>
      )}

      <div>
        <Input
          label="Email"
          type="email"
          name="email"
          value={form.data.email}
          errorMsg={form.errors.email}
          hideError={form.isDirty("email")}
          disabled={form.processing}
          // Read-only, not disabled: a disabled field hides its label.
          readOnly={emailFromProvider}
          className={`mt-1 block w-full ${emailFromProvider ? "!bg-blue-gray-50" : ""}`}
          autoComplete="email"
          onChange={(e) => form.setData("email", e.target.value)}
          // No red star on a field that the visitor cannot change.
          required={!emailFromProvider}
        />
      </div>

      {showPassword && (
        <div>
          <Input
            label="Password"
            type="password"
            name="password"
            value={form.data.password}
            errorMsg={form.errors.password}
            hideError={form.isDirty("password")}
            disabled={form.processing}
            className="mt-1 block w-full"
            autoComplete="new-password"
            autoFocus={focusPassword}
            minLength={8}
            onChange={(e) => form.setData("password", e.target.value)}
            required
          />
        </div>
      )}
    </>
  );
}
