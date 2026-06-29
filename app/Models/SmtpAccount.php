<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class SmtpAccount extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'client_id', 'name', 'provider', 'transport', 'host', 'port', 'username',
        'password_encrypted', 'credentials_encrypted', 'encryption', 'from_email', 'from_name',
        'daily_limit', 'hourly_limit', 'is_verified', 'is_default',
        'purpose', 'last_test_at', 'last_test_status', 'last_test_error',
    ];

    // Never expose raw credentials in JSON responses (API resources, debug dumps, etc.)
    protected $hidden = ['password_encrypted', 'credentials_encrypted'];

    protected $casts = [
        'is_verified'   => 'boolean',
        'is_default'    => 'boolean',
        'last_test_at'  => 'datetime',
    ];

    /**
     * Decode and decrypt the API credentials JSON.
     * Returns [] when transport is SMTP or no credentials are set.
     */
    public function getCredentialsAttribute(): array
    {
        if (empty($this->credentials_encrypted)) {
            return [];
        }
        try {
            $json = \Illuminate\Support\Facades\Crypt::decryptString($this->credentials_encrypted);
            $decoded = json_decode($json, true);
            return is_array($decoded) ? $decoded : [];
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * Encrypt + store API credentials. Pass a plain array; nothing leaves
     * this method unless it round-trips through Crypt.
     */
    public function setCredentialsAttribute(array $creds): void
    {
        $this->attributes['credentials_encrypted'] = \Illuminate\Support\Facades\Crypt::encryptString(
            json_encode($creds, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
        );
    }

    public function client()
    {
        return $this->belongsTo(Client::class);
    }
}
