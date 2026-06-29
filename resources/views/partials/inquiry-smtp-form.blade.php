{{--
    Add/edit form for a single SmtpAccount. Used inline by inquiry-smtp-section.blade.php
    for both the "+ Add" panel and the per-row Edit collapses.

    Required variables:
      $action   – form action URL
      $method   – 'POST' for create, 'PUT' for update
      $account  – App\Models\SmtpAccount|null  (null for new)
      $context  – 'new' | 'edit'  (used to make field IDs unique on the page)
--}}

@php
    $id = $account ? "smtp{$account->id}" : 'smtpNewForm';
@endphp

<form method="POST" action="{{ $action }}" autocomplete="off">
    @csrf
    @if ($method !== 'POST')
        @method($method)
    @endif

    <div class="row g-2">
        <div class="col-md-4">
            <label class="form-label small mb-1">Account name</label>
            <input type="text" name="name" class="form-control form-control-sm" required
                   value="{{ old('name', $account?->name) }}"
                   placeholder="e.g. SMTP2Go primary">
        </div>
        <div class="col-md-3">
            <label class="form-label small mb-1">Provider</label>
            <select name="provider" class="form-select form-select-sm" required>
                @foreach (['smtp' => 'Generic SMTP', 'sendgrid' => 'SendGrid', 'mailgun' => 'Mailgun', 'postmark' => 'Postmark', 'ses' => 'AWS SES'] as $val => $label)
                    <option value="{{ $val }}" @selected(old('provider', $account?->provider ?? 'smtp') === $val)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-2">
            <label class="form-label small mb-1">Purpose</label>
            <select name="purpose" class="form-select form-select-sm">
                @foreach (['both' => 'Both', 'inquiry' => 'Inquiry only', 'campaign' => 'Campaign only'] as $val => $label)
                    <option value="{{ $val }}" @selected(old('purpose', $account?->purpose ?? 'both') === $val)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-3">
            <label class="form-label small mb-1">Encryption</label>
            <select name="encryption" class="form-select form-select-sm">
                @foreach (['tls' => 'STARTTLS (port 587)', 'ssl' => 'SSL/TLS (port 465)', 'none' => 'None (port 25)'] as $val => $label)
                    <option value="{{ $val }}" @selected(old('encryption', $account?->encryption ?? 'tls') === $val)>{{ $label }}</option>
                @endforeach
            </select>
        </div>

        <div class="col-md-6">
            <label class="form-label small mb-1">SMTP host</label>
            <input type="text" name="host" class="form-control form-control-sm" required
                   value="{{ old('host', $account?->host) }}"
                   placeholder="mail.smtp2go.com">
        </div>
        <div class="col-md-2">
            <label class="form-label small mb-1">Port</label>
            <input type="number" name="port" class="form-control form-control-sm" required min="1" max="65535"
                   value="{{ old('port', $account?->port ?? 587) }}">
        </div>
        <div class="col-md-4">
            <label class="form-label small mb-1">Username</label>
            <input type="text" name="username" class="form-control form-control-sm" autocomplete="off"
                   value="{{ old('username', $account?->username) }}"
                   placeholder="user@client-domain.com">
        </div>

        <div class="col-md-6">
            <label class="form-label small mb-1">
                Password
                @if ($account)
                    <span class="text-muted">— leave blank to keep current</span>
                @endif
            </label>
            <input type="password" name="password" class="form-control form-control-sm" autocomplete="new-password"
                   data-lpignore="true" data-form-type="other"
                   placeholder="{{ $account ? '••••••••' : 'SMTP password or app password' }}">
        </div>
        <div class="col-md-6">
            <label class="form-label small mb-1">From email <span class="text-muted">— for SPF/DKIM alignment</span></label>
            <input type="email" name="from_email" class="form-control form-control-sm" required
                   value="{{ old('from_email', $account?->from_email) }}"
                   placeholder="noreply@client-domain.com">
        </div>
        <div class="col-md-6">
            <label class="form-label small mb-1">From name (optional)</label>
            <input type="text" name="from_name" class="form-control form-control-sm"
                   value="{{ old('from_name', $account?->from_name) }}"
                   placeholder="Client Real Estate">
        </div>
        <div class="col-md-6">
            <label class="form-label small mb-1">Transport</label>
            <select name="transport" class="form-select form-select-sm">
                @foreach (['smtp' => 'SMTP (recommended for v1)', 'api' => 'API (not yet implemented)'] as $val => $label)
                    <option value="{{ $val }}" @selected(old('transport', $account?->transport ?? 'smtp') === $val)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
    </div>

    <div class="mt-3 d-flex justify-content-end gap-2">
        <button type="button" class="btn btn-sm btn-light"
                data-bs-toggle="collapse"
                data-bs-target="{{ $context === 'edit' ? '#smtpEdit'.$account->id : '#smtpNew' }}">
            Cancel
        </button>
        <button type="submit" class="btn btn-sm btn-primary">
            {{ $account ? 'Save changes' : 'Add account' }}
        </button>
    </div>
</form>
