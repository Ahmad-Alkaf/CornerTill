<?php

namespace Tests\Feature;

use App\Models\Bill;
use App\Models\BillPayment;
use App\Models\Business;
use App\Models\Product;
use App\Models\User;
use App\Support\CustomerName;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\TestWith;
use RuntimeException;
use Tests\TestCase;

/**
 * An optional name on a bill that is not paid yet: the shop finds a debt by the name of the
 * customer. Only the accounts of the shop can see a name.
 */
class CustomerNameTest extends TestCase
{
    use RefreshDatabase;

    private const NAME = 'Abu Omar, building 4';

    private User $owner;
    private User $cashier;
    private Product $rice; // 32 each

    protected function setUp(): void
    {
        parent::setUp();
        config(['features.payments_enabled' => false]);
        $this->travelTo('2026-06-17 10:00:00');
        $this->owner = $this->shop();
        $this->cashier = $this->user('Cashier', $this->owner->business);
        $this->rice = $this->product($this->owner);
        $this->actingAs($this->owner);
    }

    private function user(string $role, ?Business $business = null): User
    {
        return User::factory()->create([
            'role' => $role, 'email_verified_at' => now(), 'deleted_at' => null,
            'business_id' => $business->id ?? Business::factory(),
        ]);
    }

    private function shop(): User
    {
        $owner = $this->user('Owner');
        $owner->business->update(['taxPercent' => 0, 'currency' => '$']);
        return $owner;
    }

    private function product(User $owner): Product
    {
        return Product::factory()->create([
            'name' => 'Rice', 'price' => 32, 'stock' => 1000, 'img' => null, 'barcode' => null, 'description' => null,
            'business_id' => $owner->business_id, 'createdBy_id' => $owner->id,
        ]);
    }

    /** Another person, in another browser: the session holds the password hash of the first user. */
    private function signInAs(User $user): static
    {
        $this->flushSession();
        return $this->actingAs($user);
    }

    private function submit(?float $cash, ?string $name, array $more = []): TestResponse
    {
        return $this->post(route('bill.store'), $more + [
            'cashReceived' => $cash, 'customerName' => $name,
            'bill_details' => [['product_id' => $this->rice->id, 'quantity' => 10]],
        ]);
    }

    /** A sale of 320 with $cash at the sale. */
    private function sell(?float $cash, ?string $name = null, array $more = []): Bill
    {
        $this->submit($cash, $name, $more)->assertSessionHasNoErrors();
        return Bill::findOrFail(session('createdUpdatedBillId'));
    }

    /** The request of the edit page of the bill, as it is now. */
    private function edit(Bill $bill, int $quantity, array $more = []): TestResponse
    {
        $bill->refresh();
        return $this->post(route('bill.store'), $more + [
            'id' => $bill->id, 'newId' => strtolower((string) Str::ulid()), 'lastEditId' => $bill->editId, 'rest' => 'later',
            'payments' => $bill->payments->map->only('id')->all(), 'total' => $quantity * 32,
            'bill_details' => [['product_id' => $this->rice->id, 'quantity' => $quantity]],
        ]);
    }

    private function pay(Bill $bill, float $amount, float $owed): TestResponse
    {
        return $this->from(route('bill.index'))->post(route('bill.payment.store', $bill), [
            'id' => strtolower((string) Str::ulid()), 'amount' => $amount, 'method' => 'cash', 'owed' => $owed,
        ]);
    }

    private function rename(Bill $bill, ?string $name, ?string $shown, bool $allBills = false): TestResponse
    {
        return $this->from(route('bill.index'))->patch(route('bill.update', $bill), ['customerName' => $name, 'shownName' => $shown, 'allBills' => $allBills]);
    }

    private const NO_BILLS = 'Nothing was saved. This customer has no unpaid bills now: the bills were paid, or they have another name.';

    private function props(TestResponse $response): array
    {
        return json_decode(json_encode($response->assertOk()->viewData('page')['props']), true);
    }

    /** The page data of the Bills page after a search. */
    private function find(string $search, bool $unpaid = true, bool $exact = false): array
    {
        $response = $this->post(route('bill.search'), ['search' => $search, 'unpaid' => $unpaid, 'exact' => $exact]);
        $this->assertStringNotContainsString(rawurlencode($search ?: 'none'), $response->headers->get('Location'));
        return $this->props($this->get($response->headers->get('Location')));
    }

    /** The names of the bills that a search finds. */
    private function namesOf(string $search, bool $unpaid = true, bool $exact = false): array
    {
        return array_column($this->find($search, $unpaid, $exact)['bills']['data'], 'customerName');
    }

    public function test_the_key_of_a_name_is_the_same_as_in_the_browser(): void
    {
        foreach (json_decode(file_get_contents(base_path('tests/customer-names.json')), true)['keys'] as [$name, $key])
            $this->assertSame($key, CustomerName::key($name), json_encode($name));
        $this->assertSame(CustomerName::MAX, mb_strlen(CustomerName::key(str_repeat('ﷺ', 100))));
    }

    #[TestWith(['  Abu   Omar  ', 'Abu Omar'])]
    #[TestWith(["Abu\nOmar\t4", 'Abu Omar 4'])]
    #[TestWith(["\u{202E}Omar\u{202C} \u{200F}4", 'Omar 4'])]
    #[TestWith(['<b>Omar</b> & "Sons"', '<b>Omar</b> & "Sons"'])]
    #[TestWith(["\u{1F468}\u{200D}\u{1F469}\u{200D}\u{1F467} Sara", "\u{1F468}\u{200D}\u{1F469}\u{200D}\u{1F467} Sara"])]
    #[TestWith([" \u{200B}\u{200F} ", null])]
    #[TestWith(['', null])]
    #[TestWith(["Omar\xC3", 'Omar?'])]
    public function test_the_stored_name(string $name, ?string $stored): void
    {
        $this->assertSame($stored, CustomerName::clean($name));
    }

    public function test_a_sale_on_credit_can_have_a_name(): void
    {
        $named = $this->sell(0, '  Abu Omar,  building 4 ');
        $part = $this->sell(100, str_repeat('ع', 100));
        $this->assertSame([self::NAME, str_repeat('ع', 100)], [$named->readCustomerName(), $part->readCustomerName()]);
        // A sale without a name works as before, and so does a page of an older version.
        $this->assertNull($this->sell(0)->readCustomerName());
        $this->post(route('bill.store'), ['cashReceived' => 0, 'bill_details' => [['product_id' => $this->rice->id, 'quantity' => 1]]])
            ->assertSessionHasNoErrors();

        // A bill that is paid gets no name.
        foreach ([320, 500, null] as $cash)
            $this->assertNull($this->sell($cash, self::NAME)->readCustomerName());
        $this->submit(0, str_repeat('a', 101))->assertSessionHasErrors('customerName');
    }

