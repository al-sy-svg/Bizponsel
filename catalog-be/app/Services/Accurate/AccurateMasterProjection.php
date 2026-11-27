<?php

namespace App\Services\Accurate;

use App\Exceptions\AccurateProjectionException;
use App\Models\AccurateCustomer;
use App\Models\AccurateItem;
use App\Models\AccurateWebhookEvent;
use App\Models\User;
use App\Support\BlindIndex;
use App\Support\PhoneNumber;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * doc57 Fase 4 — proyeksi data master Accurate (Q18=A: CUSTOMER + ITEM
 * dulu) ke tabel lokal (§5.7: "cocokkan & tulis lokal (kunci = accurate_id)").
 *
 * Dipanggil worker `accurate:process-events` SETELAH fetch `detail.do`
 * sukses. Aturan yang dijaga:
 *
 * - **Verifikasi §5.7 wajib** sebelum data ditulis: id detail COCOK dengan
 *   id event, dan nomor wajib (`customerNo`/`no`) ada serta cocok dengan
 *   nomor event. Gagal = AccurateProjectionException → PERMANEN (tanpa
 *   retry): refetch id sama tidak akan mengubah isi respons.
 * - **Upsert idempoten** by `accurate_id` — event ganda untuk objek sama
 *   menghasilkan satu baris berisi data terbaru.
 * - **PII terenkripsi** (Q13=A) lewat cast model; no HP dinormalisasi
 *   (PhoneNumber) + blind index `phone_hash` untuk query (Q14).
 * - **Auto-link user ↔ pelanggan** by no HP ternormalisasi hanyalah
 *   pelengkap: TIDAK PERNAH menimpa tautan yang sudah ada (di sisi user
 *   maupun sisi pelanggan) — hanya Log::warning (§5.7: no HP bukan kunci).
 * - Tipe SALES_* sengaja TIDAK diproyeksikan di sini (lingkup Fase 5).
 */
final class AccurateMasterProjection
{
    /** Tipe yang diproyeksikan pada Fase 4 (Q18=A master dulu). */
    private const TIPE_PROYEKSI = ['CUSTOMER', 'ITEM'];

    /**
     * Terapkan proyeksi untuk satu event yang sudah lolos fetch.
     *
     * @throws AccurateProjectionException bila verifikasi §5.7 gagal
     */
    public function terapkan(AccurateWebhookEvent $event, mixed $detail): void
    {
        if (! in_array($event->type, self::TIPE_PROYEKSI, true)) {
            return; // SALES_* = Fase 5; tipe lain di luar lingkup proyeksi
        }

        if (! is_array($detail)) {
            throw new AccurateProjectionException(
                "detail.do {$event->type} bukan objek data (id {$event->event_id})."
            );
        }

        $id = $this->verifikasiId($event, $detail);

        if ($event->type === 'CUSTOMER') {
            $this->pelanggan($event, $detail, $id);
        } else {
            $this->barang($event, $detail, $id);
        }
    }

    /* ------------------------------------------------------------------ */
    /* Verifikasi §5.7 — id & nomor wajib cocok sebelum menulis             */
    /* ------------------------------------------------------------------ */

    private function verifikasiId(AccurateWebhookEvent $event, array $detail): string
    {
        $id = $detail['id'] ?? null;

        if ($id === null || $id === '' || (string) $id !== (string) $event->event_id) {
            throw new AccurateProjectionException(
                'id detail (' . var_export($id, true) . ') tidak cocok dengan id event (' . $event->event_id . ').'
            );
        }

        return (string) $id;
    }

    private function verifikasiNomor(AccurateWebhookEvent $event, array $detail, string $kunci): string
    {
        $nomor = $detail[$kunci] ?? null;

        if (! is_scalar($nomor) || trim((string) $nomor) === '') {
            throw new AccurateProjectionException(
                "detail {$event->type} tanpa {$kunci} (id {$event->event_id}) — verifikasi §5.7 gagal."
            );
        }

        $nomor = trim((string) $nomor);

        if ($event->event_no !== null && trim($event->event_no) !== $nomor) {
            throw new AccurateProjectionException(
                "{$kunci} detail ({$nomor}) tidak cocok dengan nomor event ({$event->event_no})."
            );
        }

        return $nomor;
    }

    /* ------------------------------------------------------------------ */
    /* CUSTOMER — PII terenkripsi + auto-link pelengkap                    */
    /* ------------------------------------------------------------------ */

