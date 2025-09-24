<?php

namespace App\Services;

use Webklex\PHPIMAP\ClientManager;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Crypt;

class MailService
{
    /**
     * Configure and return the IMAP client for the logged-in user.
     */
    public function getImapClient()
    {
        $user = auth()->user();

        $clientManager = new ClientManager();
        $client = $clientManager->make([
            'host'          => env('IMAP_HOST'),
            'port'          => env('IMAP_PORT'),
            'encryption'    => env('IMAP_ENCRYPTION'),
            'username'      => $user->email,
            'password'      => Crypt::decryptString($user->mailing_password),
            'validate_cert' => true,
        ]);

        $client->connect();
        return $client;
    }
}