    /** The answer of the first Submit was lost. */
    public function test_a_cart_submitted_again_shows_the_name_of_the_saved_bill(): void
    {
        $id = '01jxs0000000000000000000aa';
        $this->sell(0, self::NAME, ['newId' => $id]);

        foreach ([[self::NAME, 'same', true], ['Sara', 'name', false], [null, 'name', false]] as [$name, $again, $isSame]) {
            $this->submit(0, $name, ['newId' => $id])->assertRedirect(route('bill.create', ['saved' => $id, 'again' => $again]));
            $this->get(route('bill.create', ['saved' => $id, 'again' => $again]))->assertInertia(fn (Assert $page) => $page
                ->where('savedBefore.customerName', self::NAME)->where('savedBefore.sameName', $isSame)->where('savedBefore.samePayment', true)->etc());
        }
        $this->submit(50, 'Sara', ['newId' => $id])->assertRedirect(route('bill.create', ['saved' => $id, 'again' => 'payment']));
        $this->assertSame(1, Bill::count());

        // Another shop cannot read it.
        $this->signInAs($this->shop())->get(route('bill.create', ['saved' => $id, 'again' => 'same']))
            ->assertInertia(fn (Assert $page) => $page->where('savedBefore', null)->etc());
    }

    public function test_the_list_shows_the_name_to_the_shop(): void
    {
        $this->sell(0, self::NAME);
        $this->travel(1)->hours();
        $this->sell(0);

        foreach ([$this->owner, $this->cashier] as $user) {
            $props = $this->props($this->signInAs($user)->get(route('bill.index', ['unpaid' => 1])));
            $this->assertSame([self::NAME, null], array_column($props['bills']['data'], 'customerName'));
            $this->assertArrayNotHasKey('customerKey', $props['bills']['data'][0]);
            // Only a search has customers.
            $this->assertNull($props['customers']);
        }
    }

    #[TestWith(['omar'])]
    #[TestWith(['OMAR, Build'])]
    #[TestWith(['  building   4'])]
    #[TestWith(['building ٤'])]
    public function test_the_search_finds_a_part_of_a_name(string $search): void
    {
        foreach ([self::NAME, 'Sara', null] as $name)
            $this->sell(0, $name);
        $this->assertSame([self::NAME], $this->namesOf($search));
    }

    #[TestWith(['احمد'])]
    #[TestWith(['أحمد ابراهيم'])]
    #[TestWith(['إبراهيم الفائزه'])]
    #[TestWith(['الفايزة'])]
    public function test_the_search_finds_an_arabic_name_with_other_letters(string $search): void
    {
        foreach (['أحمد إبراهيم الفائزة', 'سارة'] as $name)
            $this->sell(0, $name);
        $this->assertSame(['أحمد إبراهيم الفائزة'], $this->namesOf($search));
        $this->assertSame(['سارة'], $this->namesOf('ساره'));
    }

    /** The offers below the name field have the same rule (tests/js/customerName.test.mjs). */
    public function test_the_search_finds_a_name_that_has_each_word(): void
    {
        foreach (json_decode(file_get_contents(base_path('tests/customer-names.json')), true)['search'] as [$text, $name, $isFound]) {
            $bill = $this->sell(0, $name);
            $this->assertSame($isFound ? [$name] : [], $this->namesOf($text), "{$text} in {$name}");
            $bill->delete();
        }
    }

    /** Many people write these names with and without the space. */
    #[TestWith(['عبدالله', 'عبد الله'])]
    #[TestWith(['ابو بكر', 'أبوبكر'])]
    #[TestWith(['abdul rahman ali', 'Abdulrahman Ali'])]
    public function test_the_search_ignores_the_spaces_but_a_customer_does_not(string $search, string $name): void
    {
        $this->sell(0, $name);
        $this->sell(0, 'Sara');
        $this->assertSame([[$name], [$name]], [$this->namesOf($search), array_column($this->find($search)['customers'], 'name')]);
        // Two spellings can also be two people.
        $this->sell(0, $search);
        $this->assertSame([[$name], [$search]], [$this->namesOf($name, exact: true), $this->namesOf($search, exact: true)]);
        $this->assertCount(2, $this->find($search)['customers']);
    }

    /** One vowel mark makes the name of another person: the money of one must not pay the debt of the other. */
    #[TestWith(['राज', 'राजू'])]
    #[TestWith(['Hùng', 'Hưng'])]
    #[TestWith(['Çelik', 'Celik'])]
    public function test_two_people_with_nearly_the_same_name(string $first, string $second): void
    {
        $bills = [$this->sell(0, $first), $this->sell(0, $second)];
        foreach ([$first, $second] as $name)
            $this->assertSame([[$name], [320.0]], [$this->namesOf($name, exact: true), array_map(fn ($c) => (float) $c['amounts'][0]['amount'], $this->find($name, exact: true)['customers'])]);
        $this->payAll($second, 320, 320)->assertSessionHasNoErrors();
        $this->assertEquals([320, 0], $this->owed(...$bills));
    }

    /** "%" and "_" are letters, and no text ends in an error page. */
    public function test_the_search_with_special_letters(): void
    {
        foreach (['50%_off', 'Omar 😀', 'Omar 😎', '<b>x</b>', "O'Brien"] as $name)
            $this->sell(0, $name);
        $this->assertSame(['50%_off'], $this->namesOf('%'));
        $this->assertSame(['50%_off'], $this->namesOf('_'));
        $this->assertSame(['Omar 😀'], $this->namesOf('😀'));
        $this->assertSame(['Omar 😎'], $this->namesOf('omar 😎', exact: true));
        $this->assertSame(["O'Brien"], $this->namesOf("o'b"));
        $this->assertSame(['<b>x</b>'], $this->namesOf('<b>'));
        foreach (["'; --", '\\', str_repeat('ع', 5000)] as $text)
            $this->assertSame([], $this->namesOf($text));
        $this->assertCount(5, $this->namesOf(''));
    }

