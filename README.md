# EducativeGate — plugin penyaring naskah untuk Jurnal Educative (OJS 3.3)

EducativeGate adalah *generic plugin* OJS yang menyaring setiap naskah baru secara otomatis sebelum editor membacanya. Ada tiga syarat wajib:

1. **Bahasa Inggris**: judul, abstrak, kata kunci, dan isi naskah ditulis dalam bahasa Inggris.
2. **Kolaborasi penulis luar negeri**: minimal satu penulis berasal dari negara selain Indonesia, dengan data yang konsisten.
3. **Aplikasi manajemen referensi**: sitasi dibuat dengan Mendeley, Zotero, EndNote, atau Word References.

Setiap naskah diberi label **Lolos**, **Perlu Revisi**, atau **Tidak Memenuhi Syarat**. EducativeGate hanya memberi rekomendasi. Keputusan akhir tetap di tangan editor.

Semua pemeriksaan berjalan di server jurnal. Isi naskah tidak dikirim ke layanan pihak ketiga, dan plugin tidak memakai layanan berbayar.

## Instalasi

Syarat: OJS **3.3.0.x** (diuji pada 3.3.0-24), PHP 7.3 atau lebih baru dengan ekstensi `zip`, `xmlreader`, dan `mbstring`. `pdftotext` (poppler-utils) bersifat opsional; jika ada, bahasa naskah PDF juga bisa diperiksa.

```bash
cd /path/to/ojs/plugins/generic
git clone https://github.com/mofa-techno/educativegate.git educativeGate
cd /path/to/ojs
php lib/pkp/tools/installPluginVersion.php plugins/generic/educativeGate/version.xml
```

> Nama folder **harus** `educativeGate`.

Langkah berikutnya:

1. Aktifkan plugin di **Website Settings → Plugins → Generic Plugins → EducativeGate**.
2. Buka **Settings**, sesuaikan ambang batas, lalu centang *Tambahkan tiga syarat EducativeGate ke Submission Checklist* jika ingin syarat itu muncul saat penulis submit.
Jika langkah `installPluginVersion.php` terlewat, tabel `educativegate_reports` akan dibuat otomatis saat plugin pertama kali dipakai.

## Cara kerja

```
Penulis menekan "Finish Submission"
        │  (hook submissionsubmitstep4form::execute, langsung dijalankan)
        ▼
EducativeGate: bahasa · penulis asing · sitasi (+ pemeriksaan opsional)
        ▼
Laporan disimpan → tab "EducativeGate · <status>" di halaman workflow
        ▼
Editor memilih: Periksa Ulang · Kirim Email Revisi · Minta Revisi lewat Diskusi · Tolak · Abaikan & Lanjutkan
        ▼
Penulis mengunggah revisi → diperiksa ulang otomatis
```

### 1. Bahasa Inggris (`classes/checks/LanguageCheck.php`)

- Setiap kalimat dari judul, abstrak, kata kunci, dan isi naskah (kecuali bagian *References*) diklasifikasikan sebagai Inggris atau Indonesia dengan model kata fungsi dan imbuhan lokal.
- Ambang bawaan: ≥ 90% berarti Lolos, 70–89% berarti Perlu Revisi, < 70% berarti Tidak Memenuhi Syarat.
- Jika ada abstrak berbahasa Indonesia ("Abstrak") yang tertinggal di file, letak paragrafnya ditandai. Abstrak metadata yang berbahasa Indonesia selalu memberi status minimal Perlu Revisi.

### 2. Penulis luar negeri (`classes/checks/AuthorCountryCheck.php`)

- Data utamanya adalah kolom **Negara** setiap kontributor di OJS.
- Pemeriksaan silang dilakukan pada teks afiliasi (nama kampus atau kota di Indonesia) dan domain email (misalnya `.ac.id` dibandingkan dengan `.edu.my`).
- Tanda bahaya: negara diisi "Malaysia" tetapi afiliasinya kampus Indonesia, atau semua email berakhiran `.id`.
- ORCID divalidasi dengan checksum. ORCID bisa dijadikan wajib untuk penulis asing.
- Blok penulis di file naskah (baris antara judul dan *Abstract*) juga dibaca: nama, afiliasi bernomor (`Nama1, Nama2` + `1Fakultas..., Negara`) atau satu afiliasi di bawah setiap nama, dan negara di akhir afiliasi (termasuk sebutan umum seperti *USA*, *UK*, *Vietnam*, *South Korea*). Penulis asing yang tertulis di naskah tetapi belum ada di data kontributor disebut namanya di laporan, email, dan pesan diskusi.
- Hasil: Lolos jika ada penulis asing dengan data konsisten di metadata; Perlu Revisi jika datanya meragukan, atau jika co-author asing hanya tertulis di file naskah (metadata perlu dilengkapi); Tidak Memenuhi Syarat jika semua penulis, di metadata maupun di naskah, berasal dari Indonesia.

### 3. Aplikasi manajemen referensi (`classes/checks/ReferenceManagerCheck.php`, `classes/docx/DocxParser.php`)

