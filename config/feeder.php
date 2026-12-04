<?php

return [
    // Seconds to wait for one Feeder request.
    'timeout' => (int) env('DK_FEEDER_TIMEOUT', 60),

    // Reference tables copied by "Tarik data referensi": kind => act + field names of its rows.
    'references' => [
        'agama' => ['act' => 'GetAgama', 'id' => 'id_agama', 'name' => 'nama_agama'],
        'jenis_daftar' => ['act' => 'GetJenisPendaftaran', 'id' => 'id_jenis_daftar', 'name' => 'nama_jenis_daftar'],
        'jalur_masuk' => ['act' => 'GetJalurMasuk', 'id' => 'id_jalur_masuk', 'name' => 'nama_jalur_masuk'],
        'jenis_keluar' => ['act' => 'GetJenisKeluar', 'id' => 'id_jenis_keluar', 'name' => 'jenis_keluar'],
        'status_mahasiswa' => ['act' => 'GetStatusMahasiswa', 'id' => 'id_status_mahasiswa', 'name' => 'nama_status_mahasiswa'],
        'wilayah' => ['act' => 'GetWilayah', 'id' => 'id_wilayah', 'name' => 'nama_wilayah', 'parent' => 'id_induk_wilayah', 'level' => 'id_level_wilayah'],
    ],
];
