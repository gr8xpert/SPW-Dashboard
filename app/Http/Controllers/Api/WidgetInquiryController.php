<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\Contact;
use App\Models\ContactList;
use App\Models\Inquiry;
use App\Models\SmtpAccount;
use App\Services\MailTransportResolver;
use App\Services\WidgetSubscriptionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;

class WidgetInquiryController extends Controller
{
    public function __construct(
        protected WidgetSubscriptionService $subscriptionService,
        protected MailTransportResolver $mailTransportResolver,
    ) {}

    /**
     * POST /api/v1/widget/capture-inquiry
     *
     * Captures a property inquiry from the widget, validates reCAPTCHA,
     * sends email to owner, and creates/updates a contact in SmartMailer.
     */
    public function captureInquiry(Request $request): JsonResponse
    {
        $request->validate([
            'domain'         => 'required|string',
            'name'           => 'required|string|max:200',
            'email'          => 'required|email|max:320',
            'phone'          => 'nullable|string|max:50',
            'message'        => 'nullable|string|max:5000',
            'property_ref'   => 'nullable|string|max:100',
            'property_title' => 'nullable|string|max:500',
            'property_url'   => 'nullable|url|max:1000',
            'property_price' => 'nullable|string|max:100',
            'recaptchaToken' => 'nullable|string',
        ]);

        $client = $this->subscriptionService->findClientByDomain($request->domain);
        if (!$client) {
            return response()->json(['success' => false, 'error' => 'Unknown domain'], 404);
        }

        // Verify reCAPTCHA if configured
        $widgetConfig = $client->widget_config ?? [];
        $recaptchaSecretKey = $widgetConfig['recaptchaSecretKey'] ?? '';
        $recaptchaSiteKey = $widgetConfig['recaptchaSiteKey'] ?? '';

        if (!empty($recaptchaSecretKey) && !empty($recaptchaSiteKey)) {
            $recaptchaToken = $request->input('recaptchaToken', '');

            if (empty($recaptchaToken)) {
                return response()->json([
                    'success' => false,
                    'error' => 'Please complete the reCAPTCHA verification.'
                ], 400);
            }

            // Verify with Google
            $verifyResponse = Http::asForm()->post('https://www.google.com/recaptcha/api/siteverify', [
                'secret' => $recaptchaSecretKey,
                'response' => $recaptchaToken,
                'remoteip' => $request->ip(),
            ]);

            $verifyData = $verifyResponse->json();

            if (!($verifyData['success'] ?? false)) {
                Log::warning("reCAPTCHA verification failed for {$request->domain}", [
                    'error_codes' => $verifyData['error-codes'] ?? [],
                ]);
                return response()->json([
                    'success' => false,
                    'error' => 'reCAPTCHA verification failed. Please try again.'
                ], 400);
            }
        }

        // Debug logging
        Log::info("Processing inquiry for domain: {$request->domain}", [
            'client_id' => $client->id,
            'owner_email' => $client->owner_email ?? 'NOT SET',
            'cc_emails' => $client->widget_config['inquiryCcEmails'] ?? 'NONE',
            'user_email' => $request->email,
        ]);

        // Send email to owner
        $emailSent = $this->sendInquiryEmail($client, $request);
        if (!$emailSent) {
            Log::error("Failed to send inquiry email for {$request->domain}", [
                'owner_email' => $client->owner_email ?? 'NOT SET',
            ]);
        } else {
            Log::info("Owner inquiry email sent successfully for {$request->domain}");
        }

        // Send confirmation email to user
        $confirmationSent = $this->sendUserConfirmationEmail($client, $request);
        if (!$confirmationSent) {
            Log::warning("Failed to send confirmation email to user for {$request->domain}");
        } else {
            Log::info("User confirmation email sent successfully to {$request->email}");
        }

        // Parse name into first/last
        $nameParts = explode(' ', $request->name, 2);
        $firstName = $nameParts[0];
        $lastName = $nameParts[1] ?? '';

        // Create or update contact (one per email for email campaigns)
        $contact = Contact::updateOrCreate(
            ['client_id' => $client->id, 'email' => $request->email],
            [
                'first_name'    => $firstName,
                'last_name'     => $lastName,
                'phone'         => $request->phone,
                'status'        => 'subscribed',
                'source'        => 'widget_inquiry',
                'tags'          => json_encode(array_filter([
                    'widget-inquiry',
                    $request->property_ref ? 'property-' . $request->property_ref : null,
                ])),
                'custom_fields' => json_encode([
                    'last_inquiry_property' => $request->property_ref,
                    'last_inquiry_title'    => $request->property_title,
                    'last_inquiry_message'  => $request->message,
                    'last_inquiry_date'     => now()->toISOString(),
                ]),
            ]
        );

        // Create inquiry record (one per submission for tracking)
        $inquiry = Inquiry::create([
            'client_id'       => $client->id,
            'contact_id'      => $contact->id,
            'name'            => $request->name,
            'email'           => $request->email,
            'phone'           => $request->phone,
            'message'         => $request->message,
            'property_ref'    => $request->property_ref,
            'property_title'  => $request->property_title,
            'property_url'    => $request->property_url,
            'property_price'  => $request->property_price,
            'status'          => 'new',
            'source'          => 'widget',
            'ip_address'      => $request->ip(),
            'user_agent'      => substr($request->userAgent() ?? '', 0, 500),
        ]);

        // Add to "Widget Inquiries" list (auto-create if needed)
        $list = ContactList::firstOrCreate(
            ['client_id' => $client->id, 'name' => 'Widget Inquiries'],
            ['type' => 'static', 'description' => 'Contacts captured from widget inquiry forms']
        );

        $contact->lists()->syncWithoutDetaching([
            $list->id => ['client_id' => $client->id]
        ]);

        return response()->json([
            'success'    => true,
            'inquiry_id' => $inquiry->id,
            'contact_id' => $contact->id,
            'email_sent' => $emailSent,
            'message'    => 'Your inquiry has been sent successfully!',
        ]);
    }

