@extends('layouts.account')

@section('title', 'Kelola Akun Admin — ' . config('site.name'))

@section('account')
<div class="db-head">
    <div>
        <h1 class="db-title">Kelola Akun Admin</h1>
        <p class="db-sub">Khusus superadmin — buat, atur, dan hapus akun admin. Tidak ada perubahan peran di sini.</p>
    </div>
    <a class="db-btn db-btn--outline db-btn--sm" href="{{ route('admin.dashboard') }}">Kembali ke Dashboard</a>
</div>

{{-- Kartu: buat akun admin baru --}}
<div class="db-card">
    <h2 class="db-title" style="font-size:16px;margin-bottom:12px;">Buat Akun Admin</h2>
    <form method="POST" action="{{ route('admin.admins.store') }}" class="db-form-grid"
          style="grid-template-columns:repeat(auto-fit,minmax(180px,1fr));align-items:end;">
        @csrf
        <div class="db-field">
            <label class="db-label" for="akun-nama">Nama</label>
            <input class="db-input" type="text" id="akun-nama" name="nama" value="{{ old('nama') }}" required>
        </div>
        <div class="db-field">
            <label class="db-label" for="akun-email">Email</label>
            <input class="db-input" type="email" id="akun-email" name="email" value="{{ old('email') }}" required>
        </div>
        <div class="db-field">
            <label class="db-label" for="akun-phone">Telepon (opsional)</label>
            <input class="db-input" type="text" id="akun-phone" name="phone" value="{{ old('phone') }}" placeholder="0812…">
        </div>
        <div class="db-field">
            <label class="db-label" for="akun-password">Password</label>
            <input class="db-input" type="password" id="akun-password" name="password" required>
        </div>
        <div class="db-field">
            <label class="db-label" for="akun-password-confirm">Ulangi Password</label>
            <input class="db-input" type="password" id="akun-password-confirm" name="password_confirmation" required>
        </div>
        <div class="db-field db-actions">
            <button class="db-btn" type="submit">Buat Akun</button>
        </div>
    </form>
    @if ($errors->any())
        <div class="db-empty" style="color:#b91c1c;margin-top:10px;">
            {{ $errors->first() }}
        </div>
    @endif
</div>

{{-- Tabel daftar akun admin & superadmin --}}
<div class="db-card" style="padding:0;">
    <div class="db-table-wrap">
        <table class="db-table">
            <thead>
                <tr>
                    <th>Akun</th>
                    <th>Telepon</th>
                    <th>Peran</th>
                    <th>Status</th>
                    <th>Terdaftar</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($admins as $akun)
                    <tr>
                        <td>
                            <div class="db-strong">{{ $akun->nama }}</div>
                            <div class="db-muted">{{ $akun->email }}</div>
                        </td>
                        <td>{{ $akun->phone ?: '—' }}</td>
                        <td>
                            <span class="db-badge {{ $akun->isSuperadmin() ? 'db-badge--red' : 'db-badge--off' }}">
                                {{ config('member.role_labels.' . $akun->peran, ucfirst($akun->peran)) }}
                            </span>
                        </td>
                        <td>
                            @if ($akun->is_active)
                                <span class="db-badge db-badge--ok">Aktif</span>
                            @else
                                <span class="db-badge db-badge--off">Nonaktif</span>
                            @endif
                        </td>
                        <td>{{ $akun->dibuat_pada?->translatedFormat('d M Y') }}</td>
                        <td>
                            @if ($akun->isSuperadmin())
                                <span class="db-muted">Akun Superadmin</span>
                            @elseif ($akun->is(auth()->user()))
                                <span class="db-muted">Akun Anda</span>
                            @else
                                <div class="db-actions" style="flex-direction:column;align-items:stretch;">
                                    {{-- Status --}}
                                    <form method="POST" action="{{ route('admin.admins.status', $akun) }}">
                                        @csrf
                                        @method('PATCH')
                                        <button class="db-btn db-btn--sm {{ $akun->is_active ? 'db-btn--danger' : 'db-btn--outline' }}"
                                                type="submit" style="width:100%;">
                                            {{ $akun->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                                        </button>
                                    </form>

                                    {{-- Reset password --}}
                                    <form method="POST" action="{{ route('admin.admins.reset-password', $akun) }}"
                                          style="display:flex;flex-direction:column;gap:4px;">
                                        @csrf
                                        @method('PATCH')
                                        <input class="db-input" type="password" name="password"
                                               placeholder="Password baru" required style="padding:6px 8px;font-size:12.5px;">
                                        <input class="db-input" type="password" name="password_confirmation"
                                               placeholder="Ulangi password" required style="padding:6px 8px;font-size:12.5px;">
                                        <button class="db-btn db-btn--outline db-btn--sm" type="submit">Reset Password</button>
                                    </form>

                                    {{-- Hapus permanen --}}
                                    <form method="POST" action="{{ route('admin.admins.destroy', $akun) }}"
                                          onsubmit="return confirm('Hapus PERMANEN akun admin ini?');">
                                        @csrf
                                        @method('DELETE')
                                        <button class="db-btn db-btn--danger db-btn--sm" type="submit" style="width:100%;">
                                            Hapus
                                        </button>
                                    </form>
                                </div>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6">
                            <div class="db-empty">Belum ada akun admin selain superadmin.</div>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
