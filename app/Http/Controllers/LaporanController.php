<?php

namespace App\Http\Controllers;

use App\Helpers\LogAktivitasHelper;
use App\Http\Requests\LaporanRequest;
use App\Models\Kategori;
use App\Models\Laporan;
use App\Models\Pembersihan;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class LaporanController extends Controller
{
    public function index(): View
    {
        $laporans = Laporan::with(['user', 'kategori'])
            ->latest('waktu_laporan')
            ->paginate(10);

        return view('lapor.index', compact('laporans'));
    }

    public function create(): View
    {
        $kategoris = Kategori::all();

        return view('lapor.create', compact('kategoris'));
    }

    public function store(LaporanRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $validated['id_user'] = auth()->id();
        $validated['waktu_laporan'] = now('Asia/Jakarta');
        $validated['status'] = Laporan::STATUS_BARU;

        if ($request->hasFile('foto')) {
            $validated['foto'] = $request->file('foto')->store('laporan', 'public');
        }

        $laporan = Laporan::create($validated);

        LogAktivitasHelper::catat(
            auth()->id(),
            'Mengirim laporan #' . str_pad((string) $laporan->id_laporan, 4, '0', STR_PAD_LEFT) . '.'
        );

        return redirect()
            ->route('laporan.show', $laporan->id_laporan)
            ->with('success', 'Laporan berhasil dikirim.');
    }

    public function show(int $id): View
    {
        $laporan = Laporan::with(['user', 'kategori', 'pembersihan.user'])
            ->findOrFail($id);

        return view('lapor.show', compact('laporan'));
    }

    public function updateStatus(Request $request, int $id): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'string', 'in:dipantau,ditindaklanjuti'],
        ]);

        $laporan = Laporan::findOrFail($id);
        $laporan->update(['status' => $validated['status']]);

        LogAktivitasHelper::catat(
            auth()->id(),
            'Mengubah status laporan #' . str_pad((string) $laporan->id_laporan, 4, '0', STR_PAD_LEFT)
                . ' menjadi ' . $validated['status'] . '.'
        );

        return redirect()
            ->route('laporan.show', $laporan->id_laporan)
            ->with('success', 'Status laporan berhasil diperbarui.');
    }

    public function tindakLanjut(Request $request, int $id): RedirectResponse
    {
        $validated = $request->validate([
            'deskripsi_hasil' => ['required', 'string'],
            'foto_hasil' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);

        $laporan = Laporan::findOrFail($id);

        DB::transaction(function () use ($laporan, $validated, $request): void {
            $fotoHasil = null;

            if ($request->hasFile('foto_hasil')) {
                $fotoHasil = $request->file('foto_hasil')->store('pembersihan', 'public');
            }

            Pembersihan::create([
                'id_laporan' => $laporan->id_laporan,
                'id_user' => auth()->id(),
                'tanggal' => now('Asia/Jakarta')->toDateString(),
                'deskripsi_hasil' => $validated['deskripsi_hasil'],
                'foto_hasil' => $fotoHasil,
            ]);

            $laporan->update(['status' => Laporan::STATUS_SELESAI]);

            LogAktivitasHelper::catat(
                auth()->id(),
                'Menandai laporan #' . str_pad((string) $laporan->id_laporan, 4, '0', STR_PAD_LEFT)
                    . ' sebagai selesai.'
            );
        });

        return redirect()
            ->route('laporan.show', $laporan->id_laporan)
            ->with('success', 'Tindak lanjut berhasil dikonfirmasi dan laporan ditandai selesai.');
    }

    public function edit(Laporan $laporan): View
    {
        $kategoris = Kategori::all();

        return view('lapor.edit', compact('laporan', 'kategoris'));
    }

    public function update(LaporanRequest $request, Laporan $laporan): RedirectResponse
    {
        $validated = $request->validated();

        if ($request->hasFile('foto')) {
            if ($laporan->foto) {
                Storage::disk('public')->delete($laporan->foto);
            }

            $validated['foto'] = $request->file('foto')->store('laporan', 'public');
        }

        $laporan->update($validated);

        return redirect()
            ->route('laporan.show', $laporan->id_laporan)
            ->with('success', 'Laporan berhasil diperbarui.');
    }

    public function destroy(Laporan $laporan): RedirectResponse
    {
        if ($laporan->foto) {
            Storage::disk('public')->delete($laporan->foto);
        }

        $laporan->delete();

        return redirect()
            ->route('peta')
            ->with('success', 'Laporan berhasil dihapus.');
    }
}
