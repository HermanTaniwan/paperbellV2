<?php
declare(strict_types=1);
$config = require __DIR__.'/config.php';
session_set_cookie_params(['httponly'=>true,'samesite'=>'Strict','secure'=>!empty($_SERVER['HTTPS'])]);
session_start();
if (($config['auth']['enabled'] ?? true) && !isset($_SESSION['paperbell_user'])) {
    header('Location: ./');
    exit;
}
session_write_close();
header('Cache-Control: no-store');
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Mockup Studio · Paperbell</title>
  <link rel="stylesheet" href="assets/mockup-editor.css?v=2">
</head>
<body>
<header class="topbar">
  <a href="./" class="brand" title="Kembali ke Paperbell"><span>P</span> Paperbell <small>Mockup Studio</small></a>
  <div class="top-actions"><button id="open-project">Buka proyek</button><button id="save-project">Simpan proyek</button><button id="export" class="primary">Unduh PNG <span>2000 × 2000</span></button></div>
</header>
<main class="studio">
  <aside class="assets panel">
    <div class="panel-heading"><span class="eyebrow">MULAI DARI PRODUKMU</span><h1>Susun. Putar. Selesai.</h1><p>Artwork asli, penataan bebas.</p></div>
    <section>
      <h2>1 <span>Background</span></h2>
      <label class="upload" for="background-file">＋ Upload background <small>JPG, PNG, atau WebP</small></label>
      <input id="background-file" type="file" accept="image/png,image/jpeg,image/webp" hidden>
      <div class="swatches" aria-label="Warna background"><button data-color="#f6eee5" style="--swatch:#f6eee5" title="Oat"></button><button data-color="#f8e5df" style="--swatch:#f8e5df" title="Peach"></button><button data-color="#eaf0e5" style="--swatch:#eaf0e5" title="Sage"></button><button data-color="#eeeaf4" style="--swatch:#eeeaf4" title="Lavender"></button><button data-color="#eeeeed" style="--swatch:#eeeeed" title="Light grey"></button><input type="color" id="background-color" value="#edf0e5" aria-label="Pilih warna background"></div>
      <button id="cafe-background" class="wide">Pakai background Matcha Café</button>
      <details><summary>Siapkan background AI</summary><p>Buat background kosong di chat, lalu upload di atas. Kertas dan artwork ditambahkan terpisah di editor ini.</p><label>Tema<input id="background-theme" value="matcha café, light sage, kawaii pastel"></label><button id="copy-prompt" class="wide">Salin prompt background</button></details>
    </section>
    <section>
      <h2>2 <span>Kertas & ornamen</span></h2>
      <label class="upload" for="art-file">＋ Tambah dari PDF / gambar <small>Pilih halaman PDF; artwork tetap asli</small></label>
      <input id="art-file" type="file" accept="application/pdf,image/png,image/jpeg,image/webp" multiple hidden>
      <div class="button-row"><button id="add-blank">＋ Kertas A5</button><label class="compact-upload" for="prop-file">＋ Ornamen</label></div>
      <input id="prop-file" type="file" accept="image/png,image/jpeg,image/webp" multiple hidden>
      <p class="hint">PNG transparan cocok untuk ornamen. Seret file ke kanvas untuk menambah artwork.</p>
      <details><summary>Contoh Matcha Café dari PDF</summary><div class="sample-grid" id="samples"></div></details>
    </section>
    <section>
      <h2>3 <span>Susunan cepat</span></h2>
      <div class="layout-buttons"><button data-layout="row">Berjajar</button><button data-layout="natural">Agak miring</button><button data-layout="grid">Dua baris</button></div>
      <p class="hint">Hanya mengatur objek kertas. Ornamen tetap di tempatnya.</p>
    </section>
    <section class="layers-section"><h2>Urutan tumpukan</h2><p class="hint">Objek paling atas tampil di depan.</p><div id="layers"></div></section>
  </aside>
  <section class="workspace">
    <div class="workspace-tools"><div class="button-row"><button id="undo" title="Ctrl+Z" disabled>↶ Undo</button><button id="redo" title="Ctrl+Shift+Z" disabled>↷ Redo</button></div><label class="toggle"><input type="checkbox" id="guides" checked> Panduan crop 10%</label><button id="center-group">Tengahkan kertas</button></div>
    <div class="canvas-wrap" id="canvas-wrap"><canvas id="stage" width="2000" height="2000" tabindex="0" aria-label="Editor mockup. Geser objek dengan mouse atau tombol panah. Gunakan panel kanan untuk ukuran dan kemiringan."></canvas></div>
    <div class="canvas-footer"><span>Square · 2000 × 2000 px</span><span>Panduan tidak ikut diekspor</span></div>
    <div class="shortcuts">Geser untuk pindah · Handle bulat untuk putar · Sudut untuk ukuran · Delete untuk hapus</div>
  </section>
  <aside class="inspector panel">
    <section><span class="eyebrow">OBJEK TERPILIH</span><h2 id="selection-title">Pilih kertas</h2><div id="empty-selection"><p>Klik objek di kanvas atau daftar tumpukan untuk mengaturnya.</p><button id="load-demo" class="wide">Mulai dengan 4 contoh Matcha</button></div>
      <div id="object-controls" hidden>
        <label>Nama<input id="object-name" maxlength="100"></label>
        <div class="locked-size" id="paper-size">⌑ A5 · 14,8 × 21 cm <span>Proporsi terkunci</span></div>
        <div class="field-pair"><label>Posisi X (%)<input id="object-x" type="number" min="-100" max="200" step="0.5"></label><label>Posisi Y (%)<input id="object-y" type="number" min="-100" max="200" step="0.5"></label></div>
        <label>Lebar di kanvas (%)<input id="object-width" type="range" min="5" max="100" step="0.1"><input id="object-width-number" aria-label="Lebar di kanvas dalam persen" type="number" min="5" max="100" step="0.1"></label>
        <label>Kemiringan <span id="angle-value">0°</span><input id="object-angle" type="range" min="-180" max="180" step="0.5"><input id="object-angle-number" aria-label="Kemiringan dalam derajat" type="number" min="-180" max="180" step="0.5"></label>
        <label class="toggle"><input id="object-shadow" type="checkbox"> Bayangan natural</label>
        <label id="thickness-label">Ketebalan tepi kertas<input id="object-thickness" type="number" min="0" max="40" step="1"><small>0 tipis · 12 sedang · 24 tebal</small></label>
        <label id="hole-label">Lubang kertas<select id="object-holes"><option value="0">Tanpa lubang</option><option value="6">6 lubang</option><option value="20">20 lubang</option></select></label>
        <div class="button-row"><button id="backward">↓ Ke belakang</button><button id="forward">↑ Ke depan</button></div>
        <div class="button-row"><button id="duplicate">Duplikat</button><button id="remove" class="danger">Hapus</button></div>
      </div>
    </section>
    <section class="tips"><h3>Artwork tetap milikmu</h3><p>PDF dirender langsung, tanpa AI menggambar ulang. Ukuran kertas A5 terkunci; yang berubah hanya skala tampil, posisi, dan rotasinya.</p><p>Proyek tersimpan otomatis di browser ini. Unduh file proyek untuk backup atau pindah komputer.</p><span id="save-status" role="status">Siap</span></section>
  </aside>
</main>
<input id="project-file" type="file" accept=".json,application/json" hidden>
<dialog id="pdf-dialog"><form method="dialog"><div class="dialog-heading"><div><span class="eyebrow">IMPORT PDF</span><h2 id="pdf-title">Pilih halaman</h2></div><button aria-label="Tutup">×</button></div></form><p>Pilih halaman yang ingin dipakai. Artwork tidak digambar ulang.</p><div id="pdf-pages"></div></dialog>
<div id="toast" role="status" aria-live="polite" hidden></div>
<script type="module" src="assets/mockup-editor.mjs?v=2"></script>
</body>
</html>
