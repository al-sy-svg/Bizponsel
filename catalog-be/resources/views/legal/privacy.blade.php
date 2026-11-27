{{-- =============================================================================
     doc46 — /kebijakan-privasi (DRAFT LENGKAP siap review — arahan user 26 Okt).

     Referensi struktur toko retail gadget (Infonet, Erafone, Dyson ID, realme):
     data yang dikumpulkan, tujuan, dasar & retensi, keamanan, pihak ketiga,
     hak pengguna, cookie, anak-anak. Kerangka & gaya = komponen
     <x-legal.page> + <x-legal.section> (satu sumber perubahan).
     Teks = DRAFT — boleh diedit user tanpa menyentuh struktur/gaya.
     ============================================================================= --}}
@extends('layouts.app')

@section('title', 'Kebijakan Privasi — ' . config('site.name'))

@section('description', 'Kebijakan Privasi BizPonsel: data pribadi yang dikumpulkan, tujuan penggunaan, keamanan data, dan hak Anda atas data pribadi.')

@section('fluid', true)

@section('content')
<x-legal.page title="Kebijakan Privasi"
    subtitle="Kami menjaga privasi pelanggan dengan serius — inilah cara kami mengumpulkan, memakai, dan melindungi data Anda.">

    <p class="lp-lead">Kebijakan Privasi ini menjelaskan bagaimana BizPonsel
        mengumpulkan, menggunakan, menyimpan, dan melindungi informasi pribadi
        Anda saat menggunakan situs dan layanan kami.</p>
    <p class="lp-meta">Berlaku sejak 26 Oktober 2026 · BizPonsel (bagian dari PT Indo Bismar)
        · Dokumen ini masih berstatus draf untuk ditinjau lebih lanjut.</p>

    <x-legal.section number="1" title="Pendahuluan">
        <p>Privasi Anda adalah kepercayaan bagi kami. Kami hanya mengumpulkan
            informasi yang benar-benar kami perlukan untuk memproses pesanan,
            menjalankan akun, dan meningkatkan layanan — tidak lebih.</p>
        <p>Dengan menggunakan BizPonsel, Anda menyetujui praktik pengumpulan dan
            penggunaan data sebagaimana dijelaskan di halaman ini. Bila Anda tidak
            setuju, mohon hentikan penggunaan layanan kami.</p>
    </x-legal.section>

    <x-legal.section number="2" title="Data Pribadi yang Kami Kumpulkan">
        <p>Bergantung pada aktivitas Anda, kami dapat mengumpulkan jenis Data
            Pribadi berikut:</p>
        <ul>
            <li><strong>Data akun</strong> — nama lengkap, alamat email, dan kata
                sandi (tersimpan dalam bentuk terenkripsi/bertipe hash).</li>
            <li><strong>Data pengiriman</strong> — alamat, nomor telepon penerima,
                dan catatan pengiriman yang Anda isi saat memesan.</li>
            <li><strong>Data transaksi</strong> — rincian pesanan, metode
                pembayaran, nilai transaksi, serta riwayat penukaran poin.</li>
            <li><strong>Data teknis</strong> — alamat IP, jenis peramban, perangkat,
                halaman yang dikunjungi, dan waktu akses.</li>
            <li><strong>Komunikasi</strong> — isi pesan yang Anda kirimkan ke
                layanan pelanggan melalui WhatsApp atau kanal resmi lain.</li>
        </ul>
        <p>Kami tidak meminta data sensitif seperti nomor kartu penuh, OTP, atau
            kata sandi perbankan melalui pesan pribadi.</p>
    </x-legal.section>

    <x-legal.section number="3" title="Tujuan Penggunaan Data">
        <ul>
            <li>Memproses pesanan, pengiriman, dan pembayaran yang Anda ajukan.</li>
            <li>Membuat, mengelola, dan mengamankan akun Anda, termasuk proses
                masuk dan pengaturan ulang password.</li>
            <li>Menjalankan program poin, promo, dan layanan pelanggan.</li>
            <li>Mengirim pemberitahuan transaksi, pembaruan layanan, serta penawaran
                (Anda dapat berhenti berlangganan kapan saja).</li>
            <li>Menganalisis penggunaan situs untuk perbaikan fitur, keamanan,
                dan kenyamanan berbelanja.</li>
            <li>Memenuhi kewajiban hukum serta mencegah penipuan dan penyalahgunaan.</li>
        </ul>
    </x-legal.section>

    <x-legal.section number="4" title="Dasar Pemrosesan dan Masa Penyimpanan">
        <p>Kami memproses data berdasarkan persetujuan Anda, kebutuhan
            pelaksanaan kontrak (pesanan), dan kewajiban hukum yang berlaku.</p>
        <p>Data disimpan selama diperlukan: selama akun aktif, selama masa
            penyelesaian transaksi dan klaim, serta selama yang diwajibkan oleh
            peraturan. Data yang tidak lagi diperlukan akan dihapus atau
            dianonimkan.</p>
    </x-legal.section>

    <x-legal.section number="5" title="Keamanan">
        <p>Kami menerapkan langkah teknis dan organisasi yang wajar untuk
            melindungi data Anda, di antaranya:</p>
        <ul>
            <li>Kata sandi disimpan dalam bentuk hash — bahkan kami tidak dapat
                membacanya.</li>
            <li>Koneksi situs diamankan dengan enkripsi (HTTPS) dan sesi login
                dikelola oleh sistem autentikasi baku.</li>
            <li>Akses internal dibatasi hanya pada personel yang membutuhkannya,
                dengan prinsip hak akses seminimal mungkin.</li>
            <li>Pencadangan berkala dan pemantauan untuk mencegah kebocoran
                data.</li>
        </ul>
        <p class="lp-note">Namun tidak ada sistem yang 100% bebas risiko. Bila
            terjadi insiden yang berdampak signifikan pada data Anda, kami akan
            memberitahukan Anda sesuai ketentuan hukum yang berlaku.</p>
    </x-legal.section>

    <x-legal.section number="6" title="Berbagi Data dengan Pihak Ketiga">
        <p>Kami TIDAK menjual atau memperdagangkan Data Pribadi Anda. Data hanya
            dibagikan sejauh diperlukan kepada:</p>
        <ul>
            <li>Jasa pengiriman untuk menyerahkan pesanan Anda.</li>
            <li>Penyedia pembayaran untuk memproses transaksi.</li>
            <li>Penyedia layanan teknologi (hosting, email notifikasi) yang terikat
                perjanjian kerahasiaan.</li>
            <li>Instansi berwenang, bila diwajibkan oleh hukum atau proses hukum
                yang sah.</li>
        </ul>
    </x-legal.section>

    <x-legal.section number="7" title="Hak Pengguna">
        <p>Anda memiliki hak atas Data Pribadi Anda, antara lain:</p>
        <ul>
            <li><strong>Hak mengakses</strong> — meminta salinan data yang kami
                simpan tentang Anda.</li>
            <li><strong>Hak memperbaiki</strong> — memperbarui data yang keliru
                atau tidak lengkap melalui pengaturan akun atau layanan pelanggan.</li>
            <li><strong>Hak menghapus</strong> — meminta penghapusan data dengan
                pertimbangan kewajiban penyimpanan berdasarkan hukum.</li>
            <li><strong>Hak menarik persetujuan</strong> — berhenti menerima
                penawaran promosi kapan saja.</li>
            <li><strong>Hak mengeluh</strong> — menyampaikan keluhan terkait
                pemrosesan data kepada kami dan memperoleh tanggapan.</li>
        </ul>
        <p>Untuk menggunakan hak tersebut, hubungi kami melalui kanal resmi di
            bagian akhir halaman ini.</p>
    </x-legal.section>

    <x-legal.section number="8" title="Cookie dan Teknologi Serupa">
        <p>Situs menggunakan cookie agar Anda tetap masuk, menyimpan preferensi,
            dan memahami pola penggunaan demi perbaikan layanan.</p>
        <p>Anda dapat menonaktifkan cookie melalui pengaturan peramban; sebagian
            fungsi seperti tetap masuk mungkin tidak berjalan sempurna bila
            cookie dimatikan.</p>
    </x-legal.section>

    <x-legal.section number="9" title="Perlindungan Anak">
        <p>Layanan kami ditujukan bagi pengguna berusia minimal 17 tahun. Kami
            sengaja tidak mengumpulkan data dari anak di bawah usia tersebut.
            Bila Anda menemukan data anak telah terkirim kepada kami, silakan
            hubungi kami untuk segera kami hapus.</p>
    </x-legal.section>

    <x-legal.section number="10" title="Perubahan Kebijakan">
        <p>Kebijakan ini dapat diperbarui sewaktu-waktu mengikuti perubahan
            layanan maupun ketentuan hukum. Tanggal berlaku di bagian atas halaman
            selalu menunjukkan versi terbaru. Perubahan material akan
            dikabarkan melalui situs atau email.</p>
    </x-legal.section>

    <x-legal.section number="11" title="Hubungi Kami">
        <div class="lp-contact">
            Pertanyaan, permintaan data, atau keluhan privasi dapat disampaikan ke
            layanan pelanggan BizPonsel melalui WhatsApp di {{ config('site.phone') }}
            atau melalui kanal resmi yang tercantum pada halaman kontak situs.
            Kami akan menanggapi dalam waktu wajar sesuai jam operasional.
        </div>
    </x-legal.section>
</x-legal.page>
@endsection
