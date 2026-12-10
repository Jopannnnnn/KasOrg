<?php

namespace Tests\Feature;

use App\Models\JenisIuran;
use App\Models\KategoriTransaksi;
use App\Models\PembayaranIuran;
use App\Models\Periode;
use App\Models\Role;
use App\Models\TagihanIuran;
use App\Models\TransaksiKas;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ChromiumPasswordCheck;
use Tests\Support\FinanceSchema;
use Tests\TestCase;

class FormValidationTest extends TestCase
{
    private User $admin;
    private User $member;
    private TagihanIuran $bill;

    protected function setUp(): void
    {
        parent::setUp();
        if (! app()->environment('testing') || DB::getDriverName() !== 'sqlite' || DB::connection()->getDatabaseName() !== ':memory:') {
            throw new \RuntimeException('Pengujian form hanya di SQLite :memory: terisolasi.');
        }
        Schema::create('roles', function (Blueprint $t): void {
            $t->id(); $t->string('kode')->unique(); $t->string('nama'); $t->timestamps();
        });
        Schema::create('users', function (Blueprint $t): void {
            $t->id(); $t->string('name'); $t->string('nim', 20)->unique(); $t->string('email')->unique();
            $t->string('password'); $t->foreignId('role_id')->constrained('roles'); $t->string('status_akun');
            $t->timestamp('email_verified_at')->nullable(); $t->timestamp('last_login_at')->nullable();
            $t->rememberToken(); $t->timestamps(); $t->softDeletes();
        });
        FinanceSchema::create();
        foreach (['admin', 'anggota'] as $code) {
            $role = Role::create(['kode' => $code, 'nama' => ucfirst($code)]);
            $account = User::create(['name' => 'Fixture '.$code, 'nim' => $code === 'admin' ? '99101' : '99102',
                'email' => $code.'@form-test.invalid', 'password' => Str::random(32).'Aa1!',
                'role_id' => $role->id, 'status_akun' => 'aktif']);
            if ($code === 'admin') $this->admin = $account;
            else $this->member = $account;
        }
        $period = Periode::create(['tahun' => 2030, 'bulan' => 1, 'tanggal_mulai' => '2030-01-01',
            'tanggal_selesai' => '2030-01-31', 'saldo_awal' => '0', 'status' => 'terbuka']);
        $type = JenisIuran::create(['nama' => 'Iuran fixture validasi', 'nominal' => '50000.00', 'aktif' => true]);
        $this->bill = TagihanIuran::create(['user_id' => $this->member->id, 'jenis_iuran_id' => $type->id,
            'periode_id' => $period->id, 'nominal' => '50000.00', 'status' => 'belum_lunas']);
        Storage::fake('bukti');
    }

    public static function uploadCases(): array
    {
        return [
            'png bawah 5 MB' => [1024, 'bukti.png', 'png', true],
            'png tepat 5 MB' => [5242880, 'bukti.png', 'png', true],
            'png lebih satu byte' => [5242881, 'bukti.png', 'png', false],
            'png 10 MB' => [10485760, 'bukti.png', 'png', false],
            'teks menyamar jpg' => [1024, 'bukti.jpg', 'text', false],
            'png berekstensi jpg' => [1024, 'bukti.jpg', 'png', false],
            'png berekstensi pdf' => [1024, 'bukti.pdf', 'png', false],
            'ekstensi ganda berbahaya' => [1024, 'bukti.png.php', 'png', false],
        ];
    }

