@props(['action', 'filters' => [], 'brandsList' => []])

{{-- ===========================================================================
     doc40 (arahan user 14 Okt 2026 — butir 1 & 2) — FILTER SIDEBAR (SSOT)
     Satu sumber utk /products DAN /promos (dulu markup diduplikasi per halaman):
       1. Label section "Kategori" — ejaan bahasa Indonesia, "Category" dihapus
          (teks filter lain sudah Indonesia).
       2. Section Brand: badan scrollable overflow-y:auto max-height:260px
          (dulu overflow:hidden max-height:500px → brand kepotong, radio di
          bawah tak bisa diklik). JS toggle membaca data-open-height.
     P1 (doc35 butir 4): urutan mobile search → tombol filter (label kini
     "Opsi Filter", doc41) → form; desktop search di atas sidebar.
     doc34 §4 opsi a: toggle filter mobile.
     ======================================================================== --}}
{{-- doc41 (arahan user 14 Okt 2026 — 4 butir) di komponen ini:
       1. Label "Filter Options" → "Opsi Filter" (tombol mobile + judul sidebar).
       2. Stack pilihan filter: kombinasi category/brand/stock/diskon/harga/sort/q
          tetap aktif bersama (radio & checkbox dlm SATU form sudah stack; sort &
          pagination sudah bawa query).
       3. Tombol "Reset Filter" di dasar sidebar — href = URL halaman tanpa query
          (bersih total: q + filter + sort + page).
       4. BUG search melepas filter: #search-form dulu hanya mengirim `q` →
          "filter habis dulu baru search vivo" = stok hilang. Kini search-form
          membawa hidden utk semua filter aktif (kecuali q = input utama &
          page = pencarian baru mulai halaman 1); filter-form menambah hidden
          min_price agar rangkaian harga ikut stack. --}}
