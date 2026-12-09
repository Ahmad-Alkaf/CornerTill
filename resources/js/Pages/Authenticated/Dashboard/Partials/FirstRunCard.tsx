import PrimaryLink from "@/Components/Buttons/PrimaryLink";
import A from "@/Components/Typography/A";
import Num from "@/Utilities/Num";
import { displaySymbol } from "@/Utilities/currency";
import { IBusiness, IDashboard } from "@/types";
import { FaCircleCheck } from "react-icons/fa6";
import { useTranslation } from "react-i18next";
import { requestOpenNewProduct } from "@/Utilities/openNewProduct";

/**
 * The next steps of a new store: add a product, then make a sale. The dashboard shows
 * it until the store has a product and a bill.
 */
export default function FirstRunCard({
  firstRun,
  business,
  canEditBusiness,
}: {
  firstRun: IDashboard["firstRun"];
  business: IBusiness;
  /** Only the owner opens the business settings. */
  canEditBusiness: boolean;
}) {
  const { t } = useTranslation();
  const steps = [
    {
      done: firstRun.hasProduct,
      title: "Add your first product",
      text: "Only the name is required. Add the price, the stock, and the barcode if you have them.",
      action: "Add product",
      href: route("product.index"),
      onClick: requestOpenNewProduct,
    },
    {
      done: firstRun.hasBill,
      title: "Make your first sale",
      text: "Open the checkout, select the product or scan its barcode, and submit the bill.",
      action: "Open checkout",
      href: route("bill.create"),
      onClick: undefined,
    },
  ];
  // The next step is the first step that is not done.
  const next = steps.findIndex((s) => !s.done);

  return (
    <section
      aria-labelledby="first-run-title"
      className="bg-white p-4 shadow sm:rounded-lg sm:p-6"
    >
      <h2 id="first-run-title" className="text-lg font-semibold text-gray-900">
        {t("Start selling in two steps")}
      </h2>
      <ol className="mt-4 grid gap-4 md:grid-cols-2">
        {steps.map((step, i) => (
          <li
            key={step.title}
            className={`flex gap-3 rounded-lg border p-4 ${
              i === next ? "border-primary-700" : "border-gray-200"
            }`}
          >
            {step.done ? (
              <FaCircleCheck
                className="mt-0.5 h-6 w-6 shrink-0 text-green-700"
                aria-hidden
              />
            ) : (
              <span
                className="grid h-6 w-6 shrink-0 place-items-center rounded-full bg-primary-700 text-sm font-semibold text-white"
                aria-hidden
              >
                {i + 1}
              </span>
            )}
            <div className="flex-1">
              <h3 className="font-semibold text-gray-900">
                {t(step.title)}
                {step.done && (
                  <span className="ms-2 text-sm font-normal text-green-700">
                    {t("Done")}
                  </span>
                )}
              </h3>
              {!step.done && (
                <>
                  <p className="mt-1 text-sm text-gray-700">{t(step.text)}</p>
                  <PrimaryLink
                    href={step.href}
                    onClick={step.onClick}
                    className="mt-3 w-fit"
                  >
                    {step.action}
                  </PrimaryLink>
                </>
              )}
            </div>
          </li>
        ))}
      </ol>
      <p className="mt-4 text-sm text-gray-700">
        {t("Your bills use the currency")}{" "}
        <span className="font-semibold" dir="ltr">
          {displaySymbol(business.currency)}
        </span>{" "}
        {t("and a tax rate of")}{" "}
        <span className="font-semibold" dir="ltr">
          <Num amount={business.taxPercent * 100} />%
        </span>
        .{" "}
        {canEditBusiness && (
          <A href={route("business.edit")}>
            {t(
              "Change them, and add your address and phone, in the business settings.",
            )}
          </A>
        )}
      </p>
    </section>
  );
}
