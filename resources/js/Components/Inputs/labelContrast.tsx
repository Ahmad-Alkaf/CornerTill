/**
 * WCAG AA contrast (4.5:1 on white) for the floating label of the outlined
 * Material Tailwind inputs, select lists, and text areas. The theme gives the
 * label blue-gray-400/500 (3.35:1, 4.37:1), teal-500 when a teal field has the
 * focus or a teal select list is open (3.67:1, 11 px), and red-500 with an
 * error (#f44336, 3.68:1). A success label keeps its own color. The file is
 * .tsx because the Tailwind content globs read only .tsx files in resources/js.
 *
 * Input and Textarea join labelProps.className with classnames: the darker
 * shade of the same color is later in the CSS, so it wins. Select joins it
 * with tailwind-merge, so a plain text color here replaces the color of each
 * state, also the open state. For a select list, the open color thus comes
 * back with peer-aria-expanded (the select button has the "peer" class and
 * aria-expanded).
 */
export default function labelContrast({
  variant,
  color,
  error,
  success,
  select = false,
}: {
  variant?: string;
  color?: string;
  error?: boolean;
  success?: boolean;
  select?: boolean;
}): string {
  if (variant !== "outlined" || success) return "";
  if (error)
    return "text-red-700 peer-placeholder-shown:text-red-700 peer-focus:text-red-700";
  if (select) {
    // The open colors of the theme: gray-900 (the default gray), teal-500.
    if (color === undefined || color === "gray")
      return "text-blue-gray-600 peer-aria-expanded:text-gray-900";
    if (color === "teal")
      return "text-blue-gray-600 peer-aria-expanded:text-teal-700";
    return "";
  }
  return (
    "text-blue-gray-600 peer-placeholder-shown:text-blue-gray-600" +
    (color === "teal" ? " peer-focus:text-teal-700" : "")
  );
}
