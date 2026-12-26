import { IBill, ICreateBill, IProduct } from "@/types";
import axios from "axios";
import { UseBetterForm } from "./useBetterForm";

/**
 * Read the products of the cart again: a product of the edited bill keeps the
 * values of its sale, any other product gets its current price from the server,
 * and a product that no longer exists leaves the cart. The quantities stay. So the
 * totals and the change due match what the server stores.
 *
 * @param bill the edited bill
 */
export default async function refreshCart(
  form: UseBetterForm<ICreateBill | IBill>,
  bill: IBill | null | undefined,
  isCancelled: () => boolean = () => false,
): Promise<void> {
  if (form.data.bill_details.length === 0) return;
  const fresh = new Map(
    await Promise.all(
      form.data.bill_details.map(
        async (line): Promise<[string, IProduct | null]> => {
          const ofSale = bill?.bill_details.find(
            (t) => t.product_id === line.product_id,
          );
          if (ofSale) return [line.product_id, ofSale.product];
          try {
            const response = await axios.get<IProduct>(
              route("product.show", line.product_id),
            );
            return [line.product_id, response.data];
          } catch {
            return [line.product_id, null];
          }
        },
      ),
    ),
  );
  if (isCancelled()) return;
  //Merge into the current cart: lines added meanwhile stay as they are.
  form.setAllData((b) => ({
    ...b,
    bill_details: b.bill_details.flatMap((line) => {
      if (!fresh.has(line.product_id)) return [line];
      const product = fresh.get(line.product_id);
      return product ? [{ ...line, product }] : [];
    }),
  }));
}