    public function capturePdfLead(Request $request): JsonResponse
    {
        $request->validate([
            'domain'         => 'required|string',
            'name'           => 'required|string|max:200',
            'email'          => 'required|email|max:320',
            'phone'          => 'nullable|string|max:50',
            'property_ref'   => 'nullable|string|max:100',
            'property_title' => 'nullable|string|max:500',
            'property_url'   => 'nullable|url|max:1000',
            'property_price' => 'nullable|string|max:100',
            'pdf_url'        => 'required|url|max:1000',
            'recaptchaToken' => 'nullable|string',
        ]);

        $client = $this->subscriptionService->findClientByDomain($request->domain);
        if (!$client) {
            return response()->json(['success' => false, 'error' => 'Unknown domain'], 404);
        }

        $widgetConfig = $client->widget_config ?? [];
        if (empty($widgetConfig['pdfLeadCapture'])) {
            return response()->json([
                'success' => false,
                'error'   => 'PDF lead capture is not enabled for this client.',
            ], 403);
        }

        $recaptchaSecretKey = $widgetConfig['recaptchaSecretKey'] ?? '';
        $recaptchaSiteKey   = $widgetConfig['recaptchaSiteKey'] ?? '';
        if (!empty($recaptchaSecretKey) && !empty($recaptchaSiteKey)) {
            $recaptchaToken = $request->input('recaptchaToken', '');
            if (empty($recaptchaToken)) {
                return response()->json(['success' => false, 'error' => 'Please complete the reCAPTCHA verification.'], 400);
            }
            $verifyResponse = Http::asForm()->post('https://www.google.com/recaptcha/api/siteverify', [
                'secret'   => $recaptchaSecretKey,
                'response' => $recaptchaToken,
                'remoteip' => $request->ip(),
            ]);
            if (!($verifyResponse->json()['success'] ?? false)) {
                return response()->json(['success' => false, 'error' => 'reCAPTCHA verification failed.'], 400);
            }
        }

        $nameParts = explode(' ', $request->name, 2);
        $firstName = $nameParts[0];
        $lastName  = $nameParts[1] ?? '';

        $contact = Contact::updateOrCreate(
            ['client_id' => $client->id, 'email' => $request->email],
            [
                'first_name'    => $firstName,
                'last_name'     => $lastName,
                'phone'         => $request->phone,
                'status'        => 'subscribed',
                'source'        => 'widget_pdf_request',
                'tags'          => json_encode(array_filter([
                    'widget-pdf-request',
                    $request->property_ref ? 'property-' . $request->property_ref : null,
                ])),
                'custom_fields' => json_encode([
                    'last_pdf_property'  => $request->property_ref,
                    'last_pdf_title'     => $request->property_title,
                    'last_pdf_date'      => now()->toISOString(),
                ]),
            ]
        );

        $inquiry = Inquiry::create([
            'client_id'      => $client->id,
            'contact_id'     => $contact->id,
            'name'           => $request->name,
            'email'          => $request->email,
            'phone'          => $request->phone,
            'message'        => 'PDF brochure requested',
            'property_ref'   => $request->property_ref,
            'property_title' => $request->property_title,
            'property_url'   => $request->property_url,
            'property_price' => $request->property_price,
            'pdf_url'        => $request->pdf_url,
            'status'         => 'new',
            'source'         => 'widget',
            'type'           => 'pdf_request',
            'ip_address'     => $request->ip(),
            'user_agent'     => substr($request->userAgent() ?? '', 0, 500),
        ]);

        $list = ContactList::firstOrCreate(
            ['client_id' => $client->id, 'name' => 'Widget PDF Requests'],
            ['type' => 'static', 'description' => 'Contacts captured from widget PDF download form']
        );
        $contact->lists()->syncWithoutDetaching([$list->id => ['client_id' => $client->id]]);

        $signedUrl = URL::temporarySignedRoute(
            'widget.pdf.download',
            now()->addHours(24),
            ['inquiry' => $inquiry->id]
        );

        $emailSent = $this->sendPdfLinkEmail($client, $request, $signedUrl);
        if (!$emailSent) {
            Log::error("Failed to send PDF link email for {$client->domain}", ['inquiry_id' => $inquiry->id]);
        }

        $this->sendPdfRequestOwnerNotification($client, $request);

        return response()->json([
            'success'    => true,
            'inquiry_id' => $inquiry->id,
            'contact_id' => $contact->id,
            'email_sent' => $emailSent,
        ]);
    }

