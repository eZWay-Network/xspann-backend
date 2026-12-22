<?php

namespace App\Services\Email;

use App\Models\User;
use App\Services\Staff\StaffException;

final class Templates
{
    public static function campaignKind(string $slug): ?string
    {
        return match (true) {
            str_starts_with($slug, 'promo') => 'promotion',
            str_starts_with($slug, 'notice_') => 'notice',
            default => null,
        };
    }

    public static function validate(array $input, bool $campaign): void
    {
        // Only literal presentation markup; member data and account links cannot become attributes.
        $markup = '~</?(?:p|strong|em|h[1-3]|ul|ol|li)>|<br\s*/?>~i';
        $content = $input['html_body'];
        if ($campaign) {
            // Campaign templates support fixed HTTPS destinations.
            $content = preg_replace('~<a href="https://[a-z0-9.-]+(?::[0-9]+)?(?:[/?#][^"<>\s{}]*)?">|</a>~i', '', $content);
        }
        if (str_contains(preg_replace($markup, '', $content), '<')) {
            throw new StaffException('Use paragraphs, headings, lists, emphasis, or line breaks without attributes.', 422, 'html_body');
        }
        foreach (['subject', 'html_body', 'text_body'] as $field) {
            $allowed = ['{{member.name}}', '{{app.name}}'];
            if (!$campaign && $field !== 'subject') {
                $allowed[] = '{{message}}';
                if (!str_contains($input[$field], '{{message}}')) {
                    throw new StaffException('Include {{message}} to deliver the account instructions.', 422, $field);
                }
            }
            $rest = str_replace($allowed, '', $input[$field]);
            if (str_contains($rest, '{{') || str_contains($rest, '}}') || ($field === 'subject' && preg_match('/[\r\n]/', $rest))) {
                throw new StaffException('Check the variables and formatting.', 422, $field);
            }
        }
    }

    public static function send(User $user, object $template, string $message = '', ?string $unsubscribe = null): string
    {
        $text = ['{{app.name}}' => config('app.name'), '{{member.name}}' => $user->name];
        $html = array_map(fn($value) => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), $text);
        $html['{{message}}'] = $message;
        $text['{{message}}'] = html_entity_decode(strip_tags(preg_replace('~<br\s*/?>~i', "\n", $message)), ENT_QUOTES, 'UTF-8');
        $subject = strtr($template->subject, $text);
        $body = strtr($template->html_body, $html);
        $plain = strtr($template->text_body, $text);
        if ($unsubscribe !== null) {
            $body .= '<p><a href="' . htmlspecialchars($unsubscribe, ENT_QUOTES) . '">Unsubscribe from promotional email</a></p>';
            $plain .= "\n\nUnsubscribe from promotional email: $unsubscribe";
        }
        [$mail, $transport] = Transport::prepareMessage($user->email, $user->name, copies: $unsubscribe !== null);
        $mail->subject($subject)
            ->view('mails.account', compact('subject', 'body', 'user'));
        $mail->AltBody = $plain;
        if (!$mail->send()) {
            throw new \RuntimeException('Email delivery failed.');
        }
        return $transport;
    }
}
