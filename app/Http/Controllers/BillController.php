<?php

namespace App\Http\Controllers;

use App\Models\Bill;
use App\Models\Business;
use App\Models\Product;
use Inertia\Inertia;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Session;
use App\Http\Requests\Bill\StoreBillRequest;
use Illuminate\Validation\ValidationException;

class BillController extends Controller
{
    /**
     * Display a listing of the resource (Bills page).
     */
    public function index(Request $request)
    {
        $bills = $request->user()->business->bills()->latest()->with([
            'createdBy' => function ($query) {
                $query->withTrashed();
            },
            'bill_details.product'
        ])
            ->filter($request->only('search', 'product'))
            ->paginate(15)->appends($request->all());

        return Inertia::render('Authenticated/Bills/index', [
            'bills' => $bills,
            'filter' => $request->only('search'),
        ]);
    }

    /**Bill show can be accessed by anyone for QR link on the bill paper (Bill/Invoice page) */
    protected function show(Bill $bill)
    {
        // The bills of a deleted business are not shown (also not by the receipt link).
        if (!Business::whereKey($bill->business_id)->exists())
            abort(404);
        Gate::authorize('show', $bill);
        $bill = $bill->load([
            'bill_details.product',
            'business',
            'createdBy' => function ($query) {
                $query->withTrashed();
            }
        ]);

        // A receipt (QR code link) is not a page for search engines.
        return Inertia::render('Authenticated/Bill/index', [
            'bill' => $bill,
        ])->withViewData(['meta' => ['robots' => 'noindex']]);
    }

    /**Bill edit will be displayed in Checkout Page */
    protected function edit(Request $request, Bill $bill)
    {
        Gate::authorize('edit', $bill);
        $bill = $bill->load('bill_details.product');
        // The cart shows the values of the original sale (store() keeps them).
        // Only the copy for this page changes; the products are not saved.
        // A row that is not filled yet (productName NULL, see SaleValues) keeps the product values.
        foreach ($bill->bill_details as $detail) {
            $this->addSoldStock($detail->product, $bill);
            if ($detail->productName === null)
                continue;
            $detail->product->price = $detail->price;
            $detail->product->name = $detail->productName;
        }
        return $this->checkoutPage($request, $bill);
    }

    //AKA Checkout
    protected function create(Request $request)
    {
        return $this->checkoutPage($request);
    }

    private function checkoutPage(Request $request, ?Bill $bill = null)
    {

        $products = $request->user()->business->products()->latest()
            ->filter($request->only('search', 'barcode'))
            ->paginate(30)->appends($request->all());
        if ($bill)
            foreach ($products as $product)
                $this->addSoldStock($product, $bill);
        // The URL (see store()) and not only the session: a request of a second tab can
        // use up the flash data before this page reads it.
        $createdUpdatedBillId = $request->query('saved') ?? Session::get('createdUpdatedBillId');
        return Inertia::render('Authenticated/Checkout/index', [
            'products' => $products,
            'filter' => $request->only('search', 'barcode'),
            'bill' => $bill,
            'createdUpdatedBillId' => $createdUpdatedBillId,
        ]);
    }

    /**
     * The stock that an edited bill can use: the stock now plus the quantity that
     * the bill already took (store() gives it back). Without it, the page refused
     * to put back an item that the cashier removed. A stock below 0 (more items sold
     * than counted) counts as 0, so the bill can always keep its own quantity.
     * Only the copy for the page changes.
     */
    private function addSoldStock(Product $product, Bill $bill): void
    {
        $sold = $bill->bill_details->where('product_id', $product->id)->sum('quantity');
        if ($product->stock !== null && $sold > 0)
            $product->stock = max($product->stock, 0) + $sold;
    }

    /**
     * Store or Update.
     *
     * Update is "store a new bill, then delete the old one" (the bill gets a new
     * ID), because the bill details of a bill can change. A bill stores the values
     * of the sale: the tax rate and currency of the business, and the unit price
     * and name of each product. They do not change later when the business or a
     * product changes. An update keeps the tax rate, the currency, the date of the
     * sale, and the unit price and name of each product that was already in the
     * bill. Only a product that the update adds takes its current values.
     */
    public function store(StoreBillRequest $request)
    {
        $validated = $request->validated();
        $user = $request->user();
        $business = $user->business;

        $oldBill = null;
        if ($request->input('id')) {
            $oldBill = Bill::with('bill_details')->findOrFail($request->input('id'));
            Gate::authorize('update', $oldBill);
        } else Gate::authorize('store', Bill::class);

        // Only the products of this business can be sold.
        $productIds = collect($validated['bill_details'])->pluck('product_id')->unique();
        $products = $business->products()->whereIn('id', $productIds)->get()->keyBy('id');
        if ($products->count() !== $productIds->count())
            throw ValidationException::withMessages(['serverError' => __('A product in this bill does not exist. Remove it from the bill and try again.')]);

        $oldLines = $oldBill ? $oldBill->bill_details->keyBy('product_id') : collect();
        $billDetails = [];
        foreach ($validated['bill_details'] as $line) {
            $product = $products[$line['product_id']];
            $oldLine = $oldLines->get($product->id);
            // An old line without stored values (productName NULL, see SaleValues) takes the product values.
            $keep = $oldLine !== null && $oldLine->productName !== null;
            $billDetails[] = [
                'product_id' => $product->id,
                'quantity' => $line['quantity'],
                'price' => $keep ? $oldLine->price : $product->price,
                'productName' => $keep ? $oldLine->productName : $product->name,
            ];
        }

        $stockIds = $productIds->merge($oldLines->keys())->unique();
        $createdBill = DB::transaction(function () use ($validated, $user, $business, $oldBill, $billDetails, $stockIds) {
            // Lock the products first and in one sequence: two sales of the same product at
            // the same time wait for each other. Without it, one of them ended in a deadlock.
            Product::whereIn('id', $stockIds)->orderBy('id')->lockForUpdate()->get(['id']);

            $bill = new Bill([
                'cashReceived' => $validated['cashReceived'] ?? null,
                'taxPercent' => $oldBill?->taxPercent ?? $business->taxPercent,
                'currency' => $oldBill?->currency ?? $business->currency,
            ]);
            $bill->business_id = $user->business_id;
            $bill->createdBy_id = $user->id;
            if ($oldBill)
                $bill->created_at = $oldBill->created_at; // the date of the sale
            $bill->save();
            $bill->bill_details()->createMany($billDetails);

            // Deleting the old bill gives its quantities back to the stock (BillObserver).
            $oldBill?->delete();
            return $bill;
        });

        // The page keeps the cart when it gets no ID, so the ID must always arrive.
        return to_route('bill.create', ['saved' => $createdBill->id])->with([
            'success' => $oldBill ? __('Successfully updated') : __('Successfully created'),
            'createdUpdatedBillId' => $createdBill->id,
        ]);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Bill $bill)
    {
        Gate::authorize('delete', $bill);

        $bill->delete();
        return redirect()->back()->with('success', __('Successfully deleted'));
    }
}
