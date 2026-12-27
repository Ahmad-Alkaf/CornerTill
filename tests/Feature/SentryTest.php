<?php

namespace Tests\Feature;

use App\Support\SentryScrubber;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Monolog\Formatter\LineFormatter;
use Monolog\Handler\TestHandler;
use Sentry\Event;
use Sentry\ExceptionDataBag;
use Sentry\UserDataBag;
use Tests\TestCase;
use Throwable;

/**
 * Sentry error reports: off without a DSN, and no personal or business data
 * in a report (privacy policy, section 7). The server log has no form contents too.
 */
class SentryTest extends TestCase
{
    public function test_sentry_is_off_without_a_dsn(): void
    {
        // null without the variable; '' when .env has "SENTRY_LARAVEL_DSN=".
        $this->assertEmpty(config('sentry.dsn'));
    }

    public function test_settings_keep_personal_data_out(): void
    {
        $this->assertFalse(config('sentry.send_default_pii'));
        $this->assertSame('none', config('sentry.max_request_body_size'));
        $this->assertNull(config('sentry.traces_sample_rate'));
        $this->assertNull(config('sentry.profiles_sample_rate'));
        $this->assertFalse(config('sentry.breadcrumbs.sql_bindings'));
        $this->assertFalse(config('sentry.breadcrumbs.logs'));
        $this->assertSame([SentryScrubber::class, 'beforeSend'], config('sentry.before_send'));
    }

    public function test_scrubber_removes_user_request_data_and_sql(): void
    {
        $event = Event::createEvent();
        $event->setUser(UserDataBag::createFromArray(['id' => 7, 'email' => 'owner@example.com', 'ip_address' => '203.0.113.9']));
        $event->setRequest([
            'method' => 'POST',
            'url' => 'https://cornertill.com/inventory?search=milk#top',
            'query_string' => 'search=milk',
            'data' => ['name' => 'Milk', 'price' => 5],
            'cookies' => ['laravel_session' => 'secret'],
            'headers' => [
                'User-Agent' => ['Firefox'],
                'Cookie' => ['laravel_session=secret'],
                'X-Forwarded-For' => ['203.0.113.9'],
                'Authorization' => ['Bearer token'],
            ],
            'env' => ['REMOTE_ADDR' => '203.0.113.9'],
        ]);
        $event->setExceptions([new ExceptionDataBag(new \RuntimeException(
            'SQLSTATE[23000]: Integrity constraint violation (Connection: mysql, SQL: insert into `products` (`name`) values (Milk))'
        ))]);

        $clean = SentryScrubber::beforeSend($event);

        $this->assertNull($clean->getUser());
        $this->assertSame([
            'method' => 'POST',
            'url' => 'https://cornertill.com/inventory',
            'headers' => ['User-Agent' => ['Firefox']],
        ], $clean->getRequest());

        $message = $clean->getExceptions()[0]->getValue();
        $this->assertStringContainsString('SQLSTATE[23000]', $message);
        $this->assertStringNotContainsString('Milk', $message);

        $this->assertStringNotContainsString('203.0.113.9', json_encode($clean->getRequest()));
    }

    public function test_message_without_sql_does_not_change(): void
    {
        $this->assertSame('Division by zero', SentryScrubber::withoutSql('Division by zero'));
    }

    /** A database error has the values of the query in its message, and a stack trace the arguments. */
    public function test_a_database_error_does_not_write_the_form_contents_to_a_log_or_a_report(): void
    {
        Route::post('/test-error', fn () => $this->saveName(request()->all(), request('name')));
        $log = new TestHandler();
        $log->setFormatter(new LineFormatter(null, null, true, true, true));
        logger()->driver()->getLogger()->setHandlers([$log]);
        $reported = null;
        app(ExceptionHandler::class)->reportable(function (Throwable $e) use (&$reported) {
            $reported = $e;
        });

        $this->postJson('/test-error', ['name' => 'Abu Omar'])->assertStatus(500);

        $this->assertCount(1, $log->getRecords());
        $text = $log->getRecords()[0]->formatted;
        $this->assertStringContainsString('SQL: update no_such_table set name = ?)', $text);
        $this->assertStringContainsString('saveName', $text);
        $this->assertStringNotContainsString('Abu', $text);
        // What the error report reads.
        for ($e = $reported; $e !== null; $e = $e->getPrevious()) {
            $this->assertStringNotContainsString('Abu', $e->getMessage());
            foreach ($e->getTrace() as $frame)
                $this->assertStringNotContainsString('Abu', json_encode($frame['args'] ?? [], JSON_PARTIAL_OUTPUT_ON_ERROR));
        }
    }

    private function saveName(array $form, string $name): void
    {
        DB::update('update no_such_table set name = ?', [$name]);
    }

    public function test_page_has_no_browser_dsn_tag_when_the_variable_is_empty(): void
    {
        config(['services.sentry.browser_dsn' => null]);

        $this->get('/privacy-policy')->assertOk()->assertDontSee('name="sentry-dsn"', false);
    }

    public function test_page_gives_the_browser_dsn_to_the_script(): void
    {
        config(['services.sentry.browser_dsn' => 'https://key@o1.ingest.de.sentry.io/2']);

        $this->get('/privacy-policy')->assertOk()
            ->assertSee('<meta name="sentry-dsn" content="https://key@o1.ingest.de.sentry.io/2">', false);
    }
}
