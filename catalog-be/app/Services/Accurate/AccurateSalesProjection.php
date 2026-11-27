<?php

namespace App\Services\Accurate;

use App\Exceptions\AccurateProjectionException;
use App\Exceptions\AccurateUnavailableException;
use App\Models\AccurateCustomer;
use App\Models\AccurateSalesInvoice;
use App\Models\AccurateSalesReturn;
use App\Models\AccurateWebhookEvent;
use App\Models\User;
use App\Services\PointService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * doc57 Fase 5 — proyeksi RANTAI PENJUALAN Accurate (Q18: SALES_INVOICE,
 * SALES_INVOICE_OWING, SALES_RECEIPT, SALES_RETURN).
 *
 * Aturan yang dijaga (keputusan user 17 Nov 2026 — Accurate = SINGLE SOURCE
 * OF TRUTH penjualan; semua toko/cabang/offline-online lewat Kasir Accurate):
 *
 * - **Verifikasi §5.7** sebelum menulis: id detail COCOK dengan id event;
 *   nomor (`number`) wajib ada & cocok dengan nomor event (bukti riset Fase 5:
 *   `salesInvoiceNo`/`salesInvoiceNumber`/`salesReceiptNo` payload = `number`
 *   detail) → gagal = `AccurateProjectionException` PERMANEN tanpa retry.
 *   Pengecualian: struktur RETUR belum punya contoh nyata (0 baris di akun
 *   trial) → nomor diverifikasi hanya bila ada di detail; id tetap penjaga.
 * - **Poin HANYA saat faktur lunas di Accurate** (Q16: `status=PAID` +
 *   `primeOwing=0`) dan pelanggan TERTAUT member (auto-link no HP Fase 4).
 *   Idempoten lewat kunci `accurate-invoice:{accurate_id}` — event ganda /
 *   proyeksi ulang tidak menggandakan poin.
 * - **Jumlah poin** = `floor(total / member.points.faktur_lunas.nominal_per_poin)`
 *   (default 10000) — dikustomisasi dari Admin Dashboard (menyusul).
 * - **Penerimaan (RECEIPT)** = pemicu refresh fakturnya lewat rantai
 *   `detailInvoice[].invoiceId` → `sales-invoice/detail.do` (fetch tambahan
 *   dihitung ke `api_calls` run). Penerimaan sendiri tidak disimpan terpisah —
 *   SSOT pelunasan tetap kolom `lunas` di baris faktur.
 * - **Retur (Q17 A+B)**: pembalikan poin deterministik idempoten
 *   `accurate-return:{accurate_id}`; GAGAL (saldo kurang / total tak terbaca)
 *   → baris retur di-flag **`manual`** + `Log::warning` — tidak pernah crash
 *   worker; kebijakan bisnisnya menunggu atasan.
 *
 * Dipanggil worker SETELAH fetch `detail.do` sukses, berdampingan dengan
 * `AccurateMasterProjection` (yang melewati tipe SALES_*).
 */
final class AccurateSalesProjection
{
    /** 4 tipe rantai penjualan yang diproyeksikan Fase 5 (Q18). */
    private const TIPE_PROYEKSI = [
        'SALES_INVOICE',
        'SALES_INVOICE_OWING',
        'SALES_RECEIPT',
        'SALES_RETURN',
    ];

    public function __construct(
        private readonly AccurateClient $client,
        private readonly PointService $poin,
    ) {
    }

    /**
     * Terapkan proyeksi untuk satu event yang sudah lolos fetch.
     *
     * @return int jumlah panggilan API tambahan (fetch faktur turunan)
     *
     * @throws AccurateProjectionException bila verifikasi §5.7 gagal (permanen)
     */
    public function terapkan(AccurateWebhookEvent $event, mixed $detail): int
    {
        if (! in_array($event->type, self::TIPE_PROYEKSI, true)) {
            return 0; // CUSTOMER/ITEM = Fase 4; tipe lain di luar lingkup
        }

        if (! is_array($detail)) {
            throw new AccurateProjectionException(
                "detail.do {$event->type} bukan objek data (id {$event->event_id})."
            );
        }

        if ($event->type === 'SALES_RECEIPT') {
            return $this->penerimaan($event, $detail);
        }

        if ($event->type === 'SALES_RETURN') {
            $this->retur($event, $detail);

            return 0;
        }

        // SALES_INVOICE & SALES_INVOICE_OWING: keduanya detail FAKTUR
        // (entity map sama) → satu jalur proyeksi.
        $this->faktur($detail, (string) $event->event_id, $event->event_no);

        return 0;
    }

