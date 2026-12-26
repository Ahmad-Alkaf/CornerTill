import { ReactNode, useState } from "react";
import { IDebtor, IFilterBill, IUnpaidBills } from "@/types";
import FromDate from "@/Utilities/FromDate";
import CurrencyAmounts from "@/Components/CurrencyAmounts";
import useUnpaidBillsText from "@/Utilities/useUnpaidBillsText";
import showCustomer from "@/Utilities/showCustomer";
import { nameKey } from "@/Utilities/customerName";
import ReceiveCustomerPaymentModal from "@/Components/Modals/ReceiveCustomerPaymentModal";
import SecondaryMaterialBtn from "@/Components/Buttons/Material/SecondaryMaterialBtn";
import { useTranslation } from "react-i18next";

const SHOWN_CUSTOMERS = 6;

/**
 * Above the list: what all customers owe, or after a search for a name, what this customer
 * owes. A shop with no debt does not see it.
 */
export default function UnpaidSummary({
  unpaid,
  customers,
  filter,
}: {
  unpaid: IUnpaidBills;
  /** The customers of the search who owe money. Null: the search is not a name. */
  customers: IDebtor[] | null;
  filter: IFilterBill;
}) {
  const { t } = useTranslation();
  if (customers === null)
    return <Line debt={unpaid} label={t("Customers owe")} />;
  //A part of a name that no customer with a debt has: the list says enough.
  if (customers.length === 0 && !filter.exact) return null;
  if (customers.length === 0)
    return (
      <p className="mb-4 px-4 text-gray-700 md:px-0">
        {t("No unpaid bills for this customer.")}
      </p>
    );
  //The key: the payment window of one customer must not open again for the next one, with
  //the amount and the request ID of a payment that had no answer.
  if (customers.length === 1)
    return (
      <OneCustomer key={nameKey(customers[0].name)} customer={customers[0]} />
    );

  const more = customers.length - SHOWN_CUSTOMERS;
  return (
    <div className="mb-4 px-4 md:px-0">
      <p id="found-customers" className="mb-2 text-gray-700">
        {t("This text is in more than one name. Select a customer:")}
      </p>
      <ul
        aria-labelledby="found-customers"
        className="flex flex-wrap items-center gap-2"
      >
        {customers.slice(0, SHOWN_CUSTOMERS).map((customer) => (
          <li key={customer.name} className="min-w-0">
            <button
              type="button"
              onClick={() => showCustomer(customer.name, !!filter.unpaid)}
              className="min-h-[44px] rounded-md border border-blue-gray-200 bg-white px-3 py-1 text-start text-gray-900 [overflow-wrap:anywhere] hover:bg-blue-gray-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-600"
            >
              <bdi>{customer.name}</bdi>
              {" · "}
              <CurrencyAmounts
                className="font-semibold"
                amounts={customer.amounts}
              />
            </button>
          </li>
        ))}
        {more > 0 && (
          <li className="text-gray-700">
            <bdi dir="ltr">+{more}</bdi>
          </li>
        )}
      </ul>
    </div>
  );
}

function OneCustomer({ customer }: { customer: IDebtor }) {
  const { t } = useTranslation();
  const [isOpen, setOpen] = useState(false);
  return (
    <>
      <Line
        debt={customer}
        name={customer.name}
        label={t("Customer owes")}
        button={
          //One amount cannot pay bills in two currencies.
          customer.amounts.length === 1 && (
            <SecondaryMaterialBtn
              className="min-h-[44px] whitespace-nowrap"
              onClick={() => setOpen(true)}
            >
              Receive payment
            </SecondaryMaterialBtn>
          )
        }
      />
      <ReceiveCustomerPaymentModal
        customer={customer}
        isOpen={isOpen}
        requestClose={() => setOpen(false)}
      />
    </>
  );
}

function Line({
  debt,
  name,
  label,
  button,
}: {
  debt: IUnpaidBills;
  name?: string;
  label: string;
  button?: ReactNode;
}) {
  const { t } = useTranslation();
  const countText = useUnpaidBillsText();
  if (debt.count === 0 || debt.oldest === null) return null;
  return (
    <div className="mb-4 flex flex-wrap items-baseline gap-x-6 gap-y-1 px-4 text-gray-700 md:px-0">
      {name && (
        <bdi className="text-lg font-semibold text-gray-900 [overflow-wrap:anywhere]">
          {name}
        </bdi>
      )}
      <span>
        {label}:{" "}
        <CurrencyAmounts
          className="text-lg font-semibold text-gray-900"
          amounts={debt.amounts}
        />
      </span>
      <span>{countText(debt.count)}</span>
      <span>
        {t("Oldest")}: <FromDate date={debt.oldest} />
      </span>
      {button}
    </div>
  );
}
