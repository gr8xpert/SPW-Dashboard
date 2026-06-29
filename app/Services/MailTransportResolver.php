<?php

namespace App\Services;

use App\Models\SmtpAccount;
use Illuminate\Support\Facades\Crypt;

/**
 * Resolves an SmtpAccount into a Laravel mailer name that can be used with
 * Mail::mailer($name). Registers per-account mailer config at runtime —
 * no service-provider boot wiring needed.
 *
 * Used by WidgetInquiryController to send inquiry email through the client's
 * own SMTP infrastructure instead of the shared smartpropertywidget.com mailer.
 * Aligning SPF/DKIM with the client's domain is what unblocks Gmail/Outlook
 * inbox placement.
 *
 * v1 supports transport='smtp' only. Every provider the user listed (SMTP2Go,
 * Gmail, O365, SendGrid, Mailgun, Postmark, AWS SES) ships an SMTP relay —
 * SMTP-only covers the deliverability problem in full. Native HTTPS API
 * transports can be added in v2; transport='api' rows throw a clear error today.
 */
class MailTransportResolver
{
    /**
     * Build per-request mailer config for the given SmtpAccount and return its name.
     * Caller passes the returned name to Mail::mailer($name)->...
     *
     * @throws \RuntimeException when the account is unusable (missing creds, decrypt
     *                          failure, unimplemented transport). Caller is expected
     *                          to catch and fall back to the global Mail facade.
     */
    public function resolve(SmtpAccount $account): string
    {
        $mailerName = 'runtime_smtp_' . $account->id;

        match ($account->transport ?? 'smtp') {
            'smtp'  => $this->registerSmtpMailer($account, $mailerName),
            'api'   => throw new \RuntimeException(
                "API transport not yet implemented for provider '{$account->provider}' " .
                "(account #{$account->id}). Use transport='smtp' with the provider's SMTP relay."
            ),
            default => throw new \RuntimeException(
                "Unknown transport '{$account->transport}' on smtp account #{$account->id}."
            ),
        };

        return $mailerName;
    }

    /**
     * Register a runtime mailer entry in config('mail.mailers.*') so Laravel's
     * MailManager picks it up next time Mail::mailer($name) is called.
     *
     * Config mutation is per PHP-process scope, so concurrent inquiry requests
     * for different clients don't collide. Each account gets a unique mailer
     * name keyed on its ID; on a hot reload of the same account in the same
     * request, the entry is simply overwritten.
     */
    protected function registerSmtpMailer(SmtpAccount $account, string $mailerName): void
    {
        if (empty($account->host) || empty($account->port)) {
            throw new \RuntimeException("SMTP account #{$account->id} missing host or port.");
        }

        $password = null;
        if (!empty($account->password_encrypted)) {
            try {
                $password = Crypt::decryptString($account->password_encrypted);
            } catch (\Throwable $e) {
                throw new \RuntimeException(
                    "Failed to decrypt SMTP password for account #{$account->id}: {$e->getMessage()}"
                );
            }
        }

        // Laravel mail config: encryption is the literal string Symfony expects
        // ('tls' / 'ssl' / null). Account model stores 'tls'/'ssl'/'none'.
        $encryption = $account->encryption ?: 'tls';
        if ($encryption === 'none') {
            $encryption = null;
        }

        config([
            "mail.mailers.{$mailerName}" => [
                'transport'  => 'smtp',
                'url'        => null,
                'host'       => $account->host,
                'port'       => (int) $account->port,
                'encryption' => $encryption,
                'username'   => $account->username,
                'password'   => $password,
                'timeout'    => 15,
                'local_domain' => env('MAIL_EHLO_DOMAIN'),
            ],
        ]);

        // MailManager caches resolved mailer instances internally. If the same
        // $mailerName was used earlier in this request with different creds
        // (rare — only if an account is edited mid-request), drop the cache.
        $manager = app('mail.manager');
        if (method_exists($manager, 'forgetMailers')) {
            $manager->forgetMailers();
        }
    }
}
