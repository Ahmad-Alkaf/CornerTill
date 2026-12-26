<?php

namespace App\Models;

use Closure;
use App\Models\User;
use App\Support\Currency;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Laravel\Paddle\Billable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Business extends Model
{
    use HasFactory, HasUlids, SoftDeletes, Billable;

    protected static function booted(): void
    {
        // Store the new Saudi riyal sign when the owner types an old riyal symbol (for example 'ر.س').
        static::saving(function (Business $business) {
            $business->currency = Currency::normalize($business->currency, $business->country);
        });
    }

    /**
     * The day after which `business:purge-deleted` deletes a deleted business
     * permanently. Null when the business is not deleted.
     */
    public function permanentDeletionDate(): ?\Illuminate\Support\Carbon
    {
        return $this->deleted_at?->copy()->addDays((int) config('constants.deletedBusinessRetentionDays'));
    }

    /** The message for an account of a deleted business that tries to sign in. */
    public function deletedMessage(): string
    {
        return __('This business was deleted on :date. All its data will be deleted permanently after :purgeDate. To restore the business before that date, contact support@kaflabs.com.', [
            'date' => $this->deleted_at->format('Y-m-d'),
            'purgeDate' => $this->permanentDeletionDate()->format('Y-m-d'),
        ]);
    }

    public function onTrial()
    {
        return isset($this->customer) && isset($this->customer->trial_ends_at) && $this->customer->trial_ends_at->gt(now());
    }

    public function subscribedOrOnTrial()
    {
        // Free beta: every business has full access within the beta limits.
        if (!config('features.payments_enabled'))
            return true;
        return $this->onTrial() || ($this->subscribed() && (
            ($sub = $this->subscription())->recurring() || $sub->onGracePeriod() || $sub->onPausedGracePeriod()));
    }

    /**
     * Billable calls "$this->email" under the hood so we need to pass the owner's email, because Business model dose not have email property.
     */
    public function __get($key)
    {
        if ($key === 'email') {
            $user = $this->users()->where('role', 'Owner')->oldest('created_at')->first();
            return $user->email;
        }
        return $this->getAttribute($key);
    }

    /**
     * @param $subscribedTo is 'basic'|'enhanced'|'advanced'
     */
    public function progress(?string $subscribedTo = null): null|array
    {
        // Free beta: the beta limits apply to every business, whatever plan is asked for.
        if (!config('features.payments_enabled'))
            return $this->progressFor(config('constants.betaResources'));

        //return null if subscribedTo not valid plan OR ( business is not subscribed AND trial expired )
        if (
            !(isset($subscribedTo) &&
                ($subscribedTo === 'advanced' || $subscribedTo === 'basic' || $subscribedTo === 'enhanced'))
        ) {
            if ($sub = $this->subscription()) {
                if ($sub->hasProduct(config('services.paddle.products.advanced')))
                    $subscribedTo = 'advanced';
                else if ($sub->hasProduct(config('services.paddle.products.enhanced')))
                    $subscribedTo = 'enhanced';
                else if ($sub->hasProduct(config('services.paddle.products.basic')))
                    $subscribedTo = 'basic';
            } else if ($this->onTrial()) { //trial considered a Basic Plan in terms of progress limit.
                $subscribedTo = 'basic';
            } else return null;
        }

        return $this->progressFor(config('constants.planResources.' . $subscribedTo));
    }

    /**
     * @param array{accounts:int,products:int,bills:int} $max the resource limits
     */
    private function progressFor(array $max): array
    {
        $accounts = $this->users()->count();
        $products = $this->products()->count();
        $bills    = $this->bills()->whereBetween('updated_at', [now()->subMonth(), now()])->count();

        return [
            'accounts' => [
                'reached' => $accounts,
                'max' => $max['accounts']
            ],
            'products' => [
                'reached' => $products,
                'max' => $max['products']
            ],
            'bills' => [
                'reached' => $bills,
                'max' => $max['bills']
            ],
        ];
    }

    /**
     * Message for HTTP 403 when a business reached a resource limit.
     * @param $resource is 'accounts'|'products'|'bills'
     */
    public static function limitReachedMessage(string $resource): string
    {
        if (!config('features.payments_enabled'))
            return __('You reached the beta limit. Contact support@kaflabs.com for more.');
        return __('You have reached the maximum number of :resource that you can create with your current plan. To create more :resource, you can upgrade your plan, delete some existing :resource, or contact our support team for assistance (support@kaflabs.com).', ['resource' => __($resource)]);
    }

    /**
     * Get progress status, or abort with 403 and (you have to subscribe) message
     */
    public function progressOrFail(?string $subscribedTo = null): array
    {
        if (($p = $this->progress($subscribedTo)) != null) {
            return $p;
        }
        abort(403, __('You need to have an active subscription to perform this action!'));
    }

    /**
     * The table associated with the model.
     *
     * @var string
     */
    protected $table = 'business';

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'logo',
        'country',
        'city',
        'address',
        'currency',
        'phone',
        'countryCallingCode',
        'taxPercent',
        'taxIdentificationNumber',
    ];


    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'deleted_at',
    ];


    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'taxPercent' => 'float'
    ];


    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    public function bills(): HasMany
    {
        return $this->hasMany(Bill::class);
    }

    /** The largest number of customers in debtors(): those with the newest bills. */
    private const MAX_DEBTORS = 1000;

    /**
     * What all customers still owe. One amount for each currency: a bill keeps the
     * currency of its sale when the business changes its currency.
     *
     * @return array{count: int, oldest: ?string, amounts: array<int, array{currency: ?string, amount: float}>}
     */
    public function unpaidBills(): array
    {
        return self::debt(self::debtRows($this->bills()->unpaid()));
    }

    /**
     * What each customer with a name still owes, the customer with the newest bill first.
     *
     * @param ?string $name only the customers with this text in the name
     * @param bool $exact only the customer with this name
     * @param ?string $without the ID of a bill that does not count
     * @return array<int, array{name: string, count: int, oldest: ?string, amounts: array<int, array{currency: ?string, amount: float}>}>
     */
    public function debtors(?string $name = null, bool $exact = false, ?string $without = null): array
    {
        return $this->debtRowsByCustomer(fn ($query) => $query
            ->when($name !== null, fn ($query) => $query->ofCustomer($name, $exact))
            ->when($without !== null, fn ($query) => $query->where('bills.id', '!=', $without)))
            ->sortByDesc(fn (Collection $rows) => $rows->max('newest'))->take(self::MAX_DEBTORS)
            ->map(self::debtor(...))->values()->all();
    }

    /**
     * The customers of these bills: the debt (null: no unpaid bill), and the number of all bills
     * with the name, also the paid ones.
     *
     * @param Collection<int, Bill> $bills with the key of the customer (Bill::scopeWithCustomerName)
     * @return Collection<string, array{debt: ?array, bills: int}> by the key
     */
    public function customersOf(Collection $bills): Collection
    {
        $keys = $bills->pluck('customerKey')->whereNotNull()->unique();
        if ($keys->isEmpty())
            return collect();
        $debts = $this->debtRowsByCustomer(fn ($query) => $query->whereIn('bills.customerKey', $keys));
        return $this->bills()->whereIn('bills.customerKey', $keys)->toBase()
            ->groupBy('customerKey')->selectRaw('customerKey, COUNT(*) AS bills')->pluck('bills', 'customerKey')
            ->map(fn ($count, $key) => ['debt' => isset($debts[$key]) ? self::debtor($debts[$key]) : null, 'bills' => (int) $count]);
    }

    /** @return Collection<string, Collection> the rows of debtRows() by the key of the customer */
    private function debtRowsByCustomer(Closure $filter): Collection
    {
        return self::debtRows($this->bills()->unpaid()->named()->tap($filter)
            ->groupBy('customerKey')->selectRaw('customerKey, MAX(customerName) AS name, MAX(bills.created_at) AS newest'))
            ->groupBy('customerKey');
    }

    private static function debtor(Collection $rows): array
    {
        return ['name' => $rows->first()->name, ...self::debt($rows)];
    }

    /** The debt of the bills, with one row for each currency (and for each group of the query). */
    private static function debtRows(HasMany|Builder $bills): Collection
    {
        return $bills->toBase()->groupBy('currency')->orderBy('currency')
            ->selectRaw('currency, COUNT(*) AS bills, SUM(' . Bill::owedSql() . ') AS owed, MIN(bills.created_at) AS oldest')
            ->get();
    }

    private static function debt(Collection $rows): array
    {
        return [
            'count' => (int) $rows->sum('bills'),
            'oldest' => $rows->isEmpty() ? null : Carbon::parse($rows->min('oldest'))->toJSON(),
            'amounts' => $rows->map(fn ($row) => ['currency' => $row->currency, 'amount' => round((float) $row->owed, 2)])->values()->all(),
        ];
    }
}
