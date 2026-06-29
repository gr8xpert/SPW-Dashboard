<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            // FK to the SMTP account this client uses for widget-inquiry email sending.
            // NULL = use global env mailer (current behaviour, preserved for all existing rows).
            // ON DELETE SET NULL so removing the SMTP account doesn't break the client row.
            $table->foreignId('inquiry_smtp_account_id')
                ->nullable()
                ->after('api_secret')
                ->constrained('smtp_accounts')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            $table->dropForeign(['inquiry_smtp_account_id']);
            $table->dropColumn('inquiry_smtp_account_id');
        });
    }
};
