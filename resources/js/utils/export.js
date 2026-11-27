// Helper unduh data (lihat app/Http/Requests/ExportRequest.php — aturan di sini harus sama).

const TZ = 'Asia/Jayapura';

// URL unduh: /modul/export?format=xlsx&month=2026-11 (param kosong dibuang).
export const buildExportUrl = (url, params = {}) => {
  const query = new URLSearchParams();
  Object.entries(params).forEach(([key, value]) => {
    if (value !== null && value !== undefined && value !== '') query.set(key, value);
  });
  return `${url}/export?${query.toString()}`;
};

// Mulai unduhan tanpa meninggalkan halaman. Link ber-atribut `download` tidak memicu
// `beforeunload`, jadi penjaga "isian belum disimpan" (mis. Monitoring Arus) tidak muncul.
export const triggerDownload = (href) => {
  const link = document.createElement('a');
  link.href = href;
  link.download = '';
  document.body.appendChild(link);
  link.click();
  link.remove();
};

// Hari ini (YYYY-MM-DD) menurut jam server di WIT, bukan jam/zona browser,
// agar batas "tidak boleh melewati hari ini" sama dengan validasi server.
export const serverToday = (serverNowMs) => {
  const now = typeof serverNowMs === 'number' ? new Date(serverNowMs) : new Date();
  return new Intl.DateTimeFormat('en-CA', { timeZone: TZ, year: 'numeric', month: '2-digit', day: '2-digit' }).format(now);
};

// Jumlah hari/bulan dalam rentang inklusif. start/end: YYYY-MM-DD (day) atau YYYY-MM (month).
export const spanUnits = (granularity, start, end) => {
  if (granularity === 'month') {
    const [sy, sm] = start.split('-').map(Number);
    const [ey, em] = end.split('-').map(Number);
    return (ey - sy) * 12 + (em - sm) + 1;
  }
  const toUtc = (value) => {
    const [y, m, d] = value.split('-').map(Number);
    return Date.UTC(y, m - 1, d);
  };
  return Math.round((toUtc(end) - toUtc(start)) / 86400000) + 1;
};

// Pesan error rentang (null = valid). Teks sama dengan pesan server.
export const rangeError = ({ granularity, start, end, maxSpan, today }) => {
  const unit = granularity === 'month' ? 'bulan' : 'tanggal';
  if (!start) return { field: 'start', message: `Isi ${unit} mulai.` };
  if (!end) return { field: 'end', message: `Isi ${unit} akhir.` };
  // Format YYYY-MM(-DD) bisa dibandingkan sebagai string
  if (end < start) return { field: 'end', message: `${unit[0].toUpperCase()}${unit.slice(1)} akhir tidak boleh sebelum ${unit} mulai.` };

  const limit = granularity === 'month' ? today.slice(0, 7) : today;
  if (end > limit) {
    return {
      field: 'end',
      message: granularity === 'month' ? 'Bulan akhir tidak boleh melewati bulan ini.' : 'Tanggal akhir tidak boleh melewati hari ini.',
    };
  }

  if (spanUnits(granularity, start, end) > maxSpan) {
    return { field: 'end', message: `Rentang maksimal ${maxSpan} ${granularity === 'month' ? 'bulan' : 'hari'}.` };
  }
  return null;
};

// Label periode singkat, mis. "November 2026" atau "28 Nov 2026".
export const periodLabel = (granularity, value) => {
  if (!value) return '';
  const [y, m, d] = value.split('-').map(Number);
  const date = new Date(Date.UTC(y, m - 1, d || 1));
  return granularity === 'month'
    ? date.toLocaleDateString('id-ID', { month: 'long', year: 'numeric', timeZone: 'UTC' })
    : date.toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric', timeZone: 'UTC' });
};
