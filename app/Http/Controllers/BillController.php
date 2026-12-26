<?php

namespace App\Http\Controllers;

use App\Models\Bill;
use App\Models\BillPayment;
use App\Models\Business;
use App\Models\Product;
use App\Support\Money;
use App\Support\SaleValues;
use Inertia\Inertia;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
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
        $business = $request->user()->business;
        // The oldest debt first: the shop asks for this money first.
        $bills = $business->bills()->orderBy('created_at', $request->boolean('unpaid') ? 'asc' : 'desc')->with([
            'createdBy' => function ($query) {
                $query->withTrashed();
            },
            'bill_details.product',
            'payments',
        ])
            ->filter($request->only('search', 'product', 'unpaid'))
            ->paginate(15)->appends($request->all());
        // The only bill of the last page was paid or deleted: show the page before it.
        if ($bills->currentPage() > $bills->lastPage()) {
            $request->session()->reflash(); // the message of the payment
            return redirect($bills->url($bills->lastPage()));
        }

        return Inertia::render('Authenticated/Bills/index', [
            'bills' => $bills,
            'filter' => $request->only('search', 'unpaid'),
            'unpaid' => $business->unpaidBills(),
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
            'payments',
            'business',
            'createdBy' => function ($query) {
                $query->withTrashed();
            }
        ]);

        // A receipt (QR code link) is not a page for search engines.
        return Inertia::render('Authenticated/Bill/index', [
            'bill' => $this->receipt($bill),
            // The buttons of the shop.
            'can' => [
                'receivePayment' => Gate::allows('receivePayment', $bill),
                'removePayment' => Gate::allows('update', $bill),
            ],
        ])->withViewData(['meta' => ['robots' => 'noindex']]);
    }

    /**
     * What the receipt page shows, and nothing more: each person with the link can read
     * the page data. So no account, no contact data of the business, and not the stock or
     * the current price of a product.
     */
    private function receipt(Bill $bill): array
    {
        $business = $bill->business;
        return [
            ...$bill->only('id', 'created_at', 'cashReceived'),
            // The values of the sale. A bill that is not filled yet (see SaleValues) uses the current values.
            'taxPercent' => $bill->taxPercent ?? $business->taxPercent,
            'currency' => $bill->currency ?? $business->currency,
            'total' => $bill->saleTotal(),
            'cashier' => $bill->createdBy?->name,
            'business' => $business->only('name', 'logo', 'address', 'taxIdentificationNumber'),
            'bill_details' => $bill->bill_details->map(fn ($line) => [
                ...$line->only('id', 'quantity'),
                'price' => $line->productName === null ? $line->product->price : $line->price,
                'productName' => $line->productName ?? $line->product->name,
                'img' => $line->product->img,
            ]),
            'payments' => $bill->payments->map->only('id', 'amount', 'method', 'created_at'),
        ];
    }

    /**Bill edit will be displayed in Checkout Page */
    protected function edit(Request $request, Bill $bill)
    {
        Gate::authorize('edit', $bill);
        $bill = $bill->load('bill_details.product', 'payments');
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
            'savedBefore' => $request->query('again') ? $this->savedBefore($request) : null,
        ]);
    }

    /**
     * The bill that a cart already had when the cashier submitted it again (see
     * answerForSavedBill()). The page shows it, because no new bill was made.
     */
    private function savedBefore(Request $request): ?array
    {
        $id = $request->query('saved');
        $bill = is_string($id) ? $request->user()->business->bills()->with('bill_details')->find($id) : null;
        return $bill ? [
            'id' => $bill->id,
            'total' => $bill->saleTotal(),
            'currency' => $bill->currency,
            'cashReceived' => $bill->cashReceived,
            'owed' => $bill->owedCents() / 100,
            'created_at' => $bill->created_at,
            'samePayment' => $request->query('again') !== 'payment',
        ] : null;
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
     * bill. Only a product that the update adds takes its current values. The payments
     * after the sale move to the new bill. When the total goes up, `rest` tells how the
     * customer pays what is open: money received now is a payment of today, and not of
     * the day of the sale.
     *
     * The page makes the ID of the new bill (`newId`) and sends the same ID when the
     * cashier submits the same cart again, for example after a lost answer. Then the
     * bill is not saved two times.
     */
    public function store(StoreBillRequest $request)
    {
        $validated = $request->validated();
        $user = $request->user();
        $business = $user->business;

        // Before the checks: they are for a new bill, and this one can be saved already.
        $newId = $validated['newId'] ?? null;
        $savedBill = $newId === null ? null : Bill::with('bill_details')->find($newId);
        if ($savedBill && $savedBill->business_id === $user->business_id)
            return $this->answerForSavedBill($savedBill, $validated);
        if ($savedBill)
            $newId = null; // an ID of another business: the server makes a new one

        $oldBill = null;
        if ($validated['id'] ?? null) {
            $oldBill = Bill::with('bill_details')->find($validated['id']);
            if (!$oldBill)
                return $this->answerForReplacedBill($request, $newId);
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

        $taxPercent = $oldBill?->taxPercent ?? $business->taxPercent;
        $total = SaleValues::total($billDetails, $taxPercent);
        $this->checkTotal($validated['total'] ?? null, $total);

        $stockIds = $productIds->merge($oldLines->keys())->unique();
        $saveBill = function () use ($validated, $user, $business, $oldBill, $billDetails, $taxPercent, $total, $stockIds, $newId) {
            $this->lockProducts($stockIds);
            // Another request replaced or deleted the bill, or received a payment, after this one read it.
            if ($oldBill && !($this->lockBill($oldBill) && $this->hasPayments($oldBill, $validated)))
                return null;

            $rest = $oldBill ? $validated['rest'] ?? null : null;
            $cash = $validated['cashReceived'] ?? null;
            // Paid digitally means paid in full. When the rest of such a bill has another date or
            // method, the digital payment at the sale gets its own row.
            $digitalAtSale = $rest !== null && $cash === null && $oldBill->cashReceived === null && $oldBill->saleTotal() < $total
                ? $oldBill->saleTotal() : null;

            $bill = new Bill([
                'cashReceived' => $digitalAtSale === null ? $cash : 0,
                'taxPercent' => $taxPercent,
                'currency' => $oldBill?->currency ?? $business->currency,
                'total' => $total,
            ]);
            if ($newId !== null)
                $bill->id = $newId;
            $bill->business_id = $user->business_id;
            $bill->createdBy_id = $user->id;
            if ($oldBill)
                $bill->created_at = $oldBill->created_at; // the date of the sale
            $bill->save();
            $bill->bill_details()->createMany($billDetails);

            if ($oldBill) {
                BillPayment::where('bill_id', $oldBill->id)->update(['bill_id' => $bill->id]);
                if ($digitalAtSale !== null)
                    $bill->receive($digitalAtSale, 'digital', $bill->created_at);
                $bill->giveBackOverpayment();
                if (in_array($rest, BillPayment::METHODS) && $bill->owedCents() > 0)
                    $bill->receive($bill->owedCents() / 100, $rest);
                // Deleting the old bill gives its quantities back to the stock (BillObserver).
                $oldBill->delete();
            }
            return $bill;
        };
        try {
            $createdBill = DB::transaction($saveBill);
        } catch (UniqueConstraintViolationException $e) {
            // A request with the same ID at the same moment was first: read its bill.
            if ($newId === null)
                throw $e;
            return $this->store($request);
        }
        if (!$createdBill)
            return $this->answerForReplacedBill($request, $newId);

        return $this->answerWithBill($createdBill, $oldBill !== null);
    }

    /**
     * The owner can change a price while the cart of a cashier is open. The customer then
     * paid the old total, and the bill would show a debt that nobody agreed to.
     */
    private function checkTotal(int|float|string|null $shown, float $total): void
    {
        if ($shown !== null && Money::cents($shown) !== Money::cents($total))
            throw ValidationException::withMessages([
                'serverError' => __('A price changed while this cart was open. The total is :total now. Check it, then submit the cart again.', ['total' => Money::format(Money::cents($total))]),
                // The page reads the prices again.
                'total' => 'changed',
            ]);
    }

    /**
     * An edited bill keeps its later payments, so the page must know all of them: the
     * cashier read there what the customer still owes. Such a bill also has a cash amount,
     * because a bill that was paid digitally was paid in full.
     */
    private function hasPayments(Bill $bill, array $validated): bool
    {
        $ids = BillPayment::where('bill_id', $bill->id)->pluck('id')->sort()->values()->all();
        if ($ids !== collect($validated['payments'] ?? [])->pluck('id')->sort()->values()->all())
            return false;
        if ($ids !== [] && ($validated['cashReceived'] ?? null) === null)
            throw ValidationException::withMessages(['cashReceived' => __('This bill has later payments. Enter the cash that you received at the sale.')]);
        return true;
    }

    private function answerWithBill(Bill $bill, bool $isUpdate): RedirectResponse
    {
        // The page keeps the cart when it gets no ID, so the ID must always arrive.
        return to_route('bill.create', ['saved' => $bill->id])->with([
            'success' => $isUpdate ? __('Successfully updated') : __('Successfully created'),
            'createdUpdatedBillId' => $bill->id,
        ]);
    }

    /**
     * An earlier request saved the bill of this cart. Nothing is saved now, and the
     * page must tell it: the cashier can have changed the cart after that request, or
     * the cart can be the one of the next customer, with the same items.
     */
    private function answerForSavedBill(Bill $bill, array $validated): RedirectResponse
    {
        $isUpdate = isset($validated['id']);
        $quantities = fn ($lines) => collect($lines)->groupBy('product_id')
            ->map(fn ($sameProduct) => (int) $sameProduct->sum('quantity'))->sortKeys()->all();
        $sameItems = $quantities($bill->bill_details) === $quantities($validated['bill_details']);
        $samePayment = $this->hasSamePayment($bill, $validated);
        // The changes of an edited bill are in the saved bill.
        if ($isUpdate && $sameItems && $samePayment)
            return $this->answerWithBill($bill, true);
        // In the URL, not in the session: a request of a second tab can use up the flash data.
        if (!$isUpdate && $sameItems)
            return to_route('bill.create', ['saved' => $bill->id, 'again' => $samePayment ? 'same' : 'payment']);

        $number = ['number' => '#' . substr($bill->id, -8)];
        $answer = ValidationException::withMessages([
            'serverError' => $isUpdate
                ? __('This bill was saved as :number, without your last changes. To change it, open :number on the Bills page.', $number)
                : __('This cart was saved before your last changes, as bill :number. To correct that bill, open it on the Bills page. To save the cart as one more bill, submit it again.', $number),
            // The page makes a new ID for the next Submit.
            'newId' => 'used',
        ]);
        // The edit page of the old bill does not exist any more.
        throw $isUpdate ? $answer->redirectTo(route('bill.index')) : $answer;
    }

    /** The saved bill has the payment that the page sends again. */
    private function hasSamePayment(Bill $bill, array $validated): bool
    {
        $rest = isset($validated['id']) ? $validated['rest'] ?? null : null;
        // With a rest, the digital payment at the sale has its own row (see store()).
        $sent = $validated['cashReceived'] ?? ($rest === null ? null : 0);
        $cents = fn ($amount) => $amount === null ? null : Money::cents($amount);
        if ($cents($bill->cashReceived) !== $cents($sent))
            return false;

        return match ($rest) {
            null => true,
            'later' => $bill->owedCents() > 0,
            default => $bill->owedCents() === 0 && $bill->payments->last()?->method === $rest,
        };
    }

    /** The bill to edit does not exist any more: an update replaces a bill, or it was deleted. */
    private function answerForReplacedBill(StoreBillRequest $request, ?string $newId): RedirectResponse
    {
        // The first request of a double Submit can be the one that replaced it.
        if ($newId !== null && Bill::whereKey($newId)->exists())
            return $this->store($request);
        // The edit page of this bill does not exist any more, so not back to it.
        throw ValidationException::withMessages(['serverError' => __('This bill was changed or deleted in another window. Open it again on the Bills page.')])
            ->redirectTo(route('bill.index'));
    }

    /**
     * Each change of the stock by a bill locks the products first, in one sequence,
     * and then the bill. So two requests at the same time wait for each other, and
     * no request ends in a deadlock.
     */
    private function lockProducts(iterable $productIds): void
    {
        Product::whereIn('id', $productIds)->orderBy('id')->lockForUpdate()->get(['id']);
    }

    /** False when the bill does not exist any more. */
    private function lockBill(Bill $bill): bool
    {
        return Bill::whereKey($bill->id)->lockForUpdate()->first(['id']) !== null;
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Bill $bill)
    {
        Gate::authorize('delete', $bill);

        $productIds = $bill->bill_details()->pluck('product_id');
        $deleted = DB::transaction(function () use ($bill, $productIds) {
            $this->lockProducts($productIds);
            // Only one request gives the quantities back to the stock (BillObserver).
            return $this->lockBill($bill) && $bill->delete();
        });
        // Another request deleted or replaced the bill: the list shows the result.
        return $deleted ? redirect()->back()->with('success', __('Successfully deleted')) : redirect()->back();
    }
}
