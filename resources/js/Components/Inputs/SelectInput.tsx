import { Select, SelectProps } from "@material-tailwind/react";
import { HTMLAttributes } from "react";
import ErrorMessage from "./ErrorMessage";
import labelContrast from "./labelContrast";
import { useTranslation } from "react-i18next";

export default function SelectInput({
  children,
  ref, //typescript shit. ref will be ignored if passed to SelectInput
  // color = "brown",
  size = "lg",
  variant = "outlined",
  errorMsg,
  errorMsgProps,
  error,
  hideError,
  //There is no such required on Select :|
  required,
  className = "",
  label,
  ...props
}: SelectProps & {
  label: string;
  required: boolean;
  errorMsg: string | undefined;
  errorMsgProps?: HTMLAttributes<HTMLParagraphElement>;
  hideError: boolean | undefined;
}) {
  if (error === undefined) {
    if (hideError == true) error = false;
    else if (errorMsg) error = true;
    else error = false;
  }
  const { t } = useTranslation();

  return (
    <>
      <Select
        label={t(label)}
        // The floating <label> of Material Tailwind is not linked to the
        // combobox button, so screen readers get no name without this.
        aria-label={t(label)}
        placeholder={undefined}
        onPointerEnterCapture={undefined}
        onPointerLeaveCapture={undefined}
        className={`focus:outline-none
        focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-600
        focus-visible:ring-offset-2 ${className}`}
        onClick={(e) => e.currentTarget.blur()}
        variant={variant}
        size={size}
        error={error}
        {...props}
        labelProps={{
          ...props.labelProps,
          className: `${labelContrast({
            variant,
            color: props.color,
            error,
            success: props.success,
            select: true,
          })} ${props.labelProps?.className ?? ""}`,
        }}
      >
        {children}
      </Select>
      <ErrorMessage
        message={typeof errorMsg === "string" ? t(errorMsg) : errorMsg}
        {...errorMsgProps}
      />
    </>
  );
}
