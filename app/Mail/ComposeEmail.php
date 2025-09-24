<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Config;

class ComposeEmail extends Mailable
{
    use Queueable, SerializesModels;

    protected $details;
    protected $smtpUsername;
    protected $smtpPassword;
    protected $fromAddress;
    protected $fromName;

    public function __construct($details, $smtpUsername, $smtpPassword, $fromAddress, $fromName)
    {
        $this->details = $details;
        $this->smtpUsername = $smtpUsername;
        $this->smtpPassword = $smtpPassword;
        $this->fromAddress = $fromAddress;
        $this->fromName = $fromName;
    }

    public function build()
    {
        Config::set('mail.mailers.smtp.username', $this->smtpUsername);
        Config::set('mail.mailers.smtp.password', $this->smtpPassword);

        $email = $this->from($this->fromAddress, $this->fromName)
            ->subject($this->details['subject'])
            ->html($this->details['body']);
        foreach ($this->details['recipients'] as $recipient) {
            $email->to($recipient);
        }

        if (!empty($this->details['attachments'])) {

            foreach ($this->details['attachments'] as $absolutePath) {
                $email->attach($absolutePath, [
                    'as' => basename($absolutePath),
                    'mime' => mime_content_type($absolutePath),
                ]);
            }
        }

        return $email;
    }
}
