<?php

namespace Database\Seeders;

use App\Models\Barang;
use App\Models\DetailTransaksi;
use App\Models\Transaksi;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class TransaksiSeeder extends Seeder
{
    public function run(): void
    {
        $user = User::query()->orderBy('id')->first();
        $barangs = Barang::query()
            ->where('harga_jual', '>', 0)
            ->orderBy('id')
            ->get(['id', 'harga_beli', 'harga_jual']);

        if (! $user || $barangs->isEmpty()) {
            return;
        }

        DB::transaction(function () use ($user, $barangs) {
            if (Transaksi::query()->where('kode_transaksi', 'like', 'TRX-%')->count() >= 20) {
                return;
            }

            $daysAgo = [30, 29, 27, 26, 24, 23, 21, 20, 18, 17, 15, 14, 12, 10, 9, 8, 7, 6, 4, 3, 1, 0, 0];
            $today = Carbon::today();
            $todayCount = 0;
            $sequenceByDate = [];

            foreach ($daysAgo as $index => $dayOffset) {
                if ($dayOffset === 0) {
                    $todayCount++;
                    $tanggalTransaksi = Carbon::now()->subHours($todayCount);
                    if (! $tanggalTransaksi->isSameDay($today)) {
                        $tanggalTransaksi = $today->copy()->setTime(0, $todayCount);
                    }
                } else {
                    $tanggalTransaksi = $today->copy()
                        ->subDays($dayOffset)
                        ->setTime(9 + ($index % 9), ($index * 11) % 60);
                }

                $dateKey = $tanggalTransaksi->format('Ymd');
                if (! isset($sequenceByDate[$dateKey])) {
                    $prefix = 'TRX-'.$dateKey.'-';
                    $sequenceByDate[$dateKey] = Transaksi::query()
                        ->where('kode_transaksi', 'like', $prefix.'%')
                        ->pluck('kode_transaksi')
                        ->map(function ($code) {
                            return preg_match('/^TRX-\d{8}-(\d+)$/', $code, $matches)
                                ? (int) $matches[1]
                                : 0;
                        })
                        ->max() + 1;
                }

                $kodeTransaksi = 'TRX-'.$dateKey.'-'.str_pad((string) $sequenceByDate[$dateKey], 4, '0', STR_PAD_LEFT);
                $sequenceByDate[$dateKey]++;

                $jumlahItem = min(1 + ($index % 4), $barangs->count());
                $awalIndex = ($index * 3) % $barangs->count();
                $totalHarga = 0;
                $detailItems = [];

                for ($itemIndex = 0; $itemIndex < $jumlahItem; $itemIndex++) {
                    $barang = $barangs[($awalIndex + $itemIndex) % $barangs->count()];
                    $jumlah = 1 + (($index + $itemIndex) % 3);
                    $hargaBeli = (int) $barang->harga_beli;
                    $hargaJual = (int) $barang->harga_jual;
                    $subtotal = $hargaJual * $jumlah;

                    $totalHarga += $subtotal;
                    $detailItems[] = [
                        'barang_id' => $barang->id,
                        'jumlah' => $jumlah,
                        'harga_beli' => $hargaBeli,
                        'harga_satuan' => $hargaJual,
                        'subtotal' => $subtotal,
                    ];
                }

                $bayar = intdiv($totalHarga + 9999, 10000) * 10000;
                $transaksi = Transaksi::create([
                    'kode_transaksi' => $kodeTransaksi,
                    'users_id' => $user->id,
                    'total_harga' => $totalHarga,
                    'bayar' => $bayar,
                    'kembali' => $bayar - $totalHarga,
                    'tanggal_transaksi' => $tanggalTransaksi,
                ]);

                foreach ($detailItems as $detailItem) {
                    DetailTransaksi::create([
                        'transaksi_id' => $transaksi->id,
                        ...$detailItem,
                    ]);
                }
            }
        });
    }
}
