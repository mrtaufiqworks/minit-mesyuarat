<?php
// =====================================================
//  SISTEM TRANSKRIP & MINIT MESYUARAT — TETAPAN (LOCALHOST / DEMO)
// =====================================================

// 1) API key Groq (PERCUMA): daftar di https://console.groq.com/keys
//    Kosong di sini (kunci lama telah dibuang). Untuk demo transkrip sebenar, tampal kunci BAHARU anda sendiri.
//    Contoh: define('GROQ_API_KEY', 'gsk_xxxxxxxxxxxxxxxxx');
define('GROQ_API_KEY', '');

// 2) Model (biasanya tak perlu ubah)
define('WHISPER_MODEL', 'whisper-large-v3');        // transkrip suara (terbaik untuk BM + English)
define('LLM_MODEL', 'llama-3.3-70b-versatile');     // jana draf minit

// 3) Kata laluan sistem.
//    Kosong = tiada login (OK untuk PC sendiri / XAMPP).
//    WAJIB isi jika upload ke hosting (Namecheap dsb).
define('APP_PASSWORD', '');

// 4) Folder data. Localhost/demo guna data_demo (mesyuarat DUMMY sahaja).
//    Folder data/ asal (rekod mesyuarat sebenar dari hosting) TIDAK digunakan.
define('DATA_DIR', __DIR__ . '/data_demo');
date_default_timezone_set('Asia/Kuala_Lumpur');
