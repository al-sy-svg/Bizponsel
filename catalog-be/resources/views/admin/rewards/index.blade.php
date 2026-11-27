@extends('layouts.account')

@section('title', 'Kelola Hadiah Poin — ' . config('site.name'))

@section('account')
<div class="db-head">
    <div>
        <h1 class="db-title">Kelola Hadiah Poin</h1>
        <p class="db-sub">Atur katalog hadiah yang bisa ditukar member dengan poin. Hadiah aktif langsung tampil di halaman "Tukar Poin".</p>
    </div>
    <a class="db-btn db-btn--outline db-btn--sm" href="{{ route('admin.dashboard') }}">Kembali ke Dashboard</a>
</div>

{{-- Kartu: buat hadiah baru --}}
<div class="db-card">
    <h2 class="db-title" style="font-size:16px;margin-bottom:12px;">Buat Hadiah Baru</h2>
    <form method="POST" action="{{ route('admin.rewards.store') }}" class="db-form-grid">
        @csrf
        <div class="db-field">
            <label class="db-label" for="hadiah-kode">Kode <span class="req-star">*</span></label>
            <input class="db-input" type="text" id="hadiah-kode" name="code"
                   value="{{ old('code') }}" maxlength="60" placeholder="voucher-baru" required>
        </div>
        <div class="db-field">
            <label class="db-label" for="hadiah-nama">Nama <span class="req-star">*</span></label>
            <input class="db-input" type="text" id="hadiah-nama" name="name"
                   value="{{ old('name') }}" maxlength="150" placeholder="Voucher Belanja 50rb" required>
        </div>
        <div class="db-field db-field--full">
            <label class="db-label" for="hadiah-deskripsi">Deskripsi</label>
            <textarea class="db-input" id="hadiah-deskripsi" name="description" rows="2"
                      maxlength="1000" placeholder="Keterangan singkat yang tampil di kartu hadiah member.">{{ old('description') }}</textarea>
        </div>
        <div class="db-field">
            <label class="db-label" for="hadiah-kategori">Kategori <span class="req-star">*</span></label>
            <select class="db-input" id="hadiah-kategori" name="category" required>
                @foreach (config('member.points.categories', []) as $nilai => $label)
                    <option value="{{ $nilai }}" @selected(old('category') === $nilai)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div class="db-field">
            <label class="db-label" for="hadiah-poin">Biaya Poin <span class="req-star">*</span></label>
            <input class="db-input" type="number" id="hadiah-poin" name="points_cost"
                   value="{{ old('points_cost', 100) }}" min="1" required>
        </div>
        <div class="db-field">
            <label class="db-label" for="hadiah-stok">Stok (kosong = tak terbatas)</label>
            <input class="db-input" type="number" id="hadiah-stok" name="stock"
                   value="{{ old('stock') }}" min="0">
        </div>
        <div class="db-field">
            <label class="db-label" for="hadiah-urut">Urutan Tampil</label>
            <input class="db-input" type="number" id="hadiah-urut" name="sort_order"
                   value="{{ old('sort_order', 0) }}" min="0">
        </div>
        <div class="db-field">
            <label class="db-label" for="hadiah-aktif">Status</label>
            <label style="display:flex;align-items:center;gap:8px;font-size:14px;color:#374151;min-height:44px;cursor:pointer;">
                <input type="hidden" name="is_active" value="0">
                <input type="checkbox" id="hadiah-aktif" name="is_active" value="1"
                       @checked(old('is_active', '1') !== '0')>
                Aktif (tampil di halaman member)
            </label>
        </div>
        <div class="db-field db-actions">
            <button class="db-btn" type="submit">Buat Hadiah</button>
        </div>
    </form>
    @if ($errors->any())
        <div class="db-empty" style="color:#b91c1c;margin-top:10px;">
            {{ $errors->first() }}
        </div>
    @endif
</div>

{{-- Tabel daftar hadiah --}}
<div class="db-card" style="padding:0;">
    <div class="db-table-wrap">
        <table class="db-table">
            <thead>
                <tr>
                    <th>Hadiah</th>
                    <th>Kategori</th>
                    <th>Poin</th>
                    <th>Stok</th>
                    <th>Status</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($rewards as $hadiah)
                    <tr>
                        <td>
                            <div class="db-strong">{{ $hadiah->name }}</div>
                            <div class="db-muted">
                                <code>{{ $hadiah->code }}</code>
                                @if ($hadiah->description)
                                    · {{ \Illuminate\Support\Str::limit($hadiah->description, 70) }}
                                @endif
                            </div>
                        </td>
                        <td>{{ $hadiah->labelKategori() }}</td>
                        <td>{{ number_format($hadiah->points_cost) }} poin</td>
                        <td>
                            @if ($hadiah->stock === null)
                                Tak terbatas
                            @else
                                {{ $hadiah->sisaStok() }} / {{ $hadiah->stock }}
                            @endif
                        </td>
                        <td>
                            @if ($hadiah->is_active)
                                <span class="db-badge db-badge--ok">Aktif</span>
                            @else
                                <span class="db-badge db-badge--off">Nonaktif</span>
                            @endif
                        </td>
                        <td>
                            <div class="db-actions">
                                <a class="db-btn db-btn--outline db-btn--sm"
                                   href="{{ route('admin.rewards.edit', $hadiah) }}">Ubah</a>

                                <form method="POST" action="{{ route('admin.rewards.status', $hadiah) }}">
                                    @csrf
                                    @method('PATCH')
                                    <button class="db-btn db-btn--sm {{ $hadiah->is_active ? 'db-btn--danger' : '' }}"
                                            type="submit">
                                        {{ $hadiah->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                                    </button>
                                </form>

                                <form method="POST" action="{{ route('admin.rewards.destroy', $hadiah) }}"
                                      onsubmit="return confirm('Hapus hadiah ini permanen? Tindakan ini butuh konfirmasi password.');">
                                    @csrf
                                    @method('DELETE')
                                    <button class="db-btn db-btn--danger db-btn--sm" type="submit">Hapus</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6">
                            <div class="db-empty">Belum ada hadiah. Buat hadiah pertama lewat form di atas.</div>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
