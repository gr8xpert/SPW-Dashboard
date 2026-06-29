{{--
    Per-client SMTP section for inquiry email delivery.

    Required variables:
      $client      – App\Models\Client instance
      $accounts    – Collection of App\Models\SmtpAccount (already filtered to inquiry/both purpose)
      $activeId    – int|null  client.inquiry_smtp_account_id
      $routeFor    – closure(string $key, ?SmtpAccount $account = null): string
                     Returns the URL for the given action. Keys: 'store', 'update',
                     'destroy', 'test', 'setActive'. Defined by caller so admin URLs
                     can include {client} and client-portal URLs derive client from
                     auth — same partial, two URL shapes.

    Mounted on:
      - resources/views/admin/widget-clients/edit.blade.php
      - resources/views/client/widget/config.blade.php  (or wherever the client portal puts it)
--}}

<div class="card border-0 shadow-sm mb-4">
    <div class="card-header bg-white border-bottom pt-4 pb-3">
        <h5 class="mb-1"><i class="bi bi-send me-2 text-primary"></i>Inquiry Email Delivery (SMTP)</h5>
        <small class="text-muted">
            Send inquiry email through the client's own SMTP server (SMTP2Go, Office365, Gmail, SendGrid, etc.)
            instead of the shared <code>smartpropertywidget.com</code> relay.
            This aligns SPF/DKIM with the client's sending domain and dramatically improves Gmail/Outlook inbox placement.
        </small>
    </div>

    <div class="card-body">

        @if ($accounts->isEmpty())
            <div class="alert alert-warning d-flex align-items-center mb-3">
                <i class="bi bi-info-circle me-2"></i>
                <div>
                    No SMTP account configured for this client. Inquiries currently send through the
                    <strong>shared global mailer</strong> — which is what causes the deliverability issues some clients report.
                </div>
            </div>
        @else
            <table class="table table-sm align-middle">
                <thead class="text-muted small">
                    <tr>
                        <th style="width: 1%;">Active</th>
                        <th>Name</th>
                        <th>Provider</th>
                        <th>From</th>
                        <th>Last test</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($accounts as $account)
                        <tr>
                            <td>
                                <form method="POST" action="{{ $routeFor('setActive') }}" class="m-0">
                                    @csrf
                                    <input type="hidden" name="smtp_account_id" value="{{ $account->id }}">
                                    <input class="form-check-input" type="radio"
                                           {{ $activeId === $account->id ? 'checked' : '' }}
                                           onchange="this.form.submit()"
                                           title="Use this account for inquiry email">
                                </form>
                            </td>
                            <td>
                                <strong>{{ $account->name }}</strong>
                                @if ($account->transport === 'api')
                                    <span class="badge bg-info text-dark ms-1">API</span>
                                @endif
                            </td>
                            <td>
                                <span class="badge bg-light text-dark text-uppercase">{{ $account->provider }}</span>
                                <small class="text-muted d-block">{{ $account->host }}:{{ $account->port }}</small>
                            </td>
                            <td><small>{{ $account->from_email ?: '—' }}</small></td>
                            <td>
                                @if ($account->last_test_at)
                                    @if ($account->last_test_status === 'success')
                                        <span class="text-success" title="{{ $account->last_test_at }}">
                                            <i class="bi bi-check-circle-fill"></i> {{ $account->last_test_at->diffForHumans() }}
                                        </span>
                                    @else
                                        <span class="text-danger" title="{{ $account->last_test_error }}">
                                            <i class="bi bi-x-circle-fill"></i> Failed
                                        </span>
                                    @endif
                                @else
                                    <small class="text-muted">Never</small>
                                @endif
                            </td>
                            <td class="text-end">
                                <form method="POST" action="{{ $routeFor('test', $account) }}" class="d-inline m-0">
                                    @csrf
                                    <button type="submit" class="btn btn-sm btn-outline-primary" title="Send a test email">
                                        <i class="bi bi-send-check"></i> Test
                                    </button>
                                </form>
                                <button type="button" class="btn btn-sm btn-outline-secondary"
                                        data-bs-toggle="collapse"
                                        data-bs-target="#smtpEdit{{ $account->id }}">
                                    <i class="bi bi-pencil"></i>
                                </button>
                                <form method="POST" action="{{ $routeFor('destroy', $account) }}" class="d-inline m-0"
                                      onsubmit="return confirm('Delete SMTP account {{ $account->name }}?')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-sm btn-outline-danger" title="Delete">
                                        <i class="bi bi-trash"></i>
                                    </button>
                                </form>
                            </td>
                        </tr>
                        {{-- Edit row (collapsed by default) --}}
                        <tr class="collapse" id="smtpEdit{{ $account->id }}">
                            <td colspan="6" class="bg-light">
                                @include('partials.inquiry-smtp-form', [
                                    'action'  => $routeFor('update', $account),
                                    'method'  => 'PUT',
                                    'account' => $account,
                                    'context' => 'edit',
                                ])
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif

        {{-- Add new account --}}
        <div class="mt-3">
            <button type="button" class="btn btn-primary btn-sm"
                    data-bs-toggle="collapse" data-bs-target="#smtpNew">
                <i class="bi bi-plus-circle"></i> Add SMTP account
            </button>
        </div>
        <div class="collapse mt-3" id="smtpNew">
            <div class="card border bg-light">
                <div class="card-body">
                    @include('partials.inquiry-smtp-form', [
                        'action'  => $routeFor('store'),
                        'method'  => 'POST',
                        'account' => null,
                        'context' => 'new',
                    ])
                </div>
            </div>
        </div>

        @if (session('smtp_message'))
            <div class="alert alert-{{ session('smtp_status', 'success') }} mt-3 mb-0">
                {{ session('smtp_message') }}
            </div>
        @endif
    </div>
</div>
