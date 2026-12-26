import { IBill, IReceipt } from "@/types";
import moment from "moment";
import { useTranslation } from "react-i18next";

const SHOWN_PRODUCTS = 2;

/**
 * What the shop remembers of a sale to a customer who pays later, because a bill has no
 * name: the date, the time, and the first products.
 */
export default function BillHint({
  bill,
  className = "",
}: {
  bill: IBill | IReceipt;
  className?: string;
}) {
  const isArabic = useTranslation().i18n.resolvedLanguage === "ar";
  const comma = isArabic ? "، " : ", ";
  const names = bill.bill_details.map(
    (d) => d.productName ?? ("product" in d ? d.product.name : ""),
  );
  const more = names.length - SHOWN_PRODUCTS;
  return (
    <span className={className}>
      <span className="block whitespace-nowrap">
        {moment(bill.created_at)
          .locale(isArabic ? "ar" : "en")
          //The short Arabic names have no article ("سبت").
          .format(`${isArabic ? "dddd" : "ddd"} D MMM YYYY, LT`)}
      </span>
      <span className="flex max-w-[15rem] gap-1 text-gray-900">
        {/* A long name does not hide "+3". */}
        <span className="truncate" title={names.join(comma)}>
          {names.slice(0, SHOWN_PRODUCTS).map((name, i) => (
            <span key={i}>
              {i > 0 && comma}
              <bdi>{name}</bdi>
            </span>
          ))}
        </span>
        {more > 0 && <bdi dir="ltr">+{more}</bdi>}
      </span>
    </span>
  );
}
