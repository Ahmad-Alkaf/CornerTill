import Dropdown from "@/Components/Dropdown";
import { useState } from "react";
import { BsThreeDotsVertical } from "react-icons/bs";
import { FaEdit, FaList, FaTrashAlt, FaUser } from "react-icons/fa";
import { IBill, IUser } from "@/types";
import DeleteConfirmBillModal from "@/Components/Modals/CreateEdit/BillModal/DeleteConfirmBillModal";
import CustomerNameModal from "@/Components/Modals/CustomerNameModal";
import { FaPrint } from "react-icons/fa6";
import { useTranslation } from "react-i18next";
import { IBillTotals } from "@/Utilities/billTotals";

export default function BillOptions({
  bill,
  totals,
  user,
}: {
  bill: IBill;
  totals: IBillTotals;
  user: IUser;
}) {
  const [openConfirmDeleteModal, setOpenConfirmDeleteModal] =
    useState<boolean>(false);
  const [isNaming, setNaming] = useState<boolean>(false);

  const { t } = useTranslation();

  return (
    <div className="text-center  ">
      <Dropdown>
        <Dropdown.Trigger>
          <div className="inline-block rounded-[50%] p-2 align-middle text-gray-700 transition duration-200 ease-in-out hover:bg-black hover:bg-opacity-10 hover:text-gray-900 focus:outline-none">
            <BsThreeDotsVertical className="text-lg" />
          </div>
        </Dropdown.Trigger>

        <Dropdown.Content inScroller>
          <Dropdown.Link href={route("bill.show", bill.id)}>
            <div className="flex items-center gap-3">
              <FaList className="text-base text-gray-800" />
              {t("View")}
            </div>
          </Dropdown.Link>
          <Dropdown.Link
            href={route("bill.show", [bill.id, { print: "true" }])}
          >
            <div className="flex items-center gap-3">
              <FaPrint className="text-base text-gray-800" />
              {t("Print")}
            </div>
          </Dropdown.Link>

          <Dropdown.Link
            disabled={
              !(
                bill.createdBy_id == user.id ||
                user.role == "Owner" ||
                user.role == "Maintainer"
              )
            }
            href={route("bill.edit", bill.id)}
          >
            <div className="flex items-center gap-3">
              <FaEdit className="text-base text-gray-800" />
              {t("Edit")}
            </div>
          </Dropdown.Link>

          {(totals.owed > 0 || bill.customerName) && (
            <Dropdown.Button onClick={() => setNaming(true)}>
              <div className="flex items-center gap-3">
                <FaUser className="text-base text-gray-800" />
                {t("Customer name")}
              </div>
            </Dropdown.Button>
          )}

          <Dropdown.Button
            disabled={
              !(
                bill.createdBy_id == user.id ||
                user.role == "Owner" ||
                user.role == "Maintainer"
              )
            }
            onClick={() => setOpenConfirmDeleteModal(true)}
          >
            <div className="flex items-center gap-3 text-danger-600">
              <FaTrashAlt className="text-base" />
              {t("Delete")}
            </div>
          </Dropdown.Button>
        </Dropdown.Content>
      </Dropdown>

      <CustomerNameModal
        bill={bill}
        isOpen={isNaming}
        requestClose={() => setNaming(false)}
      />
      <DeleteConfirmBillModal
        key="billsBillOptionsDeleteConfirmBill"
        bill={bill}
        totals={totals}
        isOpen={openConfirmDeleteModal}
        requestClose={() => setOpenConfirmDeleteModal(false)}
      />
    </div>
  );
}
