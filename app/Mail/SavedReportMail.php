<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;

class SavedReportMail extends Mailable
{
    public function __construct(public readonly string $reportName, public readonly string $csv, public readonly string $filename) {}

    public function build(): self
    {
        return $this->subject($this->reportName)
            ->html('<p>Your scheduled workspace report is attached as a CSV.</p>')
            ->attachData($this->csv, $this->filename, ['mime' => 'text/csv']);
    }
}
