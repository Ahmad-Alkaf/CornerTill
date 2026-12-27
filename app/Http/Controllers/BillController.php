<?php

namespace App\Http\Controllers;

use App\Models\Bill;
use App\Models\BillPayment;
use App\Models\Business;
use App\Models\Product;
use App\Support\CustomerName;
use App\Support\Money;
use App\Support\SaleValues;
use Inertia\Inertia;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Str;
use App\Http\Requests\Bill\StoreBillRequest;
use App\Http\Requests\Bill\UpdateBillRequest;
use Illuminate\Validation\ValidationException;

class BillController extends Controller
{
    /**
     * Display a listing of the resource (Bills page).
     */
    public function index(Request $request)
    {
        $business = $request->user()->business;
        $filter = $this->listFilter($request);
        // A tap on a name (exact) always shows this customer. A typed text that is a part of a name
        // finds the bills of these customers, any other text (and each text with "#") a bill number.
        $isName = $filter['exact'] || ($filter['search'] !== '' && !str_starts_with($filter['search'], '#')
            && $business->bills()->ofCustomer($filter['search'])->exists());
        // The oldest debt first: the shop asks for this money first.
        $bills = $business->bills()->withCustomerName()->orderBy('created_at', $filter['unpaid'] ? 'asc' : 'desc')->with([
            'createdBy' => function ($query) {
                $query->withTrashed();
            },
            'bill_details.product',
            'payments',
        ])
            ->when($isName, fn ($query) => $query->ofCustomer($filter['search'], $filter['exact']))
            ->filter(['search' => $isName ? null : $filter['search'], 'unpaid' => $filter['unpaid']])
            ->paginate(15)->appends($request->all());
        // The only bill of the last page was paid or deleted: show the page before it.
        if ($bills->currentPage() > $bills->lastPage()) {
            $request->session()->reflash(); // the message of the payment
            return redirect($bills->url($bills->lastPage()));
        }

        $customers = $business->customersOf($bills->getCollection());
        foreach ($bills as $bill)
            $bill->setAttribute('customer', $customers[$bill->customerKey ?? ''] ?? null)->makeVisible('customerName');
        return Inertia::render('Authenticated/Bills/index', [
            'bills' => $bills,
            'filter' => $filter,
            'unpaid' => $business->unpaidBills(),
            // The customers of the search who owe money. Null: the search is not a name.
            'customers' => $isName ? $business->debtors($filter['search'], $filter['exact']) : null,
        ]);
    }

    /**
     * The search of the Bills page. The text can be the name of a customer, and server logs,
     * the browser history, and other pages (Referer) keep an address. So the text comes in a
     * POST, and the address of the list has it encrypted. Only an account of the same business
     * gets the text back from the address.
     */
    public function search(Request $request): RedirectResponse
    {
        $search = $request->validate(['search' => 'nullable|string'])['search'] ?? null;
        return $this->toList($request, $search, $request->boolean('exact'));
    }

    private function toList(Request $request, ?string $search, bool $exact): RedirectResponse
    {
        return to_route('bill.index', array_filter([
            'unpaid' => $request->boolean('unpaid') ? 1 : null,
            'q' => $search === null ? null : self::encrypted($search, $exact, $request->user()->business_id),
        ]));
    }

    /** The search text for an address. listFilter() reads it. */
    private static function encrypted(string $search, bool $exact, string $businessId): string
    {
        return Crypt::encryptString(json_encode([
            'search' => Str::substr($search, 0, 2 * CustomerName::MAX),
            'exact' => $exact,
            'business' => $businessId,
        ]));
    }

    /** @return array{search: string, exact: bool, unpaid: ?string} */
    private function listFilter(Request $request): array
    {
        // A page of an older version sends a bill number.
        ['q' => $q, 'search' => $search] = array_filter($request->query(), 'is_string') + ['q' => '', 'search' => ''];
        try {
            $text = json_decode(Crypt::decryptString($q), true);
        } catch (DecryptException) {
            // No text, or an address that somebody changed.
            $text = [];
        }
        if (($text['business'] ?? null) !== $request->user()->business_id)
            $text = ['search' => trim($search), 'exact' => false];
        return ['search' => $text['search'], 'exact' => $text['exact'], 'unpaid' => $request->query('unpaid')];
    }

