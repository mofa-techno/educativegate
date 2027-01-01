# EducativeGate — plugin penyaring naskah untuk Jurnal Educative (OJS 3.3)

EducativeGate adalah *generic plugin* OJS untuk menyaring naskah baru sebelum dibaca lebih lanjut. Pemeriksaan **tidak berjalan otomatis**: hanya editor yang ditugaskan pada naskah yang menjalankannya. Ada tiga syarat wajib:

1. **Bahasa Inggris**: judul, abstrak, kata kunci, dan isi naskah ditulis dalam bahasa Inggris.
2. **Kolaborasi penulis luar negeri**: minimal satu penulis berasal dari negara selain Indonesia, dengan data yang konsisten.
3. **Aplikasi manajemen referensi**: sitasi dibuat dengan Mendeley, Zotero, EndNote, atau Word References.

Setiap naskah diberi label **Lolos**, **Perlu Revisi**, atau **Tidak Memenuhi Syarat**. EducativeGate hanya memberi rekomendasi. Keputusan akhir tetap di tangan editor.

Semua pemeriksaan berjalan di server jurnal. Isi naskah tidak dikirim ke layanan pihak ketiga, dan plugin tidak memakai layanan berbayar.

## Instalasi

Syarat: OJS **3.3.0.x** (diuji pada 3.3.0-24), PHP 7.3 atau lebih baru dengan ekstensi `zip`, `xmlreader`, dan `mbstring`. Naskah `.docx`, `.doc`, `.odt`, `.rtf`, dan PDF bisa dibaca. PDF dibaca dengan `pdftotext` (poppler-utils) bila server memilikinya, dan dengan pembaca PDF bawaan plugin (PHP murni) bila tidak.

```bash
cd /path/to/ojs/plugins/generic
git clone https://github.com/mofa-techno/educativegate.git educativeGate
cd /path/to/ojs
php lib/pkp/tools/installPluginVersion.php plugins/generic/educativeGate/version.xml
```

> Nama folder **harus** `educativeGate`.

Cara lain: unduh `educativeGate-<versi>.tar.gz` dari halaman **Releases** di GitHub, lalu unggah lewat **Settings → Website → Plugins → Upload A New Plugin**. Paket itu dibuat otomatis setiap kali rilis diterbitkan (lihat *Rilis* di bawah).

Langkah berikutnya:

1. Aktifkan plugin di **Website Settings → Plugins → Generic Plugins → EducativeGate**.
2. Buka **Settings**, sesuaikan ambang batas, lalu centang *Tambahkan tiga syarat EducativeGate ke Submission Checklist* jika ingin syarat itu muncul saat penulis submit.
Jika langkah `installPluginVersion.php` terlewat, tabel `educativegate_reports` akan dibuat otomatis saat plugin pertama kali dipakai.

## Cara kerja

```
Penulis menekan "Finish Submission"  →  tidak ada pemeriksaan
        ▼
Editor ditugaskan ke naskah (Participants → Assign)
        ▼
Editor yang ditugaskan login, lalu menekan "Mulai EducativeGate"
        ▼
EducativeGate: bahasa · penulis asing · sitasi (+ pemeriksaan opsional)
        ▼
Laporan disimpan → tab "EducativeGate · <status>" di halaman workflow
        ▼
Editor memilih: Periksa Ulang · Kirim Email Revisi · Minta Revisi lewat Diskusi · Tolak · Abaikan & Lanjutkan
        ▼
Penulis mengirim revisi → editor yang ditugaskan menjalankan ulang EducativeGate
```

### Siapa yang bisa menjalankan pemeriksaan

- Hanya pengguna yang **login** dan **ditugaskan pada naskah itu sebagai editor** (grup *Journal Manager* atau *Section Editor* di Participants), di tahap mana pun.
- Siapa yang menugaskan tidak berpengaruh. Bila editor A menugaskan editor B, B bisa menjalankan pemeriksaan. A hanya bisa bila ia juga tercantum sebagai peserta naskah itu.
- Editor lain, Journal Manager yang tidak ditugaskan, asisten, dan penulis bisa melihat hasil (sesuai hak aksesnya), tetapi tombol **Mulai/Periksa Ulang** tidak aktif dan muncul pesan untuk menugaskan diri lebih dulu.
- Tidak ada pemicu otomatis: tidak saat submit, tidak saat file revisi diunggah, tidak saat editor ditugaskan, dan tidak ada email otomatis ke penulis.

