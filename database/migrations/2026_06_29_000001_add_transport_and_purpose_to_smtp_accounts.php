<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('smtp_accounts', function (Blueprint $table) {
            // 'smtp' uses existing host/port/username/password_encrypted/encryption columns.
            // 'api' uses credentials_encrypted (JSON) — e.g. SendGrid API key, SES key/secret/region.
            $table->enum('transport', ['smtp', 'api'])->default('smtp')->after('provider');

            // Encrypted JSON of provider-specific API credentials. Encrypted with Crypt::encryptString
            // before insert; never returned in JSON responses.
            $table->text('credentials_encrypted')->nullable()->after('password_encrypted');

            // Lets clients use one account for inquiries and another for bulk campaigns,
            // or share a single account ('both'). Filters dropdowns in admin UI.
            $table->enum('purpose', ['inquiry', 'campaign', 'both'])->default('both')->after('credentials_encrypted');

            // Test-send button tracking — admin can verify credentials before going live.
            $table->timestamp('last_test_at')->nullable();
            $table->enum('last_test_status', ['success', 'failed'])->nullable();
            $table->text('last_test_error')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('smtp_accounts', function (Blueprint $table) {
            $table->dropColumn([
                'transport',
                'credentials_encrypted',
                'purpose',
                'last_test_at',
                'last_test_status',
                'last_test_error',
            ]);
        });
    }
};
