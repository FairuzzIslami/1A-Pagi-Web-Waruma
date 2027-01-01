<?php

namespace App\Services;

use App\Models\Barang;
use App\Models\Operasional;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class BarangKadaluarsaService
{
    /**
     * Membersihkan tanggal kadaluarsa yang lewat atau milik barang tanpa stok.
     * Kerugian modal hanya dicatat untuk barang kadaluarsa yang masih memiliki stok.
     */
    public function prosesOtomatis(): int
    {
        return DB::transaction(function () {
            $today = Carbon::today();
            $itemsToClean = Barang::whereNotNull('tanggal_kadaluarsa')
                ->where(function ($query) use ($today) {
                    $query->whereDate('tanggal_kadaluarsa', '<=', $today)
                        ->orWhere('stok', 0);
                })
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $jumlahKerugianDicatat = 0;

            foreach ($itemsToClean as $item) {
                $isExpired = $item->tanggal_kadaluarsa->lte($today);

                if ($isExpired && $item->stok > 0) {
                    $qtyBuang = $item->stok;
                    $totalKerugian = $item->harga_beli * $qtyBuang;
                    $tglExp = Carbon::parse($item->tanggal_kadaluarsa)->format('d/m/Y');

                    Operasional::create([
                        'users_id' => Auth::id() ?? 1,
                        'keperluan' => 'Kerugian Kadaluarsa: '.$item->nama_barang,
                        'tanggal_operasional' => $today->format('Y-m-d'),
                        'nominal' => $totalKerugian,
                        'catatan' => "{$item->kode_barang} • Exp {$tglExp} ({$qtyBuang} unit x Rp ".number_format($item->harga_beli, 0, ',', '.').')',
                    ]);

                    $jumlahKerugianDicatat++;
                }

                $item->update([
                    'stok' => 0,
                    'tanggal_kadaluarsa' => null,
                ]);
            }

            return $jumlahKerugianDicatat;
        });
    }
}
