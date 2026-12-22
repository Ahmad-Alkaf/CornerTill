import AuthenticatedLayout from "@/Layouts/AuthenticatedLayout";
import {
  AuthPageProps,
  IBill,
  ICreateBill,
  IFilterBill,
  ILaravelPaginate,
  IProduct,
} from "@/types";
import { Head } from "@inertiajs/react";
import Items from "./Partials/Items";
import RightSide from "./Partials/RightSide";
import { ResizableBox } from "react-resizable";
import CheckoutHeader from "./Partials/CheckoutHeader";
import PhoneCartBar from "./Partials/PhoneCartBar";
import useBetterForm, { UseBetterForm } from "@/Utilities/useBetterForm";
import { useEffect, useRef, useState } from "react";
import { flushSync } from "react-dom";
import axios from "axios";
import { forgetKeptCart, readKeptCart } from "@/Utilities/keptCart";
import ulid from "@/Utilities/ulid";
import SavedBeforeModal, {
  ISavedBefore,
} from "@/Components/Modals/Checkout/SavedBeforeModal";
import { useTranslation } from "react-i18next";

export interface BillOperations {
  form: UseBetterForm<ICreateBill | IBill>;
  changeQty: (product: IProduct, qty: number) => void;
  increaseQty: (product: IProduct) => void;
  decreaseQty: (product: IProduct) => void;
  removeBillDetail: (productId: string) => void;
  /** Adds the product of a scanned barcode. false: no product or more than one. */
  addByBarcode: (barcode: string, search: string) => Promise<boolean>;
  /** Barcode lookups without an answer yet: Submit waits for them. */
  pendingScans: number;
}
/**If bill.id exist then checkout page is Editing an existed bill */
export default function Checkout({
  auth,
  products: paginateProducts,
  bill,
  savedBefore,
}: AuthPageProps<{
  products: ILaravelPaginate<IProduct>;
  filter: IFilterBill;
  bill?: IBill;
  /** The cart of the last Submit already had this bill. */
  savedBefore?: ISavedBefore | null;
}>) {
  const beepAudio = new Audio("/assets/Audio/beep-29.mp3");
  const [pendingScans, setPendingScans] = useState(0);
  /** A barcode was scanned (or typed with Enter) on this page. */
  const scanned = useRef(false);
  //size in px. A size that the user selected (OptionsMenu) wins. Else phones
  //(below `md`, 720 px) get 170 px, so two products fit in each row from 360 px.
  const [productItemSize, setProductItemSize] = useState<number>(() =>
    JSON.parse(
      localStorage.getItem("productItemSize") ??
        (window.matchMedia("(min-width: 720px)").matches ? "192" : "170"),
    ),
  );
  //The cart comes back after a reload or Back (one key for a new bill, one per edited bill).
  //It also comes back after a sign-in that the server asked for at Submit.
  const [keptCart] = useState(() => readKeptCart(bill, auth.business.id));
  useEffect(() => forgetKeptCart(bill), []);
  const form = useBetterForm<ICreateBill | IBill>(
    keptCart ??
      bill ?? {
        bill_details: [],
        cashReceived: null,
      },
    bill ? "checkout:" + bill.id : "checkout",
  );

  //The ID of the bill that Submit makes. It stays with the cart, also after a reload.
  //An empty cart of a new bill is a new checkout, so it gets a new ID.
  const [savedBeforeSubmit] = useState(savedBefore);
  const isNewCheckout = !bill && form.data.bill_details.length === 0;
  useEffect(() => {
    if (isNewCheckout || !form.data.newId) form.setData("newId", ulid());
    if (isNewCheckout) form.setData("submittedTotal", undefined);
  }, [isNewCheckout]);

  //A cart that comes back from the browser history (reload, Back) holds the
  //product objects of that time. Refresh them once: a product of the edited
  //bill keeps the values of its sale, any other product gets its current price
  //from the server, and a product that no longer exists leaves the cart.
  //The quantities stay. So the totals and the change due match what the server stores.
  useEffect(() => {
    const lines = form.data.bill_details;
    if (lines.length === 0) return;
    let cancelled = false;
    Promise.all(
      lines.map(async (line): Promise<[string, IProduct | null]> => {
        const ofSale = bill?.bill_details.find(
          (t) => t.product_id === line.product_id,
        );
        if (ofSale) return [line.product_id, ofSale.product];
        try {
          const response = await axios.get<IProduct>(
            route("product.show", line.product_id),
          );
          return [line.product_id, response.data];
        } catch {
          return [line.product_id, null];
        }
      }),
    ).then((pairs) => {
      if (cancelled) return;
      const fresh = new Map(pairs);
      //Merge into the current cart: lines added meanwhile stay as they are.
      form.setAllData((b) => ({
        ...b,
        bill_details: b.bill_details.flatMap((line) => {
          if (!fresh.has(line.product_id)) return [line];
          const product = fresh.get(line.product_id);
          return product ? [{ ...line, product }] : [];
        }),
      }));
    });
    return () => {
      cancelled = true;
    };
  }, []);

  const setBill = (
    data: (previousData: ICreateBill | IBill) => ICreateBill | IBill,
  ) => form.setAllData(data);

  /** An edited bill keeps the price and name of each product of its sale (the
   * server does the same), also when the cashier removes a line and adds it again. */
  const productOfSale = (product: IProduct): IProduct =>
    bill?.bill_details.find((t) => t.product_id === product.id)?.product ??
    product;

  /** @param product is used to change the qty of the correspond bill_detail */
  function changeQty(product: IProduct, qty: number) {
    setBill((b) => {
      const updatedBill = { ...b };
      const bill_detail = updatedBill.bill_details.find(
        (t) => t.product_id === product.id,
      );
      if (qty !== 0) {
        if (bill_detail) bill_detail.quantity = qty;
        else
          updatedBill.bill_details = [
            ...updatedBill.bill_details,
            { product: productOfSale(product), product_id: product.id, quantity: qty },
          ];
      } else if (bill_detail)
        updatedBill.bill_details = updatedBill.bill_details.filter(
          (t) => t.product_id !== product.id,
        );
      return updatedBill;
    });
  }

  /** @param product is used to change the qty of the correspond bill_detail */
  function decreaseQty(product: IProduct) {
    setBill((b) => {
      const updatedBill = { ...b };
      const bill_detail = updatedBill.bill_details.find(
        (t) => t.product_id === product.id,
      );
      if (bill_detail) bill_detail.quantity--;
      else
        throw new Error(
          "bill_detail not found in the bill but there is a decreaseQty request!",
          { cause: bill_detail },
        );
      if (bill_detail.quantity === 0)
        updatedBill.bill_details = updatedBill.bill_details.filter(
          (t) => t.product_id !== bill_detail.product_id,
        );
      return updatedBill;
    });
    beepAudio.play();
  }

  /** @param product is used to change the qty of the correspond bill_detail */
  function increaseQty(product: IProduct) {
    setBill((b) => {
      const updatedBill = { ...b };
      const bill_detail = updatedBill.bill_details.find(
        (t) => t.product_id === product.id,
      );
      if (bill_detail) bill_detail.quantity++;
      else
        updatedBill.bill_details = [
          ...updatedBill.bill_details,
          { product: productOfSale(product), product_id: product.id, quantity: 1 },
        ];
      return updatedBill;
    });
    beepAudio.play();
  }

  /** The product comes from the server: a scanner sends Enter right after the
   * digits, before the filtered product list arrives. */
  async function addByBarcode(barcode: string, search: string): Promise<boolean> {
    scanned.current = true;
    setPendingScans((n) => n + 1);
    try {
      // The timeout lets Submit come back after a lost connection.
      const response = await axios.get<IProduct>(
        route("product.barcode", { barcode, search: search || undefined }),
        { timeout: 10000 },
      );
      increaseQty(response.data);
      return true;
    } catch {
      return false;
    } finally {
      setPendingScans((n) => n - 1);
    }
  }

  function removeBillDetail(productId: string) {
    setBill((b) => {
      const updatedBill = { ...b };
      updatedBill.bill_details = [
        ...updatedBill.bill_details.filter((t) => t.product_id !== productId),
      ];
      return updatedBill;
    });
  }

  const billOperations: BillOperations = {
    decreaseQty,
    increaseQty,
    form,
    changeQty,
    removeBillDetail,
    addByBarcode,
    pendingScans,
  };

  // Phone widths (below `md`) show one view at a time: the products first, with
  // the cart as a bar at the bottom, or the cart. Desktop shows both side by side.
  // On phones the cart is as high as the visible screen (`dvh`: without the
  // browser toolbar), so that its Submit button is not under the toolbar.
  const [cartOpen, setCartOpen] = useState(false);
  const productsScrollY = useRef(0);
  // A barcode scanner types into the focused barcode field. The field is hidden
  // while the cart is open, so it gets the focus back after the cart when it had
  // the focus before, but only after a scan on this page: on a touch phone
  // without a scanner, focus() opens the keyboard.
  const barcodeHadFocus = useRef(false);
  // Codes scanned in the cart view that added no product (no product, more than
  // one, or not a number). They show in the cart until "Back to products".
  const [missedBarcodes, setMissedBarcodes] = useState<string[]>([]);
  // Changes each time the cart opens or closes: a lookup that answers after
  // "Back to products" does not change the message of a later cart view.
  const cartSession = useRef(0);
  function showCart(open: boolean) {
    cartSession.current++;
    if (open) {
      productsScrollY.current = window.scrollY;
      barcodeHadFocus.current = document.activeElement?.id === "barcode";
      // The products view is hidden now. Some browsers keep the focus in a
      // hidden field, and then the scans would go into it.
      if (document.activeElement instanceof HTMLElement)
        document.activeElement.blur();
    } else setMissedBarcodes([]);
    flushSync(() => setCartOpen(open));
    window.scrollTo(0, open ? 0 : productsScrollY.current);
    if (!open && barcodeHadFocus.current && scanned.current)
      document.getElementById("barcode")?.focus({ preventScroll: true });
  }

  // While the cart is open on a phone, the barcode field is not on the screen.
  // A scanner then types the code and Enter into the page: add that product.
  useEffect(() => {
    if (!cartOpen) return;
    const session = cartSession.current;
    const addMissed = (missed: string) => {
      if (cartSession.current === session)
        setMissedBarcodes((m) => (m.includes(missed) ? m : [...m, missed]));
    };
    let code = "";
    let lastKeyAt = 0;
    function onKeyDown(e: KeyboardEvent) {
      const target = e.target as HTMLElement | null;
      // Typing in a field, the cash dialog is open, or a shortcut.
      if (
        target?.closest?.("input, textarea, select") ||
        document.querySelector('[role="dialog"]') ||
        e.ctrlKey ||
        e.metaKey ||
        e.altKey
      ) {
        code = "";
        return;
      }
      // A scanner types a code in a fast burst: a key after a pause starts a new code.
      if (e.timeStamp - lastKeyAt > 500) code = "";
      lastKeyAt = e.timeStamp;
      if (e.key.length === 1) {
        code += e.key;
        return;
      }
      // A code has at least one digit; Enter alone stays a click on the focused button.
      if (e.key === "Enter" && /[0-9]/.test(code)) {
        // Not a click on the focused button.
        e.preventDefault();
        const scannedCode = code;
        code = "";
        scanned.current = true;
        // Only numbers, as in the barcode field (a part of the code could
        // match another product).
        if (!/^[0-9]+$/.test(scannedCode)) addMissed(scannedCode);
        else
          addByBarcode(scannedCode, "").then((added) => {
            if (!added) addMissed(scannedCode);
            // The same code can fail first (for example no connection) and
            // then be added.
            else if (cartSession.current === session)
              setMissedBarcodes((m) => m.filter((c) => c !== scannedCode));
          });
        return;
      }
      if (e.key !== "Shift") code = "";
    }
    document.addEventListener("keydown", onKeyDown);
    return () => document.removeEventListener("keydown", onKeyDown);
  }, [cartOpen]);

  const { t, i18n } = useTranslation();
  // The cart panel is at the end side: its resize handle is on the side
  // that faces the products (west in LTR, east in RTL).
  const handle = i18n.dir() === "rtl" ? "e" : "w";
  return (
    <AuthenticatedLayout user={auth.user} header={null}>
      <Head title={ t( "Checkout"   )}/>

      <div className="w-full flex-row-reverse md:flex">
        <ResizableBox
          key={handle}
          width={Number(localStorage.getItem("resizable-width")) || 420}
          resizeHandles={[handle]}
          minConstraints={[320, Infinity]}
          maxConstraints={[
            window.innerWidth -
              computedElementWidthById("search") -
              computedElementWidthById("barcode") -
              convertRemToPixels(5),
            Infinity,
          ]}
          height={Infinity}
          className={`top-0 h-screen max-w-full supports-[height:100dvh]:h-dvh md:sticky md:flex md:h-screen md:w-0 ${cartOpen ? "flex" : "hidden"}`}
          onResizeStop={(e, { size }) =>
            localStorage.setItem("resizable-width", size.width + "")
          }
          draggableOpts={{ axis: "x", grid: [1, 0] }}
        >
          {/* start margin pixels are for the size of the resize handler */}
          <div className="grow md:ms-[10px]">
            <RightSide
              billOperations={billOperations}
              className="ms-0 min-w-full"
              onBack={() => showCart(false)}
              missedBarcodes={missedBarcodes}
            />
          </div>
        </ResizableBox>
        {/* The bottom padding keeps the last products above the phone cart bar. */}
        <div
          className={`w-full grow md:block md:w-0 md:pb-0 ${cartOpen ? "hidden" : "pb-[60px]"}`}
        >
          <CheckoutHeader
            productItemSize={productItemSize}
            setProductItemSize={(px: number) => setProductItemSize(px)}
            products={paginateProducts.data}
            billOperations={billOperations}
          />
          <Items
            productItemSize={productItemSize}
            paginateProducts={paginateProducts}
            billOperations={billOperations}
          />
        </div>
      </div>
      {savedBeforeSubmit && <SavedBeforeModal bill={savedBeforeSubmit} />}
      {!cartOpen && (
        <PhoneCartBar bill={form.data} onOpen={() => showCart(true)} />
      )}
    </AuthenticatedLayout>
  );
}

function computedElementWidthById(id: string): number {
  const e = document.getElementById(id);
  if (e == null) return 240; //default: is average width looks in my DevTools.
  const computedStyle = getComputedStyle(e);
  const width = parseFloat(computedStyle.width); //'###px' Ex: '123px'
  // 'auto' while the products view is hidden (the phone cart view).
  return Number.isNaN(width) ? 240 : width;
}

function convertRemToPixels(rem: number): number {
  return rem * parseFloat(getComputedStyle(document.documentElement).fontSize);
}