    public function test_a_number_is_found_as_before(): void
    {
        $bill = $this->sell(0, 'Abu Omar');
        $other = $this->sell(0, '#' . substr($bill->id, -4)); // a name that is a part of the number
        $number = substr($bill->id, -8);

        foreach ([$number, "#{$number}", $bill->id] as $search) {
            $props = $this->find($search);
            $this->assertSame([$bill->id], array_column($props['bills']['data'], 'id'));
            $this->assertNull($props['customers']);
            $this->assertSame($search, $props['filter']['search']);
        }
        // A text that is a name shows only the bills with this name, "#" only the numbers.
        $this->assertSame([$other->id], array_column($this->find(substr($bill->id, -4))['bills']['data'], 'id'));
        $this->assertSame([$bill->id], array_column($this->find('#' . substr($bill->id, -4))['bills']['data'], 'id'));
        // The address of a page of an older version.
        $this->assertSame([$bill->id], array_column($this->props($this->get(route('bill.index', ['search' => $number])))['bills']['data'], 'id'));
    }

    /** A tap on a name searches this name (exact), also when a typed text would be a number. */
    public function test_a_tap_on_a_name_always_shows_this_customer(): void
    {
        $bill = $this->sell(0, '#12 Hassan');
        $number = substr($bill->id, -8);
        $other = $this->sell(0, "#{$number}");
        $this->assertSame([], $this->namesOf('#12 Hassan'));
        foreach (['#12 Hassan' => $bill, "#{$number}" => $other] as $name => $shown) {
            $props = $this->find($name, exact: true);
            $this->assertSame([[$shown->id], [$name]], [array_column($props['bills']['data'], 'id'), array_column($props['customers'], 'name')]);
        }
        // The last bill got another name meanwhile: no bill, and not the bill with this number.
        $this->rename($other, 'Sara', "#{$number}");
        $props = $this->find("#{$number}", exact: true);
        $this->assertSame([0, []], [$props['bills']['total'], $props['customers']]);
    }

    public function test_the_page_shows_what_a_customer_owes(): void
    {
        $this->sell(100, 'Abu Omar'); // 220
        $this->travel(1)->days();
        $this->sell(0, 'abu omar'); // 320
        $this->sell(0, 'Omar'); // 320
        $this->sell(320); // paid
        $this->pay($this->sell(0, 'Omar'), 320, 320)->assertSessionHasNoErrors();
        $this->travel(1)->days();
        $this->sell(300, 'Sara'); // 20

        // One customer, with two spellings.
        $props = $this->find('abu');
        $this->assertSame(2, $props['bills']['total']);
        $this->assertCount(1, $props['customers']);
        $customer = $props['customers'][0];
        $this->assertContains($customer['name'], ['Abu Omar', 'abu omar']);
        $this->assertEquals([2, '2026-06-17T10:00:00.000000Z', [['currency' => '$', 'amount' => 540]]], [$customer['count'], $customer['oldest'], $customer['amounts']]);

        // A text that is in two names: both customers. Then one of them alone.
        $this->assertEqualsCanonicalizing([540, 320], array_map(fn ($c) => $c['amounts'][0]['amount'], $this->find('omar')['customers']));
        $props = $this->find('Omar', exact: true);
        $this->assertSame([1, ['Omar']], [$props['bills']['total'], array_column($props['customers'], 'name')]);
        $this->assertSame(['Omar', true], [$props['filter']['search'], $props['filter']['exact']]);
        // The paid bill is in the list of all bills. The debt is the same.
        $props = $this->find('Omar', unpaid: false, exact: true);
        $this->assertEquals([2, 320], [$props['bills']['total'], $props['customers'][0]['amounts'][0]['amount']]);
        // The line for all customers does not change.
        $this->assertEquals([4, 880], [$props['unpaid']['count'], $props['unpaid']['amounts'][0]['amount']]);
    }

    public function test_a_customer_who_paid_owes_nothing(): void
    {
        $bill = $this->sell(0, 'Sara');
        $this->pay($bill, 320, 320)->assertSessionHasNoErrors();

        $this->assertSame([0, []], [$this->find('sara')['bills']['total'], $this->find('sara')['customers']]);
        // The name stays on the paid bill: the shop finds it when the customer says "I paid".
        $this->assertSame(['Sara'], $this->namesOf('sara', unpaid: false));
        // A wrong payment is removed: the debt has its name again.
        $this->delete(route('bill.payment.destroy', [$bill, BillPayment::sole()]))->assertSessionHasNoErrors();
        $this->assertSame(['Sara'], array_column($this->find('sara')['customers'], 'name'));
    }

    public function test_the_debts_of_one_customer_in_two_currencies(): void
    {
        $this->sell(0, 'Sara');
        $this->owner->business->update(['currency' => '€']);
        $this->sell(300, 'Sara');

        $this->assertEquals([['currency' => '$', 'amount' => 320], ['currency' => '€', 'amount' => 20]], $this->find('sara')['customers'][0]['amounts']);
    }

    /** The window of one bill shows what the customer owes in total, and the name form the number of the bills. */
    public function test_each_bill_of_the_list_has_the_debt_of_its_customer(): void
    {
        $first = $this->sell(100, 'Sara'); // 220
        $this->sell(0, 'sara'); // 320
        $this->pay($this->sell(0, 'Sara'), 320, 320);
        $this->sell(0, 'Omar');
        $this->sell(0);
        $this->pay($this->sell(0, '12'), 320, 320); // a key that is a number
        $this->sell(0, 'Sara')->forceFill(['business_id' => $this->shop()->business_id])->save(); // a customer of another shop

        $bills = collect($this->props($this->get(route('bill.index')))['bills']['data']);
        $sara = $bills->firstWhere('id', $first->id)['customer'];
        $this->assertEquals([3, 2, [['currency' => '$', 'amount' => 540]]], [$sara['bills'], $sara['debt']['count'], $sara['debt']['amounts']]);
        $omar = $bills->firstWhere('customerName', 'Omar')['customer'];
        $this->assertEquals([1, 320], [$omar['bills'], $omar['debt']['amounts'][0]['amount']]);
        $this->assertEquals(['debt' => null, 'bills' => 1], $bills->firstWhere('customerName', '12')['customer']);
        $this->assertSame([null], $bills->whereNull('customerName')->pluck('customer')->all());
    }

    public function test_the_checkout_offers_the_customers_who_owe_money(): void
    {
        $sara = $this->sell(0, 'Sara');
        $this->travel(1)->hours();
        $this->sell(100, self::NAME);
        $this->sell(0);
        $this->pay($this->sell(0, 'Paid Person'), 320, 320);

        // The customer with the newest bill first.
        $customers = $this->signInAs($this->cashier)->getJson(route('bill.customers'))->assertOk()->json();
        $this->assertEquals([[self::NAME, 220], ['Sara', 320]], array_map(fn ($c) => [$c['name'], $c['amounts'][0]['amount']], $customers));
        $this->assertSame(['name', 'count', 'oldest', 'amounts'], array_keys($customers[0]));
        // Without the bill that the page edits.
        $this->getJson(route('bill.customers', ['without' => $sara->id]))->assertJsonCount(1)->assertJsonPath('0.name', self::NAME);
    }

