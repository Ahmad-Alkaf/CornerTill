import { router } from "@inertiajs/react";

/**
 * Opens the Bills page with the bills of one customer. A POST, because an address must not
 * have a name (BillController::search()).
 */
export default function showCustomer(name: string, unpaid: boolean): void {
  router.post(
    route("bill.search"),
    { search: name, exact: true, unpaid },
    //The search field of the page starts again with this name.
    { preserveState: false },
  );
}