    /* ------------------------------------------------------------------ */
    /* FAKTUR — proyeksi + poin lunas (Q16)                                */
    /* ------------------------------------------------------------------ */

    /**
     * Verifikasi §5.7 + upsert faktur idempoten; bila LUNAS → beri poin
     * (idempoten) ke member tertaut — semua dalam satu transaksi.
     *
     * @param  string  $idHarapan  id yang diminta (id event / id faktur turunan)
     * @param  string|null  $nomorEvent  nomor dari event (null = fetch turunan
     *                                   penerimaan — nomor event bukan milik faktur)
     */
    private function faktur(array $d, string $idHarapan, ?string $nomorEvent): void
    {
        $id = $this->verifikasiId($d, $idHarapan);
        $nomor = $this->verifikasiNomor($d, $nomorEvent, 'number', "faktur {$id}");

        $customerId = $d['customerId'] ?? ($d['customer']['id'] ?? null);
        $customerId = is_scalar($customerId) && (string) $customerId !== ''
            ? (string) $customerId
            : null;

        $total = $this->angka($d['totalAmount'] ?? null) ?? 0;
        $owing = $this->angka($d['primeOwing'] ?? null) ?? 0;
        $status = $this->teks($d['status'] ?? null);

        // Q16 — lunas = DUA syarat sekaligus (konservatif): status Accurate
        // menyatakan PAID dan sisa tagihan (primeOwing) nol.
        $lunas = $status === 'PAID' && $owing === 0;

        DB::transaction(function () use ($d, $id, $nomor, $customerId, $total, $owing, $status, $lunas): void {
            $faktur = AccurateSalesInvoice::query()->where('accurate_id', $id)->first()
                ?? new AccurateSalesInvoice(['accurate_id' => $id]);

            $faktur->invoice_no = $nomor;

            if ($customerId !== null) {
                $faktur->customer_accurate_id = $customerId;
            }

            $faktur->total_amount = $total;
            $faktur->prime_owing = $owing;
            $faktur->outstanding = (bool) ($d['outstanding'] ?? false);
            $faktur->status = $status;
            $faktur->status_name = $this->teks($d['statusName'] ?? null);
            $faktur->lunas = $lunas;

            if ($lunas && $faktur->lunas_at === null) {
                $faktur->lunas_at = now(); // transisi lunas tercatat sekali
            }

            $faktur->trans_date = $this->tanggal($d['transDate'] ?? null);
            $faktur->due_date = $this->tanggal($d['dueDate'] ?? null);
            $faktur->last_payment_date = $this->tanggal($d['lastPaymentDate'] ?? null);
            // Detail faktur kini TIDAK punya lastUpdate (riset Fase 5) → null;
            // kolomnya tetap ada bila Accurate mengembalikannya kelak.
            $faktur->accurate_last_update = $this->teks($d['lastUpdate'] ?? null);
            $faktur->synced_at = now();
            $faktur->save();

            if ($lunas) {
                $this->beriPoin($faktur);
            }
        });
    }

    /**
     * Poin faktur lunas ke member tertaut — idempoten per `accurate_id`.
     * Tanpa member tertaut = tanpa poin (bisa menyusul pada event berikutnya).
     */
    private function beriPoin(AccurateSalesInvoice $faktur): void
    {
        $poin = $this->jumlahPoin($faktur->total_amount);

        if ($poin <= 0) {
            return; // faktur nol / di bawah ambang poin
        }

        $user = $this->userTertaut($faktur->customer_accurate_id);

        if ($user === null) {
            return;
        }

        $this->poin->catat(
            $user,
            $poin,
            'order',
            "Pembelian lunas via Accurate — faktur {$faktur->invoice_no}",
            $faktur->invoice_no,
            'accurate-invoice:' . $faktur->accurate_id,
        );
    }

