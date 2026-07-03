<?php

namespace App\Http\Controllers\Client;

use App\Http\Controllers\Controller;
use App\Models\Contact;
use App\Models\Inquiry;
use App\Models\SmtpAccount;
use App\Services\MailTransportResolver;
use App\Services\WidgetAnalyticsService;
use App\Services\WidgetSubscriptionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

class WidgetDashboardController extends Controller
{
    public function __construct(
        protected WidgetSubscriptionService $subscriptionService,
        protected WidgetAnalyticsService $analyticsService,
    ) {}

    /**
     * Widget status overview.
     */
    public function index()
    {
        $client = auth()->user()->client;
        $client->load('plan');

        $subscriptionInfo = null;
        if ($client->domain) {
            $subscriptionInfo = $this->subscriptionService->checkSubscription($client->domain);
        }

        // Build plan features list
        $features = [];
        if ($client->plan) {
            $planFeatures = $client->plan->features ?? [];

            // Standard widget features
            $featureDefinitions = [
                'widget_included' => 'Property Search Widget',
                'ai_search_enabled' => 'AI-Powered Search',
                'multi_language' => 'Multi-Language Support',
                'custom_branding' => 'Custom Branding',
                'analytics' => 'Widget Analytics',
                'inquiry_forms' => 'Inquiry Forms',
                'wishlist' => 'Wishlist Feature',
                'currency_converter' => 'Currency Converter',
                'map_view' => 'Map View',
                'pdf_downloads' => 'PDF Downloads',
            ];

            foreach ($featureDefinitions as $key => $name) {
                // Check plan-level booleans first, then features array
                $enabled = false;
                if ($key === 'widget_included') {
                    $enabled = $client->plan->widget_included ?? false;
                } elseif ($key === 'ai_search_enabled') {
                    $enabled = $client->plan->ai_search_enabled ?? false;
                } else {
                    $enabled = $planFeatures[$key] ?? false;
                }

                $features[] = ['name' => $name, 'enabled' => $enabled];
            }
        }

        // Fetch quick stats from analytics (last 30 days)
        $stats = [
            'searches' => 0,
            'views' => 0,
            'inquiries' => 0,
            'ai_searches' => 0,
        ];

        if ($client->domain) {
            $analyticsData = $this->analyticsService->getAllAnalytics($client->domain, '30');
            if (empty($analyticsData['error'])) {
                $summary = $analyticsData['summary']['stats'] ?? [];
                $stats = [
                    'searches' => $summary['searches'] ?? 0,
                    'views' => $summary['property_views'] ?? 0,
                    'inquiries' => $summary['inquiries'] ?? 0,
                    'ai_searches' => $summary['ai_searches'] ?? 0,
                ];
            }
        }

        return view('client.widget.index', compact('client', 'subscriptionInfo', 'features', 'stats'));
    }