### 1. Bahasa Inggris (`classes/checks/LanguageCheck.php`)

- Setiap kalimat dari judul, abstrak, kata kunci, dan isi naskah (kecuali bagian *References*) diklasifikasikan sebagai Inggris atau Indonesia dengan model kata fungsi dan imbuhan lokal.
- Ambang bawaan: ≥ 90% berarti Lolos, 70–89% berarti Perlu Revisi, < 70% berarti Tidak Memenuhi Syarat.
- Jika isi file naskah tidak terbaca, bahasa **tidak pernah Lolos** hanya dari metadata: statusnya *Perlu dicek manual*, karena judul dan abstrak metadata sering berbahasa Inggris walaupun naskahnya berbahasa Indonesia.
- Jika ada abstrak berbahasa Indonesia ("Abstrak") yang tertinggal di file, letak paragrafnya ditandai. Abstrak metadata yang berbahasa Indonesia selalu memberi status minimal Perlu Revisi.

### 2. Penulis luar negeri (`classes/checks/AuthorCountryCheck.php`)

- Data utamanya adalah kolom **Negara** setiap kontributor di OJS.
- Pemeriksaan silang dilakukan pada teks afiliasi (nama kampus atau kota di Indonesia) dan domain email (misalnya `.ac.id` dibandingkan dengan `.edu.my`).
- Tanda bahaya: negara diisi "Malaysia" tetapi afiliasinya kampus Indonesia, atau semua email berakhiran `.id`.
- ORCID divalidasi dengan checksum. Di pengaturan **Wajib ORCID** bisa dipilih: *Tidak wajib*, *Wajib untuk penulis asing*, atau *Wajib untuk semua penulis*. ORCID kosong atau tidak valid menjadi poin revisi di *Author names and affiliations*; penulis asing tanpa ORCID tetap dihitung sebagai penulis luar negeri.
- Hasilnya menyebut nama dan negara penulis asing. Jika penulis yang dinyatakan asing belum dihitung, alasannya ditulis per penulis.
- Blok penulis di file naskah (baris antara judul dan *Abstract*/*Keywords*, maksimal 60 baris) juga dibaca:
  - nama dengan afiliasi bernomor (`Nama1, Nama2` + `1Fakultas..., Negara`, termasuk angka superskrip `¹²³`), atau satu afiliasi di bawah setiap nama, atau nama dan afiliasi dalam tabel;
  - baris yang dipisah dengan **Shift+Enter** di satu paragraf, blok penulis di dalam **text box**, dan afiliasi yang ditulis sebagai **footnote** pada nama penulis;
  - gelar di depan atau di belakang nama (*Dr.*, *Prof.*, *M.Pd.*, *Ph.D.*) diabaikan;
  - negara diambil dari nama negara di afiliasi (termasuk sebutan umum seperti *USA*, *UK*, *Vietnam*, *South Korea*). Bila afiliasi tidak menyebut negara, dipakai domain email (`.edu.my`, `.ac.th`, `.edu.vn`), lalu nama kota atau kata khas (*Kuala Lumpur*, *Universiti*, *Bangkok*, *Hanoi*, dan sebagainya);
  - untuk naskah PDF, baris-baris hasil `pdftotext` dibaca dengan cara yang sama.
- Penulis asing yang tertulis di naskah tetapi belum ada di data kontributor disebut namanya di laporan, email, dan pesan diskusi.
- Format file dikenali dari nama file, ekstensi file yang tersimpan, dan tipe MIME, jadi file yang diberi nama tanpa `.docx` tetap terbaca.
- Hasil: Lolos jika ada penulis asing dengan data konsisten di metadata; Perlu Revisi jika datanya meragukan, atau jika co-author asing hanya tertulis di file naskah (metadata perlu dilengkapi); Tidak Memenuhi Syarat jika semua penulis, di metadata maupun di naskah, berasal dari Indonesia.

### 3. Aplikasi manajemen referensi (`classes/checks/ReferenceManagerCheck.php`, `classes/docx/DocxParser.php`)

File `.docx` dibuka (ZipArchive), lalu `word/document.xml` dibaca untuk mencari jejak aplikasi sitasi. File Word 97–2003 (`.doc`) dibaca langsung oleh `classes/docx/DocParser.php` (PHP murni, tanpa antiword atau LibreOffice di server); field code sitasinya dikenali dengan cara yang sama:

| Aplikasi | Jejak yang dikenali |
|---|---|
| Mendeley Desktop | field `ADDIN CSL_CITATION`, `ADDIN Mendeley Bibliography` |
| Mendeley Cite (baru) | content control bertag `MENDELEY_CITATION_v3_…`, `MENDELEY_BIBLIOGRAPHY` |
| Zotero | field `ADDIN ZOTERO_ITEM`, `ADDIN ZOTERO_BIBL` |
| EndNote | field `ADDIN EN.CITE` (`EN.CITE.DATA` tidak dihitung dua kali), `ADDIN EN.REFLIST` |
| Word References | field `CITATION`, `BIBLIOGRAPHY` |

- Sitasi yang diketik manual dideteksi di teks di luar field, misalnya `(Smith, 2020)`, `Smith et al. (2020)`, atau `[3]`.
- Skor dihitung sebagai sitasi field code ÷ (field code + manual). ≥ 80% berarti Lolos; 1–79% berarti Perlu Revisi; 0% berarti Tidak Memenuhi Syarat.
- Naskah PDF tidak menyimpan field code, sehingga ditandai *Perlu dicek manual* (dihitung Perlu Revisi bila `.docx` diwajibkan). Mendeley Cite (versi baru) hanya ada di `.docx`.
- Sebagai informasi juga ditampilkan jumlah referensi dan persentase referensi 10 tahun terakhir.

### Pemeriksaan opsional (`classes/checks/OptionalChecks.php`)

Semua pemeriksaan ini dapat dinyalakan atau dimatikan di pengaturan.

| Pemeriksaan | Bawaan |
|---|---|
| Kesesuaian template IMRaD | Aktif, informasi |
| Panjang naskah (3.000–8.000 kata, tanpa referensi) | Aktif, informasi |
| Panjang abstrak (150–250 kata) | Aktif, informasi |
| Fokus dan cakupan (kata kunci topik pendidikan) | Aktif, informasi |
| Identitas tersembunyi (nama penulis di teks atau properti file) | Aktif, **Perlu Revisi** |
| Kiriman ganda (penulis yang sama punya naskah lain yang sedang diproses) | Aktif, informasi |

### Pedoman penulis (`classes/checks/GuidelineChecks.php`)

Pemeriksaan ini mengikuti [Author Guidelines](https://publikasi.abidan.org/index.php/educative/authorGuidelines) Educative. Poin yang belum sesuai memberi label **Perlu Revisi**; lewat pengaturan, label ini bisa dijadikan informasi saja.

| Aturan pedoman | Yang diperiksa |
|---|---|
| Nama penulis tanpa gelar, minimal 2 kata, nama keluarga tidak disingkat; afiliasi, provinsi (penulis di Indonesia), dan negara terisi. Kolom *Provinsi* di formulir kontributor berasal dari tema (Navy Scholar, Manuscript-Daffa, Individualize Scholar, Lite Scholar, Manuscript Scholar); bila tema jurnal belum punya kolom itu, provinsi tidak diperiksa | metadata kontributor |
| Sitasi penulis-tahun (APA) cocok dengan daftar pustaka: sumber yang dikutip tetapi tidak ada di daftar pustaka, yang tahunnya berbeda (termasuk *n.d.*/*t.t.*), dan entri yang tidak pernah dikutip. Sitasi dengan *et al.*, *dkk.*, *&*, *and*, *dan*, penulis kedua, dan nama bergabung (*DeCuyper* = *De Cuyper*) dikenali | isi naskah dan daftar pustaka |
| DOI di daftar pustaka diperiksa ke Crossref: DOI yang tidak dikenal (salah ketik atau dibuat-buat) dan DOI yang mengarah ke karya lain (judulnya tidak ada di entri). Paling banyak 60 DOI, 3 sekaligus, maksimal 20 detik; DOI yang belum dijawab dicoba lagi dan jumlahnya ditampilkan. Dilewati bila server tidak bisa mengakses api.crossref.org | daftar pustaka dan Crossref |
| Kebaruan referensi: minimal 80% referensi terbit dalam 10 tahun terakhir, dihitung dari tahun naskah dikirim (keduanya bisa diatur) | daftar pustaka |
| Semua penulis yang tertulis di blok penulis naskah sudah dimasukkan ke *Contributors* (misalnya naskah 4 penulis, metadata 1 → Perlu Revisi, nama yang belum ada disebutkan) | blok penulis di naskah dibandingkan dengan metadata kontributor |
| Judul maksimal 18 kata (bisa diatur) | metadata judul |
| Abstrak 150–250 kata (bisa diatur), tanpa sitasi | metadata abstrak |
| Kata kunci dipisah titik koma (;) | baris "Keywords:" di naskah |
| Bagian: Introduction, Materials and Methods, Results and Discussion, Conclusions, References (Acknowledgment disarankan); petunjuk dan halaman checklist bawaan templat sudah dihapus | judul bagian dan isi naskah |
| Tujuh deklarasi wajib: Author Contributions, Funding, Conflict of Interest, Ethical Approval, Informed Consent, Data Availability, Declaration of Generative AI Use. Yang dilaporkan: pernyataan yang belum ada, kosong, masih berisi kurung siku atau beberapa pilihan templat, dan persetujuan etik tanpa nomor. *Not applicable*, *None*, dan *Not used* dianggap lengkap (`classes/checks/DeclarationChecks.php`) | isi naskah |
| Minimal 25 referensi, DOI dicantumkan, gaya APA 7th | daftar referensi |
| Introduction memuat gap/novelty dan tujuan; Methods memuat subjek, pengumpulan data, instrumen, analisis; Conclusions maksimal 200 kata | isi bagian (hanya informasi) |

