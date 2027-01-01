<?php

namespace Tests\Feature;

use App\Models\Barang;
use App\Services\BarangKadaluarsaService;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class BarangKadaluarsaServiceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
        ]);
        DB::purge('sqlite');

        Schema::connection('sqlite')->create('barang', function (Blueprint $table) {
            $table->id();
            $table->string('kode_barang');
            $table->string('nama_barang');
            $table->integer('harga_beli');
            $table->integer('harga_jual');
            $table->integer('stok');
            $table->date('tanggal_kadaluarsa')->nullable();
            $table->timestamps();
        });

        Schema::connection('sqlite')->create('operasional', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('users_id');
            $table->string('keperluan');
            $table->integer('nominal');
            $table->dateTime('tanggal_operasional');
            $table->string('catatan')->nullable();
        });
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_it_clears_expired_and_zero_stock_dates_but_only_records_loss_for_expired_stock(): void
    {
        Carbon::setTestNow('2027-01-01 12:00:00');

        $expiredWithStock = $this->createBarang('EXP-1', 3, 10000, '2026-12-31');
        $expiredWithoutStock = $this->createBarang('EXP-2', 0, 10000, '2027-01-01');
        $zeroStockWithFutureExpiry = $this->createBarang('EXP-3', 0, 10000, '2027-01-02');
        $availableWithFutureExpiry = $this->createBarang('EXP-4', 2, 10000, '2027-02-01');

        $service = new BarangKadaluarsaService;

        $this->assertSame(1, $service->prosesOtomatis());

        foreach ([$expiredWithStock, $expiredWithoutStock, $zeroStockWithFutureExpiry] as $barang) {
            $this->assertDatabaseHas('barang', [
                'id' => $barang->id,
                'stok' => 0,
                'tanggal_kadaluarsa' => null,
            ]);
        }

        $this->assertDatabaseHas('barang', [
            'id' => $availableWithFutureExpiry->id,
            'stok' => 2,
        ]);
        $this->assertSame('2027-02-01', $availableWithFutureExpiry->fresh()->tanggal_kadaluarsa->toDateString());
        $this->assertDatabaseCount('operasional', 1);
        $this->assertDatabaseHas('operasional', [
            'nominal' => 30000,
            'keperluan' => 'Kerugian Kadaluarsa: EXP-1',
        ]);

        $this->assertSame(0, $service->prosesOtomatis());
        $this->assertDatabaseCount('operasional', 1);
    }

    private function createBarang(string $kode, int $stok, int $hargaBeli, string $tanggalKadaluarsa): Barang
    {
        return Barang::create([
            'kode_barang' => $kode,
            'nama_barang' => $kode,
            'harga_beli' => $hargaBeli,
            'harga_jual' => $hargaBeli + 5000,
            'stok' => $stok,
            'tanggal_kadaluarsa' => $tanggalKadaluarsa,
        ]);
    }
}
