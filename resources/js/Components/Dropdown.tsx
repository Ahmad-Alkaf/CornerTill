import {
  useState,
  useCallback,
  useEffect,
  useRef,
  createContext,
  useContext,
  Fragment,
  PropsWithChildren,
  Dispatch,
  SetStateAction,
  ButtonHTMLAttributes,
} from "react";
import { InertiaLinkProps } from "@inertiajs/react";
import { Transition } from "@headlessui/react";
import BetterLink from "./Buttons/BetterLink";

const DropDownContext = createContext<{
  open: boolean;
  setOpen: Dispatch<SetStateAction<boolean>>;
  toggleOpen: () => void;
}>({
  open: false,
  setOpen: () => {},
  toggleOpen: () => {},
});

const Dropdown = ({ children }: PropsWithChildren) => {
  const [open, setOpen] = useState(false);
  const rootRef = useRef<HTMLDivElement>(null);

  const toggleOpen = () => {
    setOpen((previousState) => !previousState);
  };

  // Close on a press outside the dropdown. This is a document listener, not a
  // `fixed inset-0` overlay: inside a parent with a CSS `transform` (the hover
  // lift of a product card) such an overlay covers only that parent, and an
  // overlay over the page takes the hover away from a menu that shows on hover.
  useEffect(() => {
    if (!open) return;
    const closeOnOutsidePress = (e: PointerEvent) => {
      if (rootRef.current && !rootRef.current.contains(e.target as Node))
        setOpen(false);
    };
    document.addEventListener("pointerdown", closeOnOutsidePress);
    return () =>
      document.removeEventListener("pointerdown", closeOnOutsidePress);
  }, [open]);

  return (
    <DropDownContext.Provider value={{ open, setOpen, toggleOpen }}>
      <div ref={rootRef} className="relative">
        {children}
      </div>
    </DropDownContext.Provider>
  );
};

const Trigger = ({
  children,
  ...buttonProps
}: PropsWithChildren<ButtonHTMLAttributes<HTMLButtonElement>>) => {
  const { toggleOpen } = useContext(DropDownContext);

  return (
    <>
      <button
        {...buttonProps}
        className={
          "div-style " + (buttonProps.className ? buttonProps.className : "")
        }
        onClick={(e) => {
          e.stopPropagation();
          toggleOpen();
          buttonProps.onClick?.(e);
        }}
      >
        {children}
      </button>
    </>
  );
};

const Content = ({
  align = "right",
  width = "48",
  contentClasses = "py-1 bg-white",
  inScroller = false,
  children,
}: PropsWithChildren<{
  align?: "left" | "right";
  width?: "48" | string;
  contentClasses?: string;
  /** The menu is in a box that scrolls, for example a wide table, which cuts off its children. */
  inScroller?: boolean;
}>) => {
  const { open, setOpen } = useContext(DropDownContext);
  const menu = useCallback(
    (node: HTMLDivElement | null) => {
      if (node && inScroller) placeInWindow(node);
    },
    [inScroller],
  );
  //The menu does not move with the page.
  useEffect(() => {
    if (!open || !inScroller) return;
    const close = () => setOpen(false);
    window.addEventListener("scroll", close, { capture: true, passive: true });
    window.addEventListener("resize", close);
    return () => {
      window.removeEventListener("scroll", close, { capture: true });
      window.removeEventListener("resize", close);
    };
  }, [open, inScroller]);

  let alignmentClasses = "origin-top";

  if (align === "left") {
    alignmentClasses = "ltr:origin-top-left rtl:origin-top-right start-0";
  } else if (align === "right") {
    alignmentClasses = "ltr:origin-top-right rtl:origin-top-left end-0";
  }

  let widthClasses = "";

  if (width === "48") {
    widthClasses = "w-48";
  } else widthClasses = width;

  return (
    <>
      <Transition
        as={Fragment}
        show={open}
        enter="transition ease-out duration-200"
        enterFrom="opacity-0 scale-95"
        enterTo="opacity-100 scale-100"
        leave="transition ease-in duration-75"
        leaveFrom="opacity-100 scale-100"
        leaveTo="opacity-0 scale-95"
      >
        <div
          ref={menu}
          role="button"
          className={`div-style absolute z-50 mt-2 cursor-default rounded-md shadow-lg ${alignmentClasses} ${widthClasses}`}
          onClick={(e) => {
            e.stopPropagation();
            setOpen(false);
          }}
        >
          <div
            className={
              `rounded-md ring-1 ring-blue-600 ring-opacity-5 ` + contentClasses
            }
          >
            {children}
          </div>
        </div>
      </Transition>
    </>
  );
};

/** Below the button, or above it when there is not enough space. The menu has a margin of 8 px (`mt-2`). */
function placeInWindow(menu: HTMLDivElement) {
  const button = menu.parentElement!.getBoundingClientRect();
  const height = menu.offsetHeight + 8;
  const width = document.documentElement.clientWidth;
  const isRtl = getComputedStyle(menu).direction === "rtl";
  const end = isRtl ? button.left : width - button.right;
  Object.assign(menu.style, {
    position: "fixed",
    top: `${button.bottom + height <= window.innerHeight ? button.bottom : Math.max(0, button.top - height - 8)}px`,
    //The table can be moved sideways, with the button at the edge of the window.
    insetInlineEnd: `${Math.max(0, Math.min(end, width - menu.offsetWidth))}px`,
  });
}

const DropdownLink = ({
  className = "",
  children,
  ...props
}: InertiaLinkProps) => {
  return (
    <BetterLink
      {...props}
      className={
        "block w-full px-4 py-2 text-start text-sm leading-5 text-gray-700 transition duration-150 ease-in-out hover:bg-gray-100 focus:bg-gray-100 focus:outline-none disabled:cursor-default disabled:opacity-50 disabled:hover:bg-white " +
        (props?.disabled === true ? "cursor-default opacity-50  " : "") +
        className
      }
    >
      {children}
    </BetterLink>
  );
};

const DropdownButton = ({
  className = "",
  children,
  ...props
}: ButtonHTMLAttributes<HTMLButtonElement>) => {
  return (
    <button
      {...props}
      className={
        "block w-full px-4 py-2 text-start text-sm leading-5 text-gray-700 transition duration-150 ease-in-out hover:bg-gray-100 focus:bg-gray-100 focus:outline-none disabled:cursor-default disabled:opacity-50 disabled:hover:bg-white " +
        className
      }
    >
      {children}
    </button>
  );
};

Dropdown.Trigger = Trigger;
Dropdown.Content = Content;
Dropdown.Link = DropdownLink;
Dropdown.Button = DropdownButton;
export default Dropdown;