## Tampilan

**Editor**

- Tab **EducativeGate · <status>** di halaman workflow naskah. Isinya: status dan skor setiap pemeriksaan, bukti temuan (kalimat yang bukan bahasa Inggris, data penulis yang meragukan, contoh sitasi manual), riwayat pemeriksaan, serta tombol **Periksa Ulang** (hanya untuk editor yang ditugaskan), **Kirim Email Revisi**, dan **Abaikan & Lanjutkan**.
- Panel EducativeGate di tahap **Submission** menawarkan tindakan sesuai hasil: *Lolos* → **Lanjutkan ke Review**; *Perlu Revisi* → **Email ke penulis** atau **Minta revisi lewat diskusi**; *Tidak Memenuhi Syarat* → **Tolak naskah dengan pesan EducativeGate** atau **Minta revisi lewat diskusi**.
- **Abaikan per pemeriksaan**: pemeriksaan yang berstatus merah (*Tidak Memenuhi Syarat*) atau oranye (*Perlu Revisi*, *Perlu dicek manual*), misalnya belum ada penulis dari luar negeri atau panjang abstrak, punya tombol **Abaikan** di panel tahap Submission (termasuk setiap butir di *Pemeriksaan tambahan*) dan di tab laporan. Pemeriksaan yang diabaikan tetap tampil dengan hasilnya, berlabel *Diabaikan* beserta nama editor dan waktunya, tetapi tidak lagi memengaruhi label akhir dan tidak masuk pesan revisi. Status ini ikut terbawa saat EducativeGate dijalankan ulang. Tombol **Batalkan** mengembalikannya. Hanya editor yang ditugaskan yang bisa mengabaikan, dan setiap tindakan tercatat di Activity Log.
- Bila naskah dikirim bukan dalam format Word (misalnya PDF), tombol revisi yang sama berubah menjadi **Minta revisi: unggah file .docx**. Subjek diskusi meminta file .docx, dan poin pertama pesan revisi (diskusi maupun email) meminta penulis mengunggah naskah dalam format Word dengan sitasi Mendeley/Zotero/EndNote tetap aktif, menggantikan baris "tidak bisa diperiksa" pada pemeriksaan bahasa dan sitasi.
- **Minta revisi lewat diskusi** membuka *Add discussion* bawaan OJS (Pre-Review Discussions) dengan subjek dan alasan EducativeGate sudah tertulis, dan penulis sudah dicentang sebagai peserta. Editor tidak perlu menulis ulang koreksinya; pesan tetap bisa diedit sebelum dikirim. Setelah diskusi dikirim, hasil EducativeGate tampil di dasbor penulis dan tercatat di Activity Log. Penulis membalas dengan melampirkan file perbaikan.
- **File revisi dari diskusi**: file naskah (`.docx`, `.pdf`, dll.) yang dilampirkan di Pre-Review Discussions tampil di panel EducativeGate dengan tombol **Pindahkan ke Submission Files**. Salinannya masuk ke *Submission Files* sebagai *Article Text* (lampiran di diskusi tetap ada) dan tercatat di Activity Log. EducativeGate tidak berjalan sendiri: editor menekan **Jalankan Ulang EducativeGate** bila sudah siap, dan EducativeGate membaca file terbaru itu.
- **File baru sejak pemeriksaan terakhir**: bila penulis mengunggah file naskah setelah laporan terakhir (di Submission Files, Revisions, atau lampiran diskusi), panel dan tab laporan menampilkan nama file, tempat, dan waktunya, dengan ajakan menjalankan ulang EducativeGate.
- **Pemeriksaan tambahan** tampil sebagai daftar: setiap pemeriksaan dengan nama dan statusnya, lalu setiap temuan di baris sendiri.
- Nama pemeriksaan tidak memuat angka tetap; batas yang dipakai (misalnya 150–300 kata, minimal 20 referensi) diambil dari pengaturan dan tampil di hasilnya.
- **Badge di daftar Submissions**: di dasbor OJS, setiap naskah yang sudah diperiksa mendapat badge *EducativeGate · <status>* di samping judulnya. Journal Manager melihat badge semua naskah; editor lain hanya naskah yang ia tangani.
- Halaman **Rekap EducativeGate** (`/index.php/<jurnal>/educativegate`, juga tersedia dari tombol di daftar plugin). Isinya: daftar naskah dengan badge hijau/kuning/merah dan nama editornya, filter per status, editor, dan rentang tanggal pemeriksaan, jumlah per bulan, dan alasan terbanyak.
  - **Ekspor CSV** mengunduh daftar sesuai filter (ID, judul, penulis, status, skor, tanggal, keputusan editor, editor, alasan utama, tautan), siap dibuka di Excel atau Google Sheets.
  - **Periksa ulang naskah yang saya tangani** menjalankan ulang EducativeGate satu per satu pada naskah di daftar tempat pengguna ditugaskan sebagai editor, dengan progres di halaman. Naskah editor lain tidak ikut, sesuai aturan siapa yang boleh menjalankan pemeriksaan.
