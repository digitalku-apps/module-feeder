# Module Feeder

Sinkron data akademik ke **Neo Feeder PDDikti** (web service `ws/live2.php`).

> Diuji dengan respons Feeder tiruan (`Http::fake`), **belum** ke server Neo Feeder asli.

## Fitur

- **Pengaturan → Neo Feeder**: alamat, username, password (disimpan terenkripsi). Token `GetToken`
  disimpan terenkripsi di cache dan diperbarui otomatis bila ditolak. Kredensial tidak pernah ditulis ke log.
- **Sistem → Neo Feeder** (`feeder.sync.view` / `feeder.sync.run`): uji koneksi, pilih data, mode
  **uji kering** (tanpa menghubungi Feeder), riwayat sinkron, log per baris (berhasil / galat / dilewati).
- Sinkron bertahap lewat antrean: satu job per jenis data, berurutan sesuai dependensi.
  Data yang tidak berubah sejak sinkron terakhir dilewati; ID Feeder per record disimpan di `dk_feeder_map`.
- Galat koneksi menghentikan sinkron; galat per baris (data belum lengkap, ditolak Feeder) dicatat lalu lanjut.

## Mendaftarkan data (di aplikasi)

```php
use Digitalku\Modules\Feeder\Contracts\FeederEntity;

$this->app->tag([MahasiswaEntity::class], FeederEntity::TAG);
```

Lihat `src/Contracts/FeederEntity.php` dan `FeederContext` (`insert`, `update`, `get`, `ref`, `keep`).
