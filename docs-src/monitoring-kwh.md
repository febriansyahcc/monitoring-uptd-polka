---
title: "6. Monitoring kWh Produksi"
description: "Stand kWh harian engine, penyulang, dan PS total."
---

# 6. Monitoring kWh Produksi

Stand kWh harian engine, penyulang, dan PS total. <span class="manual-badge">Akses: Lihat Monitoring kWh</span>

## Filter & tampilan

- **Bulan**: pilih bulan yang ingin dilihat.
- **Ringkasan bulan**: total produksi engine, total PS, dan jumlah hari yang sudah tercatat.
- Tab **Engine**: stand akhir kWh produksi, kWh PS, dan flowmeter per engine, beserta grafik produksi harian dan grafik tren (kWh Akhir, EDMI MK10, Stand Akhir kWh PS, Flow In, Flow Out). Pilih engine dan parameter di atas grafik tren.
- Tab **Penyulang**: stand akhir kWh produksi per penyulang, beserta grafik tren PM 800 dan EDMI MK10. Pilih penyulang di atas grafik.
- Tab **PS Total**: satu catatan per hari berisi kWh PS, kWh Digital, dan **PS Total**, beserta grafik trennya. Ketiga nilai diisi manual oleh operator; PS Total **tidak** dihitung otomatis.
- Pada grafik tren, tekan nama garis di legenda untuk menyembunyikan atau menampilkannya.
- **Unduh**: simpan data bulan yang tampil, atau rentang hingga 12 bulan, ke Excel (tiga sheet: Engine, Penyulang, PS Total) atau CSV per bagian. Lihat bab **Mengunduh Data**.

<figure class="manual-figure">

![Monitoring kWh Produksi: ringkasan bulan dan grafik produksi harian per engine.](/images/manual/kwh.png)

<figcaption>Monitoring kWh Produksi: ringkasan bulan dan grafik produksi harian per engine.</figcaption>
</figure>

## Menambah data kWh <span class="manual-badge">Perlu izin: Input/Edit Monitoring kWh</span>

1. Pilih tab yang sesuai (Engine, Penyulang, atau PS Total).
2. Tekan tombol **Tambah Data ...** di kanan atas tabel.
3. Isi tanggal dan angka stand meter pada formulir, lalu tekan simpan. Untuk **PS Total**, cukup isi tanggal lalu kWh PS, kWh Digital, dan PS Total (minimal satu nilai).
4. Kolom **Nama Operator** boleh dikosongkan; aplikasi otomatis memakai nama akun Anda.
5. Data baru muncul di tabel. Kolom **Terakhir diubah** mencatat siapa dan kapan data diubah.

<span class="manual-badge">Perlu izin: Input/Edit Monitoring kWh</span>

<figure class="manual-figure">

![Formulir Tambah Data kWh Engine.](/images/manual/kwh-form.png)

<figcaption>Formulir Tambah Data kWh Engine.</figcaption>
</figure>

## Mengubah atau menghapus data <span class="manual-badge">Perlu izin: Input/Edit Monitoring kWh</span>

1. Pada kolom **Aksi**, tekan ikon pensil untuk mengubah atau ikon tempat sampah untuk menghapus.
2. Untuk hapus, konfirmasi pada dialog yang muncul. Data yang dihapus tidak dapat dikembalikan.

::: info Catatan
Produksi harian dihitung dari selisih stand hari ini dengan stand hari sebelumnya. Pastikan stand diisi berurutan setiap hari agar perhitungan benar.
:::