- Setiap pemeriksaan, pengiriman email, dan keputusan "abaikan" dicatat di **Activity Log** OJS.

**Penulis**

- Tiga syarat EducativeGate bisa ditambahkan ke *Submission Checklist* lengkap dengan tautan panduan Zotero dan Mendeley Cite.
- Email dan pesan diskusi memuat alasan yang spesifik dan langkah perbaikan, **dalam bahasa penulis**: bahasa Indonesia bila penulis korespondensi berasal dari Indonesia, bahasa Inggris untuk lainnya. Pilihan *Bahasa pesan untuk penulis* di pengaturan bisa memaksa salah satu bahasa.
- **Batas waktu revisi** (bawaan 14 hari, 0 = tanpa batas): tanggal terakhir ditulis di email *Perlu Revisi* dan di pesan diskusi, lalu tampil di panel editor, panel penulis, dan rekap (filter *Revisi terlambat*). Hitungannya mulai saat permintaan dikirim. Mengirim ulang sebelum penulis mengunggah file tidak memperpanjang batas. Plugin tidak menolak naskah atau mengirim pengingat sendiri.
- Template email bisa diedit di pengaturan, dengan variabel `{$authorName}`, `{$submissionTitle}`, `{$submissionId}`, `{$journalName}`, `{$journalUrl}`, `{$reasons}`, `{$revisionDeadline}`, dan `{$editorialContactSignature}`. Kolom yang dikosongkan memakai teks bawaan dalam bahasa penulis; teks yang ditulis sendiri dikirim apa adanya.