    public function test_another_shop_never_sees_a_name(): void
    {
        $bill = $this->sell(0, self::NAME);
        $stranger = $this->shop();

        $this->signInAs($stranger);
        foreach ([$this->find('omar'), $this->find('omar', unpaid: false), $this->find(self::NAME, exact: true), $this->props($this->get(route('bill.index')))] as $props) {
            $this->assertSame(0, $props['bills']['total']);
            $this->assertEmpty($props['customers']);
        }
        $this->getJson(route('bill.customers'))->assertOk()->assertExactJson([]);
        $this->getJson(route('bill.customers', ['without' => $bill->id]))->assertExactJson([]);
        $this->rename($bill, 'Stolen', self::NAME)->assertForbidden();
        $this->rename($bill, null, null)->assertForbidden();
        $this->get(route('bill.edit', $bill))->assertForbidden();

        // A visitor without an account.
        auth()->logout();
        $this->flushSession();
        $this->get(route('bill.customers'))->assertRedirect(route('login'));
        $this->post(route('bill.search'), ['search' => 'omar'])->assertRedirect(route('login'));
        $this->rename($bill, null, self::NAME)->assertRedirect(route('login'));
        $this->assertSame(self::NAME, $bill->readCustomerName());
    }

    /** Each person with the link can read the page of the receipt. It is also the page that prints. */
    public function test_the_receipt_page_does_not_have_the_name(): void
    {
        $this->withoutVite();
        $unpaid = $this->sell(0, self::NAME);
        $paid = $this->sell(0, self::NAME);
        $this->pay($paid, 320, 320);
        $this->edit($paid, 10)->assertSessionHasNoErrors();

        $viewers = ['the owner' => $this->owner, 'a cashier' => $this->cashier, 'another shop' => $this->shop(), 'a customer' => null];
        foreach ($viewers as $who => $viewer) foreach ([$unpaid, $paid] as $bill) foreach ([[], ['print' => 'true']] as $query) {
            $this->flushSession();
            $viewer ? $this->actingAs($viewer) : auth()->logout();
            $html = $this->get(route('bill.show', [$bill, ...$query]))->assertOk();
            $json = $this->get(route('bill.show', [$bill, ...$query]), ['X-Inertia' => 'true', 'X-Inertia-Version' => $html->viewData('page')['version']])->assertOk();
            foreach ([$html, $json] as $response)
                foreach (['customerName', 'customerKey', 'Abu Omar', 'abu omar'] as $private)
                    $this->assertStringNotContainsString($private, $response->getContent(), "{$who} can read: {$private}");
        }
    }

    /** The receipt page of an older version sends the complete row of the bill to each visitor. */
    public function test_an_older_version_cannot_read_a_name(): void
    {
        $bill = $this->sell(0, self::NAME);

        // A bill in any JSON, when the code does not ask for the name.
        $this->assertStringNotContainsString('Omar', Bill::with('payments')->findOrFail($bill->id)->toJson());
        $this->assertStringNotContainsString('Omar', Bill::withCustomerName()->findOrFail($bill->id)->toJson());
        if (DB::getDriverName() === 'mysql') {
            $row = (array) DB::table('bills')->where('id', $bill->id)->first();
            $this->assertArrayNotHasKey('customerName', $row);
            $this->assertStringNotContainsString('omar', strtolower(json_encode($row)));
        }
        // The older version writes and changes bills without the new columns.
        DB::table('bills')->insert(['id' => '01jxs0000000000000000000aa', 'business_id' => $bill->business_id, 'createdBy_id' => $this->owner->id, 'cashReceived' => 0, 'total' => 5]);
        DB::table('bills')->where('id', $bill->id)->update(['cashReceived' => 1]);
        $this->assertSame([self::NAME, null], [$bill->readCustomerName(), Bill::find('01jxs0000000000000000000aa')->readCustomerName()]);
    }

    public function test_the_other_pages_do_not_have_the_name(): void
    {
        $this->sell(0, self::NAME);
        foreach ([route('product.index'), route('bill.create'), route('business.edit'), route('profile.edit')] as $url)
            $this->assertStringNotContainsStringIgnoringCase('omar', json_encode($this->props($this->get($url)), JSON_UNESCAPED_UNICODE), $url);
    }

    public function test_a_name_can_be_added_changed_and_removed(): void
    {
        $bill = $this->sell(0);

        foreach ([['Abu Omr', null, 'The name is saved.'], [self::NAME, 'Abu Omr', 'The name is saved.'], [null, self::NAME, 'The name is removed.']] as [$name, $shown, $message]) {
            // Also by a cashier who did not make the bill.
            $this->signInAs($this->cashier)->rename($bill, $name, $shown)->assertSessionHasNoErrors()
                ->assertRedirect(route('bill.index'))->assertSessionHas('success', $message);
            $this->assertSame($name, $bill->readCustomerName());
            $this->assertSame($name === null ? [] : [$name], $this->namesOf('abu om'));
        }
        $this->assertNull(DB::table('bills')->where('id', $bill->id)->value('customerKey'));
        $this->rename($bill, str_repeat('a', 101), null)->assertSessionHasErrors('customerName');
        $this->patch(route('bill.update', $bill), [])->assertSessionHasErrors(['customerName', 'shownName']);
    }

