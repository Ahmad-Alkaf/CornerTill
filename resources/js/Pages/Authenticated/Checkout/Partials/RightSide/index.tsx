import TotalInfo from "./Partials/TotalInfo";
import CartInfo from "./Partials/CartInfo";
import CheckoutBtn from "./Partials/CheckoutBtn";
import { BillOperations } from "../..";
import { useEffect, useState } from "react";
import { useTranslation } from "react-i18next";
import { FaArrowLeft } from "react-icons/fa6";

export default function RightSide({
  className = "",
  billOperations,
  onBack,
  missedBarcodes,
}: {
  className?: string;
  billOperations: BillOperations;
  /** Phone widths: back from the cart to the products. */
  onBack: () => void;
  /** Phone widths: codes scanned in the cart that added no product. */
  missedBarcodes: string[];
}) {
  const { t, i18n } = useTranslation();
  const [scrolled, setScrolled] = useState<number>(0);

  /**The scrolled useState and useEffect is because `sticky` RightSide has height of screen hight
   * (if 100% it will follow the whole page height its stickiness is useless).
   * And we want the Checkout button at the bottom but the header take about 47px height,
   * so we have to change the height of the RightSide component so that its height
   * is (screen height - header height) which will make the button looks at bottom.
   * The problem is when scrolling the header height is gone, so we increase the height
   * of RightSide so that it become (screen height) and the Checkout button is at the bottom.
   */
  useEffect(() => {
    function handleSetScroll() {
      setScrolled(window.scrollY);
    }
    handleSetScroll();
    window.addEventListener("scroll", handleSetScroll);
    return () => window.removeEventListener("scroll", handleSetScroll);
  }, [scrolled]);

  return (
    <div
      style={{
        height: scrolled > 50 ? "100%" : `calc(100% - ${50 - scrolled}px)`,
      }}
      className={`relative flex flex-col bg-gray-200 mx-4 transition-all duration-300 ease-in-out md:px-0 ${className}`}
    >
      <div className="py-1 md:hidden">
        <button
          type="button"
          onClick={onBack}
          className="flex items-center gap-2 rounded-md px-2 py-2 font-semibold text-gray-800 hover:bg-gray-300 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-600"
        >
          <FaArrowLeft className="rtl:rotate-180" aria-hidden="true" />
          {t("Back to products")}
        </button>
        {missedBarcodes.length > 0 && (
          <p role="alert" className="px-2 pb-1 text-sm text-danger-700">
            {t("Not added: no product or more than one product has the barcode")}{" "}
            {missedBarcodes.map((code, i) => (
              <span key={code}>
                {i > 0 && (i18n.dir() === "rtl" ? "، " : ", ")}
                <bdi>{code}</bdi>
              </span>
            ))}
          </p>
        )}
      </div>
      <TotalInfo bill={billOperations.form.data} />
      <CartInfo billOperations={billOperations} />
      <CheckoutBtn
        form={billOperations.form}
        waiting={billOperations.pendingScans > 0}
      />
    </div>
  );
}
