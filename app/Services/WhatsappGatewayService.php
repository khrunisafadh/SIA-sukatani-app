<?php

namespace App\Services;

use App\Models\PengajuanSurat;
use App\Models\User;
use App\Models\WhatsappNotification;
use App\Support\AuditLogger;
use App\Support\LetterStatus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Throwable;

class WhatsappGatewayService
{
    /**
     * Kirim notifikasi WhatsApp otomatis saat surat diterbitkan / disetujui Ketua RT.
     */
    public function sendLetterIssuedNotification(PengajuanSurat $letter, ?User $actor = null): ?WhatsappNotification
    {
        if (! $this->isEnabled()) {
            return null;
        }

        $letter->loadMissing('pemohon.warga');

        $recipientName = $this->resolveRecipientName($letter);
        $phone = $this->resolveRecipientPhone($letter);
        $message = $this->buildIssuedMessage($letter);

        return $this->dispatch(
            phone: $phone,
            message: $message,
            event: 'surat.terbit',
            recipientName: $recipientName,
            letter: $letter,
            actor: $actor,
        );
    }

    /**
     * Kirim notifikasi WhatsApp otomatis saat pengesahan fisik RT/RW selesai dicatat.
     */
    public function sendLetterEndorsedNotification(PengajuanSurat $letter, string $level, ?User $actor = null): ?WhatsappNotification
    {
        if (! $this->isEnabled()) {
            return null;
        }

        $letter->loadMissing('pemohon.warga');

        $recipientName = $this->resolveRecipientName($letter);
        $phone = $this->resolveRecipientPhone($letter);
        $message = $this->buildEndorsedMessage($letter, $level);

        return $this->dispatch(
            phone: $phone,
            message: $message,
            event: 'surat.pengesahan_'.strtolower($level),
            recipientName: $recipientName,
            letter: $letter,
            actor: $actor,
        );
    }

    /**
     * Bangun tautan wa.me gratis dengan pesan konfirmasi surat otomatis (pre-filled).
     */
    public function buildWaMeUrl(PengajuanSurat $letter): string
    {
        $letter->loadMissing('pemohon.warga');

        $phone = $this->normalizePhone($this->resolveRecipientPhone($letter));
        $message = match ($letter->status) {
            LetterStatus::SELESAI => $this->buildEndorsedMessage($letter, 'RW'),
            LetterStatus::SELESAI_RT => $this->buildEndorsedMessage($letter, 'RT'),
            default => $this->buildIssuedMessage($letter),
        };

        return 'https://wa.me/'.$phone.'?text='.rawurlencode($message);
    }

    public function buildIssuedMessage(PengajuanSurat $letter): string
    {
        $recipientName = $this->resolveRecipientName($letter);
        $nomorResmi = $letter->nomor_surat ?: $letter->nomor;
        $jenisSurat = $letter->jenisLabel();

        return "Halo *{$recipientName}*,\n\n"
            ."Permohonan surat Anda telah *DISETUJUI & TERBIT* oleh Ketua RT 01/08 Sukatani.\n\n"
            ."📄 *Jenis Surat:* {$jenisSurat}\n"
            ."🔢 *Nomor Surat:* {$nomorResmi}\n"
            ."📌 *Status:* Terbit (Siap Diunduh / Pengesahan Fisik)\n\n"
            ."Silakan login ke Portal Warga SIA Sukatani untuk mengunduh PDF surat dan menghubungi Ketua RT/RW untuk tanda tangan serta cap stempel fisik.\n\n"
            .'_Pesan otomatis dari SIA RT 01/08 Sukatani_';
    }

    public function buildEndorsedMessage(PengajuanSurat $letter, string $level): string
    {
        $recipientName = $this->resolveRecipientName($letter);
        $nomorResmi = $letter->nomor_surat ?: $letter->nomor;
        $jenisSurat = $letter->jenisLabel();
        $levelLabel = strtoupper($level) === 'RW' ? 'Ketua RW' : 'Ketua RT';

        return "Halo *{$recipientName}*,\n\n"
            ."Pengesahan fisik tingkat *{$levelLabel}* untuk surat Anda telah selesai dicatat.\n\n"
            ."📄 *Jenis Surat:* {$jenisSurat}\n"
            ."🔢 *Nomor Surat:* {$nomorResmi}\n"
            ."✅ *Status Saat Ini:* {$letter->statusLabel()}\n\n"
            .'Terima kasih telah menggunakan layanan digital SIA RT 01/08 Sukatani.';
    }

    private function resolveRecipientName(PengajuanSurat $letter): string
    {
        return $letter->pemohon?->name
            ?? ($letter->data_surat['nama'] ?? 'Warga RT 01/08');
    }

    /**
     * Kirim pesan melalui driver aktif (dummy atau fonnte) dan simpan riwayat ke database.
     */
    public function dispatch(
        string $phone,
        string $message,
        string $event = 'general',
        ?string $recipientName = null,
        ?PengajuanSurat $letter = null,
        ?User $actor = null,
    ): ?WhatsappNotification {
        $normalizedPhone = $this->normalizePhone($phone);
        $driver = (string) config('services.whatsapp.driver', 'dummy');
        $status = 'sent_dummy';
        $providerResponse = [];

        if ($driver === 'fonnte' && filled(config('services.whatsapp.token'))) {
            try {
                $response = Http::timeout(10)
                    ->withHeaders([
                        'Authorization' => (string) config('services.whatsapp.token'),
                    ])
                    ->post((string) config('services.whatsapp.endpoint'), [
                        'target' => $normalizedPhone,
                        'message' => $message,
                        'countryCode' => '62',
                    ]);

                $providerResponse = $response->json() ?? ['raw' => $response->body()];
                $status = $response->successful() ? 'sent' : 'failed';
            } catch (Throwable $e) {
                $status = 'failed';
                $providerResponse = ['error' => $e->getMessage()];
                Log::warning('WhatsApp Gateway [Fonnte] gagal mengirim pesan', [
                    'phone' => $normalizedPhone,
                    'error' => $e->getMessage(),
                ]);
            }
        } else {
            // Mode Dummy / Simulasi Gateway
            $driver = 'dummy';
            $status = 'sent_dummy';
            $providerResponse = [
                'status' => true,
                'mode' => 'dummy_gateway',
                'message_id' => 'WA-SIM-'.strtoupper(substr(md5($normalizedPhone.microtime(true)), 0, 10)),
                'target' => $normalizedPhone,
                'detail' => 'Simulasi pengiriman pesan WhatsApp berhasil dicatat.',
            ];

            Log::info('WhatsApp Gateway [DUMMY] sent', [
                'event' => $event,
                'phone' => $normalizedPhone,
                'recipient' => $recipientName,
                'letter_id' => $letter?->id,
                'message_id' => $providerResponse['message_id'],
            ]);
        }

        if (! Schema::hasTable('whatsapp_notifications')) {
            return null;
        }

        $notification = WhatsappNotification::create([
            'user_id' => $letter?->pemohon_id,
            'pengajuan_surat_id' => $letter?->id,
            'recipient_name' => $recipientName,
            'phone' => $normalizedPhone,
            'event' => $event,
            'message' => $message,
            'driver' => $driver,
            'status' => $status,
            'provider_response' => $providerResponse,
            'sent_at' => now(),
        ]);

        AuditLogger::record($actor, 'whatsapp.notification_sent', PengajuanSurat::class, $letter?->id, [
            'subject_name' => ($letter?->nomor_surat ?: $letter?->nomor) ?? 'Notifikasi WhatsApp',
            'recipient' => $recipientName,
            'phone_masked' => $this->maskPhone($normalizedPhone),
            'event' => $event,
            'driver' => $driver,
            'status' => $status,
            'description' => "Notifikasi WhatsApp otomatis ({$driver}) dikirim ke {$recipientName} ({$this->maskPhone($normalizedPhone)}).",
        ]);

        return $notification;
    }

    public function resolveRecipientPhone(PengajuanSurat $letter): string
    {
        $candidates = [
            $letter->pemohon?->warga?->no_wa,
            $letter->pemohon?->warga?->telepon,
            $letter->data_surat['no_wa'] ?? null,
            $letter->data_surat['no_hp'] ?? null,
            $letter->data_surat['telepon'] ?? null,
        ];

        foreach ($candidates as $candidate) {
            $digits = preg_replace('/\D+/', '', (string) $candidate);
            if ($digits !== '' && strlen($digits) >= 9) {
                return $digits;
            }
        }

        // Fallback dummy number untuk demo jika profil warga belum memiliki nomor WA
        return '6281200000001';
    }

    public function normalizePhone(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone);
        if ($digits === '') {
            return '6281200000001';
        }

        if (str_starts_with($digits, '0')) {
            return '62'.substr($digits, 1);
        }

        if (! str_starts_with($digits, '62')) {
            return '62'.$digits;
        }

        return $digits;
    }

    public function maskPhone(string $phone): string
    {
        $len = strlen($phone);
        if ($len <= 6) {
            return $phone;
        }

        return substr($phone, 0, 5).str_repeat('•', max(2, $len - 8)).substr($phone, -3);
    }

    private function isEnabled(): bool
    {
        return (bool) config('services.whatsapp.enabled', true);
    }
}
