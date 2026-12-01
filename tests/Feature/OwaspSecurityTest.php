<?php

namespace Tests\Feature;

use App\Models\Kategori;
use App\Models\Laporan;
use App\Models\User;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Tests\TestCase;

class OwaspSecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_mutasi_tanpa_token_csrf_ditolak_dengan_status_419(): void
    {
        $user = User::factory()->create([
            'role' => 'masyarakat',
        ]);

        $this->actingAs($user)->startSession();
        $this->app['session.store']->put('_token', 'token-sesi-valid');

        $request = Request::create('/lapor', 'POST', [
            'wilayah' => 'Pantai Kenjeran',
        ]);
        $request->setLaravelSession($this->app['session.store']);

        $middleware = new class($this->app, $this->app['encrypter']) extends ValidateCsrfToken {
            protected function runningUnitTests(): bool
            {
                return false;
            }
        };

        try {
            $response = $middleware->handle($request, fn () => response('ok', 200));
            $status = $response->getStatusCode();
        } catch (TokenMismatchException) {
            $status = 419;
        }

        $this->assertSame(419, $status);
    }

    public function test_payload_sql_injection_pada_filter_tidak_memicu_error_atau_bocor_data(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
        ]);

        $masyarakat = User::factory()->create([
            'role' => 'masyarakat',
        ]);

        $kategori = Kategori::first() ?? Kategori::factory()->create();

        Laporan::create([
            'id_user' => $masyarakat->id_user,
            'id_kategori' => $kategori->id_kategori ?? $kategori->id,
            'wilayah' => 'Pantai Kenjeran',
            'deskripsi' => 'Sampah plastik di pesisir',
            'foto' => 'laporan/test-foto.jpg',
            'latitude' => -7.2459,
            'longitude' => 112.7985,
            'status' => Laporan::STATUS_BARU,
            'prioritas' => Laporan::PRIORITAS_SEDANG ?? 'sedang',
            'waktu_laporan' => now(),
        ]);

        $tableName = (new Laporan)->getTable();

        $payloads = [
            "' OR '1'='1",
            "' UNION SELECT NULL, NULL--",
            "'; DROP TABLE {$tableName}; --",
        ];

        foreach ($payloads as $payload) {
            $response = $this->actingAs($admin)
                ->get('/laporan?wilayah=' . urlencode($payload));

            $response->assertStatus(200);
            $this->assertDatabaseHas($tableName, [
                'wilayah' => 'Pantai Kenjeran',
            ]);
        }
    }
}