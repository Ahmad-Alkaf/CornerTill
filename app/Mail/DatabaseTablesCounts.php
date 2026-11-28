<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Queue\SerializesModels;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Contracts\Queue\ShouldQueue;

class DatabaseTablesCounts extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    /**
     * Create a new message instance.
     */
    public function __construct(public $businesses, public $users, public $products, public $bills, public $newBusinesses = null, public $activeBusinesses = null)
    {
        //
    }

    /**
     * Get the message envelope.
     */
    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'CornerTill: Database Tables Counts',
        );
    }

    /**
     * Get the message content definition.
     */
    public function content(): Content
    {
        return new Content(
            markdown: 'emails.DatabaseTablesCounts',
            with:[
                'businesses'=>$this->businesses,
                'users'=>$this->users,
                'products'=>$this->products,
                'bills'=>$this->bills,
                'newBusinesses'=>$this->newBusinesses,
                'activeBusinesses'=>$this->activeBusinesses,
            ]
        );
    }
}