## Pengaturan

| Pengaturan | Nilai bawaan |
|---|---|
| Ambang bahasa Inggris (Lolos / Perlu Revisi) | 90% / 70% |
| Negara asal jurnal | Indonesia |
| Jumlah minimal penulis luar negeri | 1 |
| Periksa domain email penulis | Ya |
| Batas waktu revisi | 14 hari |
| Periksa provinsi kontributor dari Indonesia | Ya |
| Wajib ORCID | Tidak wajib (pilihan: penulis asing, semua penulis) |
| Bandingkan penulis di naskah dengan Contributors | Ya |
| Deklarasi wajib | Ya |
| Jumlah kata maksimal pada judul | 18 |
| Panjang abstrak / naskah | 150–250 / 3.000–8.000 kata |
| Sitasi vs daftar pustaka | Ya |
| Kebaruan referensi | Ya: minimal 80% terbit dalam 10 tahun terakhir |
| Identitas tersembunyi: izinkan nama penulis di atas abstrak | Ya |
| DOI diperiksa di Crossref | Ya (butuh akses ke api.crossref.org) |
| Ambang sitasi berupa field code (Lolos) | 80% |
| Aplikasi referensi yang diterima | Mendeley, Zotero, EndNote, Word References |
| Wajibkan naskah .docx | Ya |
| Mode keputusan | Rekomendasi saja |
| Bahasa pesan untuk penulis | Otomatis (Indonesia untuk penulis dari Indonesia, Inggris untuk lainnya) |

