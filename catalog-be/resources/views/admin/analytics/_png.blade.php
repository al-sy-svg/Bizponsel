{{-- doc55 Fase 6 + doc56 Fase 8 — export PNG halaman analitik (html2canvas vendor statis).

     Aset HANYA dimuat di halaman analitik (5 view). Bila file 404 / gagal
     dimuat, `onerror` menyalakan guard `axHtml2CanvasGagal` sehingga tombol
     "Unduh Papan" tetap nonaktif — halaman tidak pernah error.

     doc56 Fase 8 (akar bug "Unduh PNG tidak bekerja"): html2canvas 1.4.1
     melempar `Attempting to parse an unsupported color function "oklch"`
     (Tailwind CSS v4 → 242 aturan oklch di app-*.css). Vendor di-patch
     (penanda `ax2c-oklch` di registry warna `me`) + skrip di sini kini:
       - skala adaptif `MAKS_PIKSEL` (HD 2× aman, turun otomatis agar
         kanvas tidak ditolak browser — batas ±16 juta piksel),
       - simpan via `toBlob` + objectURL (bukan dataURL raksasa),
       - indikator tombol "Menyiapkan…" + `aria-busy` selama proses,
       - toast `.ax-png-pesan` sukses/gagal (tidak pernah diam),
       - peta disembunyikan via `onclone` (tanpa mengubah layout live;
         tinggi wilayah peta tetap lewat `min-height` + margin fallback),
       - fallback `svgKePng` otomatis bila html2canvas reject.

     Dua jalur capture:
       1. html2canvas (utama) — seluruh kartu/papan, skala adaptif.
       2. SVG → canvas → PNG tanpa dep — cadangan untuk kartu chart.

     Gaya ikut di sini (bukan `_styles`) supaya penanda export PNG benar-benar
     hanya ada di halaman analitik — `_styles` juga dipakai dashboard admin. --}}
