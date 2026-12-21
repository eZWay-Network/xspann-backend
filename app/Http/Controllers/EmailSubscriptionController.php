<?php

namespace App\Http\Controllers;

use Spark\Http\Response;

final class EmailSubscriptionController
{
    public function confirm(string $token): Response
    {
        return view('mails.unsubscribe', ['done' => false]);
    }

    public function remove(string $token): Response
    {
        query('email_subscriptions')->where('token', $token)->delete();
        return view('mails.unsubscribe', ['done' => true]);
    }
}
