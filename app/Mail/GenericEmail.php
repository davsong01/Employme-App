<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class GenericEmail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $htmlContent,
        public string $emailSubject,
        public array $emailAttachments = []
    ) {}

    public function build()
    {
        $message = $this->html($this->htmlContent)->subject($this->emailSubject);

        foreach ($this->emailAttachments as $attachment) {
            if (isset($attachment['data'])) {
                $message->attachData($attachment['data'], $attachment['filename'], [
                    'mime' => $attachment['mime'] ?? 'application/octet-stream',
                ]);
            } elseif (! empty($attachment['path'])) {
                $message->attach($attachment['path'], [
                    'as' => $attachment['filename'] ?? basename($attachment['path']),
                    'mime' => $attachment['mime'] ?? 'application/octet-stream',
                ]);
            }
        }

        return $message;
    }
}