    /* ------------------------------------------------------------------ */
    /* PENERIMAAN (RECEIPT) — pemicu refresh faktur                        */
    /* ------------------------------------------------------------------ */

    /**
     * Penerimaan terverifikasi (id+nomor) → telusuri `detailInvoice[].invoiceId`
     * lalu refresh tiap faktur terkait (fetch tambahan lewat rate limiter).
     *
     * @return int panggilan API tambahan
     */
    private function penerimaan(AccurateWebhookEvent $event, array $d): int
    {
        $id = $this->verifikasiId($d, (string) $event->event_id);
        $this->verifikasiNomor($d, $event->event_no, 'number', "penerimaan {$id}");

        $invoiceIds = [];

        foreach ((array) ($d['detailInvoice'] ?? []) as $baris) {
            if (is_array($baris) && isset($baris['invoiceId']) && $baris['invoiceId'] !== '') {
                $invoiceIds[] = (string) $baris['invoiceId'];
            }
        }

        if ($invoiceIds === []) {
            // Penerimaan valid tapi tak menunjuk faktur mana pun — rantai
            // putus. Tetap diproses (id+nomor sudah diverifikasi), tapi
            // warning supaya gap terlihat oleh monitoring/dashboard.
            Log::warning('Penerimaan Accurate tanpa faktur terkait — refresh faktur dilewati.', [
                'id' => $id,
                'nomor' => $d['number'] ?? null,
            ]);

            return 0;
        }

        $panggilan = 0;

        foreach (array_unique($invoiceIds) as $invoiceId) {
            $payload = $this->client->get('sales-invoice/detail.do', ['id' => $invoiceId]);
            $panggilan++;

            $dFaktur = $this->detail($payload, "faktur {$invoiceId}");
            $this->faktur($dFaktur, $invoiceId, null); // nomor event = milik penerimaan
        }

        return $panggilan;
    }

    /* ------------------------------------------------------------------ */
    /* RETUR (Q17 A+B)                                                     */
    /* ------------------------------------------------------------------ */

    private function retur(AccurateWebhookEvent $event, array $d): void
    {
        $id = $this->verifikasiId($d, (string) $event->event_id);

        // Struktur retur belum punya contoh nyata (0 baris di akun trial):
        // nomor diverifikasi HANYA bila tersedia di detail — id tetap penjaga.
        $nomor = $this->nomorOpsional($d);

        if ($nomor !== null && $event->event_no !== null && trim($event->event_no) !== $nomor) {
            throw new AccurateProjectionException(
                "number detail ({$nomor}) tidak cocok dengan nomor event ({$event->event_no})."
            );
        }

        if ($nomor === null && $event->event_no !== null) {
            Log::warning('Retur Accurate tanpa nomor di detail — verifikasi nomor dilewati.', ['id' => $id]);
        }

        $total = $this->angka($d['totalAmount'] ?? $d['subTotal'] ?? $d['total'] ?? null);

        $invoiceAcc = $this->scalar($d['salesInvoiceId'] ?? null);

        if ($invoiceAcc === null) {
            foreach ((array) ($d['detailInvoice'] ?? []) as $baris) {
                if (is_array($baris) && isset($baris['invoiceId']) && $baris['invoiceId'] !== '') {
                    $invoiceAcc = (string) $baris['invoiceId'];
                    break;
                }
            }
        }

        $customerAcc = $this->scalar($d['customerId'] ?? null)
            ?? AccurateSalesInvoice::query()->where('accurate_id', $invoiceAcc)->value('customer_accurate_id');

        DB::transaction(function () use ($id, $nomor, $invoiceAcc, $customerAcc, $total, $d): void {
            $retur = AccurateSalesReturn::query()->where('accurate_id', $id)->first()
                ?? new AccurateSalesReturn(['accurate_id' => $id]);

            // Hanya menimpa bila terbaca — proyeksi ulang dengan detail parsial
            // tidak boleh menghapus nomor/relasi/total yang sudah diketahui.
            if ($nomor !== null) {
                $retur->return_no = $nomor;
            }

            if ($invoiceAcc !== null) {
                $retur->sales_invoice_accurate_id = $invoiceAcc;
            }

            if ($customerAcc !== null) {
                $retur->customer_accurate_id = $customerAcc;
            }

            if ($total !== null) {
                $retur->total_amount = $total; // null (tak terbaca) mempertahankan nilai lama
            }

            $retur->accurate_last_update = $this->teks($d['lastUpdate'] ?? null);
            $retur->synced_at = now();

            if ($retur->status === null || $retur->status === '') {
                $retur->status = AccurateSalesReturn::STATUS_DIPROSES;
            }

            $retur->save();

            $this->balikPoin($retur, $customerAcc ?? $retur->customer_accurate_id);
        });
    }

