<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inquiries', function (Blueprint $table) {
            if (!Schema::hasColumn('inquiries', 'type')) {
                $table->enum('type', ['contact', 'pdf_request'])
                      ->default('contact')
                      ->after('source')
                      ->index();
            }
            if (!Schema::hasColumn('inquiries', 'pdf_url')) {
                $table->string('pdf_url', 1000)->nullable()->after('property_url');
            }
        });
    }

    public function down(): void
    {
        Schema::table('inquiries', function (Blueprint $table) {
            if (Schema::hasColumn('inquiries', 'type')) {
                $table->dropColumn('type');
            }
            if (Schema::hasColumn('inquiries', 'pdf_url')) {
                $table->dropColumn('pdf_url');
            }
        });
    }
};
