# Monitoring harian Shopee dari server

Kolektor: `tools/collect-shopee-daily-monitoring.php`.
Scheduler: `tools/install-shopee-daily-monitoring-task.ps1`.
Task Windows: **Paperbell Shopee Daily Monitoring**, setiap **07:00 WIB**.
Menggunakan sesi interaktif Windows dan Google Drive for Desktop yang sudah
ada. Komputer harus menyala dan user tersebut harus login dengan Drive
terpasang. `StartWhenAvailable` menjalankan job yang terlewat saat tersedia;
jadi keterlambatan host/Drive tetap mungkin. Tidak ada port/tunnel/Tailscale,
browser automation, maupun akses remote desktop baru.

## Sumber dan definisi

- `seller_centre_daily_import`: membaca `shopee_shop_stats_daily` dan status
  dari tabel bulanan yang sudah ada. Visitors merupakan pengunjung unik
  harian sesuai sumber. Tidak ada proses impor otomatis untuk tabel ini;
  `source_updated_at_wib` menunjukkan waktu impor, bukan freshness live.
  Order/omzet mengikuti `order_basis` pada baris masing-masing. Konversi
  sumber adalah pecahan, bukan persen, dengan denominator klik produk.
- `seller_centre_clicks_import`: memakai `shopee_product_clicks_daily` untuk
  tanggal yang belum tercakup sumber pertama. Hanya klik produk tersedia.
- `shopee_openapi_orders_created_cohort`: GET `order/get_order_list`, semua
  status, berdasarkan hari **dibuat** dalam WIB, diikuti GET detail (batch
  maksimal 50). `orders` mencakup seluruh checkout pada tanggal dibuat.
  `paid_orders` mensyaratkan `pay_time>0`, mengecualikan CANCELLED/CANCELED,
  berdasarkan kondisi saat diamati. COD yang belum dibayar tidak dianggap
  paid. `paid_merchandise_sales_idr` adalah jumlah harga diskon item x unit
  untuk cohort paid tersebut; sebelum voucher tingkat order/refund, tanpa
  ongkir, hanya IDR. `aov_paid_idr` memakai paid count yang sama. Ini **bukan**
  GMV berdasarkan tanggal pembayaran seperti laporan Seller Centre. Tiga
  hari cohort terakhir dibaca ulang untuk pembayaran/pembatalan terlambat.
- `shopee_openapi_item_extra_snapshot`: enumerasi listing NORMAL+UNLIST,
  deduplikasi ID, GET `product/get_item_extra_info` per maksimal 50 listing.
  Hanya `item_id`, `views`, dan `sale` disimpan privat per tanggal observasi.
  Export hanya agregat. Respons API tidak memberi timestamp/periode metrik;
  `views` tidak dianggap pengunjung unik maupun trafik harian. Karena
  definisi window belum tervalidasi, `delta_pageviews` sengaja kosong, dan
  volume `sale` tidak disebut penjualan harian atau paid GMV.

API reference resmi memerlukan akses dokumentasi yang tidak tersedia pada
browser riset sesi ini. Snapshot referensi yang dapat dibaca:
https://kgcang.com/library/doc/sources%2Fshopee%2Fprofile.shopee.api_reference%2Fproduct%2Fv2-product-get-item-extra-info
menyebut `views` sebagai page view dan `sale` sebagai sales volume tanpa
window eksplisit. Keterangan pihak ketiga mengenai window tidak cukup
untuk membenarkan delta harian. Nilai snapshot hanya menunjukkan waktu
observasi, bukan bukti waktu pembaruan metrik di Shopee.

Shop-level Brand Portal API menggunakan otorisasi principal/app **Brand
Portal Service**, terpisah dari shop token yang tersedia. Metadata koneksi
sekarang tidak berisi principal ID/token itu, sehingga belum dapat diuji
dengan otorisasi yang valid. Jangan menebak principal ID atau memakai shop
ID sebagai pengganti. Diperlukan persetujuan dan konfigurasi otorisasi
tambahan sebelum mengintegrasikan API tersebut. Referensi:
https://kgcang.com/library/doc/sources%2Fshopee%2Fprofile.shopee.api_reference%2Fbrandportal%2Fv2-principal-get-shop-sales-performance-detail