Opsi pemicu otomatis dari versi sebelumnya (periksa saat submit, periksa ulang saat revisi diunggah, jalankan saat editor ditugaskan, email otomatis, cek mandiri penulis, peringatan dini di wizard) sudah dihapus.

## Rekap Akreditasi

Halaman `/educativegate/accreditation` (tautan di atas halaman Rekap, hanya Journal Manager) menghitung **jumlah provinsi dan negara** penulis, editor, dan reviewer untuk aplikasi pengajuan akreditasi, dengan ekspor CSV.

- **Penulis**: artikel yang terbit pada periode yang dipilih. **Editor**: pengguna dengan peran yang dicentang. **Reviewer**: yang menyelesaikan review pada periode itu, atau semua reviewer terdaftar. Satu orang dihitung satu kali.
- Provinsi diambil dari formulir kontributor, atau dari institusi yang sudah disetujui editor di halaman ini. Usulan dari nama institusi (`classes/ProvinceGuess.php`) **tidak dihitung** sebelum disetujui.
- Pilihan *Luar Indonesia* dan *Tidak dihitung* tersedia per institusi. Persetujuan disimpan di tabel `educativegate_provinces`; data penulis dan pengguna OJS tidak diubah.

## Struktur kode

```
index.php, EducativeGatePlugin.inc.php   hook OJS 3.3, hak menjalankan (canRunCheck), tab workflow, pengaturan
EducativeGateSettingsForm.inc.php        formulir pengaturan Journal Manager
EducativeGateHandler.inc.php             /educativegate: rekap dan aksi tombol (POST + CSRF)
classes/*.inc.php                  bagian yang memakai OJS: data naskah, tabel, email, migrasi
classes/EducativeGateEngine.php          menjalankan semua pemeriksaan → laporan (tanpa OJS)
classes/EducativeGateSettings.php        nama, tipe, dan nilai bawaan pengaturan
classes/checks/                    LanguageCheck, AuthorCountryCheck, ReferenceManagerCheck, GuidelineChecks, DeclarationChecks, OptionalChecks
classes/docx/DocxParser.php        pembaca .docx (field code, content control, baris, text box, footnote, properti file)
classes/docx/DocParser.php         pembaca .doc Word 97–2003 (OLE, piece table, field code, properti file)
classes/docx/OdtParser.php         pembaca .odt (reference mark Zotero/Mendeley, field mark, catatan kaki, meta.xml)
classes/docx/RtfParser.php         pembaca .rtf (field, catatan kaki, \u Unicode, \info)
classes/pdf/PdfParser.php          pembaca PDF dalam PHP (object stream, Flate/ASCII85, ToUnicode, font CID)
classes/checks/CitationParser.php  sitasi penulis-tahun dan daftar pustaka
classes/checks/CrossrefClient.php  pencarian DOI di Crossref (paralel, batas waktu)
js/submissionsList.js              badge EducativeGate di daftar Submissions
templates/                         tab laporan, halaman rekap, formulir pengaturan
locale/en_US, locale/id_ID         teks antarmuka dua bahasa
tests/                             uji otomatis dan contoh naskah (tests/fixtures)
tools/build-package.sh             membuat paket educativeGate-<versi>.tar.gz
.github/workflows/                 uji di setiap push, paket otomatis di setiap rilis
```

## Pengujian

```bash
php tests/run.php
```

