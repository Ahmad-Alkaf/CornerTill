import { Card } from "@material-tailwind/react";
import AuthenticatedLayout from "@/Layouts/AuthenticatedLayout";
import {
  AuthPageProps,
  IBill,
  IDebtor,
  IFilterBill,
  ILaravelPaginate,
  IPaymentMethod,
  IUnpaidBills,
} from "@/types";
import { Head } from "@inertiajs/react";
import { HTMLAttributes, PropsWithChildren, useState } from "react";
import { BsSearch } from "react-icons/bs";
import Bill from "./Partials/Bill";
import Pagination from "@/Components/Pagination";
import Footer from "@/Layouts/GuestLayout/Partials/Footer";
import BillsHeader from "./Partials/BillsHeader";
import { useTranslation } from "react-i18next";
import { FaCircleCheck } from "react-icons/fa6";
import billTotals from "@/Utilities/billTotals";
import UnpaidSummary from "./Partials/UnpaidSummary";
import ReceivePayment from "./Partials/ReceivePayment";
import ReceiveCustomerPaymentModal from "@/Components/Modals/ReceiveCustomerPaymentModal";
import { nameKey } from "@/Utilities/customerName";
import showCustomer from "@/Utilities/showCustomer";

export default function Bills({
  auth,
  bills: paginateBills,
  filter,
  unpaid,
  customers,
}: AuthPageProps<{
  bills: ILaravelPaginate<IBill>;
  filter: IFilterBill;
  unpaid: IUnpaidBills;
  /** The customers of the search who owe money. Null: the search is not a name. */
  customers: IDebtor[] | null;
}>) {
  const bills: IBill[] = paginateBills.data;
  /** The payment window belongs to one bill, or to one customer. It stays the same when the
   * list below it changes, also when the bill or the customer is not in the list any more. */
  const [payment, setPayment] = useState<
    { open: boolean } & (
      | { bill: IBill }
      | { customer: IDebtor; amount?: number; method?: IPaymentMethod }
    )
  >();
  const close = () => setPayment((p) => p && { ...p, open: false });
  //The bill and the customer as they are now: another person can have received money.
  const paidBill =
    payment && "bill" in payment
      ? bills.find((b) => b.id === payment.bill.id) ?? payment.bill
      : undefined;
  const customerKey =
    payment && "customer" in payment ? nameKey(payment.customer.name) : "";
  const customer =
    payment && "customer" in payment
      ? [...(customers ?? []), ...bills.map((b) => b.customer?.debt)].find(
          (c) => c && nameKey(c.name) === customerKey,
        ) ?? payment.customer
      : undefined;

  const { t } = useTranslation();
  return (
    <AuthenticatedLayout
      user={auth.user}
      header={<BillsHeader totalResult={paginateBills.total} />}
    >
      <Head title={t("Bills")} />
      {payment && customer && "customer" in payment && (
        <ReceiveCustomerPaymentModal
          //A new window for each customer: a payment that had no answer stays only for the
          //same customer, with its amount and its ID.
          key={customerKey}
          customer={customer}
          startAmount={payment.amount}
          startMethod={payment.method}
          isOpen={payment.open}
          requestClose={close}
        />
      )}
      {payment && paidBill && (
        <ReceivePayment
          key={paidBill.id}
          bill={paidBill}
          totals={billTotals(paidBill, auth.business.taxPercent)}
          onNamed={(customerName) =>
            setPayment({
              ...payment,
              bill: { ...paidBill, customerName, customer: null },
            })
          }
          onPayAll={(customer, amount, method) =>
            setPayment({ customer, amount, method, open: true })
          }
          isOpen={payment.open}
          requestClose={close}
        />
      )}
      <div className="flex min-h-[75vh] flex-col justify-between">
        {/* The menu of a row is not cut off here: it is `fixed` (Dropdown.Content, inScroller). */}
        <div className="mx-auto w-full overflow-x-auto overflow-y-hidden pb-6 pt-6 md:w-11/12 ">
          <UnpaidSummary
            unpaid={unpaid}
            customers={customers}
            filter={filter}
            onReceivePayment={(customer) =>
              setPayment({ customer, open: true })
            }
          />
          <Card
            className="w-full min-w-fit rounded-md"
            placeholder={undefined}
            onPointerEnterCapture={undefined}
            onPointerLeaveCapture={undefined}
          >
            <table className="table-auto ltr:text-left rtl:text-right">
              <thead>
                <tr>
                  <TH className="rounded-ss-md">{t("ID")}</TH>
                  <TH>{t("Created By")}</TH>
                  <TH title={t("Created Before")}>{t("Date")}</TH>
                  <TH title={t("Sub total price (tax is NOT included)")}>
                    {t("Sub total")}
                  </TH>
                  <TH title={t("Total price (tax is included)")}>
                    {t("Total price")}
                  </TH>
                  <TH>{t("Received")}</TH>
                  <TH className="hidden lg:table-cell">{t("Status")}</TH>
                  <TH>{t("Total Quantity")}</TH>
                  <TH
                    title={t("Bill options")}
                    className="max-w-fit rounded-se-md"
                  >
                    {/* Options button */}
                  </TH>
                </tr>
              </thead>
              <tbody>
                {bills.map((bill) => (
                  <Bill
                    key={bill.id}
                    bill={bill}
                    onReceivePayment={() => setPayment({ bill, open: true })}
                    onShowCustomer={(name) =>
                      showCustomer(name, !!filter.unpaid)
                    }
                  />
                ))}
              </tbody>
            </table>
            {bills.length === 0 && filter.unpaid && unpaid.count === 0 ? (
              //sticky, w-screen: on a phone, the text is in the visible part of the table.
              <div className="sticky start-0 my-12 flex w-screen max-w-full justify-center gap-3 px-4 text-gray-700">
                <FaCircleCheck
                  className="mt-1 shrink-0 text-green-700"
                  aria-hidden
                />
                <p>{t("No unpaid bills. All customers have paid.")}</p>
              </div>
            ) : (
              bills.length === 0 && (
                <div className="sticky start-0 my-12 flex w-screen max-w-full justify-center gap-4 opacity-50">
                  <BsSearch className="mt-1" />
                  <p>{t("No bills found!")}</p>
                </div>
              )
            )}
          </Card>
        </div>
        <Pagination paginateItems={paginateBills} />
        <Footer />
      </div>
    </AuthenticatedLayout>
  );
}

function TH({
  className = "",
  children,
  ...props
}: PropsWithChildren<HTMLAttributes<{ className?: string }>>) {
  return (
    <th
      {...props}
      className={
        "border-b border-blue-gray-100 bg-blue-gray-50 p-4 " + className
      }
    >
      <p className="text-sm font-semibold leading-none tracking-wide text-black opacity-90">
        {children}
      </p>
    </th>
  );
}