    #[DataProvider('uploadCases')]
    public function test_actual_upload_boundary_and_content(string|int $bytes, string $name, string $content, bool $valid): void
    {
        $image = $content === 'png'
            ? base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jVbQAAAAASUVORK5CYII=')
            : 'Ini bukan gambar.';
        $temporary = UploadedFile::fake()->createWithContent($name, $image.str_repeat("\0", (int) $bytes - strlen($image)));
        // UploadedFile asli: File fake Laravel menebak MIME dari nama, bukan isi.
        // Header klien sengaja mengaku JPEG; server wajib membaca isi PNG/teks.
        $file = new UploadedFile($temporary->getPathname(), $name, 'image/jpeg', UPLOAD_ERR_OK, true);
        $this->assertSame((int) $bytes, filesize($file->getPathname()));
        $response = $this->actingAs($this->member)->postJson(route('anggota.pembayaran.store', $this->bill), [
            'metode' => 'transfer', 'tanggal_bayar' => today()->toDateString(), 'bukti' => $file,
        ]);
        if ($valid) {
            $response->assertRedirect(route('anggota.tagihan'))->assertSessionHasNoErrors();
            $this->assertSame(1, PembayaranIuran::count());
            $this->assertCount(1, Storage::disk('bukti')->allFiles());
            $payment = PembayaranIuran::firstOrFail();
            $this->assertSame('menunggu', $payment->status);
            $this->get(route('pembayaran.bukti', $payment))->assertOk()->assertHeader('Cache-Control', 'no-store, private');
            $this->actingAs($this->admin)->get(route('pembayaran.bukti', $payment))->assertOk();
            $this->actingAs($this->member);
        } else {
            $response->assertUnprocessable()->assertJsonValidationErrors('bukti');
            if ((int) $bytes > 5242880) $response->assertJsonPath('errors.bukti.0', 'Ukuran file bukti pembayaran maksimal 5 MB.');
            $this->assertSame(0, PembayaranIuran::count());
            $this->assertCount(0, Storage::disk('bukti')->allFiles());
        }
        $this->assertSame(0, TransaksiKas::count());
        $this->assertSame('belum_lunas', $this->bill->fresh()->status);
    }

    public function test_transfer_requires_proof_and_cash_does_not(): void
    {
        $this->actingAs($this->member)->postJson(route('anggota.pembayaran.store', $this->bill), [
            'metode' => 'transfer', 'tanggal_bayar' => today()->toDateString(),
        ])->assertUnprocessable()->assertJsonPath('errors.bukti.0', 'Bukti transfer wajib diunggah.');
        $this->assertSame(0, PembayaranIuran::count());
        $this->postJson(route('anggota.pembayaran.store', $this->bill), [
            'metode' => 'tunai', 'tanggal_bayar' => today()->toDateString(),
        ])->assertRedirect(route('anggota.tagihan'));
        $this->assertNull(PembayaranIuran::firstOrFail()->bukti_path);
        $this->assertCount(0, Storage::disk('bukti')->allFiles());
        $this->assertSame(0, TransaksiKas::count());
    }

    public function test_empty_forms_and_business_fields_rejected_without_writes(): void
    {
        $this->actingAs($this->admin)->postJson(route('admin.anggota.store'), [])
            ->assertUnprocessable()->assertJsonValidationErrors(['name', 'nim', 'email', 'password', 'status_akun']);
        $this->postJson(route('admin.iuran.store'), [])->assertUnprocessable()
            ->assertJsonValidationErrors(['user_id', 'jenis_iuran_id', 'periode_id']);
        $this->postJson(route('admin.iuran.jenis.store'), ['nama' => 'Duplikat', 'nominal' => '-1'])
            ->assertUnprocessable()->assertJsonValidationErrors('nominal');
        $this->postJson(route('admin.transaksi.store'), [])->assertUnprocessable()
            ->assertJsonValidationErrors(['jenis', 'kategori_transaksi_id', 'periode_id', 'tanggal', 'nominal', 'keterangan']);
        $this->postJson(route('admin.iuran.jenis.store'), ['nama' => $this->bill->jenisIuran->nama, 'nominal' => '100'])
            ->assertUnprocessable()->assertJsonValidationErrors('nama');
        $this->assertSame(2, User::count());
        $this->assertSame(1, JenisIuran::count());
        $this->assertSame(1, TagihanIuran::count());
        $this->assertSame(0, TransaksiKas::count());
        $this->actingAs($this->member)->postJson(route('admin.iuran.store'), [])->assertForbidden();
    }

