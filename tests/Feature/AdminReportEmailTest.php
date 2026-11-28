<?php

namespace Tests\Feature;

use App\Mail\DatabaseTablesCounts;
use App\Models\Bill;
use App\Models\Business;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Scheduled task "Email Me Database Tables Counts" and ADMIN_REPORT_EMAIL.
 */
class AdminReportEmailTest extends TestCase
{
    use RefreshDatabase;

    public function test_report_goes_to_admin_report_email(): void
    {
        Mail::fake();
        config(['mail.admin_report_address' => 'admin@example.com']);

        $this->artisan('schedule:test', ['--name' => 'Email Me Database Tables Counts'])->assertSuccessful();

        Mail::assertQueued(DatabaseTablesCounts::class, fn ($mail) => $mail->hasTo('admin@example.com'));
    }

    public function test_report_counts_new_and_active_businesses_of_the_last_7_days(): void
    {
        $this->travelTo('2026-06-15 12:00:00');
        Mail::fake();
        config(['mail.admin_report_address' => 'admin@example.com']);

        // The factories give random dates: set each date that the counts read.
        $old = Business::factory()->create(['created_at' => now()->subDays(30)]);
        $new = Business::factory()->create(['created_at' => now()->subDays(2)]);
        $idle = Business::factory()->create(['created_at' => now()->subDays(60)]);
        $bill = function (Business $business, $date) {
            $user = User::factory()->create(['business_id' => $business->id]);
            Bill::factory()->create(['business_id' => $business->id, 'createdBy_id' => $user->id, 'created_at' => $date, 'updated_at' => $date]);
        };
        $bill($old, now()->subDay());
        $bill($old, now()->subDays(3));
        $bill($new, now()->subHour());
        $bill($idle, now()->subDays(10));

        $this->artisan('schedule:test', ['--name' => 'Email Me Database Tables Counts'])->assertSuccessful();

        Mail::assertQueued(DatabaseTablesCounts::class, fn ($mail) => $mail->businesses === 3
            && $mail->bills === 4
            && $mail->newBusinesses === 1
            && $mail->activeBusinesses === 2);
    }

    public function test_no_report_when_admin_report_email_is_empty(): void
    {
        Mail::fake();
        config(['mail.admin_report_address' => null]);

        $this->artisan('schedule:test', ['--name' => 'Email Me Database Tables Counts'])->assertSuccessful();

        Mail::assertNothingQueued();
        Mail::assertNothingSent();
    }
}
