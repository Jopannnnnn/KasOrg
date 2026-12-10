<?php

namespace Tests\Feature;

use App\Models\KategoriTransaksi;
use App\Models\Periode;
use App\Models\Role;
use App\Models\TransaksiKas;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\FinanceSchema;
use Tests\TestCase;

// Laravel melewati CSRF saat PHPUnit; suite ini memeriksa middleware aslinya.
class EnforceCsrfForSessionRegression extends ValidateCsrfToken
{
    protected function runningUnitTests()
    {
        return false;
    }
}

class ApiSessionRegressionTest extends TestCase
{
    private array $cookies = [];

    private string $password;

    private Periode $period;

    protected function setUp(): void
    {
        parent::setUp();
        if (! app()->environment('testing') || DB::getDriverName() !== 'sqlite'
            || DB::connection()->getDatabaseName() !== ':memory:') {
            throw new \RuntimeException('Suite session hanya boleh memakai SQLite :memory: testing.');
        }
        $this->app->bind(ValidateCsrfToken::class, EnforceCsrfForSessionRegression::class);
        $this->password = Str::random(40);
        $this->travelTo(now()->setDate(2030, 1, 15)->startOfDay());

        // Fixture RAM, tanpa RefreshDatabase, migration, seeder atau koneksi MySQL.
        Schema::create('roles', function (Blueprint $table): void {
            $table->id();
            $table->string('kode')->unique();
            $table->string('nama');
            $table->timestamps();
        });
        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('nim', 20)->unique();
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->foreignId('role_id')->constrained('roles')->restrictOnDelete();
            $table->string('status_akun')->default('aktif');
            $table->timestamp('last_login_at')->nullable();
            $table->rememberToken();
            $table->timestamps();
            $table->softDeletes();
        });
        FinanceSchema::create();
        $this->period = Periode::create([
            'tahun' => 2030, 'bulan' => 1, 'tanggal_mulai' => '2030-01-01',
            'tanggal_selesai' => '2030-01-31', 'saldo_awal' => '100.10', 'status' => 'terbuka',
        ]);
    }

    protected function tearDown(): void
    {
        $this->travelBack();
        parent::tearDown();
    }

    #[DataProvider('guestApiRequests')]
    public function test_guest_api_returns_json_401(string $route, string $accept): void
    {
        $this->request('GET', route($route), [], ['HTTP_ACCEPT' => $accept])
            ->assertUnauthorized()->assertHeader('Content-Type', 'application/json')
            ->assertExactJson([
                'success' => false, 'message' => 'Silakan login terlebih dahulu.',
                'data' => null, 'errors' => null,
            ]);
    }

    public static function guestApiRequests(): array
    {
        return [
            'kategori HTML' => ['api.kategori-transaksi', 'text/html'],
            'kategori JSON' => ['api.kategori-transaksi', 'application/json'],
            'ringkasan HTML' => ['api.transparansi.ringkasan', 'text/html'],
            'ringkasan JSON' => ['api.transparansi.ringkasan', 'application/json'],
        ];
    }

    #[DataProvider('roles')]
    public function test_real_login_cookie_authenticates_api_and_dashboard(string $role): void
    {
        $user = $this->account($role);
        $this->assertNotSame($this->password, $user->password);
        $this->assertTrue(Hash::check($this->password, $user->password));
        $this->login($user);
        $this->request('GET', route('dashboard'))->assertRedirect(route($role.'.dashboard'));
        $this->request('GET', route($role.'.dashboard'))->assertOk()->assertViewIs($role.'.dashboard');
        foreach (['api.kategori-transaksi', 'api.transparansi.ringkasan'] as $route) {
            $this->request('GET', route($route))->assertOk()->assertJsonPath('success', true);
        }
    }

    public static function roles(): array
    {
        return ['admin' => ['admin'], 'anggota' => ['anggota']];
    }

    public function test_login_cookie_is_required_even_after_a_successful_request(): void
    {
        $this->login($this->account());
        $cookies = $this->cookies;
        $this->request('GET', route('api.kategori-transaksi'))->assertOk();
        foreach (['api.kategori-transaksi', 'api.transparansi.ringkasan'] as $route) {
            $this->cookies = [];
            $this->request('GET', route($route))->assertUnauthorized();
        }
        $this->cookies = $cookies;
        $this->request('GET', route('api.kategori-transaksi'))->assertOk();
    }

    #[DataProvider('invalidLogins')]
    public function test_invalid_login_returns_indonesian_json_422(string $scenario, array $errors): void
    {
        $user = $this->account();
        if ($scenario === 'inactive') {
            $user->update(['status_akun' => 'nonaktif']);
        }
        $token = $this->csrf($this->request('GET', route('login'))->assertOk());
        $credentials = match ($scenario) {
            'empty' => [],
            'email' => ['email' => 'bukan-email', 'password' => $this->password],
            default => ['email' => $user->email, 'password' => $scenario === 'wrong' ? 'salah' : $this->password],
        };
        $response = $this->request('POST', route('login.store'), $credentials + ['_token' => $token], ['HTTP_ACCEPT' => 'application/json'])
            ->assertUnprocessable()->assertJsonValidationErrors(array_keys($errors));
        foreach ($errors as $field => $message) {
            $response->assertJsonPath('errors.'.$field.'.0', $message);
        }
        $this->assertGuest();
        $this->request('GET', route('api.kategori-transaksi'))->assertUnauthorized();
    }

    public static function invalidLogins(): array
    {
        return [
            'kosong' => ['empty', ['email' => 'Alamat email wajib diisi.', 'password' => 'Kata sandi wajib diisi.']],
            'format email' => ['email', ['email' => 'Format alamat email tidak valid.']],
            'password salah' => ['wrong', ['email' => 'Email atau kata sandi tidak sesuai, atau akun tidak aktif.']],
            'akun nonaktif' => ['inactive', ['email' => 'Email atau kata sandi tidak sesuai, atau akun tidak aktif.']],
        ];
    }

    #[DataProvider('invalidCsrf')]
    public function test_login_rejects_missing_or_wrong_csrf_with_419(?string $token): void
    {
        $user = $this->account();
        $this->request('GET', route('login'))->assertOk();
        $this->request('POST', route('login.store'), [
            'email' => $user->email, 'password' => $this->password, '_token' => $token,
        ])->assertStatus(419);
        $this->assertGuest();
    }

    public static function invalidCsrf(): array
    {
        return ['tanpa token' => [null], 'token salah' => ['token-tidak-cocok']];
    }

    public function test_categories_filter_exposes_only_public_fields(): void
    {
        $this->login($this->account());
        $income = KategoriTransaksi::create(['nama' => 'Donasi', 'jenis' => 'pemasukan', 'is_sistem' => false]);
        $expense = KategoriTransaksi::create(['nama' => 'Konsumsi', 'jenis' => 'pengeluaran', 'is_sistem' => false]);
        $this->request('GET', route('api.kategori-transaksi'))->assertOk()->assertJsonCount(2, 'data');
        foreach ([$income, $expense] as $category) {
            $this->request('GET', route('api.kategori-transaksi', ['jenis' => $category->jenis]))->assertOk()
                ->assertExactJson([
                    'success' => true, 'message' => 'Kategori transaksi berhasil diambil.',
                    'data' => [['id' => $category->id, 'nama' => $category->nama, 'jenis' => $category->jenis]], 'errors' => null,
                ]);
        }
    }

    #[DataProvider('invalidFilters')]
    public function test_api_validation_returns_indonesian_422(string $route, array $query, string $field, string $message): void
    {
        $this->login($this->account());
        $this->request('GET', route($route, $query))->assertUnprocessable()
            ->assertJsonPath('success', false)->assertJsonPath('data', null)
            ->assertJsonPath('message', 'Parameter tidak valid.')
            ->assertJsonPath('errors.'.$field.'.0', $message);
    }

    public static function invalidFilters(): array
    {
        return [
            'jenis tidak valid' => ['api.kategori-transaksi', ['jenis' => 'abc'], 'jenis', 'Pilihan Jenis kategori tidak valid.'],
            'jenis array' => ['api.kategori-transaksi', ['jenis' => ['pemasukan']], 'jenis', 'Pilihan Jenis kategori tidak valid.'],
            'periode teks' => ['api.transparansi.ringkasan', ['periode_id' => 'abc'], 'periode_id', 'Periode harus berupa angka bulat.'],
            'periode negatif' => ['api.transparansi.ringkasan', ['periode_id' => -1], 'periode_id', 'Periode minimal 1.'],
            'periode tidak ada' => ['api.transparansi.ringkasan', ['periode_id' => 999999], 'periode_id', 'Periode tidak ditemukan.'],
        ];
    }

    #[DataProvider('roles')]
    public function test_summary_matches_dashboard_for_selected_default_and_all_periods(string $role): void
    {
        $user = $this->account($role);
        $this->login($user);
        foreach ([['pemasukan', '20.20'], ['pemasukan', '0.10'], ['pengeluaran', '5.05']] as [$type, $amount]) {
            $category = KategoriTransaksi::firstOrCreate(['nama' => $type, 'jenis' => $type]);
            TransaksiKas::create([
                'tanggal' => '2030-01-15', 'jenis' => $type, 'kategori_transaksi_id' => $category->id,
                'nominal' => $amount, 'sumber' => 'manual', 'dibuat_oleh' => $user->id, 'keterangan' => 'Data privat '.$user->email,
            ]);
        }
        // Transaksi di luar rentang dan arsip tidak boleh masuk ringkasan Januari.
        $outside = TransaksiKas::create([
            'tanggal' => '2029-12-31', 'jenis' => 'pemasukan', 'kategori_transaksi_id' => KategoriTransaksi::where('jenis', 'pemasukan')->value('id'),
            'nominal' => '999.00', 'sumber' => 'manual', 'dibuat_oleh' => $user->id, 'keterangan' => 'Di luar periode',
        ]);
        $archived = $outside->replicate();
        $archived->tanggal = '2030-01-15';
        $archived->save();
        $archived->delete();
        $next = Periode::create([
            'tahun' => 2030, 'bulan' => 2, 'tanggal_mulai' => '2030-02-01',
            'tanggal_selesai' => '2030-02-28', 'saldo_awal' => '115.35', 'status' => 'terbuka',
        ]);
        $february = $outside->replicate();
        $february->fill(['tanggal' => '2030-02-15', 'nominal' => '10.01']);
        $february->save();
        $queries = [];
        DB::listen(function ($event) use (&$queries): void {
            $queries[] = $event->sql;
        });
        foreach ([
            [[], '100.10', '20.30', '5.05', '115.35', 3],
            [['periode_id' => $this->period->id], '100.10', '20.30', '5.05', '115.35', 3],
            [['periode_id' => $next->id], '115.35', '10.01', '0.00', '125.36', 1],
            [['periode_id' => 'semua'], '100.10', '30.31', '5.05', '125.36', 4],
        ] as [$query, $opening, $income, $expense, $closing, $count]) {
            $api = $this->request('GET', route('api.transparansi.ringkasan', $query))->assertOk()
                ->assertJsonPath('data.saldo_awal', $opening)->assertJsonPath('data.pemasukan', $income)
                ->assertJsonPath('data.pengeluaran', $expense)->assertJsonPath('data.saldo_akhir', $closing)
                ->assertJsonPath('data.jumlah_transaksi', $count)->assertJsonPath('data.mata_uang', 'IDR')
                ->assertDontSee($user->email)->assertDontSee('keterangan')->assertDontSee('password');
            $dashboard = $this->request('GET', route($role.'.dashboard', $query))->assertOk()
                ->assertSee($closing === '115.35' ? 'Rp 115,35' : 'Rp 125,36');
            $summary = $dashboard->viewData('summary');
            foreach (['opening' => 'saldo_awal', 'income' => 'pemasukan', 'expense' => 'pengeluaran', 'closing' => 'saldo_akhir', 'count' => 'jumlah_transaksi', 'snapshotMismatch' => 'snapshot_berbeda'] as $web => $json) {
                $this->assertSame($summary[$web], $api->json('data.'.$json));
            }
            $this->assertSame($dashboard->viewData('scope')['start'], $api->json('data.periode.tanggal_mulai'));
            $this->assertSame($dashboard->viewData('scope')['end'], $api->json('data.periode.tanggal_selesai'));
            $this->assertCount(count($summary['bars']), $api->json('data.grafik_bulanan'));
            $this->assertSame($summary['bars'][0]['income'], $api->json('data.grafik_bulanan.0.pemasukan'));
            $this->assertSame($summary['allocations'][0]['amount'] ?? null, $api->json('data.alokasi_pengeluaran.0.nominal'));
        }
        $this->assertFalse(collect($queries)->contains(fn ($sql) => preg_match('/^\s*(insert|update|delete|alter|drop|create)\b/i', $sql)), 'GET API/dashboard tidak boleh menulis data domain.');
    }

    public function test_unknown_api_endpoint_returns_json_404(): void
    {
        $this->login($this->account());
        $this->request('GET', '/api/endpoint-tidak-ada')->assertNotFound()
            ->assertExactJson(['success' => false, 'message' => 'Endpoint tidak ditemukan.', 'data' => null, 'errors' => null]);
    }

    public function test_member_cannot_access_admin_dashboard(): void
    {
        $this->login($this->account());
        $this->request('GET', route('admin.dashboard'))->assertForbidden();
        $this->request('GET', route('anggota.dashboard'))->assertOk();
    }

    public function test_deactivated_session_returns_403_then_401(): void
    {
        $user = $this->account();
        $this->login($user);
        $user->update(['status_akun' => 'nonaktif']);
        $this->request('GET', route('api.transparansi.ringkasan'))->assertForbidden()->assertJsonPath('success', false);
        $this->request('GET', route('api.kategori-transaksi'))->assertUnauthorized();
    }

    #[DataProvider('roles')]
    public function test_logout_rotates_session_and_revokes_both_apis_and_dashboard(string $role): void
    {
        $this->login($this->account($role));
        $dashboard = $this->request('GET', route($role.'.dashboard'))->assertOk();
        $token = $this->csrf($dashboard);
        $oldId = session()->getId();
        $oldCookies = $this->cookies;
        $this->request('POST', route('logout'), ['_token' => $token])->assertRedirect(route('login'));
        $this->assertGuest();
        $this->assertNotSame($oldId, session()->getId());
        $this->assertNotSame($token, session()->token());
        foreach (['api.kategori-transaksi', 'api.transparansi.ringkasan'] as $route) {
            $this->request('GET', route($route))->assertUnauthorized()->assertJsonPath('success', false);
        }
        $this->request('GET', route($role.'.dashboard'))->assertRedirect(route('login'));
        // Replay cookie sesi sebelum logout juga harus gagal, bukan sekadar cookie baru.
        $this->cookies = $oldCookies;
        $this->request('GET', route('api.kategori-transaksi'))->assertUnauthorized();
    }

    public function test_stale_csrf_cannot_logout_but_current_header_token_can(): void
    {
        $user = $this->account();
        $stale = $this->csrf($this->request('GET', route('login'))->assertOk());
        $this->request('POST', route('login.store'), ['email' => $user->email, 'password' => $this->password, '_token' => $stale])
            ->assertRedirect(route('anggota.dashboard'));
        $token = $this->csrf($this->request('GET', route('anggota.dashboard'))->assertOk());
        $this->assertNotSame($stale, $token);
        $this->request('POST', route('logout'), ['_token' => $stale])->assertStatus(419);
        $this->request('GET', route('api.kategori-transaksi'))->assertOk();
        $this->request('POST', route('logout'), [], ['HTTP_X_CSRF_TOKEN' => $token])->assertRedirect(route('login'));
        $this->request('GET', route('api.kategori-transaksi'))->assertUnauthorized();
    }

    private function account(string $role = 'anggota'): User
    {
        return User::create([
            'name' => 'Akun uji '.$role, 'nim' => '20300001', 'email' => $role.'@session-test.invalid',
            'password' => $this->password, 'status_akun' => 'aktif',
            'role_id' => Role::create(['kode' => $role, 'nama' => ucfirst($role)])->id,
        ]);
    }

    private function login(User $user): void
    {
        $page = $this->request('GET', route('login'))->assertOk()->assertCookie(config('session.cookie'));
        $token = $this->csrf($page);
        $oldId = session()->getId();
        $this->request('POST', route('login.store'), ['email' => $user->email, 'password' => $this->password, '_token' => $token])
            ->assertRedirect(route($user->role->kode.'.dashboard'))->assertCookie(config('session.cookie'));
        $this->assertAuthenticatedAs($user);
        $this->assertNotSame($oldId, session()->getId());
    }

    private function csrf(TestResponse $response): string
    {
        $document = new \DOMDocument;
        @$document->loadHTML($response->getContent());
        $nodes = (new \DOMXPath($document))->query('//input[@name="_token"]/@value');
        $this->assertGreaterThan(0, $nodes->length, 'Token harus berasal dari form HTML aplikasi.');

        return $nodes->item(0)->nodeValue;
    }

    private function request(string $method, string $url, array $data = [], array $server = []): TestResponse
    {
        // Bersihkan cache user/atribut antar-request, tetapi pertahankan handler RAM.
        // Dengan demikian, middleware harus membaca sesi dari cookie terenkripsi.
        Auth::forgetGuards();
        $this->app['session']->driver()->flush();
        $response = $this->call($method, $url, $data, $this->cookies, [], $server);
        if (getenv('KASORG_TEST_HTTP_EVIDENCE') === '1') {
            // Bukti terminal opsional; tidak mencetak body, token atau cookie.
            fwrite(STDOUT, sprintf("HTTP | %s | %s %s | actual=%d\n", $this->nameWithDataSet(), $method, parse_url($url, PHP_URL_PATH), $response->status()));
        }
        foreach ($response->headers->getCookies() as $cookie) {
            $this->cookies[$cookie->getName()] = $cookie->getValue();
        }

        return $response;
    }
}