    /** The receipt shows the date of the last change, and the limit of the plan counts `updated_at`. */
    public function test_a_wrong_name_is_corrected_on_all_bills_of_the_customer(): void
    {
        $bills = [$this->sell(0, 'Omr'), $this->sell(100, 'omr'), $this->sell(0, 'Omr'), $this->sell(0, 'Omr Ali')];
        $this->pay($bills[2], 320, 320);
        $names = fn () => array_map(fn (Bill $bill) => $bill->readCustomerName(), $bills);
        $dates = Bill::orderBy('id')->pluck('updated_at', 'id')->all();
        $this->signInAs($this->cashier)->travel(1)->days();

        // Without the tick, only this bill. An empty name goes away from this bill only.
        $this->rename($bills[0], 'Omar', 'Omr')->assertSessionHas('success', 'The name is saved.');
        $this->assertSame(['Omar', 'omr', 'Omr', 'Omr Ali'], $names());
        $this->rename($bills[0], 'Omr', 'Omar');
        $this->rename($bills[0], null, 'Omr', true)->assertSessionHas('success', 'The name is removed.');
        $this->assertSame([null, 'omr', 'Omr', 'Omr Ali'], $names());
        $this->rename($bills[0], 'Omr', null, true)->assertSessionHas('success', 'The name is saved.');
        $this->assertSame(['Omr', 'omr', 'Omr', 'Omr Ali'], $names());

        // Another window changed the name of this bill: nothing is saved, also not on the other bills.
        $this->rename($bills[0], 'Zaid', 'Omr');
        $this->rename($bills[0], 'Omar', 'Omr', true)->assertSessionHasErrors('customerName');
        $this->assertSame(['Zaid', 'omr', 'Omr', 'Omr Ali'], $names());
        $this->rename($bills[0], 'Omr', 'Zaid');

        // Also the paid bill, and not another customer.
        $this->rename($bills[0], 'Omar', 'Omr', true)->assertSessionHas('success', 'The name is saved on 3 bills.');
        $this->assertSame(['Omar', 'Omar', 'Omar', 'Omr Ali'], $names());
        $this->assertSame(['Omar', 'Omar', 'Omar'], $this->namesOf('Omar', unpaid: false, exact: true));
        $this->assertEquals($dates, Bill::orderBy('id')->pluck('updated_at', 'id')->all());
        // The answer was lost, and the same request comes again.
        $this->rename($bills[0], 'Omar', 'Omr', true)->assertSessionHasNoErrors();
        $this->assertSame(['Omar', 'Omar', 'Omar', 'Omr Ali'], $names());
    }

    /** A search for the old name does not find the bill any more, and it does not have the debt of the other customer. */
    public function test_after_a_search_a_new_name_opens_the_list_of_this_customer(): void
    {
        $bill = $this->sell(0, 'Omr');
        $this->sell(100, 'Omar');
        $rename = fn (?string $name, ?string $shown, array $more) => $this->from(route('bill.index', ['q' => 'x']))
            ->patch(route('bill.update', $bill), ['customerName' => $name, 'shownName' => $shown] + $more);

        foreach ([[true, '1'], [false, null]] as [$unpaid, $filter]) {
            $response = $rename('Omar', 'Omr', ['showCustomer' => true, 'unpaid' => $unpaid])->assertSessionHas('success', 'The name is saved.');
            $address = $response->headers->get('Location');
            $this->assertStringNotContainsStringIgnoringCase('omar', $address . base64_decode(urldecode(Str::after($address, 'q='))));
            $list = $this->props($this->get($address));
            $this->assertEquals(['search' => 'Omar', 'exact' => true, 'unpaid' => $filter], $list['filter']);
            $this->assertEquals([2, 540], [$list['bills']['total'], $list['customers'][0]['amounts'][0]['amount']]);
            $this->rename($bill, 'Omr', 'Omar');
        }

        // Without a search, after a message, and when the name goes away: the same list.
        $rename('Omar', 'Omr', [])->assertRedirect(route('bill.index', ['q' => 'x']));
        $rename('Omer', 'Omr', ['showCustomer' => true])->assertRedirect(route('bill.index', ['q' => 'x']))->assertSessionHasErrors('customerName');
        $rename(null, 'Omar', ['showCustomer' => true])->assertRedirect(route('bill.index', ['q' => 'x']))->assertSessionHas('success', 'The name is removed.');
    }

    public function test_the_same_name_in_another_shop_does_not_change(): void
    {
        $mine = $this->sell(0, 'Omr');
        $bill = $this->sell(0, 'Omr');
        $bill->forceFill(['business_id' => $this->shop()->business_id])->save();
        $this->rename($mine, 'Omar', 'Omr', true)->assertSessionHas('success', 'The name is saved.');
        $this->assertSame(['Omar', 'Omr'], [$mine->readCustomerName(), $bill->readCustomerName()]);
    }

    public function test_a_name_does_not_change_the_date_of_the_bill(): void
    {
        $bill = $this->sell(0);
        $this->edit($bill, 9)->assertSessionHasNoErrors();
        $before = DB::table('bills')->where('id', $bill->id)->first(['updated_at', 'editId', 'total', 'cashReceived']);
        $this->travel(5)->days();

        $this->rename($bill, self::NAME, null)->assertSessionHasNoErrors();

        $this->assertEquals($before, DB::table('bills')->where('id', $bill->id)->first(['updated_at', 'editId', 'total', 'cashReceived']));
        $this->assertSame('2026-06-17T10:00:00.000000Z', $this->props($this->get(route('bill.show', $bill)))['bill']['changed_at']);
    }

    public function test_a_paid_bill_keeps_its_name_until_the_shop_removes_it(): void
    {
        $named = $this->sell(0, 'Abu Omr');
        $this->pay($named, 320, 320)->assertSessionHasNoErrors();
        $this->rename($named, self::NAME, 'Abu Omr')->assertSessionHasNoErrors();
        $this->assertSame(self::NAME, $named->readCustomerName());
        foreach ([1, 2] as $try) // the answer of the first request was lost
            $this->rename($named, null, self::NAME)->assertSessionHasNoErrors()->assertSessionHas('success', 'The name is removed.');

        // Then it is a paid bill without a name: it gets no name again.
        foreach ([$named, $this->sell(320), $this->sell(null)] as $paid) {
            $this->rename($paid, 'Sara', null)->assertSessionHasErrors(['customerName' => 'This bill is paid already. Nothing was saved.']);
            $this->assertNull($paid->readCustomerName());
        }
    }

    public function test_a_name_that_changed_in_another_window_is_not_overwritten(): void
    {
        $bill = $this->sell(0);
        $this->rename($bill, self::NAME, null)->assertSessionHasNoErrors();

        // The second window was open before.
        $this->rename($bill, 'Omar', null)->assertSessionHasErrors(['customerName' => 'This name was changed in another window. Check it, then save again.']);
        $this->rename($bill, null, 'Omar')->assertSessionHasErrors('customerName');
        $this->assertSame(self::NAME, $bill->readCustomerName());
        // The same request again, after a lost answer.
        $this->rename($bill, self::NAME, null)->assertSessionHasNoErrors();

        $this->delete(route('bill.destroy', $bill));
        $this->rename($bill, 'Omar', self::NAME)->assertRedirect(route('bill.index'))->assertSessionHas('error');
    }

