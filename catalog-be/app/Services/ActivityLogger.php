<?php

namespace App\Services;

use App\Models\MemberActivity;
use App\Models\User;
use Illuminate\Support\Str;

/**
 * doc47 §2E — satu pintu pencatatan aktivitas member/admin.
 * Tidak pernah menyimpan password/token; `meta` hanya data non-rahasia.
 */
class ActivityLogger
{
    public function catat(User $user, string $jenis, string $deskripsi, array $meta = []): MemberActivity
    {
        $request = request();

        return MemberActivity::create([
            'user_id'    => $user->id,
            'jenis'      => $jenis,
            'deskripsi'  => Str::limit($deskripsi, 250),
            'ip_address' => $request?->ip(),
            'user_agent' => Str::limit((string) $request?->userAgent(), 1000, ''),
            'meta'       => $meta === [] ? null : $meta,
        ]);
    }
}
