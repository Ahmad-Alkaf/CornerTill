<?php

namespace App\Listeners;

use App\Mail\GreetingNewCustomer;
use Illuminate\Auth\Events\Verified;
use Illuminate\Support\Facades\Mail;

/**
 * Not queued itself: it runs in the request of the customer, so it knows the language
 * (SetLocale). The email keeps that language and goes to the queue.
 */
class SendEmailGreetingNewCustomer
{
    /**
     * Handle the event.
     */
    public function handle(Verified $event): void
    {
        Mail::to($event->user)->locale(app()->getLocale())->send(new GreetingNewCustomer($event->user));
    }
}
