import Num from "@/Utilities/Num";
import {
  saleLineAmounts,
  saleProductName,
  saleUnitPrice,
} from "@/Utilities/saleValues";
import { IBillDetail } from "@/types";
import React from "react";
import { useTranslation } from "react-i18next";

export default function BillDetailRow({
  transaction,
  amounts,
}: {
  transaction: IBillDetail;
  /** The amounts of this line (see saleLineAmounts); null: the line has no price. */
  amounts: ReturnType<typeof saleLineAmounts>[number];
}) {
  const { t } = useTranslation();
  //The values of the sale, not the current values of the product.
  const price = saleUnitPrice(transaction);
  const name = saleProductName(transaction);
  return (
    <>
      <tr className="h-10 max-h-10 border-x border-t">
        {/* The image is not printed, so its column needs no width there. */}
        <td className="flex h-10 w-14 items-center justify-center print:w-0">
          {transaction.product.img && (
            <img
              className="max-w-14 max-h-10 print:hidden"
              src={
                transaction.product.img.startsWith("http")
                  ? transaction.product.img
                  : "/products-images/" + transaction.product.img
              }
              alt={"Image of Product " + name}
            />
          )}
        </td>

        <td title={t("Quantity")} className="h-10">
          <div className="mx-1 flex h-10 w-10 justify-between">
            {/* <div className="flex grow border-x border-gray-800 border-opacity-10 bg-secondary-400"> */}
            <Num
              className="grow self-center text-center"
              amount={transaction.quantity}
            />
            {/* </div> */}
          </div>
        </td>
        <td title={t("Single item price (Tax not included)")}>
          <span className="mx-1 inline-block whitespace-nowrap">
            <Num
              className="font-semibold text-indigo-700"
              defaultNoAmount
              amount={price}
            />
          </span>
        </td>
        <td title={t("Total items price (Tax not included)")}>
          <span className="mx-1 inline-block whitespace-nowrap">
            <Num
              className="font-semibold text-secondary-700"
              defaultNoAmount
              amount={amounts && amounts.subTotal}
            />
          </span>
        </td>
        <td title={t("Total items tax price")}>
          <span className="mx-1 inline-block whitespace-nowrap">
            <Num
              className="font-semibold text-danger-700"
              defaultNoAmount
              amount={amounts && amounts.tax}
            />
          </span>
        </td>
        <td title={t("Total items price (Tax included)")}>
          <span className="mx-1 inline-block whitespace-nowrap">
            <Num
              className="font-semibold text-primary-700"
              defaultNoAmount
              amount={amounts && amounts.total}
            />
          </span>
        </td>
      </tr>
      <tr className="border-x border-b">
        <td colSpan={4} title={name}>
          <span
            style={{
              display: "-webkit-box",
              WebkitBoxOrient: "vertical",
              WebkitLineClamp: 1,
            }}
            className="mx-1 inline-block overflow-hidden text-blue-gray-800 print:[overflow-wrap:anywhere]"
          >
            <bdi>{name}</bdi>
          </span>
        </td>
      </tr>
    </>
  );
}