    public function downloadPdf(Request $request, int $inquiry): RedirectResponse
    {
        $row = Inquiry::withoutGlobalScopes()->where('id', $inquiry)->where('type', 'pdf_request')->first();
        if (!$row || empty($row->pdf_url)) {
            abort(404, 'PDF not found');
        }

        Log::info("PDF signed URL redirected", [
            'inquiry_id' => $row->id,
            'client_id'  => $row->client_id,
            'ip'         => $request->ip(),
        ]);

        return redirect()->away($row->pdf_url);
    }

    protected function sendPdfLinkEmail(Client $client, Request $request, string $signedUrl): bool
    {
        $widgetConfig = $client->widget_config ?? [];
        $branding = $widgetConfig['branding'] ?? [];
        $companyName = $branding['companyName'] ?? $client->company_name ?? 'Property Widget';
        $primaryColor = $branding['primaryColor'] ?? '#667eea';
        $emailHeaderColor = $branding['emailHeaderColor'] ?? $primaryColor;
        $logoUrl = $branding['logoUrl'] ?? '';
        $websiteUrl = $branding['websiteUrl'] ?? '';

        $account = $this->resolveInquirySmtpAccount($client);
        [$fromAddress, $fromName] = $this->resolveFromHeader($account, $branding, $companyName);

        $labels = $this->pdfEmailLabels($widgetConfig, $request->input('language'));

        $propertyTitle = $request->input('property_title', 'Property');
        $propertyRef   = $request->input('property_ref', '');
        $subject       = $labels['subject'] . ': ' . $propertyTitle . ($propertyRef ? " (Ref: {$propertyRef})" : '');
        $userName      = $request->input('name', '');
        $userEmail     = $request->input('email');

        try {
            $emailHtml = $this->buildPdfLinkEmailHtml([
                'name'             => $userName,
                'propertyTitle'    => $propertyTitle,
                'propertyRef'      => $propertyRef,
                'downloadUrl'      => $signedUrl,
                'companyName'      => $companyName,
                'primaryColor'     => $primaryColor,
                'emailHeaderColor' => $emailHeaderColor,
                'logoUrl'          => $logoUrl,
                'websiteUrl'       => $websiteUrl,
                'labels'           => $labels,
            ]);

            $closure = function ($mail) use ($userEmail, $userName, $subject, $fromAddress, $fromName) {
                $mail->from($fromAddress, $fromName)
                     ->to($userEmail, $userName)
                     ->subject($subject);
            };

            $this->sendWithFallback($client, $account, $emailHtml, $closure);
            return true;
        } catch (\Exception $e) {
            Log::error("Failed to send PDF link email", [
                'error' => $e->getMessage(),
                'smtp_account_id' => $account?->id,
            ]);
            return false;
        }
    }

    protected function sendPdfRequestOwnerNotification(Client $client, Request $request): bool
    {
        $ownerEmail = $client->owner_email;
        if (empty($ownerEmail)) {
            return false;
        }

        $widgetConfig = $client->widget_config ?? [];
        $branding = $widgetConfig['branding'] ?? [];
        $companyName = $branding['companyName'] ?? $client->company_name ?? 'Property Widget';
        $primaryColor = $branding['primaryColor'] ?? '#667eea';
        $emailHeaderColor = $branding['emailHeaderColor'] ?? $primaryColor;

        $account = $this->resolveInquirySmtpAccount($client);
        [$fromAddress, $fromName] = $this->resolveFromHeader($account, $branding, $companyName);

        $propertyTitle = $request->input('property_title', 'Property');
        $propertyRef   = $request->input('property_ref', '');
        $subject       = "New PDF Request: {$propertyTitle}" . ($propertyRef ? " (Ref: {$propertyRef})" : '');

        try {
            $emailHtml = $this->buildInquiryEmailHtml([
                'name'             => $request->input('name'),
                'email'            => $request->input('email'),
                'phone'            => $request->input('phone', ''),
                'message'          => 'PDF brochure requested by visitor.',
                'propertyRef'      => $propertyRef,
                'propertyTitle'    => $propertyTitle,
                'propertyUrl'      => $request->input('property_url', ''),
                'propertyPrice'    => $request->input('property_price', ''),
                'companyName'      => $companyName,
                'primaryColor'     => $primaryColor,
                'emailHeaderColor' => $emailHeaderColor,
                'logoUrl'          => $branding['logoUrl'] ?? '',
                'websiteUrl'       => $branding['websiteUrl'] ?? '',
            ]);

            $closure = function ($mail) use ($ownerEmail, $request, $subject, $fromAddress, $fromName) {
                $mail->from($fromAddress, $fromName)
                     ->to($ownerEmail)
                     ->replyTo($request->input('email'), $request->input('name'))
                     ->subject($subject);
            };

            $this->sendWithFallback($client, $account, $emailHtml, $closure);
            return true;
        } catch (\Exception $e) {
            Log::error("Failed to send PDF owner notification", ['error' => $e->getMessage()]);
            return false;
        }
    }