Uji ini membaca contoh naskah di `tests/fixtures/` (blok penulis dengan Shift+Enter, text box, footnote, banyak baris kosong, gelar, afiliasi tanpa negara, tabel, file `.doc` Word 97–2003, dan PDF buatan LibreOffice, reportlab, dan wkhtmltopdf yang dibaca pembaca PDF bawaan) dan memastikan penulis asing di file terbaca beserta negaranya. Uji juga memastikan naskah `.doc` berbahasa Indonesia tidak lolos pemeriksaan bahasa, dan metadata saja tidak cukup untuk Lolos. Uji lain mencakup file `.odt` dan `.rtf` (sitasi Zotero, Mendeley, EndNote, catatan kaki), DOI Crossref (dengan jawaban tiruan, karena uji tidak memakai internet), sitasi vs daftar pustaka (tidak ada di daftar, tahun berbeda, tidak dikutip), kebaruan referensi, blok penulis pada *Identitas tersembunyi*, perbandingan penulis dan negaranya antara naskah dan Contributors, nama negara umum (*Vietnam*, *USA*, *UK*, *Turkey*), pilihan ORCID, serta abaikan/batalkan per pemeriksaan. Butuh PHP dengan ekstensi `zip`, `xmlreader`, dan `mbstring`.

GitHub Actions menjalankan uji ini di PHP 7.3, 7.4, 8.1, dan 8.2 pada setiap push.

## Rilis

1. Naikkan `<release>` di `version.xml` (misalnya `1.16.0.0`), commit, dan push.
2. Di GitHub, buka **Releases → Draft a new release**, buat tag `v1.16.0`, lalu **Publish release**.
3. Workflow *Release package* menjalankan uji, membuat `educativeGate-1.16.0.tar.gz` dengan `tools/build-package.sh`, dan melampirkannya ke rilis itu. Semua file di paket diberi tanggal saat paket dibuat, sehingga OJS mengompilasi ulang template setelah plugin diperbarui.

Paket juga bisa dibuat di komputer sendiri: `sh tools/build-package.sh` (hasilnya di folder `dist/`).

## Batasan versi ini

- Badge di daftar *Submissions* dipasang oleh skrip yang membaca nomor naskah di halaman (komponen Vue OJS 3.3 tidak punya hook). Bila tampilan daftar OJS berubah, badge bisa tidak muncul; status tetap terlihat di tab workflow dan halaman Rekap.
- PDF hasil pindaian (gambar), PDF terenkripsi, dan file `.doc` yang diberi kata sandi tidak bisa dibaca. PDF tidak menyimpan field code sitasi, jadi pemeriksaan sitasi tetap meminta `.docx`.
- *Identitas tersembunyi* secara bawaan tidak menandai nama di blok penulis (di atas abstrak), sehingga bisa aktif bersama *Penulis di naskah vs Contributors*. Untuk telaah buta penuh, matikan pilihan *izinkan nama penulis di atas abstrak*.
- *Sitasi vs daftar pustaka* hanya membaca gaya penulis-tahun (APA). Naskah bergaya nomor ([1], [2]) dilewati. Singkatan institusi yang berbeda antara sitasi dan daftar pustaka (misalnya *Kemendikbud* dan *Kementerian Pendidikan…*) bisa terbaca tidak cocok; editor bisa mengabaikan poin itu.
- Afiliasi yang tidak menyebut negara, tidak punya email berdomain negara, dan tidak memuat kota yang dikenali tidak bisa ditentukan negaranya.
- *Deklarasi* hanya memeriksa apakah pernyataan ada dan lengkap. Benar tidaknya isi pernyataan tetap dinilai editor dan reviewer.
- Porsi sumber primer (>80%), dan urutan abjad kata kunci belum diperiksa otomatis.
- Mode **Otomatis** (menolak naskah langsung) dan pemeriksaan kemiripan (iThenticate/Turnitin) belum dibuat.

## Uji coba sebelum dipakai

Sebelum dipakai pada naskah baru, jalankan EducativeGate pada 30–50 naskah lama yang keputusannya sudah diketahui. Caranya: buka setiap naskah dan tekan **Periksa Ulang**. Bandingkan hasilnya di halaman Rekap, lalu setel ambang batas di pengaturan.

## Lisensi

GNU GPL v3, sama dengan OJS.
