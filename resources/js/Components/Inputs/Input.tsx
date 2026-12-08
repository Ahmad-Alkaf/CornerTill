import {
  Input as MaterialInput,
  InputProps as MaterialInputProps,
} from "@material-tailwind/react";
import { HTMLAttributes, ReactNode, forwardRef } from "react";
import ErrorMessage from "./ErrorMessage";
import HintMessage from "./HintMessage";
import { useTranslation } from "react-i18next";
export type InputProps = MaterialInputProps & {
  label: string;
  type: MaterialInputProps["type"];
  required: boolean;
  errorMsg: string | undefined;
  errorMsgProps?: HTMLAttributes<HTMLParagraphElement>;
  hideError: boolean | undefined;
  hint?: string | ReactNode;
  hintProps?: HTMLAttributes<HTMLParagraphElement>;
  disabled: boolean;
};

export default forwardRef<HTMLInputElement, InputProps>(function Input(
  {
    type = "text",
    color = "teal",
    variant = "outlined",
    size = "lg",
    className = "",
    errorMsg,
    errorMsgProps,
    hideError,
    error,
    hint,
    hintProps,
    label,
    disabled,
    required,
    autoComplete = "off",
    //replace first character with empty string,
    //and any non word character with dash. Ex: '$ item price' => 'item-price'
    id = label
      .toLowerCase()
      .replace(/^[^\w]+/, "")
      .replaceAll(/[^\w]/g, "-"),
    name = label
      .toLowerCase()
      .replace(/^[^\w]+/, "")
      .replaceAll(/[^\w]/g, "-"),
    ...props
  },
  ref,
) {
  if (error === undefined) {
    if (hideError === true) error = false;
    else if (errorMsg) error = true;
    else error = false;
  }

  const { t } = useTranslation();
  // WCAG AA label contrast (4.5:1 on white): the Material Tailwind label of an
  // outlined teal input is blue-gray-400/500 (3.35:1, 4.37:1), and teal-500
  // when focused (3.67:1, 11 px). Material Tailwind joins labelProps.className
  // with classnames (no tailwind-merge); the darker shade is later in the CSS,
  // so it wins. Not for error or success: they keep their own label color.
  const labelContrast =
    variant === "outlined" && color === "teal" && !error && !props.success
      ? "text-blue-gray-600 peer-placeholder-shown:text-blue-gray-600 peer-focus:text-teal-700"
      : "";
  return (
    <div>
      <MaterialInput
        onPointerEnterCapture={undefined}
        onPointerLeaveCapture={undefined}
        {...props}
        labelProps={{
          ...props.labelProps,
          className: `${labelContrast} ${props.labelProps?.className ?? ""}`,
        }}
        id={id}
        name={name}
        label={t(label)}
        aria-label={t(label)}
        inputRef={ref}
        ref={null}
        type={type}
        variant={variant}
        color={color}
        size={size}
        error={error}
        autoComplete={autoComplete}
        className={`${className} file:me-2 file:cursor-pointer file:rounded-md file:border-none
        file:bg-white file:text-center file:text-sm
        file:font-semibold file:uppercase  file:text-blue-gray-700
        file:transition file:duration-200 file:ease-in-out placeholder:italic
        focus:ring-0
        file:active:scale-95 file:disabled:opacity-60`}
        disabled={disabled}
        required={disabled === true ? false : required} //remove the red star of required input when disabled.
        crossOrigin={undefined}
      />
      <ErrorMessage
        message={typeof errorMsg === "string" ? t(errorMsg) : errorMsg}
        {...errorMsgProps}
      />
      {typeof hint === "string" ? (
        <HintMessage message={t(hint)} {...hintProps} />
      ) : (
        <HintMessage>{hint}</HintMessage>
      )}
    </div>
  );
});
