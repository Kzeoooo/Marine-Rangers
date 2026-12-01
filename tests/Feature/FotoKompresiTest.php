<?php

namespace Tests\Feature;

use App\Models\Kategori;
use App\Models\Laporan;
use App\Models\User;
use App\Services\FotoKompresiService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class FotoKompresiTest extends TestCase
{
    use RefreshDatabase;

    public function test_service_mengompresi_dan_memperkecil_dimensi_foto(): void
    {
        if (! extension_loaded('gd')) {
            $this->markTestSkipped('Ekstensi GD tidak aktif di lingkungan PHP ini.');
        }

        Storage::fake('public');

        $fotoBesar = UploadedFile::fake()->image('bukti-sampah.jpg', 2400, 1800);
        $ukuranAsli = $fotoBesar->getSize();

        $service = app(FotoKompresiService::class);
        $path = $service->simpanTerompresi($fotoBesar, 'laporan', 'public');

        Storage::disk('public')->assertExists($path);

        $fullPath = Storage::disk('public')->path($path);
        [$width, $height] = getimagesize($fullPath);
        $ukuranTerompresi = filesize($fullPath);

        $this->assertSame(1280, $width, "Path tersimpan: {$path} (kemungkinan jatuh ke store() biasa)");
        $this->assertSame(960, $height);
        $this->assertLessThan($ukuranAsli, $ukuranTerompresi);
    }

    public function test_upload_foto_laporan_dikompresi_dan_diperkecil_dimensinya(): void
    {
        if (! extension_loaded('gd')) {
            $this->markTestSkipped('Ekstensi GD tidak aktif di lingkungan PHP ini.');
        }

        Storage::fake('public');

        $user = User::factory()->create([
            'role' => User::ROLE_MASYARAKAT,
        ]);

        $kategori = Kategori::first() ?? Kategori::create([
            'nama_kategori' => 'Sampah Plastik',
        ]);

        $fotoBesar = UploadedFile::fake()->image('bukti-sampah.jpg', 2400, 1800);
        $ukuranAsli = $fotoBesar->getSize();

        $response = $this->actingAs($user)->post('/lapor', [
            'id_kategori' => $kategori->id_kategori ?? $kategori->id,
            'wilayah' => 'Pantai Kenjeran',
            'deskripsi' => 'Tumpukan jaring dan sampah plastik di pesisir.',
            'latitude' => -7.2500,
            'longitude' => 112.7900,
            'foto' => $fotoBesar,
        ]);

        $response->assertRedirect(route('laporan.index'));

        $laporan = Laporan::latest('id_laporan')->first();
        $this->assertNotNull($laporan);
        $this->assertNotNull($laporan->foto);

        Storage::disk('public')->assertExists($laporan->foto);

        $fullPath = Storage::disk('public')->path($laporan->foto);
        [$width, $height] = getimagesize($fullPath);
        $ukuranTerompresi = filesize($fullPath);

        $this->assertLessThanOrEqual(1280, max($width, $height), "File tersimpan di: {$laporan->foto}");
        $this->assertSame(1280, $width);
        $this->assertSame(960, $height);
        $this->assertLessThan($ukuranAsli, $ukuranTerompresi);
    }
}