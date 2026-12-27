<?php

namespace App\Support;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The values that a bill keeps from its sale.
 *
 * fillMissing() fills them for bills that do not have them yet: bills.taxPercent and
 * bills.currency from the business, bill_details.price and productName from the
 * product, and bills.total from these values. Such rows come from the old code, for example from the old container
 * that still serves during a rolling deploy.
 *
 * Only NULL values change, so it is safe to run any number of times.
 * bill_details.productName is NULL only on rows that were never filled (the
 * product name is required); a NULL price with a productName is a product that
 * had no price, and stays NULL.
 */
class SaleValues
{
    /**
     * The total of a sale, tax included: exactly the amount that the receipt shows
     * (saleTotals() in resources/js/Utilities/saleValues.ts). The two must not differ,
     * also not by a cent: a bill that is paid would then show a debt of 0.01.
     *
     * So this is the same floating-point sum as in the browser, rounded as JavaScript's
     * toFixed(2). PHP's round() gives another cent for some totals (1.30 at 15%).
     *
     * @param iterable<array{price: float|string|null, quantity: int}|object> $lines in the order of their IDs
     */
    public static function total(iterable $lines, float $taxPercent): float
    {
        $sum = 0.0;
        foreach ($lines as $line)
            $sum += (float) data_get($line, 'price') * (int) data_get($line, 'quantity');
        $total = $sum * (1 + $taxPercent);

        // Exactly between two cents (an odd number of eighths): toFixed() goes up, sprintf() to the even cent.
        if (fmod($total * 8, 2) === 1.0)
            return ceil($total * 100) / 100;
        return (float) sprintf('%.2F', $total);
    }

    /** @return array{bills:int, bill_details:int, riyal_signs:int, totals:int} the number of rows filled or changed */
    public static function fillMissing(): array
    {
        $bills = self::updateIfAny(DB::table('bills')->whereNull('taxPercent'), [
            'taxPercent' => DB::raw('(SELECT business.taxPercent FROM business WHERE business.id = bills.business_id)'),
        ]);
        $bills += self::updateIfAny(DB::table('bills')->whereNull('currency'), [
            'currency' => DB::raw('(SELECT business.currency FROM business WHERE business.id = bills.business_id)'),
        ]);
        $details = self::updateIfAny(DB::table('bill_details')->whereNull('productName'), [
            'price' => DB::raw('(SELECT products.price FROM products WHERE products.id = bill_details.product_id)'),
            'productName' => DB::raw('(SELECT products.name FROM products WHERE products.id = bill_details.product_id)'),
        ]);

        return [
            'bills' => $bills, 'bill_details' => $details, 'riyal_signs' => self::normalizeRiyal(),
            'totals' => self::fillTotals(),
        ];
    }

    /** After the other values, because the total comes from them. */
    private static function fillTotals(): int
    {
        $filled = 0;
        DB::table('bills')->whereNull('total')->select('id', 'taxPercent')->chunkById(500, function ($bills) use (&$filled) {
            $lines = DB::table('bill_details')->whereIn('bill_id', $bills->pluck('id'))->orderBy('id')
                ->get(['bill_id', 'price', 'quantity'])->groupBy('bill_id');
            DB::transaction(function () use ($bills, $lines, &$filled) {
                foreach ($bills as $bill)
                    $filled += DB::table('bills')->where('id', $bill->id)->whereNull('total')
                        ->update(['total' => self::total($lines->get($bill->id) ?? [], (float) $bill->taxPercent)]);
            });
        });
        return $filled;
    }

    /**
     * Stored bill currencies with an old Saudi riyal symbol get the Saudi riyal
     * sign, with the rules of Currency::normalize (the same currency, written the
     * new way). For example bills that an older version copied from a business
     * before its currency was normalized.
     */
    private static function normalizeRiyal(): int
    {
        $changed = self::updateIfAny(
            DB::table('bills')->whereIn(DB::raw('TRIM(currency)'), Currency::OLD_SAUDI_RIYAL_SYMBOLS),
            ['currency' => Currency::SAUDI_RIYAL_SIGN],
        );
        $changed += self::updateIfAny(
            DB::table('bills')
                ->whereIn(DB::raw('UPPER(TRIM(currency))'), Currency::OLD_RIYAL_SYMBOLS_IN_SAUDI_ARABIA)
                ->whereIn('business_id', DB::table('business')->where('country', 'Saudi Arabia')->select('id')),
            ['currency' => Currency::SAUDI_RIYAL_SIGN],
        );
        return $changed;
    }

    /**
     * The fill runs every hour and nearly always finds nothing. A SELECT ... LIMIT 1
     * reads without locks (InnoDB consistent read); the UPDATE, which locks the rows
     * it scans, runs only when a row matches.
     */
    private static function updateIfAny(Builder $query, array $values): int
    {
        if (!(clone $query)->exists())
            return 0;
        return $query->update($values);
    }
}
