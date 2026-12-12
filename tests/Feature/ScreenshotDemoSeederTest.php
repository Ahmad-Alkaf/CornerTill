<?php

namespace Tests\Feature;

use Database\Seeders\ScreenshotDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ScreenshotDemoSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_creates_the_screenshot_demo_data(): void
    {
        Storage::fake('products-images');
        // The seeder places the bills by the hour of the day. After about 23:50,
        // the bills of 6 days ago are before the 7-day window (62 in place of 68).
        $this->travelTo(now()->setTime(12, 0));

        $this->seed(ScreenshotDemoSeeder::class);

        $this->assertSame(10, DB::table('products')->count());
        $this->assertSame(0, (int) DB::table('products')->where('name', 'Pizza')->value('stock'));
        $this->assertEquals(5.22, (float) DB::table('products')->where('name', 'Burger')->value('price')); // $6 with 15 % tax
        $this->assertSame(['Ali', 'Rogers Gorczany'], DB::table('users')->orderBy('name')->pluck('name')->all());
        $this->assertSame(68, DB::table('bills')->where('created_at', '>', now()->subWeek()->addDay())->count());
        Storage::disk('products-images')->assertExists('burger.jpg');
    }

    /**
     * The dashboard compares the bills of the last 7 days (68) with the 7 days before (63).
     * The bills that fill the monthly totals must stay out of both windows, also when the
     * current month started inside them.
     */
    #[DataProvider('seedTimes')]
    public function test_the_weekly_numbers_do_not_depend_on_the_day_of_the_month(string $at): void
    {
        Storage::fake('products-images');
        $this->travelTo(Carbon::parse($at));

        $this->seed(ScreenshotDemoSeeder::class);

        // The windows of DashboardController.
        $this->assertSame(68, DB::table('bills')->whereBetween('created_at', [now()->subWeek()->addDay(), now()])->count());
        $this->assertSame(63, DB::table('bills')->whereBetween('created_at', [now()->subWeeks(2)->addDay(), now()->subWeek()])->count());
    }

    public static function seedTimes(): array
    {
        return [
            'day 3 of the month' => ['2026-12-03 12:00:00'],
            'day 12 of the month' => ['2026-12-12 12:00:00'],
            'day 25 of the month' => ['2026-12-25 12:00:00'],
        ];
    }
}