    protected function pdfEmailLabels(array $widgetConfig, ?string $language): array
    {
        $overrides = $widgetConfig['labelOverrides'][$language ?? 'en_US'] ?? [];

        return [
            'subject' => $overrides['pdf_lead_email_subject']     ?? 'Your requested brochure',
            'intro'   => $overrides['pdf_lead_email_intro']       ?? 'Thanks for your interest. Click the button below to download the brochure:',
            'button'  => $overrides['pdf_lead_email_button']      ?? 'Download Brochure',
            'expiry'  => $overrides['pdf_lead_email_expiry_note'] ?? 'This link will expire in 24 hours for security.',
        ];
    }

    protected function buildPdfLinkEmailHtml(array $data): string
    {
        $name             = e($data['name']);
        $propertyTitle    = e($data['propertyTitle']);
        $propertyRef      = e($data['propertyRef']);
        $downloadUrl      = e($data['downloadUrl']);
        $companyName      = e($data['companyName']);
        $primaryColor     = $data['primaryColor'];
        $emailHeaderColor = $data['emailHeaderColor'];
        $logoUrl          = $data['logoUrl'];
        $websiteUrl       = $data['websiteUrl'];
        $labels           = $data['labels'];

        $intro  = e($labels['intro']);
        $button = e($labels['button']);
        $expiry = e($labels['expiry']);

        $logoHtml = $logoUrl
            ? "<img src=\"{$logoUrl}\" alt=\"{$companyName}\" style=\"max-width:180px;max-height:60px;margin-bottom:15px;display:block;margin-left:auto;margin-right:auto;\">"
            : ($companyName ? "<p style=\"margin:0 0 5px;font-size:14px;color:#ffffff;\">{$companyName}</p>" : '');

        $refHtml = $propertyRef
            ? "<p style=\"margin:0 0 8px;font-size:14px;color:#666;\">Reference: {$propertyRef}</p>"
            : '';

        $displayWebsiteUrl = $websiteUrl ? preg_replace('/^https?:\/\//', '', $websiteUrl) : '';
        $websiteLinkUrl    = $websiteUrl ?: '#';

        return <<<HTML
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
</head>
<body style="margin:0;padding:0;font-family:Arial,sans-serif;line-height:1.6;color:#333333;background-color:#f4f4f4;">
    <table role="presentation" cellpadding="0" cellspacing="0" width="100%" style="background-color:#f4f4f4;">
        <tr>
            <td align="center" style="padding:20px;">
                <table role="presentation" cellpadding="0" cellspacing="0" width="600" style="max-width:600px;background-color:#ffffff;">
                    <tr>
                        <td bgcolor="{$emailHeaderColor}" style="background-color:{$emailHeaderColor};padding:30px 20px;text-align:center;">
                            {$logoHtml}
                            <h2 style="margin:0;color:#ffffff;font-size:22px;font-family:Arial,sans-serif;">{$propertyTitle}</h2>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:30px 20px;">
                            <p style="margin:0 0 16px;font-size:16px;color:#333;">Hi {$name},</p>
                            <p style="margin:0 0 20px;font-size:14px;color:#555;">{$intro}</p>
                            {$refHtml}
                            <table role="presentation" cellpadding="0" cellspacing="0" style="margin:20px auto;">
                                <tr>
                                    <td bgcolor="{$primaryColor}" style="background-color:{$primaryColor};border-radius:5px;">
                                        <a href="{$downloadUrl}" style="display:inline-block;padding:14px 28px;color:#ffffff;text-decoration:none;font-size:15px;font-weight:bold;">{$button}</a>
                                    </td>
                                </tr>
                            </table>
                            <p style="margin:20px 0 0;font-size:12px;color:#999;text-align:center;">{$expiry}</p>
                        </td>
                    </tr>
                    <tr>
                        <td bgcolor="#f0f0f0" style="background-color:#f0f0f0;padding:20px;text-align:center;font-size:12px;color:#777777;">
                            {$companyName}<br>
                            <a href="{$websiteLinkUrl}" style="color:{$primaryColor};">{$displayWebsiteUrl}</a>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
HTML;
    }