    public function test_an_edit_and_the_name(): void
    {
        $bill = $this->sell(0, 'Abu Omr');
        $this->get(route('bill.edit', $bill))->assertInertia(fn (Assert $page) => $page->where('bill.customerName', 'Abu Omr')->missing('bill.customerKey')->etc());

        // The page did not change the name, so it does not send it. Another window changed it meanwhile.
        $this->rename($bill, self::NAME, 'Abu Omr');
        $this->edit($bill, 9)->assertSessionHasNoErrors();
        $this->assertSame(self::NAME, $bill->readCustomerName());

        $this->edit($bill, 8, ['customerName' => 'Sara'])->assertSessionHasNoErrors();
        $this->assertSame('Sara', $bill->readCustomerName());
        $this->edit($bill, 7, ['customerName' => null])->assertSessionHasNoErrors();
        $this->assertNull($bill->readCustomerName());

        // The edit makes a debt of a paid bill, or pays all of a debt.
        $paid = $this->sell(320);
        $this->edit($paid, 11, ['customerName' => 'Sara'])->assertSessionHasNoErrors();
        $this->assertSame('Sara', $paid->readCustomerName());
        $this->edit($bill, 8, ['rest' => 'cash', 'customerName' => 'Sara'])->assertSessionHasNoErrors();
        $this->assertNull($bill->readCustomerName());
    }

    /** The answer of the first edit was lost, and the cashier changed the name before the second Submit. */
    public function test_an_edit_sent_again_with_another_name_is_not_a_silent_success(): void
    {
        $bill = $this->sell(0, 'Abu Omr');
        $edit = ['newId' => '01jxs0000000000000000000aa', 'lastEditId' => null, 'payments' => []];
        $this->edit($bill, 9, $edit + ['customerName' => self::NAME])->assertSessionHasNoErrors();

        $this->edit($bill, 9, $edit + ['customerName' => self::NAME])->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->edit($bill, 9, $edit)->assertSessionHasNoErrors();
        $this->edit($bill, 9, $edit + ['customerName' => 'Sara'])->assertSessionHasErrors('serverError');
        $this->assertSame(self::NAME, $bill->readCustomerName());
    }

    /** The web server writes each address to its log, and other pages get it as the referring page. */
    public function test_no_address_has_a_name(): void
    {
        for ($i = 0; $i < 16; $i++)
            $this->sell(0, self::NAME);
        $response = $this->post(route('bill.search'), ['search' => self::NAME, 'unpaid' => 1, 'exact' => 1]);
        $url = $response->assertRedirect()->headers->get('Location');
        $props = $this->props($this->get($url));
        $this->assertSame([16, self::NAME], [$props['bills']['total'], $props['filter']['search']]);

        $page = $this->get($url)->viewData('page');
        $addresses = [$url, $page['url'], ...array_filter(array_column($props['bills']['links'], 'url')), $props['bills']['next_page_url'], $props['ziggy']['location']];
        foreach ($addresses as $address)
            foreach (['omar', 'building'] as $part)
                $this->assertStringNotContainsStringIgnoringCase($part, urldecode($address) . base64_decode(urldecode(Str::after($address, 'q='))));
        // The next page has the same search.
        $this->assertSame([self::NAME], array_column($this->props($this->get($props['bills']['next_page_url']))['bills']['data'], 'customerName'));

        // Another account of the shop can open the address. Another shop does not see the text.
        $this->assertSame(self::NAME, $this->props($this->signInAs($this->cashier)->get($url))['filter']['search']);
        $filter = $this->props($this->signInAs($this->shop())->get($url))['filter'];
        $this->assertSame(['', false], [$filter['search'], $filter['exact']]);
        $this->signInAs($this->owner);

        foreach (['q[]=1', 'search[]=1', 'q[a]=1&search=' . substr(Bill::first()->id, -8)] as $query)
            $this->get(route('bill.index') . '?' . $query)->assertOk();
        // An address that somebody changed is not an error page.
        foreach (['x', substr($url, -20), base64_encode('{"search":"omar"}')] as $q)
            $this->assertSame([16, ''], [($p = $this->props($this->get(route('bill.index', ['q' => $q]))))['bills']['total'], $p['filter']['search']]);
        // The name is in no message either: a message stays in the session.
        $this->rename(Bill::first(), 'Sara', self::NAME);
        $this->assertStringNotContainsString('Omar', json_encode(session()->all()));
    }

    private function payAll(string $name, float $amount, float $owed, array $more = []): TestResponse
    {
        return $this->from(route('bill.index'))->post(route('bill.customers.payment.store'), $more + [
            'id' => strtolower((string) Str::ulid()), 'customerName' => $name, 'amount' => $amount, 'method' => 'cash', 'owed' => $owed,
        ]);
    }

    /** 303: after a 302, the browser sends a PATCH to the login page, and the page shows an error. */
    public function test_a_name_after_the_sign_in_ended_opens_the_login_page(): void
    {
        $bill = $this->sell(0);
        auth()->logout();
        $this->flushSession();
        $this->rename($bill, self::NAME, null)->assertStatus(303)->assertRedirect(route('login'));
        $this->patchJson(route('bill.update', $bill->id), [])->assertStatus(401);
        $this->assertNull($bill->readCustomerName());
    }

    /** What is owed on each of these bills. */
    private function owed(Bill ...$bills): array
    {
        return array_map(fn (Bill $bill) => $bill->fresh()->owedCents() / 100, $bills);
    }

    /** Sales with the debts 220, 320, and 20, the oldest first, and one bill of another customer. */
    private function debtsOfSara(): array
    {
        $this->travel(2)->days();
        $new = $this->sell(300, 'Sara');
        $this->travel(-2)->days();
        $old = $this->sell(100, 'sara');
        $this->travel(1)->days();
        return [$old, $this->sell(0, 'Sara'), $new, $this->sell(0, 'Sara Ali')];
    }

    /** The money for one bill: the shop must know that the customer owes more. */
    public function test_the_message_of_a_payment_for_one_bill_has_the_total_of_the_customer(): void
    {
        [$old, $second, $new] = $this->debtsOfSara(); // 220, 320, 20
        $still = fn (Bill $bill, float $amount, float $owed, string $message) => $this->pay($bill, $amount, $owed)
            ->assertSessionHas('success', str_replace('$', "$\u{202F}", $message));
        $still($old, 20, 220, 'Payment saved. Still owed on this bill: $200. This customer owes $540 in total.');
        $still($old, 200, 200, 'Payment saved. The bill is paid. This customer owes $340 in total.');
        $still($second, 320, 320, 'Payment saved. The bill is paid. This customer owes $20 in total.');
        $still($new, 5, 20, 'Payment saved. Still owed on this bill: $15.');
        $still($new, 15, 15, 'Payment saved. The bill is paid.');
        $still($this->sell(0), 20, 320, 'Payment saved. Still owed on this bill: $300.');

        $this->sell(300, 'Sara');
        $this->owner->business->update(['currency' => '€']);
        $this->actingAs($this->owner->fresh());
        $this->pay($this->sell(300, 'Sara'), 5, 20)->assertSessionHas('success', "Payment saved. Still owed on this bill: €\u{202F}15. This customer owes $\u{202F}20 + €\u{202F}15 in total.");
    }

