import Input from "@/Components/Inputs/Input";
import { UseBetterForm } from "@/Utilities/useBetterForm";
import { ICreateUser } from "@/types";
import { useEffect } from "react";

/** The account fields of the sign-up form (no password confirmation). */
export type RegisterUser = Omit<ICreateUser, "password_confirmation">;

export default function UserForm({
  form,
  emailFromProvider = false,
}: {
  form: UseBetterForm<RegisterUser>;
  /** The email came from Google, GitHub, or X: it is confirmed, so it cannot change here. */
  emailFromProvider?: boolean;
}) {
  useEffect(() => {
    return () => {
      form.reset("password");
    };
  }, []);

  return (
    <>
      <div>
        <Input
          label="Your Name"
          name="name"
          type="text"
          autoFocus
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

      <div>
        <Input
          label="Email"
          type="email"
          name="email"
          value={form.data.email}
          errorMsg={form.errors.email}
          hideError={form.isDirty("email")}
          disabled={form.processing || emailFromProvider}
          className="mt-1 block w-full"
          autoComplete="email"
          onChange={(e) => form.setData("email", e.target.value)}
          required
        />
      </div>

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
          minLength={8}
          onChange={(e) => form.setData("password", e.target.value)}
          required
        />
      </div>
    </>
  );
}
