---
title: "10. Mengunduh Data (Excel & CSV)"
description: "Menyimpan data modul ke file Excel atau CSV, untuk periode di layar atau rentang khusus."
---

# 10. Mengunduh Data (Excel & CSV)

Menyimpan data modul ke file Excel atau CSV, untuk periode di layar atau rentang khusus. <span class="manual-badge is-public">Akses: Semua Pengguna</span>

Setiap modul monitoring memiliki tombol **Unduh** di baris filter (kanan atas). Data yang diunduh sama persis dengan data di halaman. Siapa pun yang dapat melihat suatu modul dapat mengunduh datanya; izin input tidak diperlukan.

## Mengunduh data periode yang tampil

1. Atur filter seperti biasa (tanggal / bulan, shift, jenis engine).
2. Tekan **Unduh**. Menu menampilkan periode yang sedang tampil, mis. **Periode di layar: November 2026**.
3. Pilih **Excel (.xlsx)** atau **CSV**. File langsung tersimpan di folder unduhan perangkat Anda.

<figure class="manual-figure">

![Menu Unduh: Excel atau CSV untuk periode di layar, atau rentang khusus.](/images/manual/unduh-menu.png)

<figcaption>Menu Unduh: Excel atau CSV untuk periode di layar, atau rentang khusus.</figcaption>
</figure>

## Mengunduh rentang khusus

1. Tekan **Unduh**, lalu pilih **Rentang khusus…**.
2. Pilih format file, lalu isi **mulai** dan **akhir** (keduanya ikut terunduh).
3. Untuk CSV pada modul yang memiliki beberapa bagian, pilih **Bagian data** yang diinginkan.
4. Tekan **Unduh**. Tombol tidak aktif selama rentang belum valid; pesan di bawah kolom menjelaskan sebabnya.

<figure class="manual-figure">

![Dialog rentang khusus dengan pilihan format dan batas rentang.](/images/manual/unduh-rentang.png)

<figcaption>Dialog rentang khusus dengan pilihan format dan batas rentang.</figcaption>
</figure>

## Isi file dan batas rentang per modul

| Modul | Periode di layar | Rentang maksimal | Isi Excel (sheet) |
| --- | --- | --- | --- |
| Monitoring Arus | Tanggal + shift | 31 hari (semua shift) | Beban Penyulang, Arus per Fasa |
| kWh Produksi | Bulan | 12 bulan | Engine, Penyulang, PS Total |
| Operasi Engine | Tanggal | 31 hari | CAT #4 & ABC #6: Control Panel, Engine Area |
| Monitoring Gangguan | Bulan | 12 bulan | Gangguan |
| Monitoring Stok BBM | Bulan | 12 bulan | Stok BBM |

## Excel atau CSV?

|  | Excel (.xlsx) | CSV (.csv) |
| --- | --- | --- |
| Cocok untuk | Dibaca, dicetak, diolah (jumlah, grafik) | Diimpor ke aplikasi lain |
| Isi | Judul, periode, waktu unduh; semua bagian dalam satu file | Header kolom + data; satu bagian per file |
| Angka & tanggal | Tersimpan sebagai angka/tanggal asli, bisa langsung dijumlah | Pemisah kolom titik koma (;), desimal koma |

::: info Catatan
Sel kosong berarti data belum diisi, bukan bernilai nol. Batas rentang (31 hari / 12 bulan) menjaga agar unduhan selalu selesai dalam beberapa detik; untuk periode lebih panjang, unduh beberapa kali.
:::
