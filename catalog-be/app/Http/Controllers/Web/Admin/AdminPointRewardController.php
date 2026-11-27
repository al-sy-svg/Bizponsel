<?php

namespace App\Http\Controllers\Web\Admin;

use App\Models\MemberPointReward;
use App\Services\ActivityLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * doc50 catatan "admin CRUD reward belum dibuat" — kini dieksekusi (doc56):
 * kelola katalog hadiah/voucher poin oleh admin & superadmin.
 *
 * - buat / ubah / aktif-nonaktif / hapus hadiah;
 * - kategori diambil dari SSOT `config('member.points.categories')`;
 * - hapus wajib middleware `sudo` DAN ditolak bila sudah pernah ditukar
 *   member (FK `restrictOnDelete` dijaga dengan pesan ramah, bukan error 500);
 * - semua mutasi dicatat `ActivityLogger` (jejak audit).
 */
class AdminPointRewardController
{
    public function __construct(private readonly ActivityLogger $activity)
    {
    }

    public function index(): View
    {
        $rewards = MemberPointReward::query()
            ->orderByDesc('sort_order')
            ->orderByDesc('id')
            ->get();

        return view('admin.rewards.index', ['rewards' => $rewards]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate($this->rules());
        $validated['is_active'] = $request->boolean('is_active');

        $reward = MemberPointReward::create($validated);

        $this->activity->catat(
            $request->user(),
            'admin_buat_hadiah',
            "Membuat hadiah poin baru: {$reward->name} ({$reward->code})",
            ['reward_id' => $reward->id]
        );

        return redirect()
            ->route('admin.rewards.index')
            ->with('status', "Hadiah \"{$reward->name}\" berhasil dibuat.");
    }

    public function edit(MemberPointReward $reward): View
    {
        return view('admin.rewards.edit', ['reward' => $reward]);
    }

    public function update(Request $request, MemberPointReward $reward): RedirectResponse
    {
        $validated = $request->validate($this->rules($reward));
        $validated['is_active'] = $request->boolean('is_active');

        // `claimed_count`/`image` sengaja tidak disentuh form (bukan input admin).
        $reward->fill($validated)->save();

        $this->activity->catat(
            $request->user(),
            'admin_ubah_hadiah',
            "Mengubah hadiah poin: {$reward->name} ({$reward->code})",
            ['reward_id' => $reward->id]
        );

        return redirect()
            ->route('admin.rewards.index')
            ->with('status', "Perubahan pada \"{$reward->name}\" tersimpan.");
    }

    public function toggleStatus(Request $request, MemberPointReward $reward): RedirectResponse
    {
        $reward->forceFill(['is_active' => ! $reward->is_active])->save();

        $this->activity->catat(
            $request->user(),
            'admin_status_hadiah',
            ($reward->is_active ? 'Mengaktifkan' : 'Menonaktifkan') . " hadiah poin: {$reward->name}",
            ['reward_id' => $reward->id]
        );

        return redirect()
            ->route('admin.rewards.index')
            ->with('status', "Status \"{$reward->name}\" diperbarui.");
    }

    public function destroy(Request $request, MemberPointReward $reward): RedirectResponse
    {
        // FK `restrictOnDelete` — tolak dulu dengan pesan ramah agar admin
        // diajak menonaktifkan, bukan melihat error 500.
        if ($reward->redemptions()->exists()) {
            throw ValidationException::withMessages([
                'reward' => 'Hadiah ini sudah pernah ditukar member sehingga tidak bisa dihapus. '
                    . 'Nonaktifkan saja agar tidak lagi tampil di katalog penukaran.',
            ]);
        }

        // Catat dulu (target di meta — baris pelaku tetap utuh walau target hilang).
        $this->activity->catat(
            $request->user(),
            'admin_hapus_hadiah',
            "Menghapus hadiah poin: {$reward->name} ({$reward->code})",
            ['reward_id' => $reward->id]
        );

        $reward->delete();

        return redirect()
            ->route('admin.rewards.index')
            ->with('status', 'Hadiah dihapus permanen.');
    }

    /**
     * Aturan validasi bersama store & update. `code` wajib unik (abaikan diri
     * saat update); `category` dari config; `points_cost` minimal 1 poin.
     */
    private function rules(?MemberPointReward $reward = null): array
    {
        $kode = [
            'required',
            'string',
            'max:60',
            'alpha_dash',
            Rule::unique('member_point_rewards', 'code')
                ->ignore($reward?->id),
        ];

        return [
            'code'        => $kode,
            'name'        => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:1000'],
            'category'    => [
                'required',
                'string',
                Rule::in(array_keys((array) config('member.points.categories', []))),
            ],
            'points_cost' => ['required', 'integer', 'min:1'],
            'stock'       => ['nullable', 'integer', 'min:0'],
            'sort_order'  => ['nullable', 'integer', 'min:0'],
            'is_active'   => ['sometimes', 'boolean'],
        ];
    }
}
