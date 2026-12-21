<?php

namespace App\Services\Email;

use App\Services\Staff\StaffException;
use Spark\Facades\Hash;
use Spark\Utils\Mail;

final class Transport
{
    private static function configuration(?object $row): array
    {
        return $row ? json_decode(Hash::decrypt($row->configuration), true, flags: JSON_THROW_ON_ERROR) : config('mail');
    }

    private static function configuredMailer(?object $row, array $config): Mail
    {
        return $row ? new Mail($config) : app(Mail::class);
    }

    public static function mailer(): Mail
    {
        $row = query('email_transport')->where('id', 1)->first();
        return self::configuredMailer($row, self::configuration($row));
    }

    private static function addressMessage(Mail $mail, array $config, string $recipient, ?string $name, bool $copies): Mail
    {
        $mail->clearAllRecipients();
        $mail->to($recipient, $name);
        if ($copies) {
            foreach ($config['cc'] ?? [] as $address) {
                $mail->cc($address);
            }
            foreach ($config['bcc'] ?? [] as $address) {
                $mail->bcc($address);
            }
        }
        return $mail;
    }

    /** Prepare the recipient envelope and capture the transport used for this message. */
    public static function prepareMessage(string $recipient, ?string $name, bool $copies): array
    {
        $row = query('email_transport')->where('id', 1)->first();
        $config = self::configuration($row);
        $mail = self::addressMessage(self::configuredMailer($row, $config), $config, $recipient, $name, $copies);
        return [$mail, $config['transport']];
    }

    public static function sendTest(string $recipient): string
    {
        try {
            [$mail, $transport] = self::prepareMessage($recipient, null, copies: true);
            $mail->clearAttachments();
            $mail->clearCustomHeaders();
            $mail->AltBody = '';
            $mail->Timeout = 10;
            $sent = $mail->subject(config('app.name') . ' delivery test')
                ->body('This test email was sent from Email Studio to check the configured delivery settings.', false)
                ->send();
        } catch (\Throwable) {
            $sent = false;
        }
        if (!$sent) {
            throw new StaffException('The mail transport could not confirm the send. Check the delivery settings and mail server logs.');
        }
        return $transport;
    }

    public static function settings(): array
    {
        $row = query('email_transport')->where('id', 1)->first();
        $config = self::configuration($row);
        $smtp = $config['smtp'] ?? [];
        return [
            'transport' => $config['transport'], 'from_address' => $config['from']['address'],
            'from_name' => $config['from']['name'] ?? '', 'reply_address' => $config['reply']['address'] ?? '',
            'cc' => implode(', ', $config['cc'] ?? []), 'bcc' => implode(', ', $config['bcc'] ?? []),
            'reply_name' => $config['reply']['name'] ?? '', 'host' => $smtp['host'] ?? '',
            'port' => (string) ($smtp['port'] ?? 587), 'username' => $smtp['username'] ?? '',
            'encryption' => ($smtp['encryption'] ?? '') ?: 'none', 'password' => '',
            'version' => (int) ($row?->version ?? 0),
        ];
    }

    private static function addresses(string $field, ?string $list): array
    {
        if (trim($list ?? '') === '') {
            return [];
        }
        $addresses = [];
        foreach (explode(',', $list) as $item) {
            $address = trim($item, " \t");
            if (!filter_var($address, FILTER_VALIDATE_EMAIL) || preg_match('/[\r\n]/', $address)) {
                throw new StaffException('Enter valid email addresses separated by commas in ' . strtoupper($field) . '.', 422, $field);
            }
            $addresses[strtolower($address)] = $address;
        }
        return array_values($addresses);
    }

    public static function save(array $data): void
    {
        $row = query('email_transport')->where('id', 1)->lockForUpdate()->first();
        if ((int) $data['version'] !== (int) ($row?->version ?? 0)) {
            throw new StaffException('Delivery settings changed. Reload before saving.', 409);
        }
        $previous = self::configuration($row);
        $old = $previous['smtp'] ?? [];
        $cc = array_key_exists('cc', $data) ? self::addresses('cc', $data['cc']) : ($previous['cc'] ?? []);
        $bcc = array_key_exists('bcc', $data) ? self::addresses('bcc', $data['bcc']) : ($previous['bcc'] ?? []);
        if (array_intersect(array_map('strtolower', $cc), array_map('strtolower', $bcc))) {
            throw new StaffException('An address can appear in CC or BCC. Choose one field for each address.', 422, 'bcc');
        }
        $password = $data['password'] ?? '';
        $username = $data['username'] ?? '';
        if ($data['transport'] === 'smtp' && $username !== '' && $password === '') {
            if (($old['host'] ?? '') !== $data['host'] || ($old['username'] ?? '') !== $username
                || (int) ($old['port'] ?? 0) !== (int) $data['port'] || ($old['encryption'] ?? '') !== $data['encryption'] || empty($old['password'])) {
                throw new StaffException('Enter the password for this SMTP connection.', 422, 'password');
            }
            $password = $old['password'];
        }
        $config = [
            'transport' => $data['transport'], 'cc' => $cc, 'bcc' => $bcc,
            'from' => ['address' => $data['from_address'], 'name' => $data['from_name']],
            'reply' => empty($data['reply_address']) ? [] : ['address' => $data['reply_address'], 'name' => $data['reply_name'] ?? ''],
            'smtp' => ['host' => $data['host'] ?? '', 'port' => (int) $data['port'], 'username' => $username,
                'password' => $username === '' ? '' : $password, 'encryption' => $data['encryption']],
        ];
        query('email_transport')->upsert(['id' => 1, 'configuration' => Hash::encrypt(json_encode($config, JSON_THROW_ON_ERROR)),
            'version' => (int) $data['version'] + 1], ['id'], ['configuration', 'version']);
    }
}