    /**
     * Widget analytics: property views, searches, inquiry conversions.
     * Fetches real data from the RealtysoftV3 PHP analytics API.
     */
    public function analytics(Request $request)
    {
        $client = auth()->user()->client;
        $period = $request->input('period', '30');

        if (!$client->domain) {
            return view('client.widget.analytics', [
                'stats'            => [],
                'chartData'        => ['labels' => [], 'searches' => [], 'views' => [], 'inquiries' => []],
                'topLocations'     => [],
                'topPropertyTypes' => [],
                'topProperties'    => [],
                'allProperties'    => [],
                'period'           => $period,
                'apiDown'          => false,
            ]);
        }

        $data = $this->analyticsService->getAllAnalytics($client->domain, $period);
        $apiDown = $data['error'] ?? false;

        // Map summary response to stat card values
        $summary = $data['summary']['stats'] ?? [];
        $totalViews = $summary['property_views'] ?? 0;
        $totalInquiries = $summary['inquiries'] ?? 0;
        $conversionRate = $totalViews > 0 ? round(($totalInquiries / $totalViews) * 100, 1) : 0;

        $stats = [
            'searches'       => $summary['searches'] ?? 0,
            'property_views' => $summary['property_views'] ?? 0,
            'card_clicks'    => $summary['card_clicks'] ?? 0,
            'wishlist_adds'  => $summary['wishlist_adds'] ?? 0,
            'inquiries'      => $totalInquiries,
            'pdf_downloads'  => $summary['pdf_downloads'] ?? 0,
            'video_views'    => $summary['video_views'] ?? 0,
            'tour_views'     => $summary['tour_views'] ?? 0,
            'conversion_rate' => $conversionRate,
            'unique_sessions' => $data['summary']['unique_sessions'] ?? 0,
            'total_events'    => $data['summary']['total_events'] ?? 0,
        ];

        // Map trends response for Chart.js
        $trends = $data['trends'] ?? [];
        $chartData = [
            'labels'    => $trends['labels'] ?? [],
            'searches'  => $trends['datasets']['searches'] ?? [],
            'views'     => $trends['datasets']['property_views'] ?? [],
            'inquiries' => $trends['datasets']['inquiries'] ?? [],
        ];

        // Get all properties and top 10
        $allProperties = $data['properties']['properties'] ?? [];
        $topProperties = array_slice($allProperties, 0, 10);

        // Map search insights
        $searchData = $data['searches'] ?? [];
        $totalSearchCount = $searchData['total_searches'] ?? 1;

        $topLocations = collect($searchData['top_locations'] ?? [])
            ->map(fn ($count, $name) => [
                'name'       => $name,
                'count'      => $count,
                'percentage' => $totalSearchCount > 0 ? round(($count / $totalSearchCount) * 100, 1) : 0,
            ])
            ->values()
            ->take(10)
            ->all();

        $topPropertyTypes = collect($searchData['top_property_types'] ?? [])
            ->map(fn ($count, $name) => [
                'name'       => $name,
                'count'      => $count,
                'percentage' => $totalSearchCount > 0 ? round(($count / $totalSearchCount) * 100, 1) : 0,
            ])
            ->values()
            ->take(10)
            ->all();

        // Debug: ensure allProperties is set
        $debugInfo = [
            'allPropertiesCount' => count($allProperties),
            'topPropertiesCount' => count($topProperties),
            'domain' => $client->domain,
        ];

        return view('client.widget.analytics', compact(
            'stats', 'chartData', 'topLocations', 'topPropertyTypes', 'topProperties', 'allProperties', 'period', 'apiDown', 'debugInfo'
        ));
    }

    /**
     * Widget setup: license key, domain, WordPress instructions.
     */
    public function setup()
    {
        $client = auth()->user()->client;
        $client->load('licenseKeys');

        $licenseKey = $client->licenseKeys->first()?->key ?? '';
        $subscription = $client;
        $pluginVersion = '1.0.0';
        $settings = [
            'primary_color' => $client->primary_color ?? '#2563EB',
            'default_view'  => $client->default_view ?? 'grid',
            'per_page'      => $client->per_page ?? 24,
        ];

        return view('client.widget.setup', compact(
            'client', 'licenseKey', 'subscription', 'pluginVersion', 'settings'
        ));
    }