    /**
     * Balikkan poin retur (Q17 A); bila gagal → flag admin manual (Q17 B).
     * Deterministik & idempoten: kunci `accurate-return:{accurate_id}`.
     */
    private function balikPoin(AccurateSalesReturn $retur, ?string $customerAcc): void
    {
        if ($retur->total_amount === null) {
            $this->tandaiManual($retur, 'Total retur tak terbaca dari detail Accurate — pembalikan poin manual.');

            return;
        }

        $user = $this->userTertaut($customerAcc);

        if ($user === null) {
            $retur->status = AccurateSalesReturn::STATUS_DIPROSES;
            $retur->catatan = 'Pelanggan tidak tertaut member — tidak ada poin untuk dibalikkan.';
            $retur->save();

            return;
        }

        $poin = $this->jumlahPoin($retur->total_amount);

        if ($poin <= 0) {
            $retur->status = AccurateSalesReturn::STATUS_DIPROSES;
            $retur->catatan = 'Nilai retur di bawah ambang poin — tidak ada pembalikan.';
            $retur->save();

            return;
        }

        try {
            $this->poin->catat(
                $user,
                -$poin,
                'adjustment',
                'Retur penjualan via Accurate — retur ' . ($retur->return_no ?? $retur->accurate_id),
                $retur->return_no,
                'accurate-return:' . $retur->accurate_id,
            );

            $retur->status = AccurateSalesReturn::STATUS_DIPROSES;
            $retur->poin_dikembalikan = $poin;
            $retur->catatan = null;
            $retur->save();
        } catch (RuntimeException $e) {
            if (! str_contains($e->getMessage(), 'Saldo poin tidak cukup')) {
                throw $e; // error lain = sementara → retry oleh worker
            }

            Log::warning('Pembalikan poin retur Accurate butuh admin — saldo member kurang.', [
                'accurate_id' => $retur->accurate_id,
                'user_id' => $user->id,
                'poin' => $poin,
            ]);

            $this->tandaiManual($retur, "Saldo poin member tidak cukup untuk membalikkan {$poin} poin — tindakan admin manual.");
        }
    }

    private function tandaiManual(AccurateSalesReturn $retur, string $alasan): void
    {
        $retur->status = AccurateSalesReturn::STATUS_MANUAL;
        $retur->catatan = $alasan;
        $retur->poin_dikembalikan = 0;
        $retur->save();
    }

    /* ------------------------------------------------------------------ */
    /* Verifikasi §5.7 — id & nomor wajib cocok sebelum menulis             */
    /* ------------------------------------------------------------------ */

    private function verifikasiId(array $d, string $idHarapan): string
    {
        $id = $d['id'] ?? null;

        if ($id === null || $id === '' || (string) $id !== $idHarapan) {
            throw new AccurateProjectionException(
                'id detail (' . var_export($id, true) . ') tidak cocok dengan id event (' . $idHarapan . ').'
            );
        }

        return $idHarapan;
    }