<div class="flex flex-col gap-3">
    <form action="{{ $action }}" method="GET" id="search-form" style="display: flex; align-items: center; background: rgb(213, 215, 218); border-radius: 10px; overflow: hidden; border: 1px solid rgb(213, 215, 218); backdrop-filter: blur(6px);">
        <input placeholder="Cari produk…" type="search" name="q" value="{{ $filters['q'] ?? '' }}" aria-label="Cari produk" class="w-full" style="padding: 10px 16px; border: none; font-size: 14px; background: transparent; color: rgb(17, 24, 39);">
        <button type="submit" aria-label="Cari" style="min-width: 44px; min-height: 44px; padding: 10px 14px; border: none; background: transparent; color: rgb(17, 24, 39); cursor: pointer; display: flex; align-items: center; justify-content: center;">
            <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"></circle><path d="m21 21-4.3-4.3"></path></svg>
        </button>
        @foreach ($filters as $key => $value)
            @if ($key !== 'q' && $key !== 'page' && $value !== '' && $value !== null)
                <input type="hidden" name="{{ $key }}" value="{{ $value }}">
            @endif
        @endforeach
    </form>

    {{-- Toggle filter mobile (approve user 12 Okt, doc34 §4 opsi a): default
         tertutup di <lg, form selalu tampil di desktop (hidden lg:block) --}}
    <button type="button" id="filter-toggle" onclick="toggleMobileFilter()"
            aria-expanded="false" aria-controls="filter-form"
            class="lg:hidden w-full flex items-center justify-between bg-white rounded-xl px-4 py-3.5 border border-gray-200 shadow-sm cursor-pointer">
        <span class="flex items-center gap-2 text-sm font-bold" style="color: rgb(17, 24, 39);">
            <svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polygon points="22 3 2 3 10 12.46 10 19 14 21 14 12.46 22 3"></polygon></svg>
            Opsi Filter
        </span>
        <svg id="filter-chevron" xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="transition: transform .2s; color: rgb(107, 114, 128);"><path d="m6 9 6 6 6-6"></path></svg>
    </button>

    {{-- SIDEBAR FILTER 1:1 --}}
    <form id="filter-form" action="{{ $action }}" method="GET"
          class="hidden lg:block" data-component="filter-sidebar"
          style="background: rgb(255, 255, 255); border-radius: 12px; padding: 24px; height: fit-content; box-shadow: rgba(0, 0, 0, 0.06) 0px 2px 8px;">
        <h3 style="font-size: 18px; font-weight: 700; color: rgb(17, 24, 39); margin: 0px 0px 20px;">Opsi Filter</h3>

        <div style="margin-bottom: 20px;">
            <button type="button" aria-expanded="true" aria-controls="filter-kategori" style="width: 100%; min-height: 44px; display: flex; justify-content: space-between; align-items: center; background: none; border: none; cursor: pointer; padding: 0px 0px 10px;" onclick="toggleFilterSection(this)">
                <span style="font-size: 15px; font-weight: 600; color: rgb(17, 24, 39);">Kategori</span>
                <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m18 15-6-6-6 6"></path></svg>
            </button>
            <div id="filter-kategori" style="overflow: hidden; max-height: 500px; transition: max-height 0.3s;">
                @foreach (['laptop' => 'Laptop', 'pc' => 'PC', 'hp' => 'HP', 'accessories' => 'Aksesori'] as $value => $label)
                    <label style="display: flex; align-items: center; gap: 8px; font-size: 14px; color: rgb(55, 65, 81); min-height: 40px; margin-bottom: 2px; padding: 4px 0; cursor: pointer;">
                        <input type="radio" name="category" value="{{ $value }}" onchange="this.form.submit()"
                               @checked(($filters['category'] ?? '') === $value)
                               style="width: 16px; height: 16px; accent-color: rgb(7, 43, 80);">
                        <span>{{ $label }}</span>
                    </label>
                @endforeach
                <label style="display: flex; align-items: center; gap: 8px; font-size: 14px; color: rgb(55, 65, 81); min-height: 40px; margin-bottom: 2px; padding: 4px 0; cursor: pointer;">
                    <input type="radio" name="category" value="" onchange="this.form.submit()"
                           @checked(empty($filters['category'] ?? ''))
                           style="width: 16px; height: 16px; accent-color: rgb(7, 43, 80);">
                    <span>Semua</span>
                </label>
            </div>
        </div>

        <hr style="border: none; border-top: 1px solid rgb(243, 244, 246); margin: 0px 0px 20px;">

        <div style="margin-bottom: 20px;">
            <button type="button" aria-expanded="true" aria-controls="filter-brand" style="width: 100%; min-height: 44px; display: flex; justify-content: space-between; align-items: center; background: none; border: none; cursor: pointer; padding: 0px 0px 10px;" onclick="toggleFilterSection(this)">
                <span style="font-size: 15px; font-weight: 600; color: rgb(17, 24, 39);">Brand</span>
                <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m18 15-6-6-6 6"></path></svg>
            </button>
            {{-- doc40 butir 2: badan Brand scrollable (bukan dipotong) —
                 max-height 260px + overflow-y auto; data-open-height dipakai
                 JS toggleFilterSection utk membuka kembali ke 260px. --}}
            <div id="filter-brand" style="overflow-y: auto; max-height: 260px; transition: max-height 0.3s;" data-open-height="260px">
                @foreach ($brandsList as $brandName)
                    <label style="display: flex; align-items: center; gap: 8px; font-size: 14px; color: rgb(55, 65, 81); min-height: 40px; margin-bottom: 2px; padding: 4px 0; cursor: pointer;">
                        <input type="radio" name="brand" value="{{ $brandName }}" onchange="this.form.submit()"
                               @checked(strcasecmp((string) ($filters['brand'] ?? ''), (string) $brandName) === 0)
                               style="width: 16px; height: 16px; accent-color: rgb(7, 43, 80);">
                        <span>{{ $brandName }}</span>
                    </label>
                @endforeach
                <label style="display: flex; align-items: center; gap: 8px; font-size: 14px; color: rgb(55, 65, 81); min-height: 40px; margin-bottom: 2px; padding: 4px 0; cursor: pointer;">
                    <input type="radio" name="brand" value="" onchange="this.form.submit()"
                           @checked(empty($filters['brand'] ?? ''))
                           style="width: 16px; height: 16px; accent-color: rgb(7, 43, 80);">
                    <span>Semua</span>
                </label>
            </div>
        </div>

        <hr style="border: none; border-top: 1px solid rgb(243, 244, 246); margin: 0px 0px 20px;">

        <div style="margin-bottom: 20px;">
            <button type="button" aria-expanded="true" aria-controls="filter-stok" style="width: 100%; min-height: 44px; display: flex; justify-content: space-between; align-items: center; background: none; border: none; cursor: pointer; padding: 0px 0px 10px;" onclick="toggleFilterSection(this)">
                <span style="font-size: 15px; font-weight: 600; color: rgb(17, 24, 39);">Stok</span>
                <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m18 15-6-6-6 6"></path></svg>
            </button>
            <div id="filter-stok" style="overflow: hidden; max-height: 500px; transition: max-height 0.3s;">
                <label style="display: flex; align-items: center; gap: 8px; font-size: 14px; color: rgb(55, 65, 81); min-height: 40px; margin-bottom: 2px; padding: 4px 0; cursor: pointer;">
                    <input type="radio" name="stock" value="tersedia" onchange="this.form.submit()"
                           @checked(($filters['stock'] ?? '') === 'tersedia')
                           style="width: 16px; height: 16px; accent-color: rgb(7, 43, 80);">
                    <span>Tersedia</span>
                </label>
                <label style="display: flex; align-items: center; gap: 8px; font-size: 14px; color: rgb(55, 65, 81); min-height: 40px; margin-bottom: 2px; padding: 4px 0; cursor: pointer;">
                    <input type="radio" name="stock" value="habis" onchange="this.form.submit()"
                           @checked(($filters['stock'] ?? '') === 'habis')
                           style="width: 16px; height: 16px; accent-color: rgb(7, 43, 80);">
                    <span>Habis</span>
                </label>
                <label style="display: flex; align-items: center; gap: 8px; font-size: 14px; color: rgb(55, 65, 81); min-height: 40px; margin-bottom: 2px; padding: 4px 0; cursor: pointer;">
                    <input type="radio" name="stock" value="" onchange="this.form.submit()"
                           @checked(empty($filters['stock'] ?? ''))
                           style="width: 16px; height: 16px; accent-color: rgb(7, 43, 80);">
                    <span>Semua</span>
                </label>
            </div>
        </div>

        <hr style="border: none; border-top: 1px solid rgb(243, 244, 246); margin: 0px 0px 20px;">

        <div style="margin-bottom: 20px;">
            <button type="button" aria-expanded="true" aria-controls="filter-diskon" style="width: 100%; min-height: 44px; display: flex; justify-content: space-between; align-items: center; background: none; border: none; cursor: pointer; padding: 0px 0px 10px;" onclick="toggleFilterSection(this)">
                <span style="font-size: 15px; font-weight: 600; color: rgb(17, 24, 39);">Diskon</span>
                <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m18 15-6-6-6 6"></path></svg>
            </button>
            <div id="filter-diskon" style="overflow: hidden; max-height: 500px; transition: max-height 0.3s;">
                <label style="display: flex; align-items: center; gap: 8px; font-size: 14px; color: rgb(55, 65, 81); min-height: 40px; margin-bottom: 2px; padding: 4px 0; cursor: pointer;">
                    <input type="checkbox" name="discount" value="1" onchange="this.form.submit()"
                           @checked(!empty($filters['discount'] ?? ''))
                           style="width: 16px; height: 16px; accent-color: rgb(7, 43, 80);">
                    <span>Diskon</span>
                </label>
            </div>
        </div>

        <hr style="border: none; border-top: 1px solid rgb(243, 244, 246); margin: 0px 0px 20px;">

        <div style="margin-bottom: 20px;">
            <button type="button" aria-expanded="true" aria-controls="filter-harga" style="width: 100%; min-height: 44px; display: flex; justify-content: space-between; align-items: center; background: none; border: none; cursor: pointer; padding: 0px 0px 10px;" onclick="toggleFilterSection(this)">
                <span style="font-size: 15px; font-weight: 600; color: rgb(17, 24, 39);">Harga</span>
                <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m18 15-6-6-6 6"></path></svg>
            </button>
            <div id="filter-harga" style="overflow: hidden; max-height: 500px; transition: max-height 0.3s;">
                <div id="price-label" aria-live="polite" style="font-size: 13px; color: rgb(71, 85, 105); margin-bottom: 8px;">Rp {{ number_format((int) ($filters['min_price'] ?? 0), 0, ',', '.') }} – Rp {{ number_format((int) ($filters['max_price'] ?? 50000000), 0, ',', '.') }}</div>
                <input min="0" max="50000000" step="500000" type="range" name="max_price"
                       aria-label="Harga maksimum"
                       value="{{ $filters['max_price'] ?? 50000000 }}"
                       style="width: 100%; height: 44px; accent-color: rgb(7, 43, 80);"
                       onchange="this.form.submit()"
                       oninput="document.getElementById('price-label').textContent = 'Rp ' + Number(this.min).toLocaleString('id-ID') + ' – Rp ' + Number(this.value).toLocaleString('id-ID')">
            </div>
        </div>
        {{-- doc41 butir 3: Reset Filter — URL halaman tanpa query (q + filter
             + sort + page bersih total). doc41 butir 4: hidden min_price agar
             rangkaian harga ikut stack saat radio/checkbox disubmit. --}}
        @if (isset($filters['min_price']) && $filters['min_price'] !== '' && $filters['min_price'] !== null)
            <input type="hidden" name="min_price" value="{{ $filters['min_price'] }}">
        @endif
        <input type="hidden" name="sort" value="{{ $filters['sort'] ?? '' }}">
        @if (!empty($filters['q'] ?? ''))<input type="hidden" name="q" value="{{ $filters['q'] }}">@endif
        <a href="{{ $action }}"
           style="display: block; text-align: center; margin-top: 20px; padding: 10px 12px; border: 1px solid rgb(7, 43, 80); border-radius: 8px; color: rgb(7, 43, 80); font-size: 14px; font-weight: 600; text-decoration: none;">Reset Filter</a>
    </form>

    <script>
    function toggleFilterSection(btn) {
        var body = btn.nextElementSibling;
        if (!body) { return; }
        var open = body.style.maxHeight !== '0px';
        // doc40: badan dgn data-open-height (section Brand yg scrollable)
        // dibuka ke tinggi minimalnya; section lain tetap 500px seperti semula.
        body.style.maxHeight = open ? '0px' : (body.getAttribute('data-open-height') || '500px');
        btn.setAttribute('aria-expanded', open ? 'false' : 'true');
        // Saat tertutup, kontrol di dalamnya tidak boleh menerima fokus keyboard.
        if ('inert' in body) { body.inert = open; }
    }
    // P3 (doc34 §4): toggle filter mobile — form default hidden lg:block;
    // resize ke desktop paksa tampil lg:block walau class hidden masih melekat.
    function toggleMobileFilter() {
        var f = document.getElementById('filter-form');
        var b = document.getElementById('filter-toggle');
        var c = document.getElementById('filter-chevron');
        if (!f || !b) { return; }
        var nowHidden = f.classList.toggle('hidden');
        b.setAttribute('aria-expanded', nowHidden ? 'false' : 'true');
        if (c) { c.style.transform = nowHidden ? '' : 'rotate(180deg)'; }
    }
    </script>
</div>