    /**
     * Inquiries captured from widget forms.
     */
    public function inquiryContacts(Request $request)
    {
        $client = auth()->user()->client;

        $query = Inquiry::where('client_id', $client->id)
            ->orderByDesc('created_at');

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%")
                    ->orWhere('property_title', 'like', "%{$search}%");
            });
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('date_from')) {
            $query->whereDate('created_at', '>=', $request->date_from);
        }

        $contacts = $query->paginate(25);

        // Map Inquiry fields to what the view expects (property_address is an accessor)
        $contacts->getCollection()->transform(function ($inquiry) {
            $inquiry->property_address = $inquiry->property_title;
            return $inquiry;
        });

        return view('client.widget.inquiry-contacts', compact('contacts'));
    }

    /**
     * Download the WordPress plugin ZIP.
     */
    public function downloadPlugin()
    {
        $pluginPath = resource_path('downloads/realtysoft-connector.zip');

        if (!file_exists($pluginPath)) {
            return back()->with('error', 'Plugin file not available. Please contact support.');
        }

        return response()->download($pluginPath, 'realtysoft-connector.zip');
    }

    /**
     * Update widget appearance settings.
     */
    public function updateSettings(Request $request)
    {
        $request->validate([
            'primary_color' => 'nullable|string|max:7',
            'default_view'  => 'nullable|in:grid,list,map',
            'per_page'      => 'nullable|in:12,24,36,48',
        ]);

        $client = auth()->user()->client;
        $client->update($request->only(['primary_color', 'default_view', 'per_page']));

        return back()->with('success', 'Widget settings updated.');
    }

    /**
     * Show widget configuration page.
     */
    public function config()
    {
        $client = auth()->user()->client;
        $config = $client->widget_config ?? [];

        // Inquiry-eligible SMTP accounts (campaign-only ones hidden).
        // TenantScope auto-filters by client_id for non-super-admin users.
        $inquirySmtpAccounts = SmtpAccount::whereIn('purpose', ['inquiry', 'both'])
            ->orderBy('name')
            ->get();

        return view('client.widget.config', compact('client', 'config', 'inquirySmtpAccounts'));
    }

    /**
     * Save widget configuration.
     */
    public function saveConfig(Request $request)
    {
        $request->validate([
            'enableAiSearch' => 'nullable',
            'enableMapView' => 'nullable',
            'enableCurrencyConverter' => 'nullable',
            'enableWishlist' => 'nullable',
            'pdfLeadCapture' => 'nullable',
            'baseCurrency' => 'nullable|string|max:3',
            'availableCurrencies' => 'nullable|array',
            'availableCurrencies.*' => 'string|max:3',
            'companyName' => 'nullable|string|max:255',
            'websiteUrl' => 'nullable|url|max:500',
            'logoUrl' => 'nullable|url|max:500',
            'primaryColor' => 'nullable|string|max:7',
            'emailHeaderColor' => 'nullable|string|max:7',
            'inquiryFromName' => 'nullable|string|max:100',
            'defaultView' => 'nullable|in:grid,list,map',
            'perPage' => 'nullable|in:12,24,36,48',
            'defaultLanguage' => 'nullable|string|max:5',
        ]);

        $client = auth()->user()->client;

        // Build widget_config array
        $config = $client->widget_config ?? [];

        // Feature toggles
        $config['enableAiSearch'] = $request->boolean('enableAiSearch');
        $config['enableMapView'] = $request->boolean('enableMapView');
        $config['enableCurrencyConverter'] = $request->boolean('enableCurrencyConverter');
        $config['enableWishlist'] = $request->boolean('enableWishlist');
        $config['pdfLeadCapture'] = $request->boolean('pdfLeadCapture');

        // Currency settings
        $config['baseCurrency'] = $request->input('baseCurrency', 'EUR');
        $config['availableCurrencies'] = $request->input('availableCurrencies', ['EUR', 'GBP', 'USD']);

        // Display settings
        $config['defaultView'] = $request->input('defaultView', 'grid');
        $config['perPage'] = (int) $request->input('perPage', 24);

        // Branding
        $config['branding'] = [
            'companyName' => $request->input('companyName'),
            'websiteUrl' => $request->input('websiteUrl'),
            'logoUrl' => $request->input('logoUrl'),
            'primaryColor' => $request->input('primaryColor'),
            'emailHeaderColor' => $request->input('emailHeaderColor'),
            'inquiryFromName' => trim($request->input('inquiryFromName', '')),
        ];

        $client->update([
            'widget_config' => $config,
            'ai_search_enabled' => $request->boolean('enableAiSearch'),
            'default_language' => $request->input('defaultLanguage', $client->default_language),
        ]);

        return back()->with('success', 'Widget configuration saved successfully.');
    }

    /**
     * Export inquiry contacts as CSV.
     */
    public function exportInquiryContacts()
    {
        $client = auth()->user()->client;
        $inquiries = Inquiry::where('client_id', $client->id)
            ->orderByDesc('created_at')
            ->get();

        $csv = "Name,Email,Phone,Property,Message,Status,Date\n";
        foreach ($inquiries as $inquiry) {
            $csv .= implode(',', [
                '"' . str_replace('"', '""', $inquiry->name ?? '') . '"',
                '"' . str_replace('"', '""', $inquiry->email ?? '') . '"',
                '"' . str_replace('"', '""', $inquiry->phone ?? '') . '"',
                '"' . str_replace('"', '""', $inquiry->property_title ?? '') . '"',
                '"' . str_replace('"', '""', substr($inquiry->message ?? '', 0, 500)) . '"',
                '"' . ($inquiry->status ?? 'new') . '"',
                '"' . ($inquiry->created_at?->format('Y-m-d H:i') ?? '') . '"',
            ]) . "\n";
        }

        return response($csv, 200, [
            'Content-Type'        => 'text/csv',
            'Content-Disposition' => 'attachment; filename="inquiry-contacts.csv"',
        ]);
    }

    /**
     * Update inquiry status.
     */
    public function updateInquiryStatus(Request $request, Inquiry $inquiry)
    {
        $request->validate(['status' => 'required|in:new,contacted,converted,archived']);

        $inquiry->update(['status' => $request->status]);

        return back()->with('success', 'Inquiry status updated.');
    }

    protected function generateEmbedCode($client): string
    {
        $proxyUrl = config('smartmailer.widget_proxy_url', 'https://smartpropertywidget.com/spw/dist');

        return <<<HTML
<!-- Smart Property Widget -->
<div id="realtysoft-widget"></div>
<link rel="stylesheet" href="{$proxyUrl}/style.css">
<script src="{$proxyUrl}/realtysoft.js"></script>
<script>
  RealtySoft.init({
    container: '#realtysoft-widget',
    domain: '{$client->domain}',
    language: '{$client->default_language}'
  });
</script>
HTML;
    }

    // ─────────────────────────────────────────────────────────────────
    // Per-client SMTP for inquiry email delivery (client self-service)
    // Mirror of WidgetClientController's admin SMTP CRUD, but $client comes
    // from the logged-in user, not a route param. TenantScope auto-restricts
    // SmtpAccount queries to this user's client_id so ownership is enforced
    // by the database layer in addition to the explicit check below.
    // ─────────────────────────────────────────────────────────────────

    protected function smtpRules(bool $isUpdate = false): array
    {
        return [
            'name'        => 'required|string|max:100',
            'provider'    => 'required|in:smtp,ses,sendgrid,mailgun,postmark,platform',
            'transport'   => 'required|in:smtp,api',
            'host'        => 'required_if:transport,smtp|nullable|string|max:200',
            'port'        => 'required_if:transport,smtp|nullable|integer|between:1,65535',
            'encryption'  => 'required_if:transport,smtp|nullable|in:tls,ssl,none',
            'username'    => 'nullable|string|max:200',
            'password'    => $isUpdate ? 'nullable|string|max:500' : 'required|string|max:500',
            'from_email'  => 'required|email|max:320',
            'from_name'   => 'nullable|string|max:200',
            'purpose'     => 'required|in:inquiry,campaign,both',
        ];
    }

    public function storeSmtp(Request $request)
    {
        $client = auth()->user()->client;
        $data = $request->validate($this->smtpRules(false));

        $account = new SmtpAccount();
        $account->client_id = $client->id;
        $this->fillSmtpAccount($account, $data);
        $account->password_encrypted = Crypt::encryptString($data['password']);
        $account->save();

        return back()->with([
            'smtp_message' => "SMTP account '{$account->name}' added. Click Test to verify.",
            'smtp_status'  => 'success',
        ]);
    }

    public function updateSmtp(Request $request, SmtpAccount $smtpAccount)
    {
        $client = auth()->user()->client;
        abort_unless($smtpAccount->client_id === $client->id, 404);

        $data = $request->validate($this->smtpRules(true));
        $this->fillSmtpAccount($smtpAccount, $data);

        if (!empty($data['password'])) {
            $smtpAccount->password_encrypted = Crypt::encryptString($data['password']);
        }

        $smtpAccount->save();

        return back()->with([
            'smtp_message' => "SMTP account '{$smtpAccount->name}' updated.",
            'smtp_status'  => 'success',
        ]);
    }

    protected function fillSmtpAccount(SmtpAccount $account, array $data): void
    {
        $account->name        = $data['name'];
        $account->provider    = $data['provider'];
        $account->transport   = $data['transport'];
        $account->host        = $data['host']        ?? null;
        $account->port        = $data['port']        ?? null;
        $account->encryption  = $data['encryption']  ?? 'tls';
        $account->username    = $data['username']    ?? null;
        $account->from_email  = $data['from_email'];
        $account->from_name   = $data['from_name']   ?? null;
        $account->purpose     = $data['purpose'];
    }

    public function destroySmtp(SmtpAccount $smtpAccount)
    {
        $client = auth()->user()->client;
        abort_unless($smtpAccount->client_id === $client->id, 404);

        if ($client->inquiry_smtp_account_id === $smtpAccount->id) {
            $client->update(['inquiry_smtp_account_id' => null]);
        }

        $name = $smtpAccount->name;
        $smtpAccount->delete();

        return back()->with(['smtp_message' => "SMTP account '{$name}' deleted.", 'smtp_status' => 'success']);
    }

    public function setInquirySmtp(Request $request)
    {
        $request->validate(['smtp_account_id' => 'nullable|exists:smtp_accounts,id']);
        $client = auth()->user()->client;
        $id = $request->input('smtp_account_id');

        if ($id) {
            $account = SmtpAccount::where('id', $id)->where('client_id', $client->id)->first();
            if (!$account) {
                return back()->with(['smtp_message' => 'Invalid SMTP account.', 'smtp_status' => 'danger']);
            }
            $client->update(['inquiry_smtp_account_id' => $account->id]);
            return back()->with(['smtp_message' => "Inquiry email will now send via '{$account->name}'.", 'smtp_status' => 'success']);
        }

        $client->update(['inquiry_smtp_account_id' => null]);
        return back()->with(['smtp_message' => 'Reverted to shared mailer for inquiries.', 'smtp_status' => 'info']);
    }

    public function testSmtp(Request $request, SmtpAccount $smtpAccount, MailTransportResolver $resolver)
    {
        $client = auth()->user()->client;
        abort_unless($smtpAccount->client_id === $client->id, 404);

        $to = $request->user()?->email ?? $client->owner_email;
        if (empty($to)) {
            return back()->with(['smtp_message' => 'No recipient email available for test.', 'smtp_status' => 'danger']);
        }

        try {
            $mailerName = $resolver->resolve($smtpAccount);
            Mail::mailer($mailerName)->raw(
                "Test email from {$client->company_name} ({$client->domain}) via SMTP account '{$smtpAccount->name}'.\n" .
                "If you can read this, deliverability through this account is working.\n" .
                "Sent at " . now()->toDateTimeString() . " UTC.",
                function ($mail) use ($to, $smtpAccount) {
                    $mail->from($smtpAccount->from_email, $smtpAccount->from_name ?: 'SPW Test')
                         ->to($to)
                         ->subject('[SPW] SMTP test — ' . $smtpAccount->name);
                }
            );

            $smtpAccount->update([
                'last_test_at'     => now(),
                'last_test_status' => 'success',
                'last_test_error'  => null,
            ]);

            return back()->with(['smtp_message' => "Test email sent to {$to}.", 'smtp_status' => 'success']);
        } catch (\Throwable $e) {
            $smtpAccount->update([
                'last_test_at'     => now(),
                'last_test_status' => 'failed',
                'last_test_error'  => substr($e->getMessage(), 0, 500),
            ]);

            return back()->with(['smtp_message' => 'Test failed: ' . $e->getMessage(), 'smtp_status' => 'danger']);
        }
    }
}
