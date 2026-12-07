<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('whatsapp_notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('pengajuan_surat_id')->nullable()->constrained('pengajuan_surat')->cascadeOnDelete();
            $table->string('recipient_name')->nullable();
            $table->string('phone', 32);
            $table->string('event', 64);
            $table->text('message');
            $table->string('driver', 32)->default('dummy');
            $table->string('status', 32)->default('sent_dummy');
            $table->json('provider_response')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            $table->index(['pengajuan_surat_id', 'created_at']);
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_notifications');
    }
};
