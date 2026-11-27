{{-- =============================================================================
     doc46 — /syarat-ketentuan (DRAFT LENGKAP siap review — arahan user 26 Okt).

     Referensi struktur toko retail gadget (Erafone, Infonet, Dyson ID, realme):
     akun, pesanan, harga, pengiriman, garansi/pengembalian, program poin,
     tanggung jawab, hukum yang berlaku. Kerangka & gaya = komponen
     <x-legal.page> + <x-legal.section> (satu sumber perubahan).
     Teks = DRAFT — boleh diedit user tanpa menyentuh struktur/gaya.
     ============================================================================= --}}
@extends('layouts.app')

@section('title', 'Syarat & Ketentuan — ' . config('site.name'))

@section('description', 'Syarat dan Ketentuan penggunaan layanan BizPonsel: akun, pesanan, pembayaran, pengiriman, garansi, pengembalian, dan program poin.')

@section('fluid', true)

@section('content')
<x-legal.page title="Syarat & Ketentuan"
    subtitle="Ketentuan penggunaan situs, akun, pesanan, dan program poin BizPonsel — bacalah sebelum berbelanja.">

    <p class="lp-lead">Syarat dan Ketentuan ini mengatur hak dan kewajiban Anda
        saat menggunakan situs BizPonsel beserta layanan pembelian produk
        elektronik, aksesoris, serta program poin yang tersedia di dalamnya.</p>
    <p class="lp-meta">Berlaku sejak 26 Oktober 2026 · BizPonsel (bagian dari PT Indo Bismar)
        · Dokumen ini masih berstatus draf untuk ditinjau lebih lanjut.</p>

    <x-legal.section number="1" title="Pendahuluan">
        <p>Dengan mengakses, mendaftar, maupun berbelanja melalui BizPonsel, Anda
            dianggap telah membaca, memahami, dan menyetujui seluruh ketentuan di
            halaman ini. Bila Anda tidak setuju dengan sebagian atau seluruh
            ketentuan, mohon tidak menggunakan layanan kami.</p>
        <p>Istilah "kami", "BizPonsel", dan "perusahaan" merujuk pada pengelola
            situs; istilah "Anda" atau "pelanggan" merujuk pada setiap pengguna
            yang mengakses layanan, baik yang memiliki akun maupun tidak.</p>
    </x-legal.section>

    <x-legal.section number="2" title="Akun Pengguna">
        <p>Pendaftaran akun gratis dan terbuka bagi Warga Negara Indonesia berusia
            minimal 17 tahun. Anda wajib memberikan data yang benar, lengkap, dan
            terbaru, khususnya nama lengkap dan alamat email aktif.</p>
        <ul>
            <li>Anda bertanggung jawab penuh menjaga kerahasiaan password akun dan
                setiap aktivitas yang terjadi di dalam akun Anda.</li>
            <li>Segera beri tahu kami bila mencurigai adanya penggunaan tanpa
                izin agar dapat kami tindak lanjuti.</li>
            <li>Satu orang hanya boleh memiliki akun yang sah; data akun tidak
                boleh dipindahtangankan atau digunakan untuk aktivitas yang
                melanggar hukum.</li>
            <li>Kami berhak menonaktifkan akun yang terindikasi penyalahgunaan,
                penipuan, atau pelanggaran ketentuan ini.</li>
        </ul>
    </x-legal.section>

    <x-legal.section number="3" title="Pesanan dan Pembayaran">
        <p>Pesanan dianggap berhasil setelah Anda menyelesaikan langkah konfirmasi
            dan kami mengirimkan notifikasi pemesanan melalui email atau tampilan
            di situs. Keranjang belanja bukan merupakan pemesanan.</p>
        <ul>
            <li>Metode pembayaran yang tersedia ditampilkan pada halaman
                pembayaran dan dapat berubah sewaktu-waktu sesuai kebijakan
                penyedia pembayaran.</li>
            <li>Pembayaran wajib diselesaikan dalam waktu yang kami tentukan;
                pesanan yang tidak dibayar dapat dibatalkan otomatis dan stok
                dikembalikan ke katalog.</li>
            <li>Harga, ketersediaan, dan detail produk pada pesanan yang sudah
                terkonfirmasi tidak dapat diubah; koreksi hanya dapat dilakukan
                dengan membatalkan pesanan sesuai ketentuan pengembalian.</li>
            <li>Bukti pembayaran yang sah hanyalah yang diterbitkan oleh sistem
                kami atau penyedia pembayaran resmi.</li>
        </ul>
    </x-legal.section>

    <x-legal.section number="4" title="Harga, Diskon, dan Promo">
        <p>Seluruh harga tercantum dalam Rupiah dan sudah termasuk pajak yang
            berlaku, kecuali dinyatakan lain. Harga dapat berubah sewaktu-waktu
            tanpa pemberitahuan terlebih dahulu untuk produk yang belum
            dipesan.</p>
        <ul>
            <li>Diskon, voucher, dan promo berlaku pada periode, kategori produk,
                dan minimum transaksi yang ditentukan pada halaman promo.</li>
            <li>Kode promo tidak dapat digabung dengan promo lain kecuali
                diizinkan secara eksplisit.</li>
            <li>Kesalahan penulisan harga yang mencolok (typo) dapat kami
                perbaiki dan pesanan terkait dikonfirmasi ulang kepada Anda.</li>
        </ul>
    </x-legal.section>

    <x-legal.section number="5" title="Pengiriman">
        <p>Pengiriman dilakukan melalui jasa kurir/mitra pengiriman yang bekerja
            sama dengan kami. Estimasi waktu adalah perkiraan, bukan jaminan
            pasti, dan dapat berubah karena kondisi operasional maupun force
            majeure.</p>
        <ul>
            <li>Anda wajib memastikan alamat, nomor telepon penerima, dan jam
                penerimaan sudah benar sebelum menyelesaikan pesanan.</li>
            <li>Perubahan alamat setelah pesanan dikirim tidak dapat dijamin
                dan dapat menimbulkan biaya tambahan.</li>
            <li>Risiko barang berpindah kepada Anda setelah pesanan diterima
                oleh penerima yang sah di alamat tujuan.</li>
        </ul>
    </x-legal.section>

    <x-legal.section number="6" title="Garansi, Penukaran, dan Pengembalian">
        <p>Produk yang kami jual adalah barang original. Keluhan garansi produk
            mengikuti ketentuan garansi resmi dari produsen masing-masing,
            disertai bukti pembelian dari BizPonsel.</p>
        <ul>
            <li>Pengembalian atau penukaran dapat diajukan untuk produk yang
                rusak, tidak sesuai pesanan, atau cacat pada saat diterima,
                dengan pemberitahuan maksimal 2 (dua) hari kerja sejak barang
                diterima.</li>
            <li>Produk yang dikembalikan harus lengkap dengan kelengkapan aslinya
                (kotak, aksesori, dokumen) dan dalam kondisi belum terpakai
                berlebih.</li>
            <li>Ongkos kirim pengembalian menjadi tanggung jawab kami bila
                kesalahan ada pada kami; selain itu menjadi tanggung jawab
                pembeli.</li>
            <li>Barang tertentu (misalnya baterai, kartu perdana, atau produk
                personal care) tidak dapat dikembalikan kecuali terdapat cacat
                pabrik — detailnya diinformasikan pada halaman produk.</li>
        </ul>
        <p class="lp-note">Proses refund mengikuti metode pembayaran awal dan
            diproses setelah barang kami terima serta lolos pemeriksaan.</p>
    </x-legal.section>

    <x-legal.section number="7" title="Program Poin">
        <p>BizPonsel menyediakan program poin belanja: poin diperoleh dari
            transaksi yang memenuhi syarat dan dapat ditukarkan menjadi potongan
            harga pada transaksi berikutnya.</p>
        <ul>
            <li>Poin bersifat personal, tidak dapat diuangkan, dan tidak dapat
                dipindahtangankan kepada akun lain.</li>
            <li>Perolehan, nilai tukar, dan masa berlaku poin mengikuti ketentuan
                yang tertera pada halaman program poin dan dapat diperbarui
                sewaktu-waktu.</li>
            <li>Poin yang sudah ditukarkan tidak dapat dikembalikan; pembatalan
                transaksi dapat menarik kembali poin yang diperoleh dari
                transaksi tersebut.</li>
            <li>Kami berhak menyesuaikan atau menghentikan program poin dengan
                pemberitahuan yang wajar.</li>
        </ul>
    </x-legal.section>

    <x-legal.section number="8" title="Hak Kekayaan Intelektual">
        <p>Seluruh konten situs — termasuk logo, teks, foto, grafis, tampilan, dan
            kode — merupakan milik kami atau pemberi lisensinya. Anda diperbolehkan
            menggunakan situs untuk keperluan pribadi non-komersial.</p>
        <p>Penggunaan ulang, penyalinan, atau penyebaran konten untuk keperluan
            komersial tanpa izin tertulis kami dilarang.</p>
    </x-legal.section>

    <x-legal.section number="9" title="Pembatasan Tanggung Jawab">
        <p>Kami berusaha menampilkan informasi produk seakurat mungkin, namun
            tampilan warna, spesifikasi, dan ketersediaan dapat berbeda tipis
            karena pembaruan produsen maupun kondisi stok.</p>
        <p>Sejauh diizinkan hukum, kami tidak bertanggung jawab atas kerugian
            tidak langsung yang timbul dari keterlambatan, ketidaksesuaian
            informasi, atau gangguan di luar kendali kami, termasuk force
            majeure.</p>
    </x-legal.section>

    <x-legal.section number="10" title="Perubahan Ketentuan">
        <p>Kami dapat memperbarui halaman ini sewaktu-waktu untuk menyesuaikan
            layanan, kebijakan pemerintah, maupun praktik industri. Versi terbaru
            selalu berlaku sejak tanggal yang tercantum di bagian atas halaman.</p>
        <p>Penggunaan situs setelah perubahan berarti Anda menyetujui versi yang
            diperbarui.</p>
    </x-legal.section>

    <x-legal.section number="11" title="Hukum yang Berlaku dan Penyelesaian Sengketa">
        <p>Syarat dan Ketentuan ini tunduk pada hukum Negara Republik Indonesia.
            Setiap sengketa yang timbul akan diselesaikan terlebih dahulu secara
            musyawarah untuk mencapai mufakat.</p>
        <p>Bila musyawarah tidak mencapai kesepakatan, para pihak sepakat
            menyerahkannya pada forum hukum yang berwenang di wilayah Republik
            Indonesia.</p>
    </x-legal.section>

    <x-legal.section number="12" title="Hubungi Kami">
        <div class="lp-contact">
            Ada pertanyaan mengenai ketentuan ini? Hubungi layanan pelanggan
            BizPonsel melalui WhatsApp di {{ config('site.phone') }} atau melalui
            kanal resmi yang tercantum pada halaman kontak situs. Kami siap
            membantu setiap hari selama jam operasional.
        </div>
    </x-legal.section>
</x-legal.page>
@endsection