    public function test_form_errors_preserve_context_and_safe_input_but_not_password(): void
    {
        $this->actingAs($this->member)->post(route('anggota.pembayaran.store', $this->bill), [
            'metode' => 'transfer', 'tanggal_bayar' => today()->toDateString(), 'catatan' => 'Catatan dipertahankan',
        ])->assertRedirect(route('anggota.tagihan'))->assertSessionHasErrors('bukti')
            ->assertSessionHas('_old_input._modal', 'bayar-'.$this->bill->id)
            ->assertSessionHas('_old_input.catatan', 'Catatan dipertahankan');
        $this->get(route('anggota.tagihan'))->assertOk()->assertSee('Bukti transfer wajib diunggah.')
            ->assertSee('kasorg-validation-state')->assertSee('js/kasorg-validation.js');
        $this->actingAs($this->admin)->post(route('admin.anggota.store'), [
            'name' => 'Nama tetap', 'nim' => 'abc', 'email' => 'contoh@form-test.invalid', 'status_akun' => 'aktif',
            'password' => 'rahasia-salah', 'password_confirmation' => 'rahasia-salah',
        ])->assertRedirect(route('admin.anggota'))->assertSessionHasErrors(['nim', 'password']);
        $this->assertSame('Nama tetap', session()->getOldInput('name'));
        $this->assertNull(session()->getOldInput('password'));
        $this->assertNull(session()->getOldInput('password_confirmation'));
    }

    public function test_post_limit_returns_indonesian_413_without_payment_or_file(): void
    {
        $this->actingAs($this->member)->call('POST', route('anggota.pembayaran.store', $this->bill), [], [], [], [
            'CONTENT_LENGTH' => 100 * 1024 * 1024,
        ])->assertStatus(413)->assertSee('Permintaan terlalu besar untuk server.')
            ->assertDontSee('PostTooLargeException')->assertDontSee('Stack trace');
        $this->assertSame(0, PembayaranIuran::count());
        $this->assertCount(0, Storage::disk('bukti')->allFiles());
    }

    public function test_frontend_validation_in_chrome_without_operational_server(): void
    {
        $browser = getenv('KASORG_BROWSER_EXECUTABLE');
        if (! $browser || ! is_file($browser)) $this->markTestSkipped('Chromium belum dikonfigurasi; bukan PASS.');
        $html = $this->actingAs($this->member)->get(route('anggota.tagihan'))->assertOk()->getContent();
        $results = ChromiumPasswordCheck::runInteractive($html, $browser, 'validation');
        $this->assertNotEmpty($results);
        foreach ($results as $check) $this->assertTrue($check['passed'], $check['name']);
    }

    public static function browserForms(): array
    {
        return [['login'], ['anggota'], ['jenis'], ['manual'], ['verifikasi']];
    }

    #[DataProvider('browserForms')]
    public function test_other_forms_show_field_errors_in_chrome(string $form): void
    {
        $browser = getenv('KASORG_BROWSER_EXECUTABLE');
        if (! $browser || ! is_file($browser)) $this->markTestSkipped('Chromium belum dikonfigurasi; bukan PASS.');
        if ($form === 'login') {
            $response = $this->get(route('login'));
        } else {
            $this->actingAs($this->admin);
            if ($form === 'manual') KategoriTransaksi::create(['nama' => 'Kategori uji form', 'jenis' => 'pemasukan', 'is_sistem' => false]);
            if ($form === 'verifikasi') PembayaranIuran::create(['tagihan_iuran_id' => $this->bill->id,
                'diajukan_oleh' => $this->member->id, 'metode' => 'tunai', 'nominal' => '50000.00',
                'tanggal_bayar' => today()->toDateString(), 'status' => 'menunggu']);
            $route = ['anggota' => 'admin.anggota', 'jenis' => 'admin.iuran.jenis.index',
                'manual' => 'admin.transaksi', 'verifikasi' => 'admin.verifikasi'][$form];
            $response = $this->get(route($route));
        }
        $results = ChromiumPasswordCheck::runInteractive($response->assertOk()->getContent(), $browser, 'validation-'.$form);
        $this->assertNotEmpty($results);
        foreach ($results as $check) $this->assertTrue($check['passed'], $check['name']);
    }
}