File `.docx` dibuka (ZipArchive), lalu `word/document.xml` dibaca untuk mencari jejak aplikasi sitasi:

| Aplikasi | Jejak yang dikenali |
|---|---|
| Mendeley Desktop | field `ADDIN CSL_CITATION`, `ADDIN Mendeley Bibliography` |
| Mendeley Cite (baru) | content control bertag `MENDELEY_CITATION_v3_…`, `MENDELEY_BIBLIOGRAPHY` |
| Zotero | field `ADDIN ZOTERO_ITEM`, `ADDIN ZOTERO_BIBL` |
| EndNote | field `ADDIN EN.CITE` (`EN.CITE.DATA` tidak dihitung dua kali), `ADDIN EN.REFLIST` |
| Word References | field `CITATION`, `BIBLIOGRAPHY` |

- Sitasi yang diketik manual dideteksi di teks di luar field, misalnya `(Smith, 2020)`, `Smith et al. (2020)`, atau `[3]`.
- Skor dihitung sebagai sitasi field code ÷ (field code + manual). ≥ 80% berarti Lolos; 1–79% berarti Perlu Revisi; 0% berarti Tidak Memenuhi Syarat.
- Naskah PDF tidak menyimpan field code, sehingga ditandai *Perlu dicek manual* (dihitung Perlu Revisi bila `.docx` diwajibkan).
- Sebagai informasi juga ditampilkan jumlah referensi dan persentase referensi 10 tahun terakhir.

### Pemeriksaan opsional (`classes/checks/OptionalChecks.php`)

Semua pemeriksaan ini dapat dinyalakan atau dimatikan di pengaturan.

| Pemeriksaan | Bawaan |
|---|---|
| Kesesuaian template IMRaD | Aktif, informasi |
| Panjang naskah (4.000–8.000 kata, tanpa referensi) | Aktif, informasi |
| Panjang abstrak (150–250 kata) | Aktif, informasi |
| Fokus dan cakupan (kata kunci topik pendidikan) | Aktif, informasi |
| Identitas tersembunyi (nama penulis di teks atau properti file) | Aktif, **Perlu Revisi** |
| Kiriman ganda (penulis yang sama punya naskah lain yang sedang diproses) | Aktif, informasi |

### Pedoman penulis (`classes/checks/GuidelineChecks.php`)