## Publikasi dan privasi

Google Sheets OAuth/service account belum dikonfigurasi di server. Tidak
ada kredensial baru yang dibuat. Fallback yang diotorisasi adalah satu
CSV restricted pada `Paperbell/Data/Shopee/paperbell-daily-monitoring.csv`,
diperbarui lewat mount Google Drive yang sudah ada. Identitas file/target
disimpan privat di `storage/shopee-daily-monitoring/publish.json`, bukan Git.
Tidak ada native Sheet atau nama tab pada mode CSV. Tidak ada publish-to-web.
File diverifikasi menggunakan metadata permission dan pembacaan connector;
tidak ada permission `anyone` atau `domain`.

Kolom: `data_date`, `observed_at_wib`, `source`, `order_basis`,
`unique_visitors`, `product_clicks`, `orders`, `sales_idr`, `paid_orders`,
`paid_merchandise_sales_idr`, `aov_paid_idr`, `conversion_rate`, `ad_spend_idr`,
`pageviews_snapshot`, `sale_units_snapshot`, `delta_pageviews`,
`items_expected`, `items_returned`, `missing_items`, `source_updated_at_wib`,
`freshness`, `status`, `note`.

Metrik tanpa sumber yang valid dibiarkan kosong, bukan nol. Iklan harian
belum tersedia. Konversi live tidak dihitung tanpa denominator trafik yang
valid. Jangan menyamakan cohort paid, source historis, dan snapshot listing
ketika mengorelasikannya dengan kalender promo.

Raw orders, buyer PII, token, signed URLs, dan kredensial tidak diekspor atau
disimpan oleh kolektor. Signed requests hanya ke host produksi resmi dan
empat endpoint GET allowlisted. OAuth refresh memakai mekanisme existing.
Tidak memanggil order sync yang bisa menambah label/antrean cetak. Tidak
mengubah tabel order, listing, stok, atau proses cetak.

## Ketahanan dan operasi

Tabel privat `shopee_daily_monitoring` mempunyai primary key tanggal+sumber;
`shopee_item_metric_snapshots` tanggal+item ID. Upsert membuat run ulang
idempotent. Snapshot gagal/parsial tidak menimpa observasi sukses sebelumnya.
Data lama tetap memakai timestamp observasinya. File CSV ditulis atomik,
header target diperiksa sebelum overwrite. Lock file dan scheduler
IgnoreNew mencegah job paralel. Error/status dicatat di
`storage/shopee-daily-monitoring/runs.jsonl`; tidak mencetak credential atau
raw respons marketplace. `storage/.htaccess` melindungi hasil lokal dari web.
`status=partial/error` dan exit code nonzero menandai kegagalan; tidak ada
angka dummy atau traffic delta hasil asumsi.

```powershell
# Uji GET marketplace + SELECT sumber existing, tanpa penyimpanan snapshot/CSV:
C:\xampp\php\php.exe tools\collect-shopee-daily-monitoring.php --dry-run
# Simpan snapshot dan perbarui tujuan Drive terverifikasi:
C:\xampp\php\php.exe tools\collect-shopee-daily-monitoring.php --publish
# Pasang/cek task, setelah publish.json dan file Drive diverifikasi:
powershell.exe -NoProfile -ExecutionPolicy Bypass -File tools\install-shopee-daily-monitoring-task.ps1
C:\xampp\php\php.exe tests\ShopeeDailyMonitoringTest.php
```

Dry-run tidak menulis snapshot bisnis atau target Drive. Lock dan direktori
lokal serta refresh OAuth yang diperlukan tetap dapat terjadi. Opsi
`--preview=<path>` secara eksplisit dapat menulis CSV agregat ke direktori
storage monitoring privat untuk verifikasi sebelum publikasi.