    /** The staff can read it before they give change back. The page never has the name. */
    public function test_the_receipt_page_shows_the_total_of_the_customer_only_to_the_staff(): void
    {
        [$old, , , $ali] = $this->debtsOfSara();
        $debt = fn (Bill $bill) => $this->props($this->get(route('bill.show', $bill)))['debt'];
        foreach ([$this->owner, $this->cashier] as $user) {
            $this->signInAs($user);
            $this->assertEquals([['currency' => '$', 'amount' => 560]], $debt($old)['amounts']);
            $this->assertSame(['amounts', 'url'], array_keys($debt($old)));
            $this->assertStringNotContainsStringIgnoringCase('sara', json_encode($debt($old)) . base64_decode(urldecode(Str::after($debt($old)['url'], 'q='))));
            // Only this bill, or a bill without a name.
            $this->assertNull($debt($ali));
        }
        $list = $this->props($this->get($debt($old)['url']));
        $this->assertSame([3, 'sara', true, '1'], [$list['bills']['total'], strtolower($list['customers'][0]['name']), $list['filter']['exact'], $list['filter']['unpaid']]);
        $this->assertNull($debt($this->sell(0)));

        $this->signInAs($this->shop());
        $this->assertNull($debt($old));
        auth()->logout();
        $this->flushSession();
        $this->assertNull($debt($old));
    }

    /** The window stays open with the message, so it needs the debt of now: the list does not have this customer any more. */
    public function test_a_refused_payment_has_the_debt_of_now(): void
    {
        $bill = $this->sell(0, 'Sara');
        $this->pay($bill, 100, 320);
        foreach ([[10, 320, '220', 'changed in another window'], [230, 220, '220', 'only']] as [$amount, $owed, $debt, $message])
            foreach ([$this->pay($bill, $amount, $owed), $this->payAll('Sara', $amount, $owed)] as $response) {
                $response->assertSessionHasErrors(['debt' => $debt]);
                $this->assertStringContainsStringIgnoringCase($message, session('errors')->first('amount'));
            }
        // The bill has another name now.
        $this->rename($bill, 'Omar', 'Sara');
        $this->payAll('Sara', 220, 220)->assertSessionMissing('success')->assertSessionHasErrors(['amount' => self::NO_BILLS, 'debt' => '0']);
        // It was paid in another window.
        $this->pay($bill, 220, 220);
        $this->payAll('Omar', 220, 220)->assertSessionMissing('success')->assertSessionHasErrors(['amount' => self::NO_BILLS, 'debt' => '0']);
        $this->pay($bill, 220, 220)->assertSessionHasErrors(['amount' => 'This bill is paid already. Nothing was saved.', 'debt' => '0']);
        $this->assertEquals(320, BillPayment::sum('amount'));
    }

    public function test_one_payment_for_all_bills_pays_the_oldest_bill_first(): void
    {
        $bills = $this->debtsOfSara();
        $this->travelTo('2026-07-01 10:00:00');

        $this->payAll('SARA', 230, 560, ['method' => 'digital'])->assertSessionHasNoErrors()->assertRedirect(route('bill.index'))
            ->assertSessionHas('success', "Payment saved. The customer still owes $\u{202F}330.");

        $this->assertEquals([0, 310, 20, 320], $this->owed(...$bills));
        $this->assertSame([['digital', 220.0, $bills[0]->id], ['digital', 10.0, $bills[1]->id]],
            BillPayment::orderBy('id')->get()->map(fn ($p) => [$p->method, $p->amount, $p->bill_id])->all());
        // By a cashier who did not make the bills.
        $this->signInAs($this->cashier)->payAll('Sara', 330, 330)->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Payment saved. All bills of this customer are paid.');
        $this->assertEquals([0, 0, 0, 320], $this->owed(...$bills));
        $this->assertEquals(560, BillPayment::sum('amount'));
    }

    #[TestWith([560.01, 560, 'The customer owes only $560.'])]
    #[TestWith([10, 550, 'The bills of this customer changed in another window. The customer owes $560 now. Save again only if this is new money.'])]
    #[TestWith([0, 560, 'The amount field must be greater than 0.'])]
    #[TestWith([-5, 560, 'The amount field must be greater than 0.'])]
    #[TestWith([1.005, 560, 'Enter an amount up to 999,999,999 with at most 2 decimals, for example 12.50.'])]
    public function test_a_wrong_payment_for_all_bills_is_refused(float $amount, float $owed, string $message): void
    {
        $bills = $this->debtsOfSara();
        $this->payAll('Sara', $amount, $owed)->assertSessionHasErrors(['amount' => str_replace('$', "$\u{202F}", $message)]);
        $this->assertEquals([220, 320, 20, 320], $this->owed(...$bills));
    }

    public function test_the_same_payment_for_all_bills_sent_again_is_saved_one_time(): void
    {
        $bills = $this->debtsOfSara();
        $id = '01jxs0000000000000000000ab';
        // The answer of the first request was lost, so the page still shows 560.
        foreach ([1, 2] as $try)
            $this->payAll('Sara', 230, 560, ['id' => $id])->assertSessionHasNoErrors()->assertSessionHas('success', "Payment saved. The customer still owes $\u{202F}330.");
        $this->assertEquals([0, 310, 20, 320], $this->owed(...$bills));

        // Another amount or method with the same ID: not a silent success.
        foreach ([['amount' => 200], ['method' => 'digital']] as $change)
            $this->payAll('Sara', 230, 560, $change + ['id' => $id])->assertSessionHasErrors(['amount', 'id']);
        $this->assertStringContainsString("A payment of $\u{202F}230 was saved", session('errors')->first('amount'));

        // All is paid, and the answer of this request is lost too.
        foreach ([1, 2] as $try)
            $this->payAll('Sara', 330, 330, ['id' => '01jxs100000000000000000000'])->assertSessionHas('success', 'Payment saved. All bills of this customer are paid.');
        $this->payAll('Sara', 330, 330)->assertSessionHasErrors(['amount' => self::NO_BILLS]);
        $this->assertEquals(560, BillPayment::sum('amount'));
    }