    private function verifikasiNomor(array $d, ?string $nomorEvent, string $kunci, string $konteks): string
    {
        $nomor = $d[$kunci] ?? null;

        if (! is_scalar($nomor) || trim((string) $nomor) === '') {
            throw new AccurateProjectionException(
                "detail {$konteks} tanpa {$kunci} — verifikasi §5.7 gagal."
            );
        }

        $nomor = trim((string) $nomor);

        if ($nomorEvent !== null && trim($nomorEvent) !== $nomor) {
            throw new AccurateProjectionException(
                "{$kunci} detail ({$nomor}) tidak cocok dengan nomor event ({$nomorEvent})."
            );
        }

        return $nomor;
    }

    /** Nomor retur opsional (struktur belum pasti — lihat catatan §5.7). */
    private function nomorOpsional(array $d): ?string
    {
        foreach (['number', 'salesReturnNo'] as $kunci) {
            $nilai = $this->scalar($d[$kunci] ?? null);

            if ($nilai !== null) {
                return $nilai;
            }
        }

        return null;
    }

    /* ------------------------------------------------------------------ */
    /* Utilitas                                                            */
    /* ------------------------------------------------------------------ */

    /** Cek envelope `{s,d}` respons detail.do — buang pesan Accurate ke exception. */
    private function detail(array $payload, string $konteks): array
    {
        if (($payload['s'] ?? null) === false) {
            $pesan = is_string($payload['d'] ?? null)
                ? $payload['d']
                : json_encode($payload['d'] ?? null, JSON_UNESCAPED_UNICODE);

            throw new AccurateUnavailableException("detail.do {$konteks} gagal: {$pesan}");
        }

        $d = $payload['d'] ?? null;

        if (! is_array($d) || $d === []) {
            throw new AccurateUnavailableException("detail.do {$konteks} tidak mengembalikan data.");
        }

        return $d;
    }

    /** Poin = floor(rupiah / nominal_per_poin) — default 10000 (config). */
    private function jumlahPoin(int $rupiah): int
    {
        $nominal = max(1, (int) config('member.points.faktur_lunas.nominal_per_poin', 10000));

        return (int) floor($rupiah / $nominal);
    }

    /** Member yang tertaut pelanggan Accurate ini (auto-link no HP Fase 4). */
    private function userTertaut(?string $customerAcc): ?User
    {
        if ($customerAcc === null || $customerAcc === '') {
            return null;
        }

        $pelangganId = AccurateCustomer::query()->where('accurate_id', $customerAcc)->value('id');

        if ($pelangganId === null) {
            return null;
        }

        return User::query()->where('accurate_customer_id', $pelangganId)->first();
    }

    /** Teks opsional: trim; kosong/non-scalar → null. */
    private function teks(mixed $nilai): ?string
    {
        if (! is_scalar($nilai)) {
            return null;
        }

        $bersih = trim((string) $nilai);

        return $bersih === '' ? null : $bersih;
    }

    /** Skalar aman (untuk pemetaan id) — null bila bukan nilai terpakai. */
    private function scalar(mixed $nilai): ?string
    {
        $teks = $this->teks($nilai);

        return $teks === null ? null : mb_substr($teks, 0, 40);
    }

    /** Angka rupiah dari int/float/string '17999000.000000' → int; gagal → null. */
    private function angka(mixed $nilai): ?int
    {
        if (is_int($nilai)) {
            return $nilai;
        }

        if (is_float($nilai)) {
            return (int) round($nilai);
        }

        if (is_string($nilai) && is_numeric(trim($nilai))) {
            return (int) round((float) trim($nilai));
        }

        return null;
    }

    /** Tanggal Accurate `d/m/Y` → `Y-m-d`; format asing → null (bukan gagal). */
    private function tanggal(mixed $nilai): ?string
    {
        $teks = $this->teks($nilai);

        if ($teks === null) {
            return null;
        }

        try {
            return Carbon::createFromFormat('d/m/Y', $teks)->format('Y-m-d');
        } catch (Throwable) {
            return null;
        }
    }
}
