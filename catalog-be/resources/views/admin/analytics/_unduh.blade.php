{{-- doc55 Fase 5/6 — aksi unduh di baris judul halaman analitik.
     Seluruh state halaman (periode, search, chips, sort) ikut lewat query
     string; `halaman` selalu ditimpa agar mengikuti halaman yang dibuka.

     Tombol PNG dirender nonaktif dan baru dinyalakan oleh JS di
     `_png.blade.php` bila html2canvas termuat — aset 404 → tetap aman. --}}
<a class="db-btn db-btn--sm"
   href="{{ route('admin.analytics.export', array_merge(request()->query(), ['halaman' => $halaman])) }}">Unduh XLSX</a>
<button class="db-btn db-btn--outline db-btn--sm ax-png-papan" type="button" disabled
        data-ax-png-papan="1" title="Menyiapkan export gambar…">Unduh PNG</button>
