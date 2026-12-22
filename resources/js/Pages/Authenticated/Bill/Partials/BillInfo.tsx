import KeyValue from "@/Utilities/KeyValue";
import { IBill } from "@/types";
import React, { useMemo } from "react";
import BillDetailsTable from "./BillDetailsTable";
import ID from "@/Utilities/ID";
import Num from "@/Utilities/Num";
import { saleTotals, saleUnitPrice } from "@/Utilities/saleValues";
import QRCode from "react-qr-code";
import FromDate from "@/Utilities/FromDate";
import Logo from "@/Components/Logo/Logo";
import { Link } from "@inertiajs/react";
import { useTranslation } from "react-i18next";

//On narrow receipt paper an amount that does not fit after its label goes to the
//next line as one piece.
const amountClass = "print-narrow:inline-block";

export default function BillInfo({ bill }: { bill: IBill }) {
  if (!bill.business)
    throw new Error("Business expected to be defined got:" + bill.business);

  //The values of the sale, not the current values of the business.
  const taxPercent = bill.taxPercent ?? bill.business.taxPercent;
  const currency = bill.currency ?? bill.business.currency;
  const totals = useMemo(
    () =>
      saleTotals(
        bill.bill_details.map((d) => ({
          price: saleUnitPrice(d),
          quantity: d.quantity,
        })),
        taxPercent,
      ),
    [bill.bill_details, taxPercent],
  );

  const { t } = useTranslation();

  return (
    <div className="flex min-h-screen flex-col items-center pt-6 print:pt-0 sm:justify-center sm:pt-0">
      <div className="mt-6 w-full overflow-hidden bg-white px-6 pb-2 pt-4 shadow-md print:mt-4 print:overflow-visible print:px-0 print-narrow:text-sm sm:max-w-md sm:rounded-lg">
        <section className="space-y-4">
          <header className="print:[overflow-wrap:anywhere]">
            <h1 className="mb-2 text-center text-xs tracking-wider">
              {/* فاتورة ضريبية مبسطة */}
              {t("Simplified Invoice")}
            </h1>
            {bill.business?.logo && (
              <Logo
                className="mx-auto mb-3 h-24 w-auto rounded"
                businessLogo={bill.business.logo}
              />
            )}

            <p className="text-center text-lg font-semibold">
              {bill.business.name}
            </p>
            {/* <p className="text-center">
              {bill.business.countryCallingCode + " " + bill.business.phone}
            </p> */}
            {/* <p className="text-center">{bill.business.city}</p> */}
            {bill.business.address && (
              <p className="text-center">
                <bdi>{bill.business.address}</bdi>
              </p>
            )}
            {bill.business.taxIdentificationNumber && (
              <KeyValue
                k="Tax Identification"
                v={bill.business.taxIdentificationNumber}
              />
            )}
          </header>

          <section className="print:[overflow-wrap:anywhere]">
            <KeyValue
              k={t("Date")}
              v={
                <span>
                  {new Date(bill.created_at).toLocaleDateString("en-ca")}
                  <span className="print:hidden">
                    {" "}
                    ({<FromDate date={bill.created_at} />})
                  </span>
                </span>
              }
            />
            <KeyValue k="Invoice ID" v={<ID id={bill.id} />} />
            <KeyValue k="Cashier" v={bill.created_by?.name ?? t("N/A")} />
          </section>

          <BillDetailsTable bill={bill} />

          <section>
            {taxPercent !== 0 && (
              <KeyValue
                k="Total without VAT"
                v={
                  <Num
                    amount={totals.subTotal}
                    showCurrency
                    currency={currency}
                  />
                }
                valueClassName={"!text-secondary-700 " + amountClass}
              />
            )}

            {taxPercent !== 0 && (
              <KeyValue
                k={t("VAT ({{percent}}%)", {
                  percent: Number((taxPercent * 100).toFixed(2)),
                })}
                v={
                  <Num
                    amount={totals.tax}
                    showCurrency
                    currency={currency}
                  />
                }
                valueClassName={"!text-danger-700 " + amountClass}
              />
            )}
            <KeyValue
              k="Net Invoice"
              v={
                <Num
                  amount={totals.total}
                  currency={currency}
                  showCurrency
                />
              }
              valueClassName={"!text-primary-700 " + amountClass}
            />
          </section>
          <section>
            <KeyValue
              k="Received"
              valueClassName={amountClass}
              v={
                <Num
                  amount={bill.cashReceived}
                  noAmount={t("Digital Payment")}
                  currency={currency}
                  showCurrency
                />
              }
            />
            {bill.cashReceived &&
              <KeyValue
                k="Remaining"
                valueClassName={amountClass}
                v={
                  <Num
                    amount={
                      bill.cashReceived === null
                        ? null
                        : bill.cashReceived - totals.total
                    }
                    noAmount="Digital Payment"
                    currency={currency}
                    showCurrency
                  />
                }
              />
            }
          </section>

          <section className="flex justify-center">
            {/* Without the query string: the receipt printed after a sale has
                `?print=true`, and the scan must not open the print dialog. */}
            <QRCode
              value={window.location.origin + window.location.pathname}
              size={150}
              className="print:h-auto print:max-w-full"
            />
          </section>
          <p className="text-center text-xl font-semibold">{t("Thank you")}</p>
          <footer>
            <Link href="/">
              <KeyValue
                className="border-t pt-1 text-center text-xs"
                k="Developed by"
                v="cornertill.com"
                noColon
              />
            </Link>
          </footer>
        </section>
      </div>
    </div>
  );
}