<style>
    .ax-png-kartu { flex-shrink: 0; padding: 5px 11px; font-size: 12px; }
    .ax-png-papan:disabled { opacity: .55; cursor: not-allowed; }
    .ax-png-pesan { position: fixed; right: 18px; bottom: 18px; z-index: 120; max-width: 380px; padding: 11px 15px; border-radius: 12px; background: #072B50; color: #fff; font-size: 13px; font-weight: 600; line-height: 1.45; box-shadow: 0 10px 24px rgba(7, 43, 80, .28); opacity: 0; transform: translateY(10px); pointer-events: none; transition: opacity .2s ease, transform .2s ease; }
    .ax-png-pesan--tampil { opacity: 1; transform: translateY(0); }
    .ax-png-pesan--gagal { background: #b91c1c; }
</style>
<script src="{{ asset('assets/vendor/html2canvas/html2canvas.min.js') }}" onerror="window.axHtml2CanvasGagal = true;"></script>
<script>
(function () {
    'use strict';

    var SELEKTOR_KARTU = '.ax-card';
    var SELEKTOR_PAPAN = '.db-main';
    var SELEKTOR_PETA = '#ax-peta';
    var SELEKTOR_FALLBACK_PETA = '.ax-peta-fallback';
    var LABEL_KARTU = 'Unduh PNG';
    var HALAMAN = @json($halaman);

    // doc56 — guard ukuran kanvas: Safari/iOS menolak kanvas > ±16,7 juta
    // piksel. Skala 2× (HD) dipertahankan selama muat; papan sangat panjang
    // otomatis turun agar export tetap berhasil lintas browser.
    var MAKS_PIKSEL = 16000000;

    function siap() {
        return window.axHtml2CanvasGagal !== true && typeof window.html2canvas === 'function';
    }

    function pad(n) {
        return (n < 10 ? '0' : '') + n;
    }

    function namaFile(aksen) {
        var t = new Date();

        return 'analitik-' + HALAMAN + '-' + aksen + '-'
            + t.getFullYear() + '-' + pad(t.getMonth() + 1) + '-' + pad(t.getDate()) + '.png';
    }

    // Skala capture: target 2× (HD presentasi), maksimal agar lebar×tinggi
    // (dalam piksel hasil) tidak melebihi MAKS_PIKSEL.
    function hitungSkala(elemen) {
        var kotak = elemen.getBoundingClientRect();
        var luas = Math.max(1, kotak.width * kotak.height);
        var skala = Math.sqrt(MAKS_PIKSEL / luas);

        return Math.max(1, Math.min(2, skala));
    }

    function toast(jenis, pesan) {
        var kotak = document.querySelector('.ax-png-pesan');

        if (!kotak) {
            kotak = document.createElement('div');
            kotak.className = 'ax-png-pesan';
            kotak.setAttribute('role', 'status');
            kotak.setAttribute('aria-live', 'polite');
            document.body.appendChild(kotak);
        }

        kotak.textContent = pesan;
        kotak.classList.toggle('ax-png-pesan--gagal', jenis === 'gagal');
        kotak.classList.add('ax-png-pesan--tampil');
        clearTimeout(kotak._axTimer);
        kotak._axTimer = setTimeout(function () {
            kotak.classList.remove('ax-png-pesan--tampil');
        }, 5000);
    }

    // Simpan via toBlob + objectURL (ringan) — fallback toDataURL bila
    // toBlob tidak tersedia. Selalu memberi kabar lewat toast.
    function simpan(kanvas, nama, pulihkan) {
        var info = kanvas.width + '×' + kanvas.height + ' px';

        var gagal = function (e) {
            if (pulihkan) {
                pulihkan();
            }
            toast('gagal', 'PNG gagal disimpan' + (e ? ': ' + e : ''));
        };

        var sukses = function (url, cabut) {
            try {
                var tautan = document.createElement('a');
                tautan.href = url;
                tautan.download = nama;
                document.body.appendChild(tautan);
                tautan.click();
                tautan.remove();

                if (cabut) {
                    setTimeout(function () { URL.revokeObjectURL(url); }, 60000);
                }
                if (pulihkan) {
                    pulihkan();
                }
                toast('ok', 'PNG tersimpan — ' + nama + ' (' + info + ')');
            } catch (e) {
                gagal(e && e.message ? e.message : e);
            }
        };

        try {
            if (typeof kanvas.toBlob === 'function') {
                kanvas.toBlob(function (blob) {
                    if (blob) {
                        sukses(URL.createObjectURL(blob), true);
                        return;
                    }
                    try {
                        sukses(kanvas.toDataURL('image/png'), false);
                    } catch (e) {
                        gagal(e && e.message ? e.message : e);
                    }
                }, 'image/png');
                return;
            }

            sukses(kanvas.toDataURL('image/png'), false);
        } catch (e) {
            gagal(e && e.message ? e.message : e);
        }
    }

    // Jalur pelengkap tanpa dep: serialisasi SVG chart → Image → canvas → PNG.
    function svgKePng(svg, nama, pulihkan) {
        var kotak = svg.getBoundingClientRect();
        var lebar = Math.max(1, Math.round(kotak.width));
        var tinggi = Math.max(1, Math.round(kotak.height));
        var isi = new XMLSerializer().serializeToString(svg);

        if (isi.indexOf('xmlns=') === -1) {
            isi = isi.replace('<svg', '<svg xmlns="http://www.w3.org/2000/svg"');
        }

        var gambar = new Image();

        gambar.onload = function () {
            var kanvas = document.createElement('canvas');
            kanvas.width = lebar * 2;
            kanvas.height = tinggi * 2;

            var ctx = kanvas.getContext('2d');
            ctx.fillStyle = '#ffffff';
            ctx.fillRect(0, 0, kanvas.width, kanvas.height);
            ctx.drawImage(gambar, 0, 0, kanvas.width, kanvas.height);
            simpan(kanvas, nama, pulihkan);
        };

        gambar.onerror = function () {
            if (pulihkan) {
                pulihkan();
            }
            toast('gagal', 'PNG gagal dibuat dari chart SVG.');
        };

        gambar.src = 'data:image/svg+xml;charset=utf-8,' + encodeURIComponent(isi);
    }

    // Status tombol: "Menyiapkan…" + disabled + aria-busy selama proses.
    function mulaiProses(tombol) {
        if (!tombol) {
            return function () {};
        }

        var label = tombol.textContent;
        var nonaktif = tombol.disabled;

        tombol.disabled = true;
        tombol.setAttribute('aria-busy', 'true');
        tombol.textContent = 'Menyiapkan…';

        return function () {
            tombol.textContent = label;
            tombol.disabled = nonaktif;
            tombol.removeAttribute('aria-busy');
        };
    }

    function tangkap(elemen, nama, tombol) {
        var pulihkanTombol = mulaiProses(tombol);

        var selesaiGagal = function (pesan) {
            pulihkanTombol();
            toast('gagal', pesan);
        };

        if (siap()) {
            var skala = hitungSkala(elemen);

            // doc56 sisa Fase 8 — "tinggi tetap": ukur tinggi+margin peta
            // dari halaman LIVE (getComputedStyle hanya valid di sini),
            // lalu terapkan ke fallback di clone agar layout tidak melompat.
            var petaLive = document.querySelector(SELEKTOR_PETA);
            var stabil = null;
            if (petaLive && !petaLive.hidden) {
                stabil = {
                    tinggi: petaLive.getBoundingClientRect().height,
                    margin: window.getComputedStyle(petaLive).marginTop
                };
            }

            return window.html2canvas(elemen, {
                backgroundColor: '#ffffff',
                scale: skala,
                // Peta (tile cross-origin) disembunyikan di CLONE saja —
                // layout halaman live tidak ikut berubah saat capture.
                onclone: function (dok) {
                    var peta = dok.querySelector(SELEKTOR_PETA);
                    var fallback = dok.querySelector(SELEKTOR_FALLBACK_PETA);

                    if (peta && !peta.hidden) {
                        peta.hidden = true;
                        if (fallback) {
                            fallback.hidden = false;
                            // Tinggi tetap: fallback mengisi tepat wilayah
                            // peta (min-height setinggi peta + margin sama)
                            // sehingga tinggi capture = tinggi halaman live.
                            if (stabil) {
                                fallback.style.minHeight = stabil.tinggi + 'px';
                                fallback.style.marginTop = stabil.margin;
                            }
                        }
                    }
                }
            }).then(
                function (kanvas) {
                    simpan(kanvas, nama, pulihkanTombol);
                },
                function (err) {
                    // Cadangan: kartu chart tetap bisa diekspor lewat SVG.
                    var svg = elemen.querySelector('svg');

                    if (svg) {
                        svgKePng(svg, nama, pulihkanTombol);
                        return;
                    }

                    selesaiGagal('PNG gagal: ' + (err && err.message ? err.message : err));
                }
            );
        }

        var svg = elemen.querySelector('svg');

        if (svg) {
            svgKePng(svg, nama, pulihkanTombol);
            return null;
        }

        selesaiGagal('html2canvas tidak termuat — export PNG dinonaktifkan.');
        return null;
    }

    function pasangTombolKartu(box, urutan) {
        if (box.querySelector('[data-ax-png-kartu]')) {
            return;
        }

        var kepala = box.querySelector('.ax-card-head');

        if (!kepala) {
            return;
        }

        // Tanpa html2canvas pun kartu chart tetap bisa diekspor lewat SVG.
        if (!siap() && !box.querySelector('svg')) {
            return;
        }

        var tombol = document.createElement('button');
        tombol.type = 'button';
        tombol.className = 'db-btn db-btn--outline db-btn--sm ax-png-kartu';
        tombol.setAttribute('data-ax-png-kartu', '1');
        tombol.textContent = LABEL_KARTU;
        tombol.addEventListener('click', function () {
            tangkap(box, namaFile('kartu-' + urutan), tombol);
        });

        kepala.appendChild(tombol);
    }

    function pasangTombol() {
        var daftar = document.querySelectorAll(SELEKTOR_KARTU);

        for (var i = 0; i < daftar.length; i++) {
            pasangTombolKartu(daftar[i], i + 1);
        }

        var papan = document.querySelector('[data-ax-png-papan]');

        if (!papan) {
            return;
        }

        if (siap()) {
            papan.disabled = false;
            papan.title = 'Unduh seluruh isi halaman ini sebagai PNG';
            papan.addEventListener('click', function () {
                tangkap(document.querySelector(SELEKTOR_PAPAN), namaFile('papan'), papan);
            });
        } else {
            papan.title = 'Aset html2canvas tidak termuat — export PNG dinonaktifkan.';
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', pasangTombol);
    } else {
        pasangTombol();
    }
})();
</script>