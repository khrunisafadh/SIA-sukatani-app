<?php

namespace Tests\Feature\Admin;

use App\Models\PengajuanSurat;
use App\Models\User;
use App\Models\Warga;
use App\Models\WhatsappNotification;
use App\Services\WhatsappGatewayService;
use App\Support\LetterStatus;
use App\Support\LetterType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WhatsappNotificationTest extends TestCase
{
    use RefreshDatabase;

    protected User $ketuaRt;
    protected User $sekretaris;
    protected User $wargaUser;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ketuaRt = User::factory()->create([
            'role' => 'ketua_rt',
            'username' => 'ketua_wa_test',
            'name' => 'Budi Santoso',
        ]);

        $this->sekretaris = User::factory()->create([
            'role' => 'sekretaris',
            'username' => 'sekretaris_wa_test',
            'name' => 'Siti Rahmawati',
        ]);

        $this->wargaUser = User::factory()->create([
            'role' => 'warga',
            'username' => 'warga_wa_test',
            'name' => 'Rizky Pratama',
        ]);

        Warga::create([
            'user_id' => $this->wargaUser->id,
            'nik' => '3275080102900099',
            'no_kk' => '3275080101140099',
            'nama_lengkap' => 'Rizky Pratama',
            'gender' => 'L',
            'tempat_lahir' => 'Depok',
            'tgl_lahir' => '1995-05-10',
            'shdk' => 'Kepala Keluarga',
            'nama_jalan' => 'Jl. Melati',
            'blok_rumah' => 'Blok A',
            'nomor_rumah' => 'No. 10',
            'alamat_lengkap' => 'Jl. Melati Blok A No. 10',
            'status_domisili' => 'Warga Tetap (Pemilik Rumah)',
            'no_wa' => '081234567890',
            'pekerjaan' => 'Karyawan Swasta',
            'status_administrasi' => 'Aktif',
        ]);
    }

    public function test_whatsapp_dummy_notification_sent_automatically_when_letter_verified_and_issued(): void
    {
        $letter = PengajuanSurat::create([
            'nomor' => 'TRK-2026-0001',
            'pemohon_id' => $this->wargaUser->id,
            'created_by' => $this->wargaUser->id,
            'jenis_surat' => LetterType::KETERANGAN,
            'keperluan' => 'Administrasi Bank',
            'status' => LetterStatus::DIAJUKAN,
            'data_surat' => [
                'nama' => 'Rizky Pratama',
                'nik' => '3275080102900099',
            ],
            'last_activity_at' => now(),
        ]);

        $response = $this->actingAs($this->ketuaRt)
            ->post(route('admin.surat.verify', $letter));

        $response->assertRedirect(route('admin.surat.show', $letter));

        $this->assertDatabaseHas('whatsapp_notifications', [
            'pengajuan_surat_id' => $letter->id,
            'user_id' => $this->wargaUser->id,
            'phone' => '6281234567890',
            'event' => 'surat.terbit',
            'driver' => 'dummy',
            'status' => 'sent_dummy',
        ]);

        $notif = WhatsappNotification::where('pengajuan_surat_id', $letter->id)->first();
        $this->assertNotNull($notif);
        $this->assertStringContainsString('DISETUJUI & TERBIT', $notif->message);
        $this->assertStringContainsString('Rizky Pratama', $notif->message);
    }

    public function test_whatsapp_dummy_notification_sent_when_rt_and_rw_endorsed(): void
    {
        $letter = PengajuanSurat::create([
            'nomor' => 'TRK-2026-0002',
            'nomor_surat' => '002/SK/RT01/XII/2026',
            'pemohon_id' => $this->wargaUser->id,
            'created_by' => $this->wargaUser->id,
            'jenis_surat' => LetterType::KETERANGAN,
            'keperluan' => 'Pembuatan SKCK',
            'status' => LetterStatus::TERBIT,
            'pdf_path' => 'letters/dummy.pdf',
            'verified_by' => $this->ketuaRt->id,
            'verified_at' => now(),
            'issued_at' => now(),
            'last_activity_at' => now(),
        ]);

        $this->actingAs($this->ketuaRt)
            ->post(route('admin.surat.confirm-rt', $letter))
            ->assertRedirect(route('admin.surat.show', $letter));

        $this->assertDatabaseHas('whatsapp_notifications', [
            'pengajuan_surat_id' => $letter->id,
            'event' => 'surat.pengesahan_rt',
            'driver' => 'dummy',
            'status' => 'sent_dummy',
        ]);

        $this->actingAs($this->sekretaris)
            ->post(route('admin.surat.confirm-rw', $letter))
            ->assertRedirect(route('admin.surat.show', $letter));

        $this->assertDatabaseHas('whatsapp_notifications', [
            'pengajuan_surat_id' => $letter->id,
            'event' => 'surat.pengesahan_rw',
            'driver' => 'dummy',
            'status' => 'sent_dummy',
        ]);
    }

    public function test_admin_can_resend_whatsapp_notification(): void
    {
        $letter = PengajuanSurat::create([
            'nomor' => 'TRK-2026-0003',
            'nomor_surat' => '003/SK/RT01/XII/2026',
            'pemohon_id' => $this->wargaUser->id,
            'created_by' => $this->wargaUser->id,
            'jenis_surat' => LetterType::KETERANGAN,
            'keperluan' => 'Domisili',
            'status' => LetterStatus::TERBIT,
            'pdf_path' => 'letters/dummy.pdf',
            'last_activity_at' => now(),
        ]);

        $this->actingAs($this->ketuaRt)
            ->post(route('admin.surat.resend-whatsapp', $letter))
            ->assertRedirect(route('admin.surat.show', $letter));

        $this->assertDatabaseCount('whatsapp_notifications', 1);
    }

    public function test_wame_prefilled_url_is_generated_for_issued_letter(): void
    {
        $letter = PengajuanSurat::create([
            'nomor' => 'TRK-2026-0004',
            'nomor_surat' => '004/SK/RT01/XII/2026',
            'pemohon_id' => $this->wargaUser->id,
            'created_by' => $this->wargaUser->id,
            'jenis_surat' => LetterType::KETERANGAN,
            'keperluan' => 'Domisili',
            'status' => LetterStatus::TERBIT,
            'pdf_path' => 'letters/dummy.pdf',
            'last_activity_at' => now(),
        ]);

        $service = app(WhatsappGatewayService::class);
        $url = $service->buildWaMeUrl($letter);

        $this->assertStringStartsWith('https://wa.me/6281234567890?text=', $url);
        $this->assertStringContainsString('004%2FSK%2FRT01%2FXII%2F2026', $url);

        $this->actingAs($this->ketuaRt)
            ->get(route('admin.surat.show', $letter))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Admin/Surat/Show')
                ->where('letter.whatsapp_wame_url', $url)
                ->where('letter.whatsapp_recipient_phone', '6281234567890')
            );
    }

    public function test_fonnte_driver_sends_http_request_when_configured(): void
    {
        Http::fake([
            'https://api.fonnte.com/send' => Http::response(['status' => true, 'id' => ['12345']], 200),
        ]);

        config([
            'services.whatsapp.driver' => 'fonnte',
            'services.whatsapp.token' => 'test-token-123',
            'services.whatsapp.endpoint' => 'https://api.fonnte.com/send',
        ]);

        $service = app(WhatsappGatewayService::class);
        $notif = $service->dispatch('081299998888', 'Tes Gateway Fonnte', 'surat.terbit', 'Warga Uji');

        $this->assertNotNull($notif);
        $this->assertSame('fonnte', $notif->driver);
        $this->assertSame('sent', $notif->status);
        $this->assertSame('6281299998888', $notif->phone);

        Http::assertSent(function ($request) {
            return $request->url() === 'https://api.fonnte.com/send'
                && $request->hasHeader('Authorization', 'test-token-123')
                && $request['target'] === '6281299998888';
        });
    }
}
