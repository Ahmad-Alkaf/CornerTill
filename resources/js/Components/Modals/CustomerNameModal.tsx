import { IBill } from "@/types";
import ID from "@/Utilities/ID";
import BillHint from "../BillHint";
import CustomerNameForm from "./CustomerNameForm";
import TemplateModal from "./TemplateModal";

/** The name of the customer on one bill, also on a bill that is paid: there the shop can remove it. */
export default function CustomerNameModal({
  bill,
  isOpen,
  requestClose,
}: {
  bill: IBill;
  isOpen: boolean;
  requestClose: () => void;
}) {
  return (
    <TemplateModal title="Customer name" open={isOpen} closeModal={requestClose}>
      <p className="mb-4 mt-1 text-gray-700">
        <ID id={bill.id} />
        <BillHint bill={bill} className="block" />
      </p>
      <CustomerNameForm
        bill={bill}
        onSaved={requestClose}
        onCancel={requestClose}
      />
    </TemplateModal>
  );
}