    /**
     * Send inquiry email to the property owner.
     */
    protected function sendInquiryEmail(Client $client, Request $request): bool
    {
        $ownerEmail = $client->owner_email;
        if (empty($ownerEmail)) {
            return false;
        }

        // Additional CC recipients from widget config
        $widgetConfig = $client->widget_config ?? [];
        $ccEmails = [];
        $ccString = $widgetConfig['inquiryCcEmails'] ?? '';
        if (!empty($ccString)) {
            $ccEmails = array_filter(array_map('trim', explode(',', $ccString)), function ($e) {
                return filter_var($e, FILTER_VALIDATE_EMAIL);
            });
        }

        $widgetConfig = $client->widget_config ?? [];
        $branding = $widgetConfig['branding'] ?? [];
        $companyName = $branding['companyName'] ?? $client->company_name ?? 'Property Widget';
        $primaryColor = $branding['primaryColor'] ?? '#667eea';
        $emailHeaderColor = $branding['emailHeaderColor'] ?? $primaryColor;
        $logoUrl = $branding['logoUrl'] ?? '';
        $websiteUrl = $branding['websiteUrl'] ?? '';

        // Determine From address + name. Per-client SMTP account (if configured)
        // overrides the global MAIL_FROM_ADDRESS so SPF/DKIM align with the client
        // domain — this is the whole point of per-client SMTP (deliverability).
        $account = $this->resolveInquirySmtpAccount($client);
        [$fromAddress, $fromName] = $this->resolveFromHeader($account, $branding, $companyName);

        $name = $request->input('name');
        $email = $request->input('email');
        $phone = $request->input('phone', '');
        $message = $request->input('message', '');
        $propertyRef = $request->input('property_ref', '');
        $propertyTitle = $request->input('property_title', 'Property');
        $propertyUrl = $request->input('property_url', '');
        $propertyPrice = $request->input('property_price', '');

        $subject = "Property Inquiry: {$propertyTitle}" . ($propertyRef ? " (Ref: {$propertyRef})" : '');

        try {
            $emailHtml = $this->buildInquiryEmailHtml([
                'name' => $name,
                'email' => $email,
                'phone' => $phone,
                'message' => $message,
                'propertyRef' => $propertyRef,
                'propertyTitle' => $propertyTitle,
                'propertyUrl' => $propertyUrl,
                'propertyPrice' => $propertyPrice,
                'companyName' => $companyName,
                'primaryColor' => $primaryColor,
                'emailHeaderColor' => $emailHeaderColor,
                'logoUrl' => $logoUrl,
                'websiteUrl' => $websiteUrl,
            ]);

            $closure = function ($mail) use ($ownerEmail, $ccEmails, $email, $name, $subject, $fromAddress, $fromName) {
                $mail->from($fromAddress, $fromName)
                     ->to($ownerEmail)
                     ->replyTo($email, $name)
                     ->subject($subject);
                foreach ($ccEmails as $cc) {
                    $mail->cc($cc);
                }
            };

            $this->sendWithFallback($client, $account, $emailHtml, $closure);

            Log::info("Inquiry sent for {$client->domain}", [
                'to' => $ownerEmail,
                'cc' => $ccEmails,
                'from' => $email,
                'smtp_account_id' => $account?->id,
                'property_ref' => $propertyRef,
            ]);

            return true;
        } catch (\Exception $e) {
            Log::error("Failed to send inquiry for {$client->domain}", [
                'error' => $e->getMessage(),
                'smtp_account_id' => $account?->id,
            ]);
            return false;
        }
    }

