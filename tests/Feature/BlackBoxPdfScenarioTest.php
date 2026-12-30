<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\DokumenMutasi;
use App\Models\PengajuanSurat;
use App\Models\PermohonanMutasi;
use App\Models\TransaksiKas;
use App\Models\UnitRumah;
use App\Models\User;
use App\Models\Warga;
use App\Services\WhatsappGatewayService;
use App\Support\LetterStatus;
use App\Support\LetterType;
use App\Support\MutasiStatus;
use App\Support\MutasiType;
use App\Support\Roles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class BlackBoxPdfScenarioTest extends TestCase
{
    use RefreshDatabase;

    private User $ketuaRt;
    private User $sekretaris;
    private User $bendahara;
    private User $warga1;
    private User $warga2;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Storage::fake('public');

        $this->ketuaRt = User::factory()->create([
            'name' => 'Pak Jayadi',
            'username' => 'ketua.rt01',
            'email' => 'ketua.rt01@sukatani.id',
            'password' => Hash::make('password123'),
            'role' => Roles::KETUA_RT,
            'is_active' => true,
            'must_change_password' => false,
            'email_verified_at' => now(),
        ]);

        $this->sekretaris = User::factory()->create([
            'name' => 'Sekretaris RT 01',
            'username' => 'sekretaris.rt01',
            'email' => 'sekretaris@sukatani.id',
            'password' => Hash::make('password123'),
            'role' => Roles::SEKRETARIS,
            'is_active' => true,
            'must_change_password' => false,
            'email_verified_at' => now(),
        ]);

        $this->bendahara = User::factory()->create([
            'name' => 'Ahmad Fauzi',
            'username' => 'bendahara.rt01',
            'email' => 'bendahara@sukatani.id',
            'password' => Hash::make('password123'),
            'role' => Roles::BENDAHARA,
            'is_active' => true,
            'must_change_password' => false,
            'email_verified_at' => now(),
        ]);

        $this->warga1 = User::factory()->create([
            'name' => 'Ade Kurniawan',
            'username' => 'ade.warga',
            'email' => 'ade@sukatani.id',
            'password' => Hash::make('password123'),
            'role' => Roles::WARGA,
            'is_active' => true,
            'must_change_password' => false,
            'email_verified_at' => now(),
        ]);

        $this->warga2 = User::factory()->create([
            'name' => 'Dewi Lestari',
            'username' => 'dewi.warga',
            'email' => 'dewi@sukatani.id',
            'password' => Hash::make('password123'),
            'role' => Roles::WARGA,
            'is_active' => true,
            'must_change_password' => false,
            'email_verified_at' => now(),
        ]);
    }

    // SKENARIO 1: LOGIN DAN HAK AKSES (BB-01 .. BB-04)

    public function test_bb_01_login_dengan_akun_dan_kata_sandi_benar(): void
    {
        $res = $this->post(route('login'), [
            'login' => 'ketua.rt01',
            'password' => 'password123',
        ]);
        $res->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($this->ketuaRt);
    }

    public function test_bb_02_login_dengan_kata_sandi_salah(): void
    {
        $res = $this->post(route('login'), [
            'login' => 'ketua.rt01',
            'password' => 'salah-banget',
        ]);
        $res->assertSessionHasErrors('login');
        $this->assertGuest();
    }

    public function test_bb_03_akun_warga_membuka_admin_dashboard_ditolak(): void
    {
        $res = $this->actingAs($this->warga1)->get(route('admin.dashboard'));
        $res->assertForbidden();
    }

    public function test_bb_04_login_pertama_dengan_akun_baru_diminta_ganti_sandi(): void
    {
        $newUser = User::factory()->create([
            'username' => 'warga.baru',
            'password' => Hash::make('sementara123'),
            'role' => Roles::WARGA,
            'is_active' => true,
            'must_change_password' => true,
            'email_verified_at' => now(),
        ]);

        $res = $this->post(route('login'), [
            'login' => 'warga.baru',
            'password' => 'sementara123',
        ]);
        $res->assertRedirect(route('password.first-login'));
    }

    // SKENARIO 2: DATA WARGA (BB-05 .. BB-08)

    public function test_bb_05_tambah_warga_dengan_data_lengkap_dan_valid(): void
    {
        $res = $this->actingAs($this->ketuaRt)->post(route('admin.warga.store'), [
            'nik' => '3276103110770002',
            'no_kk' => '3276102209110003',
            'nama_lengkap' => 'Ade Kurniawan',
            'gender' => 'L',
            'tempat_lahir' => 'Bogor',
            'tgl_lahir' => '1977-10-31',
            'agama' => 'Islam',
            'goldar' => 'O',
            'shdk' => 'Kepala Keluarga',
            'nama_jalan' => 'KP. Babakan',
            'nomor_rumah' => 'No. 10',
            'status_domisili' => 'Warga Tetap (Pemilik Rumah)',
            'no_wa' => '085697913475',
            'pekerjaan' => 'Karyawan Swasta',
        ]);

        $res->assertRedirect(route('admin.warga.index'));
        $res->assertSessionHas('success');
        $this->assertDatabaseHas('wargas', ['nik' => '3276103110770002']);
    }

    public function test_bb_06_tambah_warga_dengan_nik_15_digit_ditolak(): void
    {
        $res = $this->actingAs($this->ketuaRt)->post(route('admin.warga.store'), [
            'nik' => '327610311077000', // 15 digit
            'no_kk' => '3276102209110003',
            'nama_lengkap' => 'Test 15 Digit',
            'gender' => 'L',
            'tempat_lahir' => 'Depok',
            'tgl_lahir' => '1990-01-01',
            'shdk' => 'Kepala Keluarga',
            'nama_jalan' => 'Jl. Mawar',
            'nomor_rumah' => 'No. 1',
            'status_domisili' => 'Warga Tetap (Pemilik Rumah)',
        ]);

        $res->assertSessionHasErrors('nik');
    }

    public function test_bb_07_tambah_warga_dengan_nik_sudah_terdaftar_ditolak(): void
    {
        Warga::create([
            'nik' => '3276103110770002',
            'no_kk' => '3276102209110003',
            'nama_lengkap' => 'Ade Kurniawan',
            'gender' => 'L',
            'tempat_lahir' => 'Bogor',
            'tgl_lahir' => '1977-10-31',
            'shdk' => 'Kepala Keluarga',
            'alamat_lengkap' => 'KP. Babakan',
            'status_domisili' => 'Warga Tetap (Pemilik Rumah)',
            'status_administrasi' => 'Aktif',
        ]);

        $res = $this->actingAs($this->ketuaRt)->post(route('admin.warga.store'), [
            'nik' => '3276103110770002',
            'no_kk' => '3276102209110003',
            'nama_lengkap' => 'Duplikat NIK',
            'gender' => 'L',
            'tempat_lahir' => 'Bogor',
            'tgl_lahir' => '1977-10-31',
            'shdk' => 'Kepala Keluarga',
            'nama_jalan' => 'KP. Babakan',
            'nomor_rumah' => 'No. 10',
            'status_domisili' => 'Warga Tetap (Pemilik Rumah)',
        ]);

        $res->assertSessionHasErrors('nik');
    }

    public function test_bb_08_membuka_daftar_data_warga_nik_dan_kk_tersamar(): void
    {
        Warga::create([
            'nik' => '3276103110770002',
            'no_kk' => '3276102209110003',
            'nama_lengkap' => 'Ade Kurniawan',
            'gender' => 'L',
            'tempat_lahir' => 'Bogor',
            'tgl_lahir' => '1977-10-31',
            'shdk' => 'Kepala Keluarga',
            'alamat_lengkap' => 'KP. Babakan',
            'status_domisili' => 'Warga Tetap (Pemilik Rumah)',
            'status_administrasi' => 'Aktif',
        ]);

        $res = $this->actingAs($this->ketuaRt)->get(route('admin.warga.index'));
        $res->assertOk();
        $res->assertInertia(fn ($page) => $page
            ->component('Admin/Warga/Index')
            ->has('wargas.data', 1)
        );
        // Verifikasi fungsi penyamaran NIK bawaan model/UI
        $warga = Warga::first();
        $this->assertStringContainsString('*', $warga->maskedNik());
    }

    // SKENARIO 3: PENGAJUAN SURAT (BB-09 .. BB-13)

    public function test_bb_09_mengajukan_surat_dengan_data_valid(): void
    {
        $res = $this->actingAs($this->warga1)->post(route('portal.surat.store'), [
            'jenis_surat' => LetterType::TEMPAT_TINGGAL,
            'nama' => 'Ade Kurniawan',
            'nik' => '3276103110770002',
            'tempat_lahir' => 'Bogor',
            'tanggal_lahir' => '1977-10-31',
            'jenis_kelamin' => 'Laki-laki',
            'pekerjaan' => 'Karyawan Swasta',
            'status_perkawinan' => 'Kawin',
            'agama' => 'Islam',
            'alamat' => 'KP. Babakan RT 01/08',
            'alasan_keperluan' => 'Administrasi bank',
        ]);

        $res->assertRedirect(route('portal.surat.index'));
        $letter = PengajuanSurat::first();
        $this->assertNotNull($letter);
        $this->assertSame(LetterStatus::DIAJUKAN, $letter->status);
        $this->assertNotEmpty($letter->nomor);
    }

    public function test_bb_10_mengirim_formulir_surat_isian_wajib_kosong(): void
    {
        $res = $this->actingAs($this->warga1)->post(route('portal.surat.store'), [
            'jenis_surat' => LetterType::TEMPAT_TINGGAL,
            'nama' => '',
            'nik' => '',
        ]);

        $res->assertSessionHasErrors(['nama', 'nik', 'tempat_lahir', 'tanggal_lahir', 'pekerjaan', 'alamat', 'alasan_keperluan']);
    }

    public function test_bb_11_mengisi_nik_surat_kurang_dari_16_digit(): void
    {
        $res = $this->actingAs($this->warga1)->post(route('portal.surat.store'), [
            'jenis_surat' => LetterType::TEMPAT_TINGGAL,
            'nama' => 'Ade Kurniawan',
            'nik' => '327610311077', // < 16 digit
            'tempat_lahir' => 'Bogor',
            'tanggal_lahir' => '1977-10-31',
            'jenis_kelamin' => 'Laki-laki',
            'pekerjaan' => 'Karyawan Swasta',
            'status_perkawinan' => 'Kawin',
            'agama' => 'Islam',
            'alamat' => 'KP. Babakan RT 01/08',
            'alasan_keperluan' => 'Administrasi bank',
        ]);

        $res->assertSessionHasErrors('nik');
    }

    public function test_bb_12_warga_membuka_riwayat_hanya_miliknya_yang_tampil(): void
    {
        PengajuanSurat::factory()->create(['pemohon_id' => $this->warga1->id, 'created_by' => $this->warga1->id]);
        PengajuanSurat::factory()->create(['pemohon_id' => $this->warga2->id, 'created_by' => $this->warga2->id]);

        $res = $this->actingAs($this->warga1)->get(route('portal.surat.index'));
        $res->assertOk();
        $res->assertInertia(fn ($page) => $page->has('letters.data', 1));
    }

    public function test_bb_13_warga_membuka_detail_surat_milik_warga_lain_ditolak(): void
    {
        $otherLetter = PengajuanSurat::factory()->create([
            'pemohon_id' => $this->warga2->id,
            'created_by' => $this->warga2->id,
        ]);

        $res = $this->actingAs($this->warga1)->get(route('portal.surat.show', $otherLetter));
        $res->assertForbidden();
    }

    // SKENARIO 4: VERIFIKASI DAN PENGESAHAN (BB-14 .. BB-18)

    public function test_bb_14_ketua_rt_verifikasi_surat_keterangan_terbit_dengan_nomor_resmi_dan_pdf(): void
    {
        $letter = PengajuanSurat::factory()->create([
            'pemohon_id' => $this->warga1->id,
            'created_by' => $this->warga1->id,
            'jenis_surat' => LetterType::KETERANGAN,
            'status' => LetterStatus::DIAJUKAN,
        ]);

        $res = $this->actingAs($this->ketuaRt)->post(route('admin.surat.verify', $letter));
        $res->assertRedirect();

        $letter->refresh();
        $this->assertSame(LetterStatus::TERBIT, $letter->status);
        $this->assertStringContainsString('/RT01/', (string) $letter->nomor_surat);
        $this->assertNotEmpty($letter->pdf_path);
    }

    public function test_bb_15_ketua_rt_verifikasi_surat_pernyataan_terbit_tanpa_nomor_resmi(): void
    {
        $letter = PengajuanSurat::factory()->create([
            'nomor' => 'SRT-2026-009',
            'pemohon_id' => $this->warga1->id,
            'created_by' => $this->warga1->id,
            'jenis_surat' => LetterType::TIDAK_MAMPU,
            'status' => LetterStatus::DIAJUKAN,
        ]);

        $res = $this->actingAs($this->ketuaRt)->post(route('admin.surat.verify', $letter));
        $res->assertRedirect();

        $letter->refresh();
        $this->assertSame(LetterStatus::TERBIT, $letter->status);
        $this->assertNull($letter->nomor_surat);
        $this->assertNotEmpty($letter->pdf_path);
    }

    public function test_bb_16_sekretaris_mencoba_verifikasi_surat_ditolak(): void
    {
        $letter = PengajuanSurat::factory()->create([
            'pemohon_id' => $this->warga1->id,
            'created_by' => $this->warga1->id,
            'jenis_surat' => LetterType::KETERANGAN,
            'status' => LetterStatus::DIAJUKAN,
        ]);

        $res = $this->actingAs($this->sekretaris)->post(route('admin.surat.verify', $letter));
        $res->assertForbidden();
    }

    public function test_bb_17_mencatat_pengesahan_rt_pada_surat_terbit(): void
    {
        $letter = PengajuanSurat::factory()->create([
            'pemohon_id' => $this->warga1->id,
            'created_by' => $this->warga1->id,
            'jenis_surat' => LetterType::KETERANGAN,
            'status' => LetterStatus::TERBIT,
        ]);

        $res = $this->actingAs($this->ketuaRt)->post(route('admin.surat.confirm-rt', $letter));
        $res->assertRedirect();

        $letter->refresh();
        $this->assertSame(LetterStatus::SELESAI_RT, $letter->status);
    }

    public function test_bb_18_sekretaris_mencatat_pengesahan_rw_setelah_rt(): void
    {
        $letter = PengajuanSurat::factory()->create([
            'pemohon_id' => $this->warga1->id,
            'created_by' => $this->warga1->id,
            'jenis_surat' => LetterType::KETERANGAN,
            'status' => LetterStatus::SELESAI_RT,
            'rt_confirmed_at' => now(),
        ]);

        $res = $this->actingAs($this->sekretaris)->post(route('admin.surat.confirm-rw', $letter));
        $res->assertRedirect();

        $letter->refresh();
        $this->assertSame(LetterStatus::SELESAI, $letter->status);
    }

    // SKENARIO 5: PDF DAN NOTIFIKASI (BB-19 .. BB-22)

    public function test_bb_19_warga_mengunduh_pdf_berstatus_terbit(): void
    {
        $letter = PengajuanSurat::factory()->create([
            'pemohon_id' => $this->warga1->id,
            'created_by' => $this->warga1->id,
            'jenis_surat' => LetterType::KETERANGAN,
            'status' => LetterStatus::DIAJUKAN,
        ]);

        $this->actingAs($this->ketuaRt)->post(route('admin.surat.verify', $letter));
        $letter->refresh();

        $res = $this->actingAs($this->warga1)->get(route('portal.surat.pdf.download', $letter));
        $res->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $res->headers->get('content-type'));
    }

    public function test_bb_20_membuka_pdf_saat_status_diajukan_ditolak(): void
    {
        $letter = PengajuanSurat::factory()->create([
            'pemohon_id' => $this->warga1->id,
            'created_by' => $this->warga1->id,
            'jenis_surat' => LetterType::KETERANGAN,
            'status' => LetterStatus::DIAJUKAN,
        ]);

        $res = $this->actingAs($this->warga1)->get(route('portal.surat.pdf.download', $letter));
        $res->assertForbidden();
    }

    public function test_bb_21_membuka_pdf_setelah_pengesahan_rt_ditutup(): void
    {
        $letter = PengajuanSurat::factory()->create([
            'pemohon_id' => $this->warga1->id,
            'created_by' => $this->warga1->id,
            'jenis_surat' => LetterType::KETERANGAN,
            'status' => LetterStatus::SELESAI_RT,
            'rt_confirmed_at' => now(),
        ]);

        $res = $this->actingAs($this->warga1)->get(route('portal.surat.pdf.download', $letter));
        $res->assertForbidden();
    }

    public function test_bb_22_konfirmasi_whatsapp_menghasilkan_tautan_wa_me_dengan_pesan_dan_nomor_benar(): void
    {
        Warga::create([
            'user_id' => $this->warga1->id,
            'nik' => '3276103110770002',
            'no_kk' => '3276102209110003',
            'nama_lengkap' => 'Ade Kurniawan',
            'gender' => 'L',
            'tempat_lahir' => 'Bogor',
            'tgl_lahir' => '1977-10-31',
            'shdk' => 'Kepala Keluarga',
            'alamat_lengkap' => 'KP. Babakan',
            'status_domisili' => 'Warga Tetap (Pemilik Rumah)',
            'no_wa' => '085697913475',
            'status_administrasi' => 'Aktif',
        ]);

        $letter = PengajuanSurat::factory()->create([
            'pemohon_id' => $this->warga1->id,
            'created_by' => $this->warga1->id,
            'jenis_surat' => LetterType::KETERANGAN,
            'status' => LetterStatus::TERBIT,
            'nomor' => '1/RT01/30/12/26',
        ]);

        $service = app(WhatsappGatewayService::class);
        $url = $service->buildWaMeUrl($letter);
        $this->assertNotNull($url);
        $this->assertStringStartsWith('https://wa.me/62', $url);
        $this->assertStringContainsString('Ade', urldecode($url));
    }

    // SKENARIO 6: LAPOR PINDAH/DATANG (BB-23 .. BB-26)

    public function test_bb_23_warga_mengirim_laporan_pindah_datang_beserta_dokumen(): void
    {
        UnitRumah::create([
            'nama_unit' => 'Blok A1 No. 1',
            'blok' => 'Blok A1',
            'nomor' => 'No. 1',
            'status_hunian' => 'kontrak',
        ]);

        $res = $this->actingAs($this->warga1)->post(route('portal.pindah-datang.store'), [
            'jenis' => MutasiType::DATANG,
            'nama' => 'Ade Kurniawan',
            'nik' => '3276103110770002',
            'kk' => '3276102209110003',
            'tanggal' => '2026-12-30',
            'alamatAsal' => 'Jl. Margonda Depok',
            'unit' => 'Blok A1 No. 1',
            'statusTinggal' => 'Kontrak / Sewa Tahunan',
            'files' => [UploadedFile::fake()->create('ktp.pdf', 150, 'application/pdf')],
        ]);

        $res->assertSessionHasNoErrors();
        $this->assertDatabaseHas('permohonan_mutasi', [
            'nik_pemohon' => '3276103110770002',
            'status' => MutasiStatus::MENUNGGU_PEMERIKSAAN,
        ]);
    }

    public function test_bb_24_mengirim_laporan_pindah_datang_isian_wajib_kosong_ditolak(): void
    {
        $res = $this->actingAs($this->warga1)->post(route('portal.pindah-datang.store'), [
            'jenis' => '',
            'nama' => '',
            'nik' => '',
        ]);

        $res->assertSessionHasErrors(['jenis', 'nama', 'nik']);
    }

    public function test_bb_25_pengurus_meminta_revisi_tanpa_alasan_ditolak(): void
    {
        $mutasi = PermohonanMutasi::create([
            'nomor_tiket' => 'PD-2026-1230-01',
            'jenis_mutasi' => MutasiType::DATANG,
            'nama_pemohon' => 'Ade Kurniawan',
            'nik_pemohon' => '3276103110770002',
            'no_kk' => '3276102209110003',
            'tanggal_rencana' => '2026-12-30',
            'alamat_asal' => 'Depok',
            'status' => MutasiStatus::MENUNGGU_PEMERIKSAAN,
        ]);

        $res = $this->actingAs($this->ketuaRt)->post(route('admin.mutasi.request-revision', $mutasi), [
            'alasan_revisi' => '',
        ]);

        $res->assertSessionHasErrors('alasan_revisi');
    }

    public function test_bb_26_pengurus_menyetujui_laporan_pindah_datang(): void
    {
        $unit = UnitRumah::create([
            'nama_unit' => 'Blok A1 No. 2',
            'blok' => 'Blok A1',
            'nomor' => 'No. 2',
            'status_hunian' => 'kosong',
        ]);

        $mutasi = PermohonanMutasi::create([
            'nomor_tiket' => 'PD-2026-1230-02',
            'user_id' => $this->warga1->id,
            'unit_rumah_id' => $unit->id,
            'jenis_mutasi' => MutasiType::DATANG,
            'nama_pemohon' => 'Ade Kurniawan',
            'nik_pemohon' => '3276103110770002',
            'no_kk' => '3276102209110003',
            'tanggal_rencana' => '2026-12-30',
            'alamat_asal' => 'Depok',
            'status' => MutasiStatus::MENUNGGU_PEMERIKSAAN,
            'checklist_alamat' => true,
            'checklist_nik' => true,
            'checklist_dokumen' => true,
        ]);

        DokumenMutasi::create([
            'permohonan_mutasi_id' => $mutasi->id,
            'jenis_dokumen' => 'KTP',
            'nama_dokumen' => 'ktp.pdf',
            'file_name' => 'ktp.pdf',
            'file_path' => 'mutasi/ktp.pdf',
            'mime_type' => 'application/pdf',
            'file_size' => 1024,
            'status_pemeriksaan' => 'sesuai',
        ]);

        $res = $this->actingAs($this->ketuaRt)->post(route('admin.mutasi.approve', $mutasi), [
            'checklist_alamat' => true,
            'checklist_nik' => true,
            'checklist_dokumen' => true,
        ]);

        $res->assertSessionHasNoErrors();
        $mutasi->refresh();
        $this->assertSame(MutasiStatus::SELESAI, $mutasi->status);
    }

    // SKENARIO 7: KELOLA PENGGUNA DAN AUDIT TRAIL (BB-27 .. BB-30)

    public function test_bb_27_ketua_rt_membuat_akun_dengan_username_baru(): void
    {
        $res = $this->actingAs($this->ketuaRt)->post(route('admin.users.store'), [
            'name' => 'Warga Baru RT 01',
            'username' => 'warga.baru01',
            'email' => 'warga.baru01@sukatani.id',
            'role' => Roles::WARGA,
            'password' => 'Sementara123!',
            'password_confirmation' => 'Sementara123!',
        ]);

        $res->assertSessionHasNoErrors();
        $this->assertDatabaseHas('users', ['username' => 'warga.baru01']);
    }

    public function test_bb_28_membuat_akun_dengan_username_sudah_dipakai_ditolak(): void
    {
        $res = $this->actingAs($this->ketuaRt)->post(route('admin.users.store'), [
            'name' => 'Duplikat',
            'username' => 'ade.warga', // sudah dipakai
            'email' => 'duplikat@sukatani.id',
            'role' => Roles::WARGA,
        ]);

        $res->assertSessionHasErrors('username');
    }

    public function test_bb_29_ketua_rt_membuka_audit_trail_setelah_ada_aktivitas(): void
    {
        AuditLog::create([
            'user_id' => $this->ketuaRt->id,
            'action' => 'user.created',
            'subject_type' => User::class,
            'subject_id' => (string) $this->warga1->id,
            'ip_address' => '127.0.0.1',
            'meta' => ['description' => 'Membuat akun warga baru'],
        ]);

        $res = $this->actingAs($this->ketuaRt)->get(route('admin.audit-trail.index'));
        $res->assertOk();
        $res->assertInertia(fn ($page) => $page
            ->component('Admin/AuditTrail/Index')
            ->has('logs.data', 1)
        );
    }

    public function test_bb_30_ekspor_audit_trail_ke_csv_dan_pdf(): void
    {
        AuditLog::create([
            'user_id' => $this->ketuaRt->id,
            'action' => 'user.created',
            'subject_type' => User::class,
            'subject_id' => (string) $this->warga1->id,
            'ip_address' => '127.0.0.1',
        ]);

        $csv = $this->actingAs($this->ketuaRt)->get(route('admin.audit-trail.export.csv'));
        $csv->assertOk();
        $this->assertStringContainsString('text/csv', (string) $csv->headers->get('content-type'));

        $pdf = $this->actingAs($this->ketuaRt)->get(route('admin.audit-trail.export.pdf'));
        $pdf->assertOk();
    }

    // SKENARIO 8: IURAN DAN LAPORAN KAS (BB-31 .. BB-32)

    public function test_bb_31_bendahara_menambah_transaksi_valid(): void
    {
        $res = $this->actingAs($this->bendahara)->post(route('bendahara.transaksi.store'), [
            'periode' => 'Januari–Juni 2025',
            'tanggal' => '2025-06-25',
            'keterangan' => 'Iuran kebersihan bulan Juni',
            'kategori' => 'Iuran Warga',
            'jenis' => 'pemasukan',
            'nominal' => 250000,
        ]);

        $res->assertRedirect();
        $this->assertDatabaseHas('transaksi_kas', [
            'keterangan' => 'Iuran kebersihan bulan Juni',
            'nominal' => 250000,
        ]);

        $landing = $this->get('/');
        $landing->assertInertia(fn ($page) => $page
            ->where('kasData.summary.totalPemasukan', 250000)
        );
    }

    public function test_bb_32_bendahara_menambah_transaksi_dibawah_1000_ditolak(): void
    {
        $res = $this->actingAs($this->bendahara)->post(route('bendahara.transaksi.store'), [
            'periode' => 'Januari–Juni 2025',
            'tanggal' => '2025-06-25',
            'keterangan' => 'Nominal terlalu kecil',
            'kategori' => 'Lainnya',
            'jenis' => 'pengeluaran',
            'nominal' => 500,
        ]);

        $res->assertSessionHasErrors('nominal');
    }
}