    private function pelanggan(AccurateWebhookEvent $event, array $d, string $id): void
    {
        $nomor = $this->verifikasiNomor($event, $d, 'customerNo');

        $mentah = trim((string) ($d['mobilePhone'] ?? ''));
        $telepon = $mentah === '' ? null : PhoneNumber::normalize($mentah);

        // Transaksi: baris proyeksi + tautan user harus atomik — tak boleh
        // ada pelanggan tersimpan tanpa tautannya (atau sebaliknya) bila
        // langkah kedua gagal di tengah jalan.
        DB::transaction(function () use ($d, $id, $nomor, $telepon): void {
            $pelanggan = AccurateCustomer::query()->where('accurate_id', $id)->first()
                ?? new AccurateCustomer(['accurate_id' => $id]);

            $pelanggan->customer_no = $nomor;
            $pelanggan->name = $this->teks($d['name'] ?? null);
            $pelanggan->phone = $telepon;
            $pelanggan->phone_hash = $telepon === null ? null : BlindIndex::make($telepon);
            $pelanggan->email = $this->teks($d['email'] ?? null);
            $pelanggan->address = $this->alamat($d);
            $pelanggan->suspended = (bool) ($d['suspended'] ?? false);
            $pelanggan->accurate_last_update = $this->waktu($d);
            $pelanggan->synced_at = now();
            $pelanggan->save();

            $this->tautkanUser($pelanggan);
        });
    }

    /**
     * Auto-link pelengkap by no HP ternormalisasi — TIDAK PERNAH menimpa
     * tautan yang sudah ada (no HP = atribut pencarian, bukan kunci §5.7).
     */
    private function tautkanUser(AccurateCustomer $pelanggan): void
    {
        if ($pelanggan->phone === null) {
            return;
        }

        $user = User::query()->where('phone', $pelanggan->phone)->first();

        if ($user === null) {
            return;
        }

        if ($user->accurate_customer_id !== null && $user->accurate_customer_id !== $pelanggan->id) {
            Log::warning('Auto-link Accurate dilewati: user sudah tertaut pelanggan lain.', [
                'user_id' => $user->id,
                'accurate_id' => $pelanggan->accurate_id,
            ]);

            return;
        }

        $pemilikLain = User::query()
            ->where('accurate_customer_id', $pelanggan->id)
            ->where('id', '!=', $user->id)
            ->exists();

        if ($pemilikLain) {
            Log::warning('Auto-link Accurate dilewati: pelanggan sudah tertaut user lain.', [
                'user_id' => $user->id,
                'accurate_id' => $pelanggan->accurate_id,
            ]);

            return;
        }

        if ($user->accurate_customer_id !== $pelanggan->id) {
            $user->forceFill(['accurate_customer_id' => $pelanggan->id])->save();
        }
    }

    /* ------------------------------------------------------------------ */
    /* ITEM — nama barang bukan PII (plaintext), harga integer rupiah      */
    /* ------------------------------------------------------------------ */

    private function barang(AccurateWebhookEvent $event, array $d, string $id): void
    {
        $nomor = $this->verifikasiNomor($event, $d, 'no');

        $kategori = $d['itemCategoryId'] ?? null;
        $harga = $d['unitPrice'] ?? null;

        $barang = AccurateItem::query()->where('accurate_id', $id)->first()
            ?? new AccurateItem(['accurate_id' => $id]);

        $barang->item_no = $nomor;
        $barang->name = $this->teks($d['name'] ?? null);
        $barang->item_type = $this->teks($d['itemType'] ?? null);
        $barang->category_id = is_numeric($kategori) ? (int) $kategori : null;
        $barang->unit = $this->teks($d['unit1Name'] ?? null);
        $barang->unit_price = is_numeric($harga) ? (int) round((float) $harga) : 0;
        $barang->suspended = (bool) ($d['suspended'] ?? false);
        $barang->accurate_last_update = $this->waktu($d);
        $barang->synced_at = now();
        $barang->save();
    }

    /* ------------------------------------------------------------------ */
    /* Utilitas pemetaan field                                             */
    /* ------------------------------------------------------------------ */

    /** Teks opsional: trim; string kosong → null (bukan ''). */
    private function teks(mixed $nilai): ?string
    {
        if (! is_scalar($nilai)) {
            return null;
        }

        $bersih = trim((string) $nilai);

        return $bersih === '' ? null : $bersih;
    }

    /** Alamat = gabungan bill* yang terisi; bila kosong semua, pakai ship*. */
    private function alamat(array $d): ?string
    {
        foreach ([
            ['billStreet', 'billCity', 'billProvince', 'billZipCode', 'billCountry'],
            ['shipStreet', 'shipCity', 'shipProvince', 'shipZipCode', 'shipCountry'],
        ] as $blok) {
            $bagian = array_values(array_filter(
                array_map(fn (string $kunci): ?string => $this->teks($d[$kunci] ?? null), $blok),
                fn (?string $nilai): bool => $nilai !== null,
            ));

            if ($bagian !== []) {
                return implode(', ', $bagian);
            }
        }

        return null;
    }

    /** `lastUpdate` asli Accurate (`d/m/Y H:i:s`) — untuk filter Fase 6. */
    private function waktu(array $d): ?string
    {
        return $this->teks($d['lastUpdate'] ?? null);
    }
}
