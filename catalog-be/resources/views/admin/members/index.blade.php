@extends('layouts.account')

@section('title', 'Kelola Member — ' . config('site.name'))

@section('account')
<div class="db-head">
    <div>
        <h1 class="db-title">Kelola Member</h1>
        <p class="db-sub">Cari akun, cek info kontak, dan bantu verifikasi email atau nomor telepon member.</p>
    </div>
    <a class="db-btn db-btn--outline db-btn--sm" href="{{ route('admin.dashboard') }}">Kembali ke Dashboard</a>
</div>

<div class="db-card">
    <form method="GET" action="{{ route('admin.members.index') }}" class="db-form-grid"
          style="grid-template-columns:repeat(auto-fit,minmax(160px,1fr));align-items:end;">
        <div class="db-field">
            <label class="db-label" for="filter-q">Cari</label>
            <input class="db-input" type="search" id="filter-q" name="q"
                   value="{{ $q }}" placeholder="Nama, email, atau telepon">
        </div>
        <div class="db-field">
            <label class="db-label" for="filter-status">Status</label>
            <select class="db-input" id="filter-status" name="status">
                <option value="">Semua</option>
                <option value="aktif" @selected($status === 'aktif')>Aktif</option>
                <option value="nonaktif" @selected($status === 'nonaktif')>Nonaktif</option>
            </select>
        </div>
        <div class="db-field">
            <label class="db-label" for="filter-verifikasi">Verifikasi</label>
            <select class="db-input" id="filter-verifikasi" name="verifikasi">
                <option value="">Semua</option>
                <option value="email" @selected($verifikasi === 'email')>Email</option>
                <option value="telepon" @selected($verifikasi === 'telepon')>Telepon</option>
                <option value="lengkap" @selected($verifikasi === 'lengkap')>Lengkap</option>
                <option value="belum" @selected($verifikasi === 'belum')>Belum</option>
            </select>
        </div>
        <div class="db-field">
            <label class="db-label" for="filter-peran">Peran</label>
            <select class="db-input" id="filter-peran" name="peran">
                <option value="">Semua</option>
                @foreach ((array) config('member.role_labels', []) as $nilai => $label)
                    <option value="{{ $nilai }}" @selected($peran === $nilai)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div class="db-field db-actions">
            <button class="db-btn" type="submit">Terapkan</button>
            <a class="db-btn db-btn--outline" href="{{ route('admin.members.index') }}">Reset</a>
        </div>
    </form>
</div>

<div class="db-card" style="padding:0;">
    <div class="db-table-wrap">
        <table class="db-table">
            <thead>
                <tr>
                    <th>Akun</th>
                    <th>Telepon</th>
                    <th>Peran</th>
                    <th>Status</th>
                    <th>Verifikasi</th>
                    <th>Terdaftar</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($users as $akun)
                    <tr>
                        <td>
                            <div class="db-strong">{{ $akun->nama }}</div>
                            <div class="db-muted">{{ $akun->email }}</div>
                        </td>
                        <td>{{ $akun->phone ?: '—' }}</td>
                        <td>
                            <span class="db-badge {{ $akun->isAdmin() ? 'db-badge--red' : 'db-badge--off' }}">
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
                        <td>
                            <div style="display:flex;flex-direction:column;gap:4px;align-items:flex-start;">
                                <span class="db-badge {{ $akun->sudahVerifikasiEmail() ? 'db-badge--ok' : 'db-badge--warn' }}">
                                    Email {{ $akun->sudahVerifikasiEmail() ? '✓' : '—' }}
                                </span>
                                <span class="db-badge {{ $akun->sudahVerifikasiTelepon() ? 'db-badge--ok' : 'db-badge--warn' }}">
                                    Telepon {{ $akun->sudahVerifikasiTelepon() ? '✓' : '—' }}
                                </span>
                            </div>
                        </td>
                        <td>{{ $akun->dibuat_pada?->translatedFormat('d M Y') }}</td>
                        <td>
                            @if (! $akun->is(auth()->user()))
                                <div class="db-actions" style="flex-direction:column;align-items:stretch;">
                                    {{-- doc54 Fase 2 — hanya verifikasi manual; tanpa
                                         ubah peran & tanpa nonaktifkan (keputusan user). --}}
                                    @if (! $akun->sudahVerifikasiEmail())
                                        <form method="POST" action="{{ route('admin.members.verifikasi-email', $akun) }}">
                                            @csrf
                                            @method('PATCH')
                                            <button class="db-btn db-btn--outline db-btn--sm" type="submit" style="width:100%;">
                                                Verifikasi Email
                                            </button>
                                        </form>
                                    @endif

                                    @if (! $akun->sudahVerifikasiTelepon())
                                        <form method="POST" action="{{ route('admin.members.verifikasi-telepon', $akun) }}">
                                            @csrf
                                            @method('PATCH')
                                            <button class="db-btn db-btn--outline db-btn--sm" type="submit" style="width:100%;">
                                                Verifikasi Telepon
                                            </button>
                                        </form>
                                    @endif

                                    @if ($akun->sudahVerifikasiEmail() && $akun->sudahVerifikasiTelepon())
                                        <span class="db-muted">Terverifikasi</span>
                                    @endif
                                </div>
                            @else
                                <span class="db-muted">Akun Anda</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7">
                            <div class="db-empty">Tidak ada akun yang cocok dengan filter.</div>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div style="padding:14px 18px;border-top:1px solid #eef2f7;">
        {{ $users->links() }}
    </div>
</div>
@endsection