    /**
     * Send confirmation email to the user who submitted the inquiry.
     */
    protected function sendUserConfirmationEmail(Client $client, Request $request): bool
    {
        $userEmail = $request->input('email');
        if (empty($userEmail)) {
            return false;
        }

        $widgetConfig = $client->widget_config ?? [];
        $branding = $widgetConfig['branding'] ?? [];
        $companyName = $branding['companyName'] ?? $client->company_name ?? 'Property Widget';
        $primaryColor = $branding['primaryColor'] ?? '#667eea';
        $emailHeaderColor = $branding['emailHeaderColor'] ?? $primaryColor;
        $logoUrl = $branding['logoUrl'] ?? '';
        $websiteUrl = $branding['websiteUrl'] ?? '';

        // Same per-client SMTP routing as the owner email — aligns From with client
        // domain so the auto-confirm doesn't land in the visitor's spam folder either.
        $account = $this->resolveInquirySmtpAccount($client);
        [$fromAddress, $fromName] = $this->resolveFromHeader($account, $branding, $companyName);

        $name = $request->input('name');
        $propertyTitle = $request->input('property_title', 'Property');
        $propertyRef = $request->input('property_ref', '');
        $propertyUrl = $request->input('property_url', '');

        $subject = "Your Inquiry: {$propertyTitle}" . ($propertyRef ? " (Ref: {$propertyRef})" : '');

        try {
            $emailHtml = $this->buildUserConfirmationEmailHtml([
                'name' => $name,
                'propertyTitle' => $propertyTitle,
                'propertyRef' => $propertyRef,
                'propertyUrl' => $propertyUrl,
                'companyName' => $companyName,
                'primaryColor' => $primaryColor,
                'emailHeaderColor' => $emailHeaderColor,
                'logoUrl' => $logoUrl,
                'websiteUrl' => $websiteUrl,
                'ownerEmail' => $client->owner_email,
            ]);

            $closure = function ($mail) use ($userEmail, $name, $subject, $fromAddress, $fromName) {
                $mail->from($fromAddress, $fromName)
                     ->to($userEmail, $name)
                     ->subject($subject);
            };

            $this->sendWithFallback($client, $account, $emailHtml, $closure);

            Log::info("Confirmation email sent for inquiry", [
                'to' => $userEmail,
                'smtp_account_id' => $account?->id,
                'property_ref' => $propertyRef,
            ]);

            return true;
        } catch (\Exception $e) {
            Log::error("Failed to send confirmation email", [
                'error' => $e->getMessage(),
                'smtp_account_id' => $account?->id,
            ]);
            return false;
        }
    }

    /**
     * Resolve the SmtpAccount this client uses for inquiry mail, or null to
     * fall back to the global env mailer (current behaviour, preserved for
     * every client that hasn't configured per-client SMTP).
     */
    protected function resolveInquirySmtpAccount(Client $client): ?SmtpAccount
    {
        $account = $client->inquirySmtpAccount;

        // Sanity: only use accounts marked for inquiry use. Prevents accidentally
        // sending an inquiry through a campaign-only relay that may rate-limit.
        if ($account && !in_array($account->purpose ?? 'both', ['inquiry', 'both'], true)) {
            Log::warning("Client {$client->domain} points at smtp_account #{$account->id} with purpose='{$account->purpose}' — ignoring for inquiries");
            return null;
        }

        return $account;
    }

    /**
     * Build the From address and display name to use on the outgoing email.
     *
     * If a per-client SMTP account is configured AND provides a from_email,
     * we use it — that's what aligns SPF/DKIM with the client's sending
     * domain. Otherwise fall back to the existing per-client display name
     * over global MAIL_FROM_ADDRESS behaviour.
     *
     * @return array{0:string,1:string} [fromAddress, fromName]
     */
    protected function resolveFromHeader(?SmtpAccount $account, array $branding, string $companyName): array
    {
        $fromName = trim((string)($branding['inquiryFromName'] ?? ''));
        $fromName = preg_replace('/[\r\n\t]+/', ' ', $fromName);

        if ($account) {
            $fromAddress = $account->from_email
                ?: (string) config('mail.from.address', 'noreply@smartpropertywidget.com');
            if ($fromName === '') {
                $fromName = $account->from_name
                    ?: ($companyName !== 'Property Widget' ? $companyName : (string) config('mail.from.name', 'Smart Property Widget'));
            }
        } else {
            $fromAddress = (string) config('mail.from.address', 'noreply@smartpropertywidget.com');
            if ($fromName === '') {
                $fromName = $companyName !== 'Property Widget'
                    ? $companyName
                    : (string) config('mail.from.name', 'Smart Property Widget');
            }
        }

        return [$fromAddress, $fromName];
    }

    /**
     * Try to send via the client's SMTP account; fall back to the global mailer
     * if resolving or sending through it fails. User selected "fallback + log"
     * during planning — visitor never sees the failure, admin debugs from logs.
     *
     * @throws \Throwable when even the fallback global mailer fails (caller catches)
     */
    protected function sendWithFallback(Client $client, ?SmtpAccount $account, string $emailHtml, \Closure $closure): void
    {
        if ($account) {
            try {
                $mailerName = $this->mailTransportResolver->resolve($account);
                Mail::mailer($mailerName)->html($emailHtml, $closure);
                return;
            } catch (\Throwable $e) {
                Log::warning("Per-client SMTP send failed for {$client->domain}, falling back to global", [
                    'smtp_account_id' => $account->id,
                    'error' => $e->getMessage(),
                ]);
                // fall through to global
            }
        }

        Mail::html($emailHtml, $closure);
    }

