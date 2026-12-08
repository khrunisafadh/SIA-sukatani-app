<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('dokumen_mutasi', function (Blueprint $table) {
            $table->longText('file_data')->nullable()->after('mime_type');
        });
    }

    public function down(): void
    {
        Schema::table('dokumen_mutasi', function (Blueprint $table) {
            $table->dropColumn('file_data');
        });
    }
};