    /** The customers who owe money, for the field "Customer name": the page offers them while a person types. */
    public function customers(Request $request): JsonResponse
    {
        return response()->json($request->user()->business->debtors(without: $request->query('without')));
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

        $canReceive = Gate::allows('receivePayment', $bill);
        // A receipt (QR code link) is not a page for search engines.
        return Inertia::render('Authenticated/Bill/index', [
            'bill' => $this->receipt($bill),
            // The buttons of the shop.
            'can' => [
                'receivePayment' => $canReceive,
                'removePayment' => Gate::allows('update', $bill),
            ],
            'debt' => $canReceive ? $this->debtOfCustomer($bill) : null,
        ])->withViewData(['meta' => ['robots' => 'noindex']]);
    }

    /**
     * For the staff on the receipt page: what the customer owes when there are more unpaid bills
     * than this one. Not the name, because the shop shows this page to the customer. The address
     * of the list has the name encrypted.
     */
    private function debtOfCustomer(Bill $bill): ?array
    {
        $name = $bill->readCustomerName();
        $debt = $name === null ? null : ($bill->business->debtors($name, exact: true)[0] ?? null);
        if (!$debt || $debt['count'] < 2)
            return null;
        return [
            'amounts' => $debt['amounts'],
            'url' => route('bill.index', ['unpaid' => 1, 'q' => self::encrypted($name, true, $bill->business_id)]),
        ];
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
            ...$bill->only('id', 'created_at', 'cashReceived', 'paidAtSale'),
            // The number stays the same after an edit, so an older paper can be different.
            'changed_at' => $bill->editId === null ? null : $bill->updated_at,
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
        $bill->setAttribute('customerName', $bill->readCustomerName())->makeVisible('customerName');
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
            'customerName' => $bill->readCustomerName(),
            'created_at' => $bill->created_at,
            'samePayment' => $request->query('again') !== 'payment',
            'sameName' => $request->query('again') !== 'name',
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
     * Save a new bill, or the edit of a bill (`id`).
     *
     * A bill stores the values of the sale: the tax rate and currency of the business, and
     * the unit price and name of each product. They do not change later when the business or
     * a product changes.
     *
     * The page makes the ID of the new bill (`newId`) and sends the same ID when the
     * cashier submits the same cart again, for example after a lost answer. Then the
     * bill is not saved two times.
     */
    public function store(StoreBillRequest $request)
    {
        $validated = $request->validated();
        if ($validated['id'] ?? null)
            return $this->storeEdit($request, $validated);
        $user = $request->user();
        $business = $user->business;

        // Before the checks: they are for a new bill, and this one can be saved already.
        $newId = $validated['newId'] ?? null;
        $savedBill = $newId === null ? null : Bill::with('bill_details')->find($newId);
        if ($savedBill && $savedBill->business_id === $user->business_id)
            return $this->answerForSavedBill($savedBill, $validated);
        if ($savedBill)
            $newId = null; // an ID of another business: the server makes a new one
        Gate::authorize('store', Bill::class);

        $lines = $this->saleLines($business, $validated['bill_details']);
        $total = SaleValues::total($lines, $business->taxPercent);
        $this->checkTotal($validated['total'] ?? null, $total);

        $saveBill = function () use ($validated, $user, $business, $lines, $total, $newId) {
            $this->lockProducts(array_column($lines, 'product_id'));
            $bill = new Bill([
                'cashReceived' => $validated['cashReceived'] ?? null,
                'taxPercent' => $business->taxPercent,
                'currency' => $business->currency,
                'total' => $total,
            ]);
            if ($newId !== null)
                $bill->id = $newId;
            $bill->business_id = $user->business_id;
            $bill->createdBy_id = $user->id;
            $bill->save();
            $bill->bill_details()->createMany($lines);
            if ($validated['customerName'] ?? null)
                $bill->nameCustomer($validated['customerName']);
            return $bill;
        };
        try {
            $bill = DB::transaction($saveBill);
        } catch (UniqueConstraintViolationException $e) {
            // A request with the same ID at the same moment was first: read its bill.
            if ($newId === null)
                throw $e;
            return $this->store($request);
        }

        return $this->answerWithBill($bill, __('Successfully created'));
    }

    /**
     * An edited bill keeps its ID, so its number and the link on the receipt stay valid. It
     * also keeps its account, its tax rate, its currency, the date of the sale, and the unit
     * price and name of each product that it had. A product that the edit adds takes its
     * current values.
     *
     * The money of the sale and the later payments do not change. When the new total is
     * different from this money, the customer pays the difference now or later, or the shop
     * gives it back now (`rest`). Money that moves now is a payment of today. `salePayment` is
     * for a payment at the sale that was entered wrong: it corrects the bill, and no money moves.
     *
     * For an edit, `newId` is the ID of the edit, and `lastEditId` the edit that the page shows.
     */
    private function storeEdit(StoreBillRequest $request, array $validated): RedirectResponse
    {
        $bill = Bill::with('bill_details')->find($validated['id']);
        if ($bill)
            Gate::authorize('update', $bill);
        $editId = $validated['newId'] ?? strtolower((string) Str::ulid());
        if ($bill?->editId === $editId)
            return $this->answerForSavedEdit($bill, $validated);
        if (!$bill || !$this->isBillOfThePage($bill, $validated))
            throw $this->billChanged();

        $taxPercent = $bill->taxPercent ?? $bill->business->taxPercent;
        $lines = $this->saleLines($bill->business, $validated['bill_details'], $bill);
        $total = SaleValues::total($lines, $taxPercent);
        $this->checkTotal($validated['total'] ?? null, $total);

        $productIds = $bill->bill_details->pluck('product_id')->merge(array_column($lines, 'product_id'))->unique();
        $isSaved = DB::transaction(function () use ($bill, $validated, $editId, $taxPercent, $lines, $total, $productIds) {
            $this->lockProducts($productIds);
            // Another request changed or deleted the bill, or received a payment, after this one read it.
            $bill = $this->lockBill($bill);
            if (!$bill || !$this->isBillOfThePage($bill, $validated))
                return false;

            // First the money of the sale: it comes from the total before the edit.
            $bill->paidAtSale = $bill->paidAtSaleCents() / 100;
            if ($correct = $validated['salePayment'] ?? null)
                $this->correctSalePayment($bill, $correct['amount'], $correct['method']);
            $bill->fill([
                'taxPercent' => $taxPercent,
                'currency' => $bill->currency ?? $bill->business->currency,
                'total' => $total,
                'editId' => $editId,
            ])->save();
            $bill->returnToStock();
            $bill->bill_details()->delete();
            $bill->bill_details()->createMany($lines);
            $this->settle($bill, $validated['rest'] ?? null);
            // The page sends the name only when the cashier changed it.
            if (array_key_exists('customerName', $validated))
                $bill->nameCustomer($validated['customerName']);
            return true;
        });

        $bill = $bill->fresh('bill_details');
        if ($isSaved)
            return $this->answerWithBill($bill, __('Successfully updated'));
        // The first request of a double Submit can be the one that changed it.
        if ($bill?->editId === $editId)
            return $this->answerForSavedEdit($bill, $validated);
        throw $this->billChanged();
    }

    /** The page shows the last edit and all the later payments of the bill. */
    private function isBillOfThePage(Bill $bill, array $validated): bool
    {
        // A page of an older version does not send `lastEditId`.
        return array_key_exists('lastEditId', $validated) && $validated['lastEditId'] === $bill->editId
            && $bill->payments->pluck('id')->sort()->values()->all() === collect($validated['payments'] ?? [])->pluck('id')->sort()->values()->all();
    }

    /** The cashier entered a wrong payment at the sale. $amount: without the change. */
    private function correctSalePayment(Bill $bill, float $amount, string $method): void
    {
        $isDigital = $method === 'digital';
        // The same payment: the bill keeps the cash that the customer handed over, with the change.
        if (Money::cents($amount) === $bill->paidAtSaleCents() && $isDigital === ($bill->cashReceived === null))
            return;
        $bill->paidAtSale = $amount;
        $bill->cashReceived = $isDigital ? null : $amount;
    }

    /** After an edit: the customer pays the difference, or the shop gives it back. */
    private function settle(Bill $bill, ?string $rest): void
    {
        $balance = $bill->balanceCents();
        if ($balance === 0 || ($balance > 0 && $rest === 'later'))
            return;
        // The page always asks for it: a debt is a decision, not a typing error.
        if (!in_array($rest, BillPayment::METHODS, true))
            throw ValidationException::withMessages(['serverError' => __('The total changed. Select how the difference is paid.')]);
        $bill->payments()->create(['amount' => $balance / 100, 'method' => $rest]);
    }

    /**
     * The lines of the cart, with the values of the sale.
     *
     * @param ?Bill $bill the bill before the edit
     */
    private function saleLines(Business $business, array $cart, ?Bill $bill = null): array
    {
        // Only the products of this business can be sold.
        $productIds = collect($cart)->pluck('product_id')->unique();
        $products = $business->products()->whereIn('id', $productIds)->get()->keyBy('id');
        if ($products->count() !== $productIds->count())
            throw ValidationException::withMessages(['serverError' => __('A product in this bill does not exist. Remove it from the bill and try again.')]);

        $oldLines = $bill?->bill_details->keyBy('product_id');
        return array_map(function ($line) use ($products, $oldLines) {
            $product = $products[$line['product_id']];
            $oldLine = $oldLines?->get($product->id);
            // An old line without stored values (productName NULL, see SaleValues) takes the product values.
            $keep = $oldLine !== null && $oldLine->productName !== null;
            return [
                'product_id' => $product->id,
                'quantity' => $line['quantity'],
                'price' => $keep ? $oldLine->price : $product->price,
                'productName' => $keep ? $oldLine->productName : $product->name,
            ];
        }, $cart);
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

    private function answerWithBill(Bill $bill, string $message): RedirectResponse
    {
        // The page keeps the cart when it gets no ID, so the ID must always arrive.
        return to_route('bill.create', ['saved' => $bill->id])->with([
            'success' => $message,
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
        // In the URL, not in the session: a request of a second tab can use up the flash data.
        if ($this->hasSameItems($bill, $validated)) {
            $cents = fn ($amount) => $amount === null ? null : Money::cents($amount);
            $samePayment = $cents($bill->cashReceived) === $cents($validated['cashReceived'] ?? null);
            $again = !$samePayment ? 'payment' : ($this->hasSameName($bill, $validated['customerName'] ?? null) ? 'same' : 'name');
            return to_route('bill.create', ['saved' => $bill->id, 'again' => $again]);
        }

        throw ValidationException::withMessages([
            'serverError' => __('This cart was saved before your last changes, as bill :number. To correct that bill, open it on the Bills page. To save the cart as one more bill, submit it again.', ['number' => self::number($bill)]),
            // The page makes a new ID for the next Submit.
            'newId' => 'used',
        ]);
    }

    /** An earlier request saved this edit. The cashier can have changed the cart or the payment after it. */
    private function answerForSavedEdit(Bill $bill, array $validated): RedirectResponse
    {
        $rest = $validated['rest'] ?? null;
        $sale = $validated['salePayment'] ?? null;
        $samePayment = match ($rest) {
            null => true,
            'later' => $bill->owedCents() > 0,
            default => $bill->owedCents() === 0 && $bill->payments->last()?->method === $rest,
        } && (!$sale || (Money::cents($sale['amount']) === $bill->paidAtSaleCents() && ($sale['method'] === 'digital') === ($bill->cashReceived === null)));
        $sameName = !array_key_exists('customerName', $validated) || $this->hasSameName($bill, $validated['customerName']);
        if ($samePayment && $sameName && $this->hasSameItems($bill, $validated))
            return $this->answerWithBill($bill, __('Successfully updated'));

        throw ValidationException::withMessages(['serverError' => __('This bill was saved as :number, without your last changes. To change it, open :number on the Bills page.', ['number' => self::number($bill)])])
            ->redirectTo(route('bill.index'));
    }

    private function hasSameItems(Bill $bill, array $validated): bool
    {
        $quantities = fn ($lines) => collect($lines)->groupBy('product_id')
            ->map(fn ($sameProduct) => (int) $sameProduct->sum('quantity'))->sortKeys()->all();
        return $quantities($bill->bill_details) === $quantities($validated['bill_details']);
    }

    private function hasSameName(Bill $bill, ?string $name): bool
    {
        return $bill->readCustomerName() === CustomerName::clean($name);
    }

    /** The number of a bill, as the pages show it. */
    private static function number(Bill $bill): string
    {
        return '#' . substr($bill->id, -8);
    }

    /** The page shows a bill that is another one now, so not back to it. */
    private function billChanged(): ValidationException
    {
        return ValidationException::withMessages(['serverError' => __('This bill was changed or deleted in another window. Open it again on the Bills page.')])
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

    /** The bill as it is now. Null when it does not exist any more. */
    private function lockBill(Bill $bill): ?Bill
    {
        return Bill::whereKey($bill->id)->lockForUpdate()->first();
    }

    /**
     * Write, change, or remove the name of the customer (Bill::nameCustomer()). A new name can
     * also go on all other bills with the old name, for a name that the shop wrote wrong. The
     * name goes away from one bill only: without it, the shop does not find the debt.
     */
    public function update(UpdateBillRequest $request, Bill $bill): RedirectResponse
    {
        ['customerName' => $name, 'shownName' => $shown] = $request->validated();
        $isForAll = $request->boolean('allBills') && CustomerName::clean($name) !== null && CustomerName::clean($shown) !== null;
        // Not locked: a search with a lock can also lock the bills of other customers.
        $others = fn () => $bill->business->bills()->ofCustomer($shown, exact: true)->whereKeyNot($bill->id);
        $ids = $isForAll ? $others()->pluck('bills.id') : collect();

        $count = DB::transaction(function () use ($bill, $name, $shown, $others, $ids) {
            // In the sequence of the payments for all bills of a customer.
            $bill = Bill::whereKey([$bill->id, ...$ids])->orderBy('id')->lockForUpdate()->get()->find($bill->id);
            if (!$bill)
                return 0;
            // The same request can arrive two times, after a lost answer.
            if (!$this->hasSameName($bill, $shown) && !$this->hasSameName($bill, $name))
                throw ValidationException::withMessages(['customerName' => __('This name was changed in another window. Check it, then save again.')]);
            if (!$bill->nameCustomer($name))
                throw ValidationException::withMessages(['customerName' => __('This bill is paid already. Nothing was saved.')]);
            // Only the bills that still have the old name.
            return 1 + ($ids->isEmpty() ? 0 : $others()->whereKey($ids)->toBase()->update(Bill::nameColumns($name)));
        }, 3);
        if ($count === 0)
            return BillPaymentController::billIsGone();
        $list = $name !== null && $request->boolean('showCustomer') ? $this->toList($request, $name, true) : redirect()->back();
        return $list->with('success', match (true) {
            $name === null => __('The name is removed.'),
            $count > 1 => __('The name is saved on :count bills.', ['count' => $count]),
            default => __('The name is saved.'),
        });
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
        // Another request deleted the bill: the list shows the result.
        return $deleted ? redirect()->back()->with('success', __('Successfully deleted')) : redirect()->back();
    }
}