    /**
     * Build HTML confirmation email for user.
     */
    protected function buildUserConfirmationEmailHtml(array $data): string
    {
        $name = e($data['name']);
        $propertyTitle = e($data['propertyTitle']);
        $propertyRef = e($data['propertyRef']);
        $propertyUrl = e($data['propertyUrl']);
        $companyName = e($data['companyName']);
        $primaryColor = $data['primaryColor'];
        $emailHeaderColor = $data['emailHeaderColor'];
        $logoUrl = $data['logoUrl'];
        $websiteUrl = $data['websiteUrl'];

        $logoHtml = $logoUrl
            ? "<img src=\"{$logoUrl}\" alt=\"{$companyName}\" style=\"max-width:180px;max-height:60px;margin-bottom:15px;display:block;margin-left:auto;margin-right:auto;\">"
            : ($companyName ? "<p style=\"margin:0 0 5px;font-size:14px;color:#ffffff;\">{$companyName}</p>" : '');

        $propertyRefHtml = $propertyRef ? "<p style=\"margin:0;font-size:14px;color:#666;\">Reference: {$propertyRef}</p>" : '';

        $propertyUrlButton = $propertyUrl ? "
            <table role=\"presentation\" cellpadding=\"0\" cellspacing=\"0\" style=\"margin:20px auto;\">
                <tr>
                    <td bgcolor=\"{$primaryColor}\" style=\"background-color:{$primaryColor};border-radius:5px;\">
                        <a href=\"{$propertyUrl}\" style=\"display:inline-block;padding:12px 25px;color:#ffffff;text-decoration:none;font-size:14px;font-weight:bold;\">View Property</a>
                    </td>
                </tr>
            </table>" : '';

        $displayWebsiteUrl = $websiteUrl ? preg_replace('/^https?:\/\//', '', $websiteUrl) : '';
        $websiteLinkUrl = $websiteUrl ?: '#';

        return <<<HTML
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
</head>
<body style="margin:0;padding:0;font-family:Arial,sans-serif;line-height:1.6;color:#333333;background-color:#f4f4f4;">
    <table role="presentation" cellpadding="0" cellspacing="0" width="100%" style="background-color:#f4f4f4;">
        <tr>
            <td align="center" style="padding:20px;">
                <table role="presentation" cellpadding="0" cellspacing="0" width="600" style="max-width:600px;background-color:#ffffff;">
                    <!-- Header -->
                    <tr>
                        <td bgcolor="{$emailHeaderColor}" style="background-color:{$emailHeaderColor};padding:30px 20px;text-align:center;">
                            {$logoHtml}
                            <h2 style="margin:0;color:#ffffff;font-size:24px;font-family:Arial,sans-serif;">Thank You for Your Inquiry</h2>
                        </td>
                    </tr>
                    <!-- Content -->
                    <tr>
                        <td style="padding:30px 20px;">
                            <p style="margin:0 0 20px;font-size:16px;color:#333;">Dear {$name},</p>

                            <p style="margin:0 0 20px;font-size:14px;color:#555;">
                                Thank you for your inquiry about <strong>{$propertyTitle}</strong>. We have received your message and will get back to you as soon as possible.
                            </p>

                            {$propertyRefHtml}
                            {$propertyUrlButton}

                            <p style="margin:20px 0;font-size:14px;color:#555;">
                                If you have any urgent questions, please don't hesitate to contact us directly.
                            </p>

                            <p style="margin:20px 0 0;font-size:14px;color:#333;">
                                Best regards,<br>
                                <strong>{$companyName}</strong>
                            </p>
                        </td>
                    </tr>
                    <!-- Footer -->
                    <tr>
                        <td bgcolor="#f0f0f0" style="background-color:#f0f0f0;padding:20px;text-align:center;font-size:12px;color:#777777;">
                            This is an automated confirmation email.<br>
                            <a href="{$websiteLinkUrl}" style="color:{$primaryColor};">{$displayWebsiteUrl}</a>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
HTML;
    }

