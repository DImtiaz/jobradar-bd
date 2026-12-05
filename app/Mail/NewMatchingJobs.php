<?php

namespace App\Mail;

use App\Models\JobPost;
use App\Models\SavedSearch;
use Illuminate\Bus\Queueable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Str;

class NewMatchingJobs extends Mailable
{
    use Queueable, SerializesModels;

    public const MAX_LISTED = 10;

    /** @param  Collection<int, JobPost>  $jobs */
    public function __construct(public SavedSearch $savedSearch, public Collection $jobs) {}

    public function envelope(): Envelope
    {
        $count = $this->jobs->count();

        return new Envelope(
            subject: $count.' new '.Str::plural('job', $count).' for “'.$this->savedSearch->name.'”',
        );
    }

    /** One-click unsubscribe for mail clients (RFC 8058). */
    public function headers(): Headers
    {
        return new Headers(text: [
            'List-Unsubscribe' => '<'.$this->savedSearch->unsubscribeUrl().'>',
            'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click',
        ]);
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.new-matching-jobs', with: [
            'listed' => $this->jobs->take(self::MAX_LISTED),
            'more' => max(0, $this->jobs->count() - self::MAX_LISTED),
        ]);
    }
}