Pemeriksaan ini mengikuti [Author Guidelines](https://publikasi.abidan.org/index.php/educative/authorGuidelines) Educative. Poin yang belum sesuai memberi label **Perlu Revisi**; lewat pengaturan, label ini bisa dijadikan informasi saja.

| Aturan pedoman | Yang diperiksa |
|---|---|
| Nama penulis tanpa gelar, minimal 2 kata, nama keluarga tidak disingkat; afiliasi mencantumkan negara | metadata kontributor |
| Abstrak 100–150 kata, tanpa sitasi | metadata abstrak |
| Kata kunci dipisah titik koma (;) | baris "Keywords:" di naskah |
| Bagian: Introduction, Materials and Methods, Results and Discussion, Conclusions, References (Acknowledgment disarankan) | judul bagian di naskah |
| Minimal 25 referensi, DOI dicantumkan, gaya APA 7th | daftar referensi |
| Introduction memuat gap/novelty dan tujuan; Methods memuat subjek, pengumpulan data, instrumen, analisis | isi bagian (hanya informasi) |

## Tampilan

**Editor**

- Tab **EducativeGate · <status>** di halaman workflow naskah. Isinya: status dan skor setiap pemeriksaan, bukti temuan (kalimat yang bukan bahasa Inggris, data penulis yang meragukan, contoh sitasi manual), riwayat pemeriksaan, serta tombol **Periksa Ulang**, **Kirim Email Revisi**, dan **Abaikan & Lanjutkan**.
- Panel EducativeGate di tahap **Submission** menawarkan tindakan sesuai hasil: *Lolos* → **Lanjutkan ke Review**; *Perlu Revisi* → **Email ke penulis** atau **Minta revisi lewat diskusi**; *Tidak Memenuhi Syarat* → **Tolak naskah dengan pesan EducativeGate** atau **Minta revisi lewat diskusi**.
- **Minta revisi lewat diskusi** membuka *Add discussion* bawaan OJS (Pre-Review Discussions) dengan subjek dan alasan EducativeGate sudah tertulis, dan penulis sudah dicentang sebagai peserta. Editor tidak perlu menulis ulang koreksinya; pesan tetap bisa diedit sebelum dikirim. Setelah diskusi dikirim, hasil EducativeGate tampil di dasbor penulis dan tercatat di Activity Log. Penulis membalas dengan melampirkan file perbaikan.
- **File revisi dari diskusi**: file naskah (`.docx`, `.pdf`, dll.) yang dilampirkan di Pre-Review Discussions tampil di panel EducativeGate dengan tombol **Pindahkan ke Submission Files**. Salinannya masuk ke *Submission Files* sebagai *Article Text* (lampiran di diskusi tetap ada) dan tercatat di Activity Log. EducativeGate tidak berjalan sendiri: editor menekan **Jalankan Ulang EducativeGate** bila sudah siap, dan EducativeGate membaca file terbaru itu.
- Halaman **Rekap EducativeGate** (`/index.php/<jurnal>/educativegate`, juga tersedia dari tombol di daftar plugin). Isinya: daftar naskah dengan badge hijau/kuning/merah, filter per status, jumlah per bulan, dan alasan terbanyak.
- Setiap pemeriksaan, pengiriman email, dan keputusan "abaikan" dicatat di **Activity Log** OJS.

**Penulis**

- Tiga syarat EducativeGate bisa ditambahkan ke *Submission Checklist* lengkap dengan tautan panduan Zotero dan Mendeley Cite.
- Opsi *Peringatan dini*: proses submit dihentikan di langkah Review jika tidak ada kontributor dari negara lain. Bawaannya nonaktif.
- Email hasil memuat alasan yang spesifik dan langkah perbaikan. Template email bisa diedit di pengaturan, dengan variabel `{$authorName}`, `{$submissionTitle}`, `{$submissionId}`, `{$journalName}`, `{$journalUrl}`, `{$reasons}`, dan `{$editorialContactSignature}`.

## Pengaturan

| Pengaturan | Nilai bawaan |
|---|---|
| Ambang bahasa Inggris (Lolos / Perlu Revisi) | 90% / 70% |
| Negara asal jurnal | Indonesia |
| Jumlah minimal penulis luar negeri | 1 |
| Periksa domain email penulis | Ya |
| Wajibkan ORCID untuk penulis asing | Tidak |
| Ambang sitasi berupa field code (Lolos) | 80% |
| Aplikasi referensi yang diterima | Mendeley, Zotero, EndNote, Word References |
| Wajibkan naskah .docx | Ya |
| Mode keputusan | Rekomendasi saja |
| Kirim email otomatis ke penulis | Nonaktif (editor meninjau dulu) |
| Periksa ulang otomatis saat revisi diunggah | Ya |

## Struktur kode

```
index.php, EducativeGatePlugin.inc.php   hook OJS 3.3, pemicu submit/revisi, tab workflow, pengaturan
EducativeGateSettingsForm.inc.php        formulir pengaturan Journal Manager
EducativeGateHandler.inc.php             /educativegate: rekap dan aksi tombol (POST + CSRF)
classes/*.inc.php                  bagian yang memakai OJS: data naskah, tabel, email, migrasi
classes/EducativeGateEngine.php          menjalankan semua pemeriksaan → laporan (tanpa OJS)
classes/EducativeGateSettings.php        nama, tipe, dan nilai bawaan pengaturan
classes/checks/                    LanguageCheck, AuthorCountryCheck, ReferenceManagerCheck, OptionalChecks
classes/docx/DocxParser.php        pembaca .docx (field code, content control, properti file)
templates/                         tab laporan, halaman rekap, formulir pengaturan
locale/en_US, locale/id_ID         teks antarmuka dua bahasa
tests/                             uji unit + uji integrasi OJS 3.3
```

## Pengujian

```bash
php tests/run.php
```

Uji unit memeriksa logika pemeriksaan dengan file `.docx` tiruan (field Mendeley, Zotero, EndNote, Word, Mendeley Cite).

Setiap push dan pull request juga menjalankan **uji integrasi pada OJS 3.3.0-24 sungguhan** (PHP 7.4 dan 8.1, MariaDB) di GitHub Actions. Uji ini memasang OJS, mengaktifkan EducativeGate, lalu memeriksa:
- daftar plugin, formulir pengaturan, dan penyimpanan pengaturan (termasuk Submission Checklist);
- pembuatan naskah dengan file `.docx`, pemeriksaan EducativeGate, laporan tersimpan, dan Activity Log;
- tab EducativeGate di workflow, tombol Periksa Ulang dan Abaikan, halaman rekap, dan penolakan akses tanpa login;
- tidak ada error PHP.

Deploy ke server hanya berjalan bila semua uji lolos.

## Batasan versi ini

- Badge status belum muncul langsung di daftar *Submissions* OJS (komponen Vue tanpa hook). Status tampil di label tab workflow dan di halaman Rekap EducativeGate.
- OJS 3.3 tidak punya antrean job, jadi pemeriksaan dijalankan langsung saat penulis menekan *Finish Submission* (biasanya kurang dari satu detik untuk naskah .docx). Kegagalan EducativeGate tidak pernah menggagalkan submit.
- Mode **Otomatis** (menolak naskah langsung) dan pemeriksaan kemiripan (iThenticate/Turnitin) belum dibuat.
- Peringatan dini (opsional, nonaktif bawaan) menahan submit di langkah terakhir bila tidak ada penulis dari negara lain.

## Uji coba sebelum dipakai

Sebelum dipakai pada naskah baru, jalankan EducativeGate pada 30–50 naskah lama yang keputusannya sudah diketahui. Caranya: buka setiap naskah dan tekan **Periksa Ulang**. Bandingkan hasilnya di halaman Rekap, lalu setel ambang batas di pengaturan.

## Lisensi

GNU GPL v3, sama dengan OJS.