    /**
     * Build HTML email for inquiry.
     */
    protected function buildInquiryEmailHtml(array $data): string
    {
        $name = e($data['name']);
        $email = e($data['email']);
        $phone = e($data['phone']);
        $message = nl2br(e($data['message']));
        $propertyRef = e($data['propertyRef']);
        $propertyTitle = e($data['propertyTitle']);
        $propertyUrl = e($data['propertyUrl']);
        $propertyPrice = e($data['propertyPrice']);
        $companyName = e($data['companyName']);
        $primaryColor = $data['primaryColor'];
        $emailHeaderColor = $data['emailHeaderColor'];
        $logoUrl = $data['logoUrl'];
        $websiteUrl = $data['websiteUrl'];

        $logoHtml = $logoUrl
            ? "<img src=\"{$logoUrl}\" alt=\"{$companyName}\" style=\"max-width:180px;max-height:60px;margin-bottom:15px;display:block;margin-left:auto;margin-right:auto;\">"
            : ($companyName ? "<p style=\"margin:0 0 5px;font-size:14px;color:#ffffff;\">{$companyName}</p>" : '');

        $propertyRefHtml = $propertyRef ? "<p style=\"margin:0 0 8px;font-size:14px;color:#333;\"><strong>Reference:</strong> {$propertyRef}</p>" : '';
        $propertyPriceHtml = $propertyPrice ? "<p style=\"margin:0 0 8px;font-size:14px;color:#333;\"><strong>Price:</strong> {$propertyPrice}</p>" : '';

        $propertyUrlButton = $propertyUrl ? "
            <table role=\"presentation\" cellpadding=\"0\" cellspacing=\"0\" style=\"margin-top:10px;\">
                <tr>
                    <td bgcolor=\"{$primaryColor}\" style=\"background-color:{$primaryColor};border-radius:5px;\">
                        <a href=\"{$propertyUrl}\" style=\"display:inline-block;padding:10px 20px;color:#ffffff;text-decoration:none;font-size:14px;\">View Property</a>
                    </td>
                </tr>
            </table>" : '';

        $phoneRowHtml = $phone ? "
            <tr>
                <td style=\"padding:10px 0;\">
                    <strong style=\"color:#555;font-size:13px;\">Phone</strong><br>
                    <a href=\"tel:{$phone}\" style=\"color:{$primaryColor};font-size:14px;\">{$phone}</a>
                </td>
            </tr>" : '';

        $messageHtml = $message ? "
            <h3 style=\"margin:0 0 15px;font-size:16px;color:#333;\">Message</h3>
            <table role=\"presentation\" cellpadding=\"0\" cellspacing=\"0\" width=\"100%\">
                <tr>
                    <td style=\"background-color:#fff9e6;padding:15px;border-left:4px solid #f39c12;font-size:14px;color:#555;\">
                        {$message}
                    </td>
                </tr>
            </table>" : '';

        $displayWebsiteUrl = $websiteUrl ? preg_replace('/^https?:\/\//', '', $websiteUrl) : 'smartpropertywidget.com';
        $websiteLinkUrl = $websiteUrl ?: 'https://smartpropertywidget.com';

        return <<<HTML
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
</head>
<body style="margin:0;padding:0;font-family:Arial,sans-serif;line-height:1.6;color:#333333;background-color:#f4f4f4;">
    <table role="presentation" cellpadding="0" cellspacing="0" width="100%" style="background-color:#f4f4f4;">
        <tr>
            <td align="center" style="padding:20px;">
                <table role="presentation" cellpadding="0" cellspacing="0" width="600" style="max-width:600px;background-color:#ffffff;">
                    <!-- Header -->
                    <tr>
                        <td bgcolor="{$emailHeaderColor}" style="background-color:{$emailHeaderColor};padding:30px 20px;text-align:center;">
                            {$logoHtml}
                            <h2 style="margin:0;color:#ffffff;font-size:24px;font-family:Arial,sans-serif;">New Property Inquiry</h2>
                        </td>
                    </tr>
                    <!-- Content -->
                    <tr>
                        <td bgcolor="#f9f9f9" style="background-color:#f9f9f9;padding:20px;">
                            <!-- Property Info -->
                            <table role="presentation" cellpadding="0" cellspacing="0" width="100%" style="margin-bottom:20px;border:1px solid #e0e0e0;">
                                <tr>
                                    <td bgcolor="#ffffff" style="background-color:#ffffff;padding:15px;border-left:4px solid {$primaryColor};">
                                        <h3 style="margin:0 0 15px;font-size:16px;color:#333;">Property Details</h3>
                                        <p style="margin:0 0 8px;font-size:14px;color:#333;"><strong>Title:</strong> {$propertyTitle}</p>
                                        {$propertyRefHtml}
                                        {$propertyPriceHtml}
                                        {$propertyUrlButton}
                                    </td>
                                </tr>
                            </table>

                            <!-- Contact Information -->
                            <h3 style="margin:0 0 15px;font-size:16px;color:#333;">Contact Information</h3>
                            <table role="presentation" cellpadding="0" cellspacing="0" width="100%" style="margin-bottom:15px;">
                                <tr>
                                    <td style="padding:10px 0;border-bottom:1px solid #eee;">
                                        <strong style="color:#555;font-size:13px;">Name</strong><br>
                                        <span style="color:#333;font-size:14px;">{$name}</span>
                                    </td>
                                </tr>
                                <tr>
                                    <td style="padding:10px 0;border-bottom:1px solid #eee;">
                                        <strong style="color:#555;font-size:13px;">Email</strong><br>
                                        <a href="mailto:{$email}" style="color:{$primaryColor};font-size:14px;">{$email}</a>
                                    </td>
                                </tr>
                                {$phoneRowHtml}
                            </table>

                            {$messageHtml}
                        </td>
                    </tr>
                    <!-- Footer -->
                    <tr>
                        <td bgcolor="#f0f0f0" style="background-color:#f0f0f0;padding:20px;text-align:center;font-size:12px;color:#777777;">
                            This inquiry was sent via {$companyName}<br>
                            <a href="{$websiteLinkUrl}" style="color:{$primaryColor};">{$displayWebsiteUrl}</a>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
HTML;
    }
}
