@extends('layouts.account')

@section('title', 'Ubah Hadiah — ' . config('site.name'))

@section('account')
<div class="db-head">
    <div>
        <h1 class="db-title">Ubah Hadiah</h1>
        <p class="db-sub">Kode <code>{{ $reward->code }}</code> — perubahan langsung berlaku untuk katalog penukaran member.</p>
    </div>
    <a class="db-btn db-btn--outline db-btn--sm" href="{{ route('admin.rewards.index') }}">Kembali ke Daftar</a>
</div>

<div class="db-card">
    <h2 class="db-title" style="font-size:16px;margin-bottom:12px;">Detail Hadiah</h2>
    <form method="POST" action="{{ route('admin.rewards.update', $reward) }}" class="db-form-grid">
        @csrf
        @method('PATCH')
        <div class="db-field">
            <label class="db-label" for="hadiah-kode">Kode <span class="req-star">*</span></label>
            <input class="db-input" type="text" id="hadiah-kode" name="code"
                   value="{{ old('code', $reward->code) }}" maxlength="60" required>
        </div>
        <div class="db-field">
            <label class="db-label" for="hadiah-nama">Nama <span class="req-star">*</span></label>
            <input class="db-input" type="text" id="hadiah-nama" name="name"
                   value="{{ old('name', $reward->name) }}" maxlength="150" required>
        </div>
        <div class="db-field db-field--full">
            <label class="db-label" for="hadiah-deskripsi">Deskripsi</label>
            <textarea class="db-input" id="hadiah-deskripsi" name="description" rows="2"
                      maxlength="1000">{{ old('description', $reward->description) }}</textarea>
        </div>
        <div class="db-field">
            <label class="db-label" for="hadiah-kategori">Kategori <span class="req-star">*</span></label>
            <select class="db-input" id="hadiah-kategori" name="category" required>
                @foreach (config('member.points.categories', []) as $nilai => $label)
                    <option value="{{ $nilai }}" @selected(old('category', $reward->category) === $nilai)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div class="db-field">
            <label class="db-label" for="hadiah-poin">Biaya Poin <span class="req-star">*</span></label>
            <input class="db-input" type="number" id="hadiah-poin" name="points_cost"
                   value="{{ old('points_cost', $reward->points_cost) }}" min="1" required>
        </div>
        <div class="db-field">
            <label class="db-label" for="hadiah-stok">Stok (kosong = tak terbatas)</label>
            <input class="db-input" type="number" id="hadiah-stok" name="stock"
                   value="{{ old('stock', $reward->stock) }}" min="0">
        </div>
        <div class="db-field">
            <label class="db-label" for="hadiah-urut">Urutan Tampil</label>
            <input class="db-input" type="number" id="hadiah-urut" name="sort_order"
                   value="{{ old('sort_order', $reward->sort_order) }}" min="0">
        </div>
        <div class="db-field">
            <label class="db-label" for="hadiah-aktif">Status</label>
            <label style="display:flex;align-items:center;gap:8px;font-size:14px;color:#374151;min-height:44px;cursor:pointer;">
                <input type="hidden" name="is_active" value="0">
                <input type="checkbox" id="hadiah-aktif" name="is_active" value="1"
                       @checked((bool) old('is_active', $reward->is_active ? '1' : '0'))>
                Aktif (tampil di halaman member)
            </label>
        </div>
        <div class="db-field db-actions">
            <button class="db-btn" type="submit">Simpan Perubahan</button>
        </div>
    </form>
    @if ($errors->any())
        <div class="db-empty" style="color:#b91c1c;margin-top:10px;">
            {{ $errors->first() }}
        </div>
    @endif
</div>

{{-- Hapus permanen (butuh sudo; ditolak bila sudah pernah ditukar member) --}}
<div class="db-card">
    <h2 class="db-title" style="font-size:16px;margin-bottom:6px;">Zona Berbahaya</h2>
    <p class="db-card-sub" style="margin-bottom:12px;">
        Hadiah yang sudah pernah ditukar member tidak bisa dihapus — nonaktifkan saja.
    </p>
    <form method="POST" action="{{ route('admin.rewards.destroy', $reward) }}"
          onsubmit="return confirm('Hapus permanen hadiah ini? Tindakan ini butuh konfirmasi password.');"
          style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
        @csrf
        @method('DELETE')
        <button class="db-btn db-btn--danger" type="submit">Hapus Hadiah</button>
        <span class="db-muted">Terklaim {{ $reward->claimed_count }} kali{{ $reward->redemptions()->exists() ? ' — riwayat penukaran ada, penghapusan akan ditolak' : '' }}.</span>
    </form>
</div>
@endsection