    /** A window that kept the payment of the customer before it: no success for the wrong customer, and no payment. */
    public function test_the_id_of_a_payment_of_another_customer_saves_nothing(): void
    {
        $bills = [$this->sell(0, 'Abu Omar'), $this->sell(0, 'Sara')];
        $stranger = $this->shop();
        $id = '01jxs0000000000000000000ab';
        $message = 'This payment was sent before for other bills, so nothing was saved now. Check the customer and the amount, then save again.';
        $this->payAll('Abu Omar', 100, 320, ['id' => $id])->assertSessionHasNoErrors();

        foreach ([100, 50] as $amount)
            $this->payAll('Sara', $amount, 320, ['id' => $id])->assertSessionMissing('success')->assertSessionHasErrors(['amount' => $message, 'id']);
        $this->payAll('Nobody', 100, 320, ['id' => $id])->assertSessionHasErrors(['amount' => $message]);
        // Also when the first request is not ready yet.
        $first = BillPayment::sole();
        BillPayment::creating(fn (BillPayment $new) => DB::table('bill_payments')->insert(['id' => $new->id, 'bill_id' => $bills[0]->id, 'amount' => 1, 'method' => 'cash']));
        try {
            $this->payAll('Sara', 100, 320)->assertSessionHasErrors(['amount' => $message]);
        } finally {
            BillPayment::flushEventListeners();
        }
        // The bill of the payment has another name now.
        $this->rename($bills[0], 'Omar', 'Abu Omar');
        $this->payAll('Abu Omar', 100, 320, ['id' => $id])->assertSessionHasErrors(['amount' => $message]);
        $this->assertEquals([220, 320], $this->owed(...$bills));

        // Another shop, also with a customer of this name.
        $this->signInAs($stranger)->payAll('Omar', 100, 320, ['id' => $id])->assertSessionMissing('success')->assertSessionHasErrors(['amount' => $message]);
        $this->assertSame([$first->id], BillPayment::pluck('id')->all());
    }

    public function test_one_payment_for_more_than_ten_bills(): void
    {
        for ($i = 0; $i < 12; $i++)
            $this->sell(310, 'Sara'); // each owes 10
        $id = '01jxs0000000000000000000ab';
        foreach ([1, 2] as $try)
            $this->payAll('Sara', 115, 120, ['id' => $id])->assertSessionHas('success', "Payment saved. The customer still owes $\u{202F}5.");
        $this->assertEquals([12, 115], [BillPayment::count(), BillPayment::sum('amount')]);
        $this->assertSame(range(0, 11), BillPayment::orderBy('id')->pluck('id')->map(fn ($id) => (int) substr($id, -4))->all());
    }

    /** The shop changed its currency after the sales. */
    public function test_the_messages_have_the_currency_of_the_bills(): void
    {
        $this->sell(0, 'Sara');
        $this->owner->business->update(['currency' => '€']);
        $this->actingAs($this->owner->fresh());
        $this->payAll('Sara', 20, 320)->assertSessionHas('success', "Payment saved. The customer still owes $\u{202F}300.");
        $this->payAll('Sara', 20, 320)->assertSessionHasErrors(['amount' => "The bills of this customer changed in another window. The customer owes $\u{202F}300 now. Save again only if this is new money."]);
        $this->payAll('Sara', 301, 300)->assertSessionHasErrors(['amount' => "The customer owes only $\u{202F}300."]);
    }

    /** All or nothing: an error at the second bill also removes the payment of the first one. */
    public function test_a_payment_for_all_bills_is_saved_complete_or_not(): void
    {
        $bills = $this->debtsOfSara();
        $count = 0;
        BillPayment::creating(function () use (&$count) {
            if (++$count === 2)
                throw new RuntimeException('stop');
        });
        try {
            $this->payAll('Sara', 560, 560)->assertStatus(500);
        } finally {
            BillPayment::flushEventListeners();
        }
        $this->assertSame(2, $count);
        $this->assertEquals([220, 320, 20, 320], $this->owed(...$bills));
    }

    public function test_a_payment_for_all_bills_stays_in_its_shop_and_in_one_currency(): void
    {
        $bills = $this->debtsOfSara();
        $this->signInAs($this->shop())->payAll('Sara', 560, 560)->assertSessionHasErrors(['amount' => self::NO_BILLS]);
        auth()->logout();
        $this->flushSession();
        $this->payAll('Sara', 560, 560)->assertRedirect(route('login'));

        $this->signInAs($this->owner)->owner->business->update(['currency' => '€']);
        $this->actingAs($this->owner->fresh());
        $bills[] = $this->sell(300, 'Sara');
        $this->payAll('Sara', 580, 580)->assertSessionHasErrors(['amount' => 'Nothing was saved. This customer has unpaid bills in two currencies now. Receive the payment on each bill.']);
        $this->assertEquals([220, 320, 20, 320, 20], $this->owed(...$bills));
    }

    public function test_a_deleted_bill_takes_its_name_with_it(): void
    {
        $bill = $this->sell(0, self::NAME);
        $this->delete(route('bill.destroy', $bill))->assertSessionHasNoErrors();
        $this->assertSame([0, null], [$this->find('omar', unpaid: false)['bills']['total'], $this->find('omar')['customers']]);
    }

    private function migration(): Migration
    {
        // MySQL ends the transaction of the test at a change of the schema: the next test starts with a new database.
        RefreshDatabaseState::$migrated = false;
        return require database_path('migrations/9-2026_12_26_000001_add_customer_name_to_bills.php');
    }

    /** MySQL saves each statement of a migration at once, so a stop can come between any two of them. */
    public function test_the_migration_continues_after_a_stop_anywhere(): void
    {
        $bill = $this->sell(0, self::NAME);
        $migration = $this->migration();
        $schema = fn () => [Schema::getColumns('bills'), Schema::getIndexes('bills'), Schema::getForeignKeys('bills')];
        $complete = $schema();

        $left = null; // the statements until the stop; null: no stop
        DB::listen(function ($query) use (&$left) {
            if ($left !== null && !preg_match('/^(select|pragma)/i', $query->sql) && --$left === 0)
                throw new RuntimeException('stop');
        });
        for ($stops = 0; $stops < 10; $stops++) {
            $migration->down();
            $migration->down(); // safe to run again
            $this->assertFalse(Schema::hasColumn('bills', 'customerName'));
            $left = $stops + 1;
            try {
                $migration->up();
                break; // no statement is left
            } catch (RuntimeException $e) {
                $this->assertSame('stop', $e->getMessage());
            } finally {
                $left = null;
            }
            $migration->up();
            $this->assertEquals($complete, $schema(), "after statement {$stops}");
        }
        $this->assertSame(3, $stops);
        $this->assertSame([0.0, null], [$bill->fresh()->cashReceived, $bill->readCustomerName()]);
    }
}
