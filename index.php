<?php
$config = require __DIR__ . '/config.php';
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>
<?= htmlspecialchars($config['app']['name']) ?>
</title>
  <link rel="stylesheet" href="assets/app.css?v=37">
  <link rel="stylesheet" href="assets/instagram-reels.css?v=1">
  <link rel="stylesheet" href="assets/print.css?v=8">
  <link rel="stylesheet" href="assets/order-enhancements.css?v=34">
  <link rel="stylesheet" href="assets/features.css?v=29">
  <link rel="stylesheet" href="assets/tablet.css?v=7">
  <link rel="stylesheet" href="assets/status.css?v=4">
  <link rel="stylesheet" href="assets/theme-pastel.css?v=13">
  <link rel="stylesheet" href="assets/stock-recommendations.css?v=7">
  <link rel="stylesheet" href="assets/pdf-drawer.css?v=3">
  <link rel="stylesheet" href="assets/motion.css?v=3">
  <link rel="stylesheet" href="assets/scanner.css?v=2">
  <link rel="stylesheet" href="assets/shopee-insights.css?v=11">
  <link rel="stylesheet" href="assets/product-traffic.css?v=2">
  <link rel="stylesheet" href="assets/server-health.css?v=1">
  <link rel="stylesheet" href="assets/shipping-fee-alerts.css?v=4">
  <link rel="stylesheet" href="assets/server-temperature-alert.css?v=1">
  <link rel="stylesheet" href="assets/shipping-progress.css?v=3">
  <link rel="stylesheet" href="assets/nav-groups.css?v=6">
  <link rel="stylesheet" href="assets/loyalty-badges.css?v=3">
  <link rel="stylesheet" href="assets/analytics-comparison.css?v=2">
  <link rel="stylesheet" href="assets/marketplace-promotions.css?v=5">
  <link rel="stylesheet" href="assets/stock-management.css?v=3">
  <link rel="stylesheet" href="assets/stock-management-fix.css?v=5">
  <link rel="stylesheet" href="assets/personal-manual.css?v=2">
</head>
<body>
<script>
window.PAPERBELL_CONFIG = <?= json_encode(['authEnabled' => (bool)($config['auth']['enabled'] ?? true)], JSON_UNESCAPED_SLASHES) ?>;
</script>
<div id="app" v-cloak>
  <section v-if="authEnabled && !authenticated" class="login-shell">
    <form class="login-card" @submit.prevent="login">
      <div class="brand-mark">P</div>
      <h1>Paperbell</h1>
<p>Masuk untuk mengelola order bersama.</p>
      <label>Username<input v-model="loginForm.username" autocomplete="username" required>
</label>
      <label>Password<input v-model="loginForm.password" type="password" autocomplete="current-password" required>
</label>
      <div v-if="error" class="alert error">{{ error }}</div>
      <button :disabled="busy">{{ busy ? 'Memeriksa…' : 'Masuk' }}</button>
    </form>
  </section>

  <div v-else-if="authenticated" class="app-shell">
    <aside :class="{open:menuOpen}">
      <button class="sidebar-close" type="button" aria-label="Tutup menu" @click="closeMenu">&times;</button>
      <div class="brand">
<div class="brand-mark small">P</div>
<div>
<strong>Paperbell</strong>
<span>Shared workspace</span>
</div>
      </div>
      <nav>
        <a href="mockup.php" class="nav-primary" style="display:flex;align-items:center;gap:10px;padding:12px;color:inherit;text-decoration:none"><span class="nav-icon" aria-hidden="true">◇</span><span class="nav-text">Mockup Studio</span></a>
        <button v-for="item in primaryNav" :key="item.id" class="nav-primary" :class="{active:view===item.id}" @click="go(item.id)">
          <span class="nav-icon" aria-hidden="true">{{ item.icon }}</span><span class="nav-text">{{ item.label }}</span>
        </button>
        <section v-for="group in navGroups" :key="group.id" class="nav-group" :class="{open:navOpen[group.id],'has-active':group.items.some(item=>item.id===view)}">
          <button type="button" class="nav-group-toggle" :aria-expanded="String(navOpen[group.id])" @click="toggleNavGroup(group.id)">
            <span class="nav-icon" aria-hidden="true">{{ group.icon }}</span><span class="nav-text">{{ group.label }}</span><span class="nav-chevron" aria-hidden="true">›</span>
          </button>
          <div v-show="navOpen[group.id]" class="nav-group-items">
            <button v-for="item in group.items" :key="item.id" :class="{active:view===item.id}" @click="go(item.id)">
              <span class="nav-icon" aria-hidden="true">{{ item.icon }}</span><span class="nav-text">{{ item.label }}</span>
            </button>
          </div>
        </section>
      </nav>
      <div class="aside-foot">
<span class="dot online">
</span> MySQL + API native <small>{{ bridgeStatus }}</small>
</div>
    </aside>
    <main>
      <header>
        <button class="menu-button" @click="toggleMenu">☰</button>
        <div>
<h1>{{ title }}</h1>
<p>{{ view==='stock'?'Shortlist SKU terbaik untuk memulai stok produk jadi.':view==='stock-management'?'Atur stok SKU pilihan di Shopee dan TikTok/Tokopedia.':subtitle }}</p>
</div>
        <div class="header-actions">
<span class="sync-state">
<span class="dot" :class="error?'danger':'online'">
</span>{{ syncText }}</span>
<button class="ghost" @click="refresh(true)" :disabled="loading||busy">{{loading?'Memuat…':'↻ Refresh'}}</button>
<button ref="shippingBell" type="button" class="ghost shipping-notification-bell" :class="{'has-unread':appNotificationSummary?.unread}" :aria-label="'Notifikasi: '+(appNotificationSummary?.unread||0)+' belum dibaca'" :aria-expanded="String(shippingNotificationsOpen)" aria-controls="shipping-notifications" aria-haspopup="dialog" @click="toggleShippingNotifications">
  <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4"/></svg>
  <span v-if="appNotificationSummary?.unread" class="shipping-notification-count">{{appNotificationSummary.unread>99?'99+':appNotificationSummary.unread}}</span>
</button>
<button v-if="authEnabled" class="avatar" @click="logout">A</button>
</div>
      </header>
      <instagram-reels v-if="view==='instagram-reels'" :refresh-key="dashboard?.lastSyncText"></instagram-reels>
      <div v-if="toast" class="toast" :class="toast.type">{{ toast.message }}</div>
      <section v-if="unacknowledgedPrinterIncidents().length" class="printer-incident-banner" role="alert" aria-live="assertive">
        <span class="printer-incident-banner-icon" aria-hidden="true">!</span>
        <div>
          <b>{{unacknowledgedPrinterIncidents().length}} masalah printer perlu diperiksa</b>
          <span>{{unacknowledgedPrinterIncidents()[0].title}} · {{unacknowledgedPrinterIncidents()[0].printer||'Komputer host'}}</span>
        </div>
        <button type="button" class="ghost" @click="enablePrinterNotifications">Aktifkan notifikasi</button>
        <button type="button" @click="openQueuePanel">Lihat masalah</button>
      </section>
      <section v-if="cpuTemperatureAlert()" class="server-temperature-banner" :class="cpuTemperatureAlert().level" role="alert" aria-live="assertive">
        <span class="server-temperature-icon" aria-hidden="true">♨</span>
        <div><b>{{cpuTemperatureAlert().label}}: {{cpuTemperatureAlert().temperature}}°C</b><span>Ambang peringatan 80°C · kritis 90°C</span></div>
        <button type="button" @click="go('server-health')">Lihat Server Health</button>
      </section>
      <div v-if="shippingNotificationsOpen" class="shipping-notification-overlay" @click.self="closeShippingNotifications" @keydown.esc.stop="closeShippingNotifications">
        <section id="shipping-notifications" class="shipping-notification-panel" role="dialog" aria-modal="true" aria-label="Notifikasi Paperbell" @keydown.tab="trapShippingNotificationFocus">
          <div class="shipping-notification-head"><div><h3>Notifikasi</h3><small>Retur, risiko pembatalan, ongkir &amp; sampel gratis</small></div><button ref="shippingNotificationsClose" type="button" class="ghost" @click="closeShippingNotifications" aria-label="Tutup notifikasi">&times;</button></div>
          <p v-if="shippingNotificationsLoading && !shippingNotifications" role="status">Memuat notifikasi...</p>
          <p v-if="shippingNotificationsError" class="alert error" role="alert">{{shippingNotificationsError}} <button class="ghost" @click="loadShippingNotifications(true)">Coba lagi</button></p>
          <div v-if="shippingNotifications" class="shipping-notification-items">
            <template v-for="(source,provider) in (shippingNotifications.returnSources||{})" :key="'return-source:'+provider"><p v-if="!source.ok" class="shipping-notification-empty">{{source.error}}</p></template>
            <p v-if="!shippingNotifications.items.length" class="shipping-notification-empty">Belum ada notifikasi.</p>
            <article v-for="item in shippingNotifications.items" :key="item.id" class="shipping-notification-item">
              <template v-if="item.type==='stall'">
                <small class="stall-notification-label">RISIKO PEMBATALAN</small><b>{{item.order_sn}}</b><span>Status {{item.status}} belum berubah selama {{number(item.businessHours)}} jam, di luar akhir pekan dan Hari Libur Toko.</span><small>Sejak {{item.statusSince}} WIB &middot; diperiksa {{item.checkedAt}} WIB</small><button type="button" class="ghost" @click="openStalledOrder(item.order_sn)">Lihat pesanan</button>
              </template><template v-else-if="item.type==='return'">
                <small class="stall-notification-label">RETUR / PENGEMBALIAN DANA &middot; {{item.provider==='tiktok'?'TikTok Shop':'Shopee'}}</small><b>{{item.order_sn}}</b><span>Retur {{item.return_sn}} &middot; Status {{item.status}}</span><small v-if="item.recordedAt">Diajukan {{item.recordedAt}} WIB</small>
                <a :href="item.url" target="_blank" rel="noopener noreferrer">Lihat di Seller Centre &rarr;</a>
              </template><template v-else-if="item.type==='sample'">
                <small class="sample-notification-label">SAMPEL GRATIS</small><b>{{item.title}}</b><span>{{item.content}}</span><small>Tercatat {{item.recordedAt}}</small>
                <a :href="item.url" target="_blank" rel="noopener noreferrer">Lihat di Seller Centre &rarr;</a>
              </template><template v-else><small class="shipping-notification-label">SELISIH ONGKIR</small><b>{{item.order_sn}}</b><span>Estimasi {{currency(item.estimated)}} &rarr; aktual {{currency(item.actual)}}</span>
              <strong :class="item.actual===0?'':item.difference>0?'shipping-fee-higher':'shipping-fee-lower'">{{item.actual===0?'Aktual Rp0; perlu verifikasi':(item.difference>0?'Lebih mahal ':'Lebih murah ')+currency(Math.abs(item.difference))}}</strong>
              <small>{{item.carrier||'Shopee'}} &middot; {{item.syncedAt}}</small></template>
            </article>
          </div>
          <div class="shipping-notification-footer"><small v-if="shippingNotifications?.sampleCheckedAt">Sampel terakhir diperiksa {{shippingNotifications.sampleCheckedAt}}. Status pengajuan terbaru ada di Seller Centre.</small><span>{{appNotificationSummary?.unread?number(appNotificationSummary.unread)+' belum dibaca':'Semua notifikasi sudah dibaca'}}</span><button v-if="appNotificationSummary?.unread" type="button" class="ghost" :disabled="shippingNotificationsLoading" @click="loadShippingNotifications">Perbarui</button><button type="button" @click="openShippingFeeList">Lihat semua selisih</button></div>
        </section>
      </div>
      <div v-if="loading||busy" class="page-status is-loading" role="status" aria-live="polite">
        <span class="status-spinner" aria-hidden="true"></span>
        <div><b>{{ activityText }}</b><span>Mohon tunggu, proses masih berjalan.</span></div>
      </div>
      <div v-if="error" class="page-status is-error" role="alert">
        <span class="status-icon" aria-hidden="true">!</span>
        <div><b>{{ errorTitle }}</b><span>{{ error }}</span></div>
        <button class="status-retry" type="button" :disabled="loading||busy" @click="refresh(true)">Coba lagi</button>
        <button class="status-dismiss" type="button" aria-label="Tutup pesan error" @click="error=''">×</button>
      </div>

      <section v-if="view==='shipping-alerts'" class="content shipping-fee-page">
        <article class="panel">
          <h3>Selisih Ongkir Shopee</h3>
          <p v-if="shippingFeeSummary">{{number(shippingFeeSummary.total)}} order berbeda: {{number(shippingFeeSummary.higher)}} lebih mahal dan {{number(shippingFeeSummary.lower)}} lebih murah, {{number(shippingFeeSummary.zeroActual)}} aktual masih Rp0.</p>
          <p>Perbandingan menggunakan data escrow tersimpan dari semua tanggal pesanan. Nilai dapat diperbarui oleh Shopee; selisih ini belum memperhitungkan subsidi ongkir. Aktual Rp0 perlu diverifikasi dan belum tentu berarti ongkir gratis.</p>
          <p>Untuk mengambil data terbaru, pilih tanggal pesanan lalu klik Sinkronkan ongkir. Maksimal 366 hari per sinkronisasi.</p>
          <form class="shipping-fee-tools" @submit.prevent="syncShippingFeeAlerts">
            <label>Tanggal pesanan dari<input type="date" v-model="shippingFeeFrom" required></label>
            <label>Sampai<input type="date" v-model="shippingFeeTo" :min="shippingFeeFrom" required></label>
            <button :disabled="financeSyncing">{{financeSyncing?'Menyinkronkan?':'Sinkronkan ongkir'}}</button>
          </form>
          <form class="shipping-fee-tools" @submit.prevent="loadShippingFeeAlerts(1)">
            <label>Cari nomor pesanan<input v-model="shippingFeeQuery" placeholder="Contoh: 260801785S5DJH" maxlength="64"></label>
            <button class="ghost" :disabled="shippingFeeLoading">Cari</button>
          </form>
          <p v-if="shippingFeeError" class="alert error" role="alert">{{shippingFeeError}}</p>
          <div v-if="shippingFeeAlerts" class="shipping-fee-table">
            <table><thead><tr><th>Pesanan</th><th>Estimasi</th><th>Aktual</th><th>Selisih</th><th>Sinkron terakhir</th></tr></thead>
              <tbody><tr v-for="item in shippingFeeAlerts.items" :key="item.order_sn">
                <td><b>{{item.order_sn}}</b><small>{{item.date}} - {{item.carrier||'Kurir tidak tersedia'}}</small></td>
                <td>{{item.currency==='IDR'?currency(item.estimated):item.currency+' '+number(item.estimated)}}</td>
                <td>{{item.currency==='IDR'?currency(item.actual):item.currency+' '+number(item.actual)}}</td>
                <td :class="item.actual===0?'':item.difference>0?'shipping-fee-higher':'shipping-fee-lower'">{{item.difference>0?'+':'-'}} {{item.currency==='IDR'?currency(Math.abs(item.difference)):item.currency+' '+number(Math.abs(item.difference))}}<small>{{item.actual===0?'Aktual Rp0; perlu verifikasi':item.difference>0?'Lebih mahal':'Lebih murah'}}</small></td>
                <td>{{item.syncedAt}}</td>
              </tr><tr v-if="!shippingFeeAlerts.items.length"><td colspan="5">Tidak ada selisih ongkir untuk pencarian ini pada data yang sudah tersinkron.</td></tr></tbody>
            </table>
            <pagination :data="shippingFeeAlerts" @change="loadShippingFeeAlerts($event)"></pagination>
          </div>
        </article>
      </section>
      <section v-if="view==='dashboard'" class="content">
        <div class="stats" v-if="dashboard">
          <article>
<span>Label belum cetak</span>
<strong>{{ number(dashboard.labels.unprinted) }}</strong>
<small>dari {{ number(dashboard.labels.total) }} label</small>
</article>
          <article>
<span>Total stok</span>
<strong>{{ number(dashboard.inventory.qty) }}</strong>
<small>{{ number(dashboard.inventory.items) }} jenis produk</small>
</article>
        </div>
        <article class="panel analytics-panel">
          <div class="analytics-head">
            <div><span class="eyebrow">ANALITIK ORDER</span><h3>Order harian per marketplace</h3><p>Order masuk yang tidak dibatalkan, dibedakan antara Shopee dan TikTok Shop.</p></div>
            <form class="analytics-range" @submit.prevent="loadAnalytics">
              <div class="analytics-presets"><button v-for="days in [7,14,30,90]" :key="days" type="button" class="ghost" :class="{active:analyticsRangeDays===days}" :disabled="analyticsLoading" @click="setAnalyticsRange(days)">{{days}} hari</button></div>
              <label class="analytics-month-shortcut">Bulan<input v-model="analyticsMonth" type="month" :max="analyticsMonthMax()" :disabled="analyticsLoading" @change="setAnalyticsMonth"></label>
              <label>Dari<input v-model="analyticsFrom" type="date" :max="analyticsTo" required @change="analyticsMonth=''"></label>
              <label>Sampai<input v-model="analyticsTo" type="date" :min="analyticsFrom" required @change="analyticsMonth=''"></label>
              <button type="submit" :disabled="analyticsLoading">{{analyticsLoading?'Memuat…':'Terapkan'}}</button>
              <button type="button" class="ghost" @click="syncShopeeFinance" :disabled="analyticsLoading||financeSyncing">{{financeSyncing?'Sync...':'Sync Escrow'}}</button>
            </form>
          </div>
          <div v-if="analytics?.comparison" class="analytics-period-comparison" aria-live="polite">{{analyticsComparisonPeriodText()}}</div>
          <div v-if="analytics" class="analytics-summary">
            <div v-for="card in analyticsMetricCards()" :key="card.key" class="analytics-metric" :class="[card.className,{'metric-pair':card.sideMetric}]">
              <div v-for="metric in (card.sideMetric?[card,card.sideMetric]:[card])" :key="metric.key" class="analytics-metric-content">
                <i v-if="metric.icon" class="legend-dot" :class="metric.icon"></i>
                <span>{{metric.label}}</span>
                <strong>{{metric.value}}</strong>
                <small v-if="metric.note">{{metric.note}}</small>
                <div v-if="metric.comparable" class="metric-period-comparison" :class="metric.tone">
                  <span>{{metric.previousLabel}} <b>{{metric.previous}}</b></span>
                  <em><i aria-hidden="true">{{metric.arrow}}</i> Selisih {{metric.difference}} · {{metric.changeLabel}}</em>
                </div>
              </div>
            </div>
          </div>
          <details class="store-holiday-settings">
            <summary><span><b>Hari libur toko / nasional</b><small>Tanggal ini dilewati oleh target pengiriman dan tidak dihitung sebagai hari operasional</small></span><em v-if="analytics">{{number(analytics.summary.operatingDays)}} hari operasional <i>&middot;</i> {{number(analytics.summary.holidayDays)}} libur</em></summary>
            <div class="store-holiday-body"><form @submit.prevent="addStoreHoliday"><label>Tambah tanggal libur<input v-model="storeHolidayDate" type="date" required :disabled="holidaySaving"></label><button type="submit" :disabled="holidaySaving||!storeHolidayDate">{{holidaySaving?'Menyimpan...':'Tambah'}}</button></form><div class="store-holiday-list"><span v-if="!analytics?.holidays?.length">Belum ada tanggal libur yang disimpan.</span><button v-for="date in (analytics?.holidays||[])" :key="date" type="button" class="holiday-chip" :class="{'in-range':date>=analyticsFrom&&date<=analyticsTo}" :disabled="holidaySaving" @click="removeStoreHoliday(date)" :title="'Hapus '+holidayDateText(date)">{{holidayDateText(date)}} &times;</button></div></div>
          </details>
          <div v-if="analyticsLoading&&!analytics" class="analytics-empty">Memuat analitik order…</div>
          <div v-else-if="analytics&&!analytics.summary.total" class="analytics-empty">Belum ada order marketplace pada rentang tanggal ini.</div>
          <div v-if="analytics" class="analytics-chart-scroll"><small class="chart-drag-hint">Hover atau tap tanggal untuk order dan promo · ✦ Promo spesial (WIB)</small><div class="analytics-chart" @pointerdown.prevent="dragOrderTooltip($event,true)" @pointermove.prevent="dragOrderTooltip" @pointerup="finishAnalyticsTooltipDrag" @pointercancel="finishAnalyticsTooltipDrag" @pointerleave="finishAnalyticsTooltipDrag">
            <div class="analytics-grid-lines" aria-hidden="true"><div v-for="tick in analyticsBarTicks()" :key="tick" class="analytics-grid-line" :style="{bottom:analyticsBarTickPosition(tick)+'%'}"><span>{{number(tick)}}</span><i></i></div></div>
            <span class="analytics-y-title">Order</span>
            <div v-for="day in analytics.items" :key="day.date" class="analytics-day" :class="{'is-holiday':day.isHoliday}" tabindex="0" :aria-label="day.date" @focus="showOrderBarTooltip($event,day)" @keydown.enter.prevent="showOrderBarTooltip($event,day,true)" @keydown.esc="analyticsTooltip=null" @blur="hideAnalyticsTooltip" @mouseenter="showOrderBarTooltip($event,day)" @mousemove="showOrderBarTooltip($event,day)" @click.stop="showOrderBarTooltip($event,day,true)" @mouseleave="hideAnalyticsTooltip">
              <div class="analytics-bars"><div class="analytics-bar shopee" :class="{'promo-special':marketplaceHasSpecial(day,'shopee')}" :style="{height:analyticsBarHeight(day.shopee)+'%'}"><b v-if="day.shopee&&analytics.items.length<=31">{{day.shopee}}</b></div><div class="analytics-bar tiktok" :class="{'promo-special':marketplaceHasSpecial(day,'tiktok')}" :style="{height:analyticsBarHeight(day.tiktok)+'%'}"><b v-if="day.tiktok&&analytics.items.length<=31">{{day.tiktok}}</b></div></div>
              <i v-if="marketplaceHasSpecial(day,'shopee')||marketplaceHasSpecial(day,'tiktok')" class="promo-sparkle" aria-label="Promo spesial">✦</i><span v-if="showAnalyticsLabel(day,analytics.items)">{{day.label}}</span>
            </div>
            <i v-if="analyticsTooltip?.type==='orders'" class="chart-selection-guide" :style="{left:analyticsTooltip.guideLeft+'px',top:analyticsTooltip.guideTop+'px',height:analyticsTooltip.guideHeight+'px'}"></i>
            <Teleport to="body"><div role="region" v-if="analyticsTooltip?.type==='orders'" class="order-promo-tooltip" :style="orderPromoTooltipStyle()" aria-label="Order dan promo harian" @mouseenter="keepOrderTooltip" @mouseleave="hideAnalyticsTooltip" @keydown.esc="analyticsTooltip=null">
              <button type="button" class="promo-tooltip-close" aria-label="Tutup detail promo" @click="analyticsTooltip=null">×</button>
              <b>{{analyticsTooltip.key}} · WIB</b><strong>{{analyticsTooltip.value}}</strong><p>{{analyticsTooltip.detail}}</p>
              <section v-for="section in analyticsTooltip.promos" :key="section.marketplace"><b>{{section.name}}</b>
                <p v-if="!section.entries.length">Belum ada catatan promo</p>
                <div v-for="(promo,index) in section.entries" :key="index" class="promo-entry">
                  <strong>{{promo.level==='special'?'✦ ':''}}{{promo.title||'Belum ada catatan promo'}}</strong>
                  <small>{{promo.status==='scheduled'?'Terjadwal':'Terobservasi'}} · {{promo.level==='special'?'Spesial':promo.level==='normal'?'Reguler':'Belum diketahui'}}</small>
                  <p>{{promo.detail||'Jam berlaku dan syarat belum dicatat.'}}</p><p v-if="promo.eligibility">{{promo.eligibility}}</p>
                </div>
              </section>
            </div></Teleport>
          </div></div>
          <section v-if="analytics?.summary?.total" class="metric-line-grid">
            <article class="metric-line-card revenue-card">
              <div class="metric-line-head revenue-combined-head"><div><span>Omzet pesanan</span><strong>{{currency(analytics.summary.revenue)}}</strong></div><div><span>Payout bersih Shopee</span><strong>{{currency(analytics.summary.shopeePayout)}}</strong></div><div class="revenue-line-legend"><span><i class="gross"></i>Omzet semua marketplace</span><span><i class="payout"></i>Payout Shopee</span></div></div>
              <svg viewBox="0 0 600 190" role="img" aria-label="Line chart omzet pesanan per hari" @pointerdown.prevent="dragAnalyticsLineTooltip($event,'revenue',true)" @pointermove.prevent="dragAnalyticsLineTooltip($event,'revenue')" @pointerup="finishAnalyticsTooltipDrag" @pointercancel="finishAnalyticsTooltipDrag" @pointerleave="finishAnalyticsTooltipDrag">
                <g class="line-grid"><g v-for="tick in analyticsLineTicks('revenue')" :key="tick"><line x1="55" :y1="analyticsLineTickY(tick,'revenue')" x2="580" :y2="analyticsLineTickY(tick,'revenue')"></line><text x="47" :y="analyticsLineTickY(tick,'revenue')+3" text-anchor="end">{{compactCurrency(tick)}}</text></g></g>
                <line class="axis-line" x1="55" y1="20" x2="55" y2="135"></line><line class="axis-line" x1="55" y1="135" x2="580" y2="135"></line>
                <g class="x-ticks"><g v-for="tick in analyticsLineDateTicks()" :key="tick.index"><line :x1="analyticsLineX(tick.index)" y1="135" :x2="analyticsLineX(tick.index)" y2="140"></line><text :x="analyticsLineX(tick.index)" y="153" text-anchor="middle">{{tick.label}}</text></g></g>
                <polyline class="metric-line revenue" :points="analyticsLinePoints('revenue')"></polyline>
                <polyline class="metric-line shopee-payout" :points="analyticsLinePoints('shopeePayout')"></polyline>
                <g v-if="analytics.items.length<=31"><circle v-for="(day,index) in analytics.items" :key="day.date" class="metric-point revenue" :cx="analyticsLineX(index)" :cy="analyticsLineY(day,'revenue')" r="3"><title>{{day.label}}: {{currency(day.revenue)}}</title></circle></g>
                <g v-if="analytics.items.length<=31"><circle v-for="(day,index) in analytics.items" :key="'payout-'+day.date" class="metric-point shopee-payout" :cx="analyticsLineX(index)" :cy="analyticsLineY(day,'shopeePayout')" r="3"><title>{{day.label}}: {{currency(day.shopeePayout)}}</title></circle></g>
                <rect v-for="(day,index) in analytics.items" :key="'revenue-hover-'+day.date" class="metric-hover-zone" :x="analyticsLineZoneLeft(index)" y="20" :width="analyticsLineZoneWidth(index)" height="115" @pointerenter="showCombinedRevenueTooltip($event,day)" @pointermove="showCombinedRevenueTooltip($event,day)" @click.stop="showCombinedRevenueTooltip($event,day,true)" @pointerleave="hideAnalyticsTooltip"></rect>
                <text class="axis-title" x="318" y="181" text-anchor="middle">Tanggal</text><text class="axis-title" x="13" y="78" text-anchor="middle" transform="rotate(-90 13 78)">Omzet</text>
              </svg>
              <i v-if="analyticsTooltip?.type==='revenue'" class="chart-selection-guide" :style="{left:analyticsTooltip.guideLeft+'px',top:analyticsTooltip.guideTop+'px',height:analyticsTooltip.guideHeight+'px'}"></i>
              <div v-if="analyticsTooltip?.type==='revenue'" class="metric-tooltip google-chart-tooltip" :class="{pinned:analyticsTooltip.pinned}" :style="{left:analyticsTooltip.left+'px',top:analyticsTooltip.top+'px'}"><div><b>{{analyticsTooltip.date}}</b><strong>{{analyticsTooltip.value}}</strong></div><span>{{analyticsTooltip.detail}}</span></div>
            </article>
            <article class="metric-line-card">
              <div class="metric-line-head"><div><span>Item terjual</span><strong>{{number(analytics.summary.items)}}</strong></div><small>Total quantity item</small></div>
              <svg viewBox="0 0 600 190" role="img" aria-label="Line chart jumlah item terjual per hari" @pointerdown.prevent="dragAnalyticsLineTooltip($event,'soldItems',true)" @pointermove.prevent="dragAnalyticsLineTooltip($event,'soldItems')" @pointerup="finishAnalyticsTooltipDrag" @pointercancel="finishAnalyticsTooltipDrag" @pointerleave="finishAnalyticsTooltipDrag">
                <g class="line-grid"><g v-for="tick in analyticsLineTicks('soldItems')" :key="tick"><line x1="55" :y1="analyticsLineTickY(tick,'soldItems')" x2="580" :y2="analyticsLineTickY(tick,'soldItems')"></line><text x="47" :y="analyticsLineTickY(tick,'soldItems')+3" text-anchor="end">{{number(tick)}}</text></g></g>
                <line class="axis-line" x1="55" y1="20" x2="55" y2="135"></line><line class="axis-line" x1="55" y1="135" x2="580" y2="135"></line>
                <g class="x-ticks"><g v-for="tick in analyticsLineDateTicks()" :key="tick.index"><line :x1="analyticsLineX(tick.index)" y1="135" :x2="analyticsLineX(tick.index)" y2="140"></line><text :x="analyticsLineX(tick.index)" y="153" text-anchor="middle">{{tick.label}}</text></g></g>
                <polyline class="metric-line sold-items" :points="analyticsLinePoints('soldItems')"></polyline>
                <g v-if="analytics.items.length<=31"><circle v-for="(day,index) in analytics.items" :key="day.date" class="metric-point sold-items" :cx="analyticsLineX(index)" :cy="analyticsLineY(day,'soldItems')" r="4"><title>{{day.label}}: {{day.items}} item</title></circle></g>
                <rect v-for="(day,index) in analytics.items" :key="'hover-'+day.date" class="metric-hover-zone" :x="analyticsLineZoneLeft(index)" y="20" :width="analyticsLineZoneWidth(index)" height="115" @pointerenter="showAnalyticsTooltip($event,day,'soldItems')" @pointermove="showAnalyticsTooltip($event,day,'soldItems')" @click.stop="showAnalyticsTooltip($event,day,'soldItems',true)" @pointerleave="hideAnalyticsTooltip"></rect>
                <text class="axis-title" x="318" y="181" text-anchor="middle">Tanggal</text><text class="axis-title" x="13" y="78" text-anchor="middle" transform="rotate(-90 13 78)">Item</text>
              </svg>
              <i v-if="analyticsTooltip?.type==='soldItems'" class="chart-selection-guide" :style="{left:analyticsTooltip.guideLeft+'px',top:analyticsTooltip.guideTop+'px',height:analyticsTooltip.guideHeight+'px'}"></i>
              <div v-if="analyticsTooltip?.type==='soldItems'" class="metric-tooltip google-chart-tooltip" :class="{pinned:analyticsTooltip.pinned}" :style="{left:analyticsTooltip.left+'px',top:analyticsTooltip.top+'px'}"><div><b>{{analyticsTooltip.date}}</b><strong>{{analyticsTooltip.value}}</strong></div><span>{{analyticsTooltip.detail}}</span></div>
            </article>
            <article class="metric-line-card">
              <div class="metric-line-head"><div><span>Item per order</span><strong>{{number(analytics.summary.itemsPerOrder)}}</strong></div><small>Rata-rata quantity per order</small></div>
              <svg viewBox="0 0 600 190" role="img" aria-label="Line chart jumlah item per order per hari" @pointerdown.prevent="dragAnalyticsLineTooltip($event,'ratio',true)" @pointermove.prevent="dragAnalyticsLineTooltip($event,'ratio')" @pointerup="finishAnalyticsTooltipDrag" @pointercancel="finishAnalyticsTooltipDrag" @pointerleave="finishAnalyticsTooltipDrag">
                <g class="line-grid"><g v-for="tick in analyticsLineTicks('ratio')" :key="tick"><line x1="55" :y1="analyticsLineTickY(tick,'ratio')" x2="580" :y2="analyticsLineTickY(tick,'ratio')"></line><text x="47" :y="analyticsLineTickY(tick,'ratio')+3" text-anchor="end">{{number(tick)}}</text></g></g>
                <line class="axis-line" x1="55" y1="20" x2="55" y2="135"></line><line class="axis-line" x1="55" y1="135" x2="580" y2="135"></line>
                <g class="x-ticks"><g v-for="tick in analyticsLineDateTicks()" :key="tick.index"><line :x1="analyticsLineX(tick.index)" y1="135" :x2="analyticsLineX(tick.index)" y2="140"></line><text :x="analyticsLineX(tick.index)" y="153" text-anchor="middle">{{tick.label}}</text></g></g>
                <polyline class="metric-line ratio" :points="analyticsLinePoints('ratio')"></polyline>
                <g v-if="analytics.items.length<=31"><circle v-for="(day,index) in analytics.items" :key="day.date" class="metric-point ratio" :cx="analyticsLineX(index)" :cy="analyticsLineY(day,'ratio')" r="4"><title>{{day.label}}: {{number(analyticsLineValue(day,'ratio'))}} item/order</title></circle></g>
                <rect v-for="(day,index) in analytics.items" :key="'hover-'+day.date" class="metric-hover-zone" :x="analyticsLineZoneLeft(index)" y="20" :width="analyticsLineZoneWidth(index)" height="115" @pointerenter="showAnalyticsTooltip($event,day,'ratio')" @pointermove="showAnalyticsTooltip($event,day,'ratio')" @click.stop="showAnalyticsTooltip($event,day,'ratio',true)" @pointerleave="hideAnalyticsTooltip"></rect>
                <text class="axis-title" x="318" y="181" text-anchor="middle">Tanggal</text><text class="axis-title" x="13" y="78" text-anchor="middle" transform="rotate(-90 13 78)">Item / order</text>
              </svg>
              <i v-if="analyticsTooltip?.type==='ratio'" class="chart-selection-guide" :style="{left:analyticsTooltip.guideLeft+'px',top:analyticsTooltip.guideTop+'px',height:analyticsTooltip.guideHeight+'px'}"></i>
              <div v-if="analyticsTooltip?.type==='ratio'" class="metric-tooltip google-chart-tooltip" :class="{pinned:analyticsTooltip.pinned}" :style="{left:analyticsTooltip.left+'px',top:analyticsTooltip.top+'px'}"><div><b>{{analyticsTooltip.date}}</b><strong>{{analyticsTooltip.value}}</strong></div><span>{{analyticsTooltip.detail}}</span></div>
            </article>
          </section>
        </article>
        <article v-if="false" class="panel shopee-insights">
          <div class="shopee-insights-head">
            <div><span class="eyebrow">SHOPEE SHOP STATS</span><h3>Growth, funnel, dan kesehatan pelanggan</h3><p>{{shopeeStats.meta.source}} · {{shopeeStats.meta.periodLabel}} · status {{shopeeStats.meta.orderStatus}}</p></div>
            <span class="shopee-source-badge">{{number(shopeeStats.meta.sourceFiles.length)}} export terhubung</span>
          </div>
          <section class="shopee-kpis" aria-label="Ringkasan Shopee bulan terbaru">
            <article v-for="kpi in shopeeStats.latestKpis" :key="kpi.label" class="shopee-kpi">
              <span>{{kpi.label}}</span><strong>{{shopeeKpiValue(kpi)}}</strong>
              <div class="shopee-kpi-foot"><b :class="shopeeDeltaTone(kpi)">{{shopeeDeltaText(kpi)}}</b><small>{{kpi.note}}</small></div>
            </article>
          </section>
          <div class="shopee-analysis-grid">
            <section class="shopee-card">
              <div class="shopee-card-head">
                <div><h4>Pengunjung vs pendapatan</h4><p>Lihat apakah kenaikan traffic benar-benar diikuti pertumbuhan omzet.</p></div>
                <div class="shopee-trend-tabs" aria-label="Pilih interval grafik"><button type="button" :class="{active:shopeeComparisonGranularity==='daily'}" @click="setShopeeComparisonGranularity('daily')">Harian</button><button type="button" :class="{active:shopeeComparisonGranularity==='monthly'}" @click="setShopeeComparisonGranularity('monthly')">Bulanan</button></div>
              </div>
              <div class="shopee-date-controls">
                <label><span>Dari</span><input v-model="shopeeComparisonFrom" type="date" :min="shopeeComparison?.minDate" :max="shopeeComparison?.maxDate"></label>
                <label><span>Sampai</span><input v-model="shopeeComparisonTo" type="date" :min="shopeeComparison?.minDate" :max="shopeeComparison?.maxDate"></label>
                <button type="button" :disabled="shopeeComparisonLoading" @click="loadShopeeComparison()">{{shopeeComparisonLoading?'Memuat...':'Terapkan'}}</button>
              </div>
              <div v-if="shopeeComparison" class="shopee-comparison-summary">
                <div><span>Total pendapatan</span><strong>{{currency(shopeeComparison.summary.sales)}}</strong></div>
                <div><span>Akumulasi pengunjung harian</span><strong>{{number(shopeeComparison.summary.visitors)}}</strong></div>
                <div><span>Omzet / pengunjung</span><strong>{{currency(shopeeComparison.summary.salesPerVisitor)}}</strong></div>
              </div>
              <div v-if="shopeeComparison" class="shopee-comparison-legend"><span class="sales">Pendapatan</span><span class="visitors">Pengunjung</span><small>{{shopeeComparisonGranularity==='daily'?'Tiap hari':'Dijumlahkan per bulan'}}</small></div>
              <div v-if="shopeeComparison?.items?.length" class="shopee-comparison-scroll">
                <div class="shopee-comparison-canvas">
                  <svg viewBox="0 0 860 290" role="img" aria-label="Grafik perbandingan pendapatan dan pengunjung Shopee">
                    <g class="shopee-comparison-grid"><g v-for="tick in shopeeChartTicks('sales')" :key="'sales-'+tick.ratio"><line :x1="shopeeChartLeft()" :y1="tick.y" :x2="shopeeChartRight()" :y2="tick.y"></line><text :x="shopeeChartLeft()-9" :y="tick.y+3" text-anchor="end">{{shopeeChartCurrencyTick(tick.value)}}</text></g></g>
                    <g class="shopee-comparison-right-axis"><text v-for="tick in shopeeChartTicks('visitors')" :key="'visitor-'+tick.ratio" :x="shopeeChartRight()+9" :y="tick.y+3">{{number(Math.round(tick.value))}}</text></g>
                    <line class="shopee-comparison-axis" :x1="shopeeChartLeft()" y1="225" :x2="shopeeChartRight()" y2="225"></line>
                    <g class="shopee-comparison-bars"><rect v-for="(item,index) in shopeeComparison.items" :key="'bar-'+item.date" :x="shopeeChartX(index)-shopeeChartBarWidth()/2" :y="shopeeChartSalesY(item.sales)" :width="shopeeChartBarWidth()" :height="225-shopeeChartSalesY(item.sales)" :rx="Math.min(4,shopeeChartBarWidth()/2)"><title>{{item.fullLabel}}: {{shopeeComparisonDetail(item)}}</title></rect></g>
                    <polyline class="shopee-comparison-line" :points="shopeeChartVisitorPoints()"></polyline>
                    <g v-if="shopeeComparison.items.length<=90" class="shopee-comparison-points"><circle v-for="(item,index) in shopeeComparison.items" :key="'point-'+item.date" :cx="shopeeChartX(index)" :cy="shopeeChartVisitorY(item.visitors)" r="4"><title>{{item.fullLabel}}: {{number(item.visitors)}} pengunjung</title></circle></g>
                    <g class="shopee-comparison-x-axis"><g v-for="tick in shopeeChartDateTicks()" :key="tick.index"><line :x1="shopeeChartX(tick.index)" y1="225" :x2="shopeeChartX(tick.index)" y2="230"></line><text :x="shopeeChartX(tick.index)" y="244" text-anchor="middle">{{tick.label}}</text></g></g>
                    <g class="shopee-comparison-hover"><rect v-for="(item,index) in shopeeComparison.items" :key="'zone-'+item.date" :x="shopeeChartZoneX(index)" y="28" :width="shopeeChartZoneWidth()" height="197" @mouseenter="shopeeComparisonSelected=item" @click="shopeeComparisonSelected=item"><title>{{item.fullLabel}}: {{shopeeComparisonDetail(item)}}</title></rect></g>
                    <text class="shopee-comparison-axis-title" :x="shopeeChartLeft()" y="17">Pendapatan</text><text class="shopee-comparison-axis-title visitors" :x="shopeeChartRight()" y="17" text-anchor="end">Pengunjung</text>
                  </svg>
                  <div v-if="shopeeComparisonSelected" class="shopee-comparison-tooltip" :style="{left:shopeeChartTooltipPercent(shopeeComparisonSelected)+'%'}"><b>{{shopeeComparisonSelected.fullLabel}}</b><span>{{currency(shopeeComparisonSelected.sales)}} pendapatan</span><span>{{number(shopeeComparisonSelected.visitors)}} pengunjung</span><small>{{currency(shopeeComparisonSelected.salesPerVisitor)}} / pengunjung</small></div>
                </div>
              </div>
              <div v-else-if="shopeeComparisonLoading" class="shopee-comparison-empty">Memuat data Shopee...</div>
              <div v-else class="shopee-comparison-empty">Tidak ada data pada rentang ini.</div>
              <small v-if="shopeeComparison" class="shopee-comparison-note">{{shopeeComparison.visitorMetric}}</small>
            </section>
            <section class="shopee-card">
              <div class="shopee-card-head"><div><h4>Insight prioritas · {{shopeeStats.meta.latestLabel}}</h4><p>Sinyal yang paling relevan untuk keputusan berikutnya.</p></div></div>
              <div class="shopee-insight-list">
                <article v-for="insight in shopeeStats.insights" :key="insight.title" class="shopee-insight" :class="insight.tone"><span>{{insight.label}}</span><h5>{{insight.title}}</h5><p>{{insight.text}}</p></article>
              </div>
            </section>
          </div>
          <div class="shopee-detail-grid">
            <section class="shopee-card">
              <div class="shopee-card-head"><div><h4>Produk penggerak omzet</h4><p>Top 5 menyumbang {{shopeePercent(shopeeStats.topProductsShare,1)}} dari penjualan halaman produk.</p></div></div>
              <div class="shopee-table-wrap"><table class="shopee-product-table"><thead><tr><th>Produk</th><th>Kontribusi</th><th>Omzet</th><th>Order atribusi</th><th>Konversi</th></tr></thead><tbody><tr v-for="product in shopeeStats.topProducts" :key="product.code"><td><b>{{product.name}}</b><small>{{product.code}}</small></td><td><span class="shopee-share"><i :style="{'--share':shopeeProductBar(product)+'%'}"></i>{{shopeePercent(product.share,1)}}</span></td><td>{{currency(product.sales)}}</td><td>{{number(product.orders)}}</td><td>{{shopeePercent(product.conversion,2)}}</td></tr></tbody></table></div>
            </section>
            <section class="shopee-card">
              <div class="shopee-card-head"><div><h4>Sumber traffic yang menghasilkan</h4><p>Porsi omzet dari halaman produk pada {{shopeeStats.meta.latestLabel}}.</p></div></div>
              <div class="shopee-traffic-list"><div v-for="source in shopeeStats.trafficSources" :key="source.name" class="shopee-traffic-row"><span>{{source.name}}</span><i><b :style="{width:shopeeTrafficBar(source)+'%'}"></b></i><strong>{{shopeePercent(source.share,1)}}</strong></div></div>
              <div class="shopee-ads"><div><span>ROAS iklan</span><strong>{{number(shopeeStats.ads.roas)}}×</strong></div><div><span>Belanja iklan</span><strong>{{currency(shopeeStats.ads.spend)}}</strong></div><div><span>Omzet atribusi</span><strong>{{currency(shopeeStats.ads.sales)}}</strong></div></div>
              <small class="shopee-attribution-note">Atribusi channel Shopee dapat saling tumpang tindih, sehingga nilainya tidak dijumlahkan sebagai omzet total.</small>
            </section>
          </div>
        </article>
        <article class="panel contribution-panel">
          <div class="analytics-head contribution-head">
            <div><span class="eyebrow">KONTRIBUSI PENJUALAN</span><h3>Komposisi ukuran loose leaf</h3><p>Proporsi berdasarkan quantity item marketplace yang terjual.</p></div>
            <form class="analytics-range" @submit.prevent="loadSalesContribution">
              <div class="analytics-presets"><button v-for="days in [7,14,30,90]" :key="days" type="button" class="ghost" :class="{active:contributionRangeDays===days}" :disabled="contributionLoading" @click="setContributionRange(days)">{{days}} hari</button></div>
              <label class="analytics-month-shortcut">Bulan<input v-model="contributionMonth" type="month" :max="analyticsMonthMax()" :disabled="contributionLoading" @change="setContributionMonth"></label>
              <label>Dari<input v-model="contributionFrom" type="date" :max="contributionTo" required @change="contributionMonth=''"></label>
              <label>Sampai<input v-model="contributionTo" type="date" :min="contributionFrom" required @change="contributionMonth=''"></label>
              <button type="submit" :disabled="contributionLoading">{{contributionLoading?'Memuat…':'Terapkan'}}</button>
            </form>
          </div>
          <div v-if="contributionLoading&&!salesContribution" class="analytics-empty">Memuat kontribusi penjualan…</div>
          <div v-else-if="salesContribution&&!salesContribution.summary.qty" class="analytics-empty">Belum ada penjualan A5 atau B5 pada rentang tanggal ini.</div>
          <div v-else-if="salesContribution" class="contribution-body">
            <section class="contribution-chart-card">
              <div class="contribution-chart-head">
                <div><b>Pergerakan share penjualan</b><small>{{contributionWindow()>1?'Rata-rata berjalan '+contributionWindow()+' hari':'Share per hari'}}</small></div>
                <div class="contribution-legend"><span v-for="item in salesContribution.items" :key="item.key"><i :style="{background:item.color}"></i>{{item.shortLabel}}</span></div>
              </div>
              <div class="contribution-chart-wrap">
                <svg viewBox="0 0 836 265" role="img" aria-label="Time series persentase kontribusi penjualan A5 dan B5">
                  <g class="contribution-grid"><g v-for="tick in [0,25,50,75,100]" :key="tick"><line x1="58" :y1="contributionChartY(tick)" x2="778" :y2="contributionChartY(tick)"></line><text x="48" :y="contributionChartY(tick)+3" text-anchor="end">{{tick}}%</text></g></g>
                  <line class="axis-line" x1="58" y1="40" x2="58" y2="215"></line><line class="axis-line" x1="58" y1="215" x2="778" y2="215"></line>
                  <g class="contribution-x-ticks"><g v-for="tick in contributionChartDateTicks()" :key="tick.index"><line :x1="contributionChartX(tick.index)" y1="215" :x2="contributionChartX(tick.index)" y2="220"></line><text :x="contributionChartX(tick.index)" y="236" text-anchor="middle">{{tick.label}}</text></g></g>
                  <polyline class="contribution-line a5-20" :points="contributionChartPoints('a5_20')"></polyline>
                  <polyline class="contribution-line a5-6" :points="contributionChartPoints('a5_6')"></polyline>
                  <polyline class="contribution-line b5" :points="contributionChartPoints('b5')"></polyline>
                  <g v-if="salesContribution.series.length<=31"><circle v-for="(day,index) in contributionSeries()" :key="'20-'+day.date" class="contribution-point a5-20" :cx="contributionChartX(index)" :cy="contributionChartY(day.share.a5_20)" r="2.8"></circle><circle v-for="(day,index) in contributionSeries()" :key="'6-'+day.date" class="contribution-point a5-6" :cx="contributionChartX(index)" :cy="contributionChartY(day.share.a5_6)" r="2.8"></circle><circle v-for="(day,index) in contributionSeries()" :key="'b5-'+day.date" class="contribution-point b5" :cx="contributionChartX(index)" :cy="contributionChartY(day.share.b5)" r="2.8"></circle></g>
                  <line v-if="contributionSelected" class="contribution-guide" :x1="contributionChartX(contributionSelected.index)" y1="40" :x2="contributionChartX(contributionSelected.index)" y2="215"></line>
                  <rect v-for="(day,index) in contributionSeries()" :key="'hover-'+day.date" class="contribution-hover-zone" :x="index===0?58:(contributionChartX(index-1)+contributionChartX(index))/2" y="40" :width="index===salesContribution.series.length-1?778-(index===0?58:(contributionChartX(index-1)+contributionChartX(index))/2):(contributionChartX(index+1)-contributionChartX(index-1))/2" height="175" @mouseenter="contributionSelect(day,index)" @click.stop="contributionSelect(day,index)"></rect>
                  <text class="axis-title" x="418" y="258" text-anchor="middle">Tanggal</text><text class="axis-title" x="13" y="128" text-anchor="middle" transform="rotate(-90 13 128)">Kontribusi</text>
                </svg>
                <div v-if="contributionSelected" class="contribution-tooltip" :style="{left:(contributionChartX(contributionSelected.index)/8.36)+'%'}"><b>{{contributionSelected.label}}</b><span><i style="background:#ef7558"></i>A5 20L <strong>{{number(contributionSelected.share.a5_20.toFixed(1))}}%</strong></span><span><i style="background:#e7b54a"></i>A5 6L <strong>{{number(contributionSelected.share.a5_6.toFixed(1))}}%</strong></span><span><i style="background:#4f8f78"></i>B5 <strong>{{number(contributionSelected.share.b5.toFixed(1))}}%</strong></span></div>
              </div>
              <div v-if="contributionShift()" class="contribution-shift" :class="contributionShift().delta>=0?'up':'down'"><span>Perubahan terbesar</span><b>{{contributionShiftText()}}</b></div>
            </section>
            <div class="contribution-breakdown">
              <article v-for="item in salesContribution.items" :key="item.key" :class="'contribution-'+item.key">
                <div class="contribution-card-head"><span><i :style="{background:item.color}"></i>{{item.label}}</span><strong>{{number(item.share)}}%</strong></div>
                <div class="contribution-track"><i :style="{width:item.share+'%',background:item.color}"></i></div>
                <div class="contribution-card-foot"><b>{{number(item.qty)}} item</b><span>tersebar di {{number(item.orders)}} order</span></div>
              </article>
              <div class="contribution-coverage"><span>{{number(salesContribution.summary.orders)}} order terkategori</span><span>Cakupan klasifikasi {{number(salesContribution.summary.coverage)}}%</span></div>
            </div>
          </div>
        </article>
      </section>

      <section v-if="view==='owner'" class="content shopee-page" v-cloak>
        <template v-if="shopeeStats">
          <article class="panel shopee-page-hero">
            <div><span class="eyebrow">RINGKASAN OWNER</span><h2>{{shopeeStats.meta.latestLabel}}</h2><p>Ringkasan performa toko dari {{shopeeStats.meta.periodLabel}} · data Seller Centre.</p></div>
            <span class="shopee-source-badge">{{number(shopeeStats.meta.sourceFiles.length)}} bulan terhubung</span>
          </article>
          <section class="shopee-kpis shopee-page-kpis"><article v-for="kpi in shopeeStats.latestKpis.slice(0,5)" :key="kpi.label" class="shopee-kpi"><span>{{kpi.label}}</span><strong>{{shopeeKpiValue(kpi)}}</strong><div class="shopee-kpi-foot"><b :class="shopeeDeltaTone(kpi)">{{shopeeDeltaText(kpi)}}</b><small>{{kpi.note}}</small></div></article></section>
          <section class="shopee-page-grid">
            <article class="panel shopee-card"><div class="shopee-card-head"><div><h4>Pergerakan omzet</h4><p>Bandingkan penjualan bulanan untuk menangkap arah bisnis.</p></div></div><div class="monthly-bars"><div v-for="month in shopeeStats.monthly" :key="month.month" class="monthly-bar" :class="{latest:month.month===shopeeStats.monthly.at(-1)?.month}"><span>{{currency(month.sales)}}</span><i :style="{height:Math.max(5,month.sales/Math.max(1,...shopeeStats.monthly.map(item=>item.sales))*100)+'%'}"></i><b>{{month.label}}</b><small>{{number(month.orders)}} order</small></div></div></article>
            <article class="panel shopee-card"><div class="shopee-card-head"><div><h4>Prioritas keputusan</h4><p>Sinyal paling penting dibanding bulan sebelumnya.</p></div></div><div class="shopee-insight-list"><article v-for="insight in shopeeStats.insights" :key="insight.title" class="shopee-insight" :class="insight.tone"><span>{{insight.label}}</span><h5>{{insight.title}}</h5><p>{{insight.text}}</p></article></div></article>
          </section>
        </template>
      </section>

      <section v-if="view==='products'" class="content shopee-page" v-cloak>
        <article class="panel shopee-card product-clicks-card" :aria-busy="productClicksLoading">
          <div class="shopee-card-head"><div><h4>Produk diklik per {{productClicksInterval==='monthly'?'bulan':'hari'}}</h4><p>Total klik produk seluruh toko Shopee. Satu orang dapat melakukan lebih dari satu klik.</p></div><small v-if="productClicks?.maxDate" class="shopee-source-badge">Data s.d. {{holidayDateText(productClicks.maxDate)}}</small></div>
          <div class="product-clicks-presets"><div class="shopee-trend-tabs" aria-label="Interval grafik klik"><button type="button" :class="{active:productClicksInterval==='daily'}" :aria-pressed="productClicksInterval==='daily'" @click="setProductClicksInterval('daily')">Harian</button><button type="button" :class="{active:productClicksInterval==='monthly'}" :aria-pressed="productClicksInterval==='monthly'" @click="setProductClicksInterval('monthly')">Bulanan</button></div></div>
          <div class="product-clicks-presets" aria-label="Pilih rentang grafik klik"><button v-for="range in [{key:'12months',label:'12 bulan terakhir'},{key:7,label:'7 hari'},{key:30,label:'30 hari'},{key:90,label:'90 hari'},{key:'month',label:'Bulan terakhir'},{key:'all',label:'Semua data'}]" :key="range.key" type="button" class="ghost" :aria-pressed="range.key==='12months'?productClicksFollowLatest:undefined" :disabled="productClicksLoading||!productClicks?.maxDate" @click="setProductClicksRange(range.key)">{{range.label}}</button><small>Rentang cepat berakhir pada tanggal data terakhir.</small></div>
          <form class="shopee-date-controls" @submit.prevent="applyProductClicksRange()"><label><span>Dari</span><input v-model="productClicksFrom" type="date" required :min="productClicks?.minDate" :max="productClicks?.maxDate"></label><label><span>Sampai</span><input v-model="productClicksTo" type="date" required :min="productClicks?.minDate" :max="productClicks?.maxDate"></label><button type="submit" :disabled="productClicksLoading">{{productClicksLoading?'Memuat...':'Terapkan'}}</button></form>
          <p v-if="productClicksError" role="alert" class="product-clicks-error">{{productClicksError}} <button type="button" class="ghost" :disabled="productClicksLoading" @click="loadProductClicks()">Coba lagi</button></p>
          <template v-if="productClicks?.summary.days">
            <div class="shopee-comparison-summary"><div><span>Total klik</span><strong>{{number(productClicks.summary.clicks)}}</strong></div><div><span>Rata-rata / hari berdata</span><strong>{{number(Math.round(productClicks.summary.average))}}</strong></div><div><span>{{productClicksInterval==='monthly'?'Bulan':'Hari'}} tertinggi · {{productClicksPeak()?.fullLabel}}</span><strong>{{number(productClicksPeak()?.clicks)}} klik</strong></div></div>
            <p class="product-clicks-period">{{holidayDateText(productClicks.from)}} – {{holidayDateText(productClicks.to)}} · {{number(productClicks.summary.days)}} hari berdata</p>
            <div class="shopee-comparison-scroll product-clicks-scroll"><div class="shopee-comparison-canvas" @mouseleave="productClicksSelected=null">
              <svg viewBox="0 0 860 280" role="img" :aria-label="'Grafik total klik produk Shopee per '+(productClicksInterval==='monthly'?'bulan':'hari')">
                <g class="shopee-comparison-grid"><g v-for="tick in productClicksTicks()" :key="tick.value"><line x1="72" x2="828" :y1="tick.y" :y2="tick.y"></line><text x="62" :y="tick.y+3" text-anchor="end">{{number(tick.value)}}</text></g></g>
                <text class="shopee-comparison-axis-title visitors" x="72" y="22">Klik produk</text><line class="shopee-comparison-axis" x1="72" x2="828" y1="222" y2="222"></line>
                <polyline v-for="(points,index) in productClicksPaths()" :key="'click-line-'+index" class="shopee-comparison-line" :points="points"></polyline>
                <g class="shopee-comparison-x-axis"><text v-for="tick in productClicksDateTicks()" :key="tick.index" :x="productClicksX(tick.index)" y="248" text-anchor="middle">{{tick.label}}</text></g>
                <g class="shopee-comparison-hover"><rect v-for="(item,index) in productClicksChartItems" :key="'click-hit-'+item.date" :x="productClicksZoneX(index)" :width="productClicksZoneWidth(index)" y="35" height="187" tabindex="0" role="button" :aria-label="item.fullLabel+': '+(item.clicks===null?'Data belum tersedia':number(item.clicks)+' klik')+(item.partial?' (sebagian bulan)':'')" @mouseenter="productClicksSelected=item" @click="productClicksSelected=item" @focus="productClicksSelected=item" @blur="productClicksSelected=null" @keydown.enter.prevent="productClicksSelected=item" @keydown.space.prevent="productClicksSelected=item" @keydown.escape="productClicksSelected=null"></rect></g>
              </svg>
              <div v-if="productClicksSelected" class="shopee-comparison-tooltip" :style="{left:productClicksTooltipLeft()+'%'}"><b>{{productClicksSelected.fullLabel}}</b><span>{{productClicksSelected.clicks===null?'Data belum tersedia':number(productClicksSelected.clicks)+' klik'}}</span><small v-if="productClicksInterval==='monthly'">{{productClicksSelected.partial?'Sebagian bulan · ':''}}{{productClicksSelected.days}} hari berdata</small></div>
            </div></div>
            <small class="shopee-comparison-note">Sumber: laporan harian Seller Centre. Grafik mencakup seluruh produk; rincian harian per SKU belum tersedia.<template v-if="productClicksInterval==='monthly'"> Klik dijumlahkan per bulan hanya dari tanggal dalam rentang pilihan. Bulan yang tidak lengkap ditandai di tooltip.</template><template v-if="productClicks.summary.missingDays"> {{number(productClicks.summary.missingDays)}} hari belum memiliki data<template v-if="productClicksInterval==='daily'"> dan ditampilkan sebagai jeda</template>.</template></small>
          </template>
          <div v-else class="shopee-comparison-empty" role="status">{{productClicksLoading?'Memuat data klik harian...':'Belum ada data klik pada rentang ini.'}}</div>
        </article>
        <boost-history :api="api"></boost-history>
        <product-traffic :api="api" :refresh-key="shopeeStats"></product-traffic>
        <template v-if="shopeeStats"><article class="panel shopee-page-hero"><div><span class="eyebrow">PRODUK & SKU</span><h2>Produk penggerak omzet</h2><p>Top SKU pada {{shopeeStats.meta.latestLabel}} berdasarkan laporan Seller Centre.</p></div><span class="shopee-source-badge">Top 5 menyumbang {{shopeePercent(shopeeStats.topProductsShare,1)}}</span></article>
        <article class="panel shopee-card"><div class="shopee-table-wrap"><table class="shopee-product-table"><thead><tr><th>Produk / SKU</th><th>Kontribusi</th><th>Omzet</th><th>Order atribusi</th><th>Unit</th><th>Konversi</th></tr></thead><tbody><tr v-for="product in shopeeStats.topProducts" :key="product.code"><td><b>{{product.name}}</b><small>{{product.code}}</small></td><td><span class="shopee-share"><i :style="{'--share':shopeeProductBar(product)+'%'}"></i>{{shopeePercent(product.share,1)}}</span></td><td>{{currency(product.sales)}}</td><td>{{number(product.orders)}}</td><td>{{number(product.units)}}</td><td>{{shopeePercent(product.conversion,2)}}</td></tr></tbody></table></div></article>
        <section class="shopee-page-grid"><article class="panel shopee-card"><div class="shopee-card-head"><div><h4>Sumber traffic produk</h4><p>Channel yang paling banyak menghasilkan penjualan halaman produk.</p></div></div><div class="shopee-traffic-list"><div v-for="source in shopeeStats.trafficSources" :key="source.name" class="shopee-traffic-row"><span>{{source.name}}</span><i><b :style="{width:shopeeTrafficBar(source)+'%'}"></b></i><strong>{{shopeePercent(source.share,1)}}</strong></div></div></article><article class="panel shopee-card"><div class="shopee-card-head"><div><h4>Arah stok</h4><p>Gunakan halaman Rekomendasi Stok untuk menggabungkan demand SKU dengan stok aktual.</p></div></div><button type="button" @click="go('stock')">Lihat rekomendasi stok →</button></article></section></template>
      </section>

      <section v-if="view==='profit'" class="content shopee-page" v-cloak>
        <article class="panel shopee-page-hero"><div><span class="eyebrow">PROFIT & LOSS</span><h2>Laba rugi bulanan</h2><p>Berbasis bulan order dibuat: omzet dikurangi HPP, fee marketplace, dan biaya operasional.</p></div><label class="profit-month">Bulan<input v-model="profitMonth" type="month" :max="analyticsMonthMax()" @change="loadProfitLoss"></label></article>
        <template v-if="profitLoss"><section class="shopee-kpis shopee-page-kpis"><article class="shopee-kpi"><span>Omzet {{profitLoss.label}}</span><strong>{{currency((profitLoss.revenue?.shopee||0)+(profitLoss.revenue?.tiktok||0))}}</strong><small>Shopee {{currency(profitLoss.revenue?.shopee)}} · TikTok {{currency(profitLoss.revenue?.tiktok)}}</small></article><article class="shopee-kpi"><span>Laba bersih</span><strong>{{currency(profitLoss.netProfit)}}</strong><small>Setelah HPP, fee, dan biaya manual</small></article><article class="shopee-kpi"><span>Margin laba bersih</span><strong>{{number(profitLoss.margin)}}%</strong><small>Dari total omzet</small></article><article class="shopee-kpi"><span>Payout escrow Shopee</span><strong>{{currency(profitLoss.payout)}}</strong><small>Cashflow, bukan pengurang laba</small></article></section>
        <p v-if="profitLoss.coverage?.missingUnits" class="profit-notice warning">{{number(profitLoss.coverage.missingUnits)}} unit belum memiliki HPP. Nilainya belum masuk biaya; isi HPP SKU di bawah.</p><p v-if="profitLoss.coverage?.estimatedUnits" class="profit-notice">{{number(profitLoss.coverage.estimatedUnits)}} unit historis memakai HPP aktif saat ini (estimasi).</p><p v-if="profitLoss.coverage?.escrowPercent<100" class="profit-notice warning">Escrow Shopee baru {{number(profitLoss.coverage.escrowPercent)}}% tersinkron. Fee Shopee mungkin belum lengkap.</p>
        <section class="shopee-page-grid"><article class="panel shopee-card"><div class="shopee-card-head"><div><h4>Rincian P&L</h4><p>{{profitLoss.label}} · payout ditampilkan terpisah sebagai cashflow.</p></div><button type="button" class="ghost" @click="syncProfitEscrow" :disabled="financeSyncing">{{financeSyncing?'Sync...':'Sync escrow'}}</button></div><div class="profit-lines"><div><span>Omzet Shopee</span><strong>{{currency(profitLoss.revenue?.shopee)}}</strong></div><div><span>Omzet TikTok</span><strong>{{currency(profitLoss.revenue?.tiktok)}}</strong></div><div class="deduction"><span>HPP produk</span><strong>− {{currency(profitLoss.cogs)}}</strong></div><div class="deduction"><span>Fee marketplace Shopee</span><strong>− {{currency(profitLoss.marketplaceFees)}}</strong></div><div class="deduction"><span>Biaya operasional manual</span><strong>− {{currency(profitExpenseTotal())}}</strong></div><div class="total"><span>Laba bersih</span><strong>{{currency(profitLoss.netProfit)}}</strong></div></div></article>
        <article class="panel shopee-card"><div class="shopee-card-head"><div><h4>Biaya bulanan</h4><p>Fee Shopee otomatis dari escrow dan tidak diisi di sini.</p></div></div><form class="profit-expenses" @submit.prevent="saveProfitExpenses"><label v-for="item in profitExpenseRows()" :key="item.key"><span>{{item.label}}</span><input v-model.number="profitExpenses[item.key]" min="0" step="1000" type="number"></label><button type="submit" :disabled="profitSaving">{{profitSaving?'Menyimpan...':'Simpan biaya'}}</button></form></article></section>
        <section class="shopee-page-grid"><article class="panel shopee-card"><div class="shopee-card-head"><div><h4>HPP kategori produk</h4><p>Jurnal, loose leaf, binder, dan sampul memakai HPP kategori.</p></div></div><div class="shopee-table-wrap"><table class="shopee-product-table profit-cost-table"><thead><tr><th>Kategori</th><th>HPP per unit</th><th></th></tr></thead><tbody><tr v-for="item in profitCosts.categories" :key="item.key"><td><b>{{item.label}}</b></td><td><input v-model.number="profitCostDrafts[item.key]" min="0" step="1000" type="number"></td><td><button type="button" class="ghost" :disabled="profitSaving" @click="saveProfitCost(item.key)">Simpan</button></td></tr></tbody></table></div></article><article class="panel shopee-card"><div class="shopee-card-head"><div><h4>HPP sticker per SKU</h4><p>Setiap desain sticker dapat memiliki modal sendiri.</p></div></div><div class="shopee-table-wrap"><table class="shopee-product-table profit-cost-table"><thead><tr><th>Sticker / SKU</th><th>HPP per unit</th><th></th></tr></thead><tbody><tr v-for="item in profitCosts.stickers" :key="item.key"><td><b>{{item.product_name}}</b><small>{{item.sku_id}} · {{item.variation_name}}</small></td><td><input v-model.number="profitCostDrafts[item.key]" min="0" step="1000" type="number"></td><td><button type="button" class="ghost" :disabled="profitSaving" @click="saveProfitCost(item.key)">Simpan</button></td></tr></tbody></table></div></article></section>
        <article class="panel shopee-card"><div class="shopee-card-head"><div><h4>12 bulan terakhir</h4><p>Ringkasan omzet, total biaya, dan laba bersih per bulan (terbaru lebih dulu).</p></div></div><div class="shopee-table-wrap"><table class="shopee-product-table"><thead><tr><th>Bulan</th><th>Omzet</th><th>Total biaya</th><th>Laba bersih</th><th>Margin</th></tr></thead><tbody><tr v-for="item in profitLoss.history" :key="item.month"><td><b>{{item.label}}</b></td><td>{{currency(item.revenue)}}</td><td>{{currency(item.totalCost)}}</td><td>{{currency(item.netProfit)}}</td><td>{{number(item.margin)}}%</td></tr></tbody></table></div></article></template>
        <div v-else-if="profitLoading" class="analytics-empty">Memuat laporan P&L…</div>
      </section>

      <section v-if="view==='growth'" class="content shopee-page" v-cloak>
        <template v-if="shopeeStats"><article class="panel shopee-page-hero"><div><span class="eyebrow">IKLAN & PERTUMBUHAN</span><h2>Efektivitas akuisisi</h2><p>{{shopeeGrowth?.periodLabel||shopeeStats.meta.latestLabel}} · attribution antar-channel dapat saling tumpang tindih.</p></div></article>
        <div class="shopee-date-controls shopee-growth-date-controls"><label><span>Dari</span><input v-model="shopeeGrowthFrom" type="date" @click="openDatePicker($event)" :min="shopeeGrowth?.minDate||shopeeStats.meta.periodStart" :max="shopeeGrowth?.maxDate||shopeeStats.meta.periodEnd"></label><label><span>Sampai</span><input v-model="shopeeGrowthTo" type="date" @click="openDatePicker($event)" :min="shopeeGrowth?.minDate||shopeeStats.meta.periodStart" :max="shopeeGrowth?.maxDate||shopeeStats.meta.periodEnd"></label><button type="button" :disabled="shopeeGrowthLoading" @click="loadShopeeGrowth()">{{shopeeGrowthLoading?'Memuat...':'Terapkan'}}</button></div>
        <section v-if="shopeeGrowth" class="shopee-kpis shopee-page-kpis"><article class="shopee-kpi"><span>Omzet iklan</span><strong>{{currency(shopeeGrowth.ads.sales)}}</strong><small>{{shopeeGrowth.ads.name}}</small></article><article class="shopee-kpi"><span>Belanja iklan</span><strong>{{currency(shopeeGrowth.ads.spend)}}</strong><small>{{number(shopeeGrowth.ads.impressions)}} impresi</small></article><article class="shopee-kpi"><span>ROAS</span><strong>{{number(shopeeGrowth.ads.roas)}}×</strong><small>{{number(shopeeGrowth.ads.orders)}} order atribusi</small></article><article class="shopee-kpi"><span>Konversi iklan</span><strong>{{shopeePercent(shopeeGrowth.ads.conversion,2)}}</strong><small>Berbasis laporan iklan</small></article></section>
        <small v-if="shopeeGrowth?.hasAdsData" class="shopee-growth-method">Agregat iklan hanya mencakup bulan dengan belanja iklan tercatat.</small>
        <article class="panel shopee-card shopee-growth-chart"><div class="shopee-card-head"><div><h4>Performa harian</h4><p>Omzet dan pengunjung mengikuti rentang tanggal di atas. Data iklan tersedia per bulan, sehingga tidak diplot harian.</p></div></div><div v-if="shopeeComparison" class="shopee-comparison-summary"><div><span>Total pendapatan</span><strong>{{currency(shopeeComparison.summary.sales)}}</strong></div><div><span>Akumulasi pengunjung</span><strong>{{number(shopeeComparison.summary.visitors)}}</strong></div><div><span>Belanja iklan</span><strong>{{currency(shopeeGrowth?.ads.spend)}}</strong></div></div><div v-if="shopeeComparison" class="shopee-comparison-legend"><span class="sales">Pendapatan</span><span class="visitors">Pengunjung</span><small>Tiap hari</small></div><div v-if="shopeeComparison?.items?.length" class="shopee-comparison-scroll"><div class="shopee-comparison-canvas"><svg viewBox="0 0 860 290" role="img" aria-label="Grafik harian pendapatan dan pengunjung Shopee"><g class="shopee-comparison-grid"><g v-for="tick in shopeeChartTicks('sales')" :key="'growth-sales-'+tick.ratio"><line :x1="shopeeChartLeft()" :y1="tick.y" :x2="shopeeChartRight()" :y2="tick.y"></line><text :x="shopeeChartLeft()-9" :y="tick.y+3" text-anchor="end">{{shopeeChartCurrencyTick(tick.value)}}</text></g></g><g class="shopee-comparison-right-axis"><text v-for="tick in shopeeChartTicks('visitors')" :key="'growth-visitor-'+tick.ratio" :x="shopeeChartRight()+9" :y="tick.y+3">{{number(Math.round(tick.value))}}</text></g><line class="shopee-comparison-axis" :x1="shopeeChartLeft()" y1="225" :x2="shopeeChartRight()" y2="225"></line><g class="shopee-comparison-bars"><rect v-for="(item,index) in shopeeComparison.items" :key="'growth-bar-'+item.date" :x="shopeeChartX(index)-shopeeChartBarWidth()/2" :y="shopeeChartSalesY(item.sales)" :width="shopeeChartBarWidth()" :height="225-shopeeChartSalesY(item.sales)" :rx="Math.min(4,shopeeChartBarWidth()/2)"><title>{{item.fullLabel}}: {{shopeeComparisonDetail(item)}}</title></rect></g><polyline class="shopee-comparison-line" :points="shopeeChartVisitorPoints()"></polyline><g v-if="shopeeComparison.items.length<=90" class="shopee-comparison-points"><circle v-for="(item,index) in shopeeComparison.items" :key="'growth-point-'+item.date" :cx="shopeeChartX(index)" :cy="shopeeChartVisitorY(item.visitors)" r="4"><title>{{item.fullLabel}}: {{number(item.visitors)}} pengunjung</title></circle></g><g class="shopee-comparison-x-axis"><g v-for="tick in shopeeChartDateTicks()" :key="'growth-date-'+tick.index"><line :x1="shopeeChartX(tick.index)" y1="225" :x2="shopeeChartX(tick.index)" y2="230"></line><text :x="shopeeChartX(tick.index)" y="244" text-anchor="middle">{{tick.label}}</text></g></g><g class="shopee-comparison-hover"><rect v-for="(item,index) in shopeeComparison.items" :key="'growth-zone-'+item.date" :x="shopeeChartZoneX(index)" y="28" :width="shopeeChartZoneWidth()" height="197" @mouseenter="shopeeComparisonSelected=item" @click="shopeeComparisonSelected=item"><title>{{item.fullLabel}}: {{shopeeComparisonDetail(item)}}</title></rect></g><text class="shopee-comparison-axis-title" :x="shopeeChartLeft()" y="17">Pendapatan</text><text class="shopee-comparison-axis-title visitors" :x="shopeeChartRight()" y="17" text-anchor="end">Pengunjung</text></svg><div v-if="shopeeComparisonSelected" class="shopee-comparison-tooltip" :style="{left:shopeeChartTooltipPercent(shopeeComparisonSelected)+'%'}"><b>{{shopeeComparisonSelected.fullLabel}}</b><span>{{currency(shopeeComparisonSelected.sales)}} pendapatan</span><span>{{number(shopeeComparisonSelected.visitors)}} pengunjung</span><small>{{currency(shopeeComparisonSelected.salesPerVisitor)}} / pengunjung</small></div></div></div><div v-else-if="shopeeComparisonLoading" class="shopee-comparison-empty">Memuat grafik harian...</div><div v-else class="shopee-comparison-empty">Tidak ada data harian pada rentang ini.</div></article>
        <p v-if="shopeeGrowth&&!shopeeGrowth.hasAdsData" class="shopee-growth-notice">Belum ada laporan iklan untuk rentang ini. Data funnel toko tetap tersedia di bawah.</p>
        <section v-if="shopeeGrowth" class="shopee-page-grid"><article class="panel shopee-card"><div class="shopee-card-head"><div><h4>Atribusi channel</h4><p>Akumulasi kontribusi penjualan pada rentang terpilih.</p></div></div><div v-if="shopeeGrowth.attribution.length" class="attribution-list"><div v-for="channel in shopeeGrowth.attribution" :key="channel.name"><span>{{channel.name}}</span><strong>{{currency(channel.sales)}}</strong></div></div><p v-else class="shopee-growth-empty">Belum ada data atribusi channel pada rentang ini.</p></article><article class="panel shopee-card"><div class="shopee-card-head"><div><h4>Funnel toko</h4><p>Traffic dan kualitas konversi pada rentang terpilih.</p></div></div><div class="cashflow-summary"><div><span>Pengunjung</span><strong>{{number(shopeeGrowth.funnel.visitors)}}</strong></div><div><span>Klik</span><strong>{{number(shopeeGrowth.funnel.clicks)}}</strong></div><div><span>Konversi</span><strong>{{shopeePercent(shopeeGrowth.funnel.conversion,2)}}</strong></div></div></article></section></template>
      </section>

      <section v-if="view==='orders'" class="content">
        <div class="toolbar search-toolbar">
<div class="search">⌕<input v-model="query" @input="debouncedLoad" placeholder="Cari Order SN, No. Resi, pembeli, atau produk…">
</div>
<div class="order-filter-navigation" aria-label="Filter order">
<div class="filters">
<button v-for="f in orderFilters" :class="{active:filter===f.id}" :disabled="loading" @click="changeOrderFilter(f.id)">{{ loading&&filter===f.id ? 'Memuat…' : f.label }}</button>
</div>
<div class="filters shipping-due-filter" aria-label="Filter target pengiriman">
<button :class="{active:shippingFilter==='all'}" :disabled="loading" @click="changeShippingFilter('all')">Semua</button>
<button :class="{active:shippingFilter==='due_today'}" :disabled="loading" @click="changeShippingFilter('due_today')">{{shippingTargetButtonLabel()}}</button>
</div>
<div class="filters paper-order-filters" aria-label="Filter jenis kertas">
<button v-for="f in paperFilters" :class="{active:paperFilter===f.id}" :disabled="loading" @click="changePaperFilter(f.id)">{{f.label}}</button>
</div>
<details v-if="courierFilters.length" class="courier-filter">
<summary>Kurir <span>{{courierFilterLabel()}}</span></summary>
<div class="courier-filter-options">
<label v-for="group in courierFilterGroups()" :key="group.brand"><input type="checkbox" :checked="courierBrandSelected(group)" @change="toggleCourierBrand(group,$event.target.checked)">{{group.brand}}</label>
</div>
</details>
</div>
<div class="order-toolbar-actions" aria-label="Aksi order">
<button class="ghost marketplace-sync-button" @click="openPaperbellPrint">Cetak Paperbell</button>
<button class="ghost marketplace-sync-button manual-order-add-button" @click="openManualOrder">+ Tambah order cetak</button>
<button class="ghost marketplace-sync-button" :disabled="loading" @click="openRandomPrint">? Cetak Random Pages</button>
<button class="ghost marketplace-sync-button" @click="queue('shopee_sync','')" :disabled="busy">↻ Sync Shopee</button>
<button class="ghost marketplace-sync-button" @click="queue('tiktok_sync','')" :disabled="busy">↻ Sync TikTok</button>
</div>
</div>
        <section v-if="pageData.shippingSummary" class="shipping-today-summary" :class="{'is-complete':pageData.shippingSummary.total>0&&pageData.shippingSummary.unprinted===0}" aria-live="polite">
          <div class="shipping-summary-main">
            <span class="shipping-summary-icon" aria-hidden="true">▤</span>
            <div>
              <span v-if="pageData.shippingSummary.period==='next'" class="eyebrow">TARGET KIRIM BERIKUTNYA · {{holidayDateText(pageData.shippingSummary.date)}}</span>
              <span v-else class="eyebrow">TARGET KIRIM HARI INI</span>
              <h3 v-if="pageData.shippingSummary.total">Sisa <strong>{{number(pageData.shippingSummary.unprinted)}}</strong> order belum tercetak dari total <strong>{{number(pageData.shippingSummary.total)}}</strong> order</h3>
              <h3 v-else>{{pageData.shippingSummary.period==='next'?'Belum ada order untuk target berikutnya':'Tidak ada target pengiriman hari ini'}}</h3>
              <p v-if="pageData.shippingSummary.rollover==='complete'">Target hari ini selesai 100% · {{number(pageData.shippingSummary.todayTotal)}} order</p>
              <p v-else-if="pageData.shippingSummary.rollover==='non_workday'">Hari ini bukan hari operasional.</p>
              <p v-else-if="pageData.shippingSummary.total">{{number(pageData.shippingSummary.printed)}} order sudah selesai dicetak</p>
              <p v-else>Minggu dan tanggal libur tidak dihitung sebagai hari kirim.</p>
            </div>
          </div>
          <div v-if="pageData.shippingSummary.total" class="shipping-summary-progress">
            <div class="shipping-progress-row order-progress">
              <span><b>Order</b> {{number(pageData.shippingSummary.printed)}} / {{number(pageData.shippingSummary.total)}}</span>
              <span class="shipping-progress-track"><i :style="{width:shippingOrderProgress(pageData.shippingSummary)+'%'}"></i></span>
              <strong>{{shippingOrderProgress(pageData.shippingSummary)}}%</strong>
            </div>
            <div class="shipping-progress-row item-progress">
              <span><b>Item</b> {{number(pageData.shippingSummary.item_printed)}} / {{number(pageData.shippingSummary.item_total)}}</span>
              <span class="shipping-progress-track"><i :style="{width:shippingPrintProgress(pageData.shippingSummary)+'%'}"></i></span>
              <strong>{{shippingPrintProgress(pageData.shippingSummary)}}%</strong>
            </div>
          </div>
        </section>
        <div v-if="syncSummary" class="sync-result-box" :class="{warning:syncSummary.cancel_requests?.length}">
<div>
<b>Hasil Sync {{syncSummary.marketplace}}</b>
<span>{{syncSummary.new_orders}} order baru dari {{syncSummary.orders}} order diperiksa · {{syncSummary.labels_queued||0}} resi masuk antrean async</span>
</div>
<p v-if="syncSummary.cancel_requests?.length">
<strong>Permintaan cancel:</strong> {{syncSummary.cancel_requests.slice(0,8).join(', ')}}<span v-if="syncSummary.cancel_requests.length>8"> +{{syncSummary.cancel_requests.length-8}} lainnya</span>
</p>
<p v-else>Tidak ada permintaan cancel.</p>
</div>
        <transition-group name="delete-list" tag="div" class="order-groups">
<div v-if="loading" key="orders-loading" class="panel empty">Memuat data…</div>
<div v-else-if="!pageData.items?.length" key="orders-empty" class="panel empty">Tidak ada order ditemukan.</div>
<article v-for="row in pageData.items" :key="row.order_sn" class="panel order-group">
<header class="order-group-head">
<div>
<span class="eyebrow">ORDER</span>
<h3>{{row.order_sn}}</h3>
<p class="customer-identity-line">
<button class="customer-history-link" @click="openCustomerHistory(row.buyer_username)">{{row.buyer_username||'Tanpa nama pembeli'}}</button>
<span v-if="row.loyalty" class="customer-loyalty-badges">
<span v-if="row.loyalty.primary" class="loyalty-badge loyalty-primary" :class="'loyalty-'+row.loyalty.primary.key" tabindex="0" :aria-label="row.loyalty.primary.title+': '+row.loyalty.primary.tooltipDetail">
<span aria-hidden="true">{{row.loyalty.primary.icon}}</span> {{row.loyalty.primary.label}}
<span class="loyalty-tooltip" role="tooltip"><strong>{{row.loyalty.primary.icon}} {{row.loyalty.primary.title}}</strong><span>{{row.loyalty.primary.description}}</span><small>{{row.loyalty.primary.tooltipDetail}}</small></span>
</span>
<span v-for="badge in row.loyalty.secondary" :key="badge.key" class="loyalty-badge loyalty-secondary" :class="'loyalty-'+badge.key" tabindex="0" :aria-label="badge.title+': '+badge.tooltipDetail">
<span aria-hidden="true">{{badge.icon}}</span> {{badge.label}}
<span class="loyalty-tooltip" role="tooltip"><strong>{{badge.icon}} {{badge.title}}</strong><small>{{badge.tooltipDetail}}</small></span>
</span>
</span>
<span class="customer-order-date">· {{row.createdText}}</span></p>
<p v-if="row.unprinted_lines==0&&row.printed_at" class="printed-update-time">Dipindahkan ke Sudah Dicetak: {{timeText(row.printed_at)}}</p>
<p v-if="isCourierPrintBlocked(row)" class="courier-print-warning" role="alert">{{row.courier_print_warning}}</p>
</div>
<div class="order-group-overview-actions">
<div class="order-group-status">
<span class="badge" :class="isCancelledOrder(row)?'red':'gray'">{{isCancelledOrder(row)?'Cancel':row.status}}</span>
<span v-if="row.shipping_due_today" class="shipping-due-badge">{{shippingDueBadgeText()}}</span>
<span v-if="!isCancelledOrder(row)" class="badge" :class="row.unprinted_lines>0?'amber':'green'">{{row.unprinted_lines>0?row.unprinted_lines+' belum tercetak':'Cetak selesai'}}</span>
</div>
<button class="print-all-order-button" :disabled="row.items_loading||row.printing_all||!printableOrderCount(row)" @click="printAllOrder(row)">{{row.items_loading?'Memuat item…':(row.printing_all?'Mengantrekan…':('Cetak semua'+(printableOrderCount(row)?' ('+printableOrderCount(row)+')':'')))}}</button>
</div>
<p v-if="row.customer_note&&!row.order_sn.startsWith('RANDOM-')" class="customer-note-text">Catatan: {{row.customer_note}}</p>
</header>
<p v-if="isCancelledOrder(row)" class="text-error">Order dibatalkan. Data order dan riwayat cetak tetap tersimpan.</p>
<section v-if="isMarketplaceOrder(row)" class="order-resi-panel" :class="{'is-ready':row.has_label_pdf,'is-printed':row.resi_printed}">
<div class="order-resi-info">
<span class="order-resi-icon" aria-hidden="true">▧</span>
<div>
<span class="eyebrow">RESI PENGIRIMAN</span>
<b class="order-resi-number">{{row.tracking_number||'Nomor resi belum tersedia'}}</b>
<div class="order-resi-badges">
<span class="badge" :class="labelFetchBadgeClass(row)" :title="row.label_fetch_error||row.label_fetch_message||''">{{labelFetchBadgeText(row)}}</span>
<span class="badge" :class="row.resi_printed?'green':'amber'">{{row.resi_printed?'Sudah tercetak':'Belum tercetak'}}</span>
</div>
</div>
</div>
<div class="order-resi-controls">
<label v-if="row.has_label_pdf">Printer resi<select v-model="row.label_printer" aria-label="Printer resi"><option value="">Pilih printer…</option><option v-for="printer in (pageData.labelPrinters||pageData.printers)" :value="printer">{{printer}}</option></select></label>
<div class="order-resi-actions">
<button class="ghost" :disabled="isCancelledOrder(row)||row.label_fetching||(labelFetchActive(row)&&!labelFetchRetryWaiting(row))" :title="row.label_fetch_error||row.label_fetch_message||''" @click="labelFetchRetryWaiting(row)?retryLabelNow(row):fetchOrderLabel(row)">{{labelFetchButtonText(row)}}</button>
<button v-if="row.has_label_pdf" class="ghost" @click="openOrderLabel(row)">Buka PDF</button>
<button v-if="row.has_label_pdf" :disabled="isCourierPrintBlocked(row)||isCancelledOrder(row)||!row.label_printer||row.label_printing" @click="printOrderLabel(row)">{{row.label_printing?'Mengantre…':'Cetak resi'}}</button>
</div>
</div>
</section>
<div class="grouped-items">
<div v-if="row.items_loading" class="order-items-loading" role="status" aria-live="polite">
<span class="order-items-spinner" aria-hidden="true"></span>
<div><b>Memuat item order…</b><small>Detail dan pengaturan cetak sedang disiapkan.</small></div>
</div>
<div v-else-if="row.items_error" class="order-items-error">
<div><b>Item belum berhasil dimuat</b><small>{{row.items_error}}</small></div>
<button class="ghost" @click="loadOrderItems([row])">Coba lagi</button>
</div>
<article v-for="line in row.items" :key="line.id" class="inline-print-item" :class="{'six-hole-item':isSixHole(line),'is-status-changing':line.marking_printed}">
<div class="inline-item-main">
<button v-if="!row.order_sn.startsWith('TIKTOK:')&&isMarketplaceOrder(row)" type="button" class="order-item-thumbnail-button" :aria-label="'Perbesar gambar '+(line.model_name||line.item_name)" title="Klik untuk memperbesar gambar" @click="openOrderImage(line)"><img class="order-item-thumbnail" :src="'api.php?action=order_thumbnail&v=2&line_id='+line.id" :alt="line.model_name||line.item_name" loading="lazy" @error="$event.target.parentElement.style.display='none'"></button>
<b>{{line.item_name||line.model_name||line.sku_id}}</b>
<small>{{line.model_name||'-'}}</small>
<span v-if="line.print_options?.paper==='A5'||line.print_options?.paper==='B5'" class="paper-size-indicator" :class="line.print_options.paper==='B5'?'paper-b5':'paper-a5'" :title="'Ukuran kertas '+line.print_options.paper">
<i aria-hidden="true"></i>{{line.print_options.paper==='B5'?'B5 JIS':'A5'}}
</span>
<span v-if="isSixHole(line)" class="six-hole-alert">6 LUBANG</span>
<small>SKU ID: {{line.sku_id||'-'}}</small>
<button v-if="line.has_pdf" class="link detail-pdf-link" @click="openProductPdf(line.id,line.file_name)">Buka PDF: {{line.file_name}} ↗</button>
<small v-else class="text-error">{{line.print_reason}}</small>
</div>
<div class="inline-item-summary">
<b>{{line.qty}} pcs</b>
<span class="badge" :class="itemPrintActive(line)?'blue':(line.printed?'green':(line.print_ready?'amber':'red'))">{{itemPrintActive(line)?'Dalam antrean':(line.printed?'Tercetak':(line.print_ready?'Belum dicetak':'Tidak siap'))}}</span>
<small v-if="line.printed&&line.printed_at">Dicetak {{timeText(line.printed_at)}}</small>
<small v-if="line.printed_odd||line.printed_even">Ganjil {{line.printed_odd?'✓':'—'}} · Genap {{line.printed_even?'✓':'—'}}</small>
</div>
<label class="inline-printer">Printer<select v-model="line.selected_printer" :disabled="!line.print_ready||itemPrintActive(line)||line.print_options.manual_profile">
<option value="">Pilih printer…</option>
<option v-for="printer in pageData.printers" :value="printer">{{printer}}</option>
</select>
<small v-if="!line.printer_available&&line.default_printer" class="text-warning">Default mapping tidak tersedia</small>
</label>
<div class="inline-item-actions">
<button class="inline-print-button" :class="{ghost:line.printed}" :disabled="isCourierPrintBlocked(row)||!line.print_ready||!line.selected_printer||itemPrintActive(line)" @click="printItem(line)">{{line.queueing?'Mengantre…':(itemPrintActive(line)?'Dalam antrean…':(line.print_options.manual_profile?(manualSession(line)?'Lihat sesi manual':(line.printed&&filter==='printed'?'Cetak ulang':'Mulai cetak manual')):(line.printed?'Cetak ulang':'Cetak item')))}}</button>
<button class="ghost mark-printed-button" :class="{revert:line.printed}" :disabled="isCancelledOrder(row)||line.marking_printed" @click="setOrderItemPrinted(line,!line.printed)">{{line.marking_printed?'Menyimpan…':(line.printed?'Belum tercetak':'Sudah dicetak')}}</button>
<button v-if="!line.printed&&line.has_inventory" class="ghost inventory-use-button" :disabled="isCancelledOrder(row)||line.inventoryUsing" :title="'Sesuai varian: '+line.inventory_ready_qty+'; belum dilubangi: '+line.inventory_unpunched_qty" @click="useInventory(line)">{{line.inventoryUsing?'Memproses…':('Gunakan inventory ('+line.inventory_qty+')')}}</button>
<small v-if="!line.printed&&line.inventory_unpunched_qty>0">{{line.inventory_ready_qty}} pak sesuai varian + {{line.inventory_unpunched_qty}} pak belum dilubangi (stok bersama)</small>
</div>
<div v-if="line.print_options.manual_profile" class="personal-manual-note"><span>Cetak manual 2 tahap <span class="personal-manual-meta">· Personal 95 × 171 mm</span></span><button v-if="manualSession(line)" class="ghost" @click="openQueuePanel">Lihat sesi</button></div>
<details v-if="line.print_options.manual_profile&&line.printed&&filter==='printed'" class="advanced-print inline-advanced">
<summary>Pengaturan cetak item</summary>
<div class="print-options-grid">
<label>Halaman dari<input type="number" min="1" max="60" step="1" v-model.number="line.print_options.page_from" :disabled="itemPrintActive(line)"></label>
<label>Sampai<input type="number" min="1" max="60" step="1" v-model.number="line.print_options.page_to" :disabled="itemPrintActive(line)"></label>
<label>Alasan cetak pengganti<input maxlength="255" v-model.trim="line.print_options.replacement_note" :disabled="itemPrintActive(line)" placeholder="Salah cetak"></label>
</div>
<p class="personal-manual-note">Isi halaman 1–16 untuk mengganti 8 lembar pertama, lalu klik Cetak ulang. Halaman selalu dicetak berpasangan depan–belakang; rentang akan diperluas ke lembar utuh. Satu pak per penggantian, genap → balik kertas → ganjil.</p>
</details>
<details v-if="!line.print_options.manual_profile" class="advanced-print inline-advanced">
<summary>Pengaturan cetak item</summary>
<div class="print-options-grid">
<label>Halaman dari<input type="number" min="1" v-model.number="line.print_options.page_from" :disabled="itemPrintActive(line)">
</label>
<label>Sampai<input type="number" min="0" v-model.number="line.print_options.page_to" :disabled="itemPrintActive(line)">
<small>0 = akhir PDF</small>
</label>
<label>Pilihan halaman<select v-model="line.print_options.parity" :disabled="itemPrintActive(line)" @change="normalizePrintSide(line)">
<option value="all">Semua halaman</option>
<option value="odd">Ganjil saja</option>
<option value="even">Genap saja</option>
</select>
</label>
<label>Sisi cetak<select v-model="line.print_options.duplex" :disabled="itemPrintActive(line)||line.print_options.parity!=='all'">
<option value="simplex">Simplex / satu sisi</option>
<option value="duplexlong">Duplex sisi panjang</option>
<option value="duplexshort">Duplex sisi pendek</option>
</select>
</label>
<label>Ukuran kertas<select v-model="line.print_options.paper" :disabled="itemPrintActive(line)">
<option value="DEFAULT">Default / ikuti driver</option>
<option value="A4">A4</option>
<option value="A5">A5</option>
<option value="A6">A6</option>
<option value="PERSONAL">Personal 95 × 171 mm</option>
<option value="B5">B5 JIS</option>
</select>
</label>
<label>Copies total<input type="number" min="1" max="99" v-model.number="line.print_options.copies" :disabled="itemPrintActive(line)">
</label>
</div>
</details>
</article>
</div>
</article>
<pagination key="orders-pagination" :data="pageData" @change="p=>{page=p;loadOrders()}"/>
</transition-group>
        <div v-if="manualOrder.open" class="modal-backdrop" @click.self="manualOrder.open=false">
<section class="modal-card manual-order-modal">
<div class="modal-head"><div><span class="eyebrow">ORDER MANUAL</span><h2>Tambah order untuk dicetak</h2><p>Pilih satu atau beberapa PDF produk dari Data Mapping.</p></div><button class="icon-button" @click="manualOrder.open=false">×</button></div>
<div class="manual-order-body">
<label class="manual-order-search-label">Cari Data Mapping
<div class="manual-order-search"><input v-model="manualOrder.query" @input="searchManualOrderMappings" placeholder="Cari SKU, nama produk, variasi, atau file PDF…"><span v-if="manualOrder.loading">Mencari…</span></div>
</label>
<div v-if="manualOrder.suggestions.length" class="manual-order-suggestions">
<button v-for="item in manualOrder.suggestions" :key="item.id" @click="addManualOrderItem(item)"><span><b>{{item.sku_id||item.parent_sku||'-'}} · {{item.product_name}}</b><small>{{item.variation_name||'-'}} · {{item.file_name}}</small></span><strong>Tambah</strong></button>
</div>
<div v-else-if="!manualOrder.loading&&!manualOrder.items.length" class="manual-order-empty">Ketik kata kunci atau pilih dari mapping terbaru.</div>
<div v-if="manualOrder.items.length" class="manual-order-selected">
<h3>Item order ({{manualOrder.items.length}})</h3>
<article v-for="(item,index) in manualOrder.items" :key="item.mapping_id"><div><b>{{item.product_name}}</b><small>{{item.sku_id}} · {{item.variation_name||item.file_name}}</small></div><label>Qty<input type="number" min="1" max="999" v-model.number="item.qty"></label><button class="danger-button" @click="removeManualOrderItem(index)">Hapus</button></article>
</div>
<label class="manual-order-note">Catatan opsional<textarea v-model="manualOrder.note" maxlength="500" placeholder="Contoh: cetak untuk stok toko"></textarea></label>
</div>
<div class="manual-order-footer"><button class="ghost" @click="manualOrder.open=false">Batal</button><button :disabled="!manualOrder.items.length||manualOrder.saving" @click="createManualOrder">{{manualOrder.saving?'Menyimpan…':'Buat order cetak'}}</button></div>
</section>
</div>
        <div v-if="paperbellPrint.open" class="modal-backdrop" @click.self="!paperbellPrint.printing&&(paperbellPrint.open=false)">
<section class="modal-card random-print-modal" role="dialog" aria-modal="true" aria-labelledby="paperbell-print-title">
<div class="modal-head"><div><span class="eyebrow">PAPERBELL</span><h2 id="paperbell-print-title">Cetak Paperbell</h2><p>Paperbell {{paperbellPrint.paper}}.pdf · Kualitas normal</p></div><button class="icon-button" aria-label="Tutup" :disabled="paperbellPrint.printing" @click="paperbellPrint.open=false">×</button></div>
<form @submit.prevent="printPaperbell">
<div class="random-print-body"><div class="random-print-grid">
<label>Printer<select v-model="paperbellPrint.printer" required :disabled="paperbellPrint.loading||paperbellPrint.printing"><option value="" disabled>{{paperbellPrint.loading?'Memuat printer…':'Pilih printer'}}</option><option v-for="printer in paperbellPrint.printers" :key="printer" :value="printer">{{printer}}</option></select></label>
<label>Jumlah lembar<input type="number" min="1" max="999" step="1" required v-model.number="paperbellPrint.copies" :disabled="paperbellPrint.printing"></label>
<label>Ukuran kertas<select v-model="paperbellPrint.paper" :disabled="paperbellPrint.printing"><option>A5</option><option value="B5">B5 JIS</option></select></label>
<label>Jenis kartu<select v-model="paperbellPrint.page" :disabled="paperbellPrint.printing"><option value="2">Kartu Paperbell</option><option value="3">Kartu Isi Pack</option></select></label>
</div><p class="random-print-hint">Total {{paperbellPrint.copies}} lembar. Dicetak satu sisi dengan kualitas normal. Siapkan kertas sesuai ukuran yang dipilih.</p></div>
<div class="manual-order-footer"><button type="button" class="ghost" :disabled="paperbellPrint.printing" @click="paperbellPrint.open=false">Batal</button><button type="submit" :disabled="paperbellPrint.loading||paperbellPrint.printing||!paperbellPrint.printer">{{paperbellPrint.printing?'Mengirim…':'Cetak'}}</button></div>
</form></section></div>
        <div v-if="randomPrint.open" class="modal-backdrop" @click.self="randomPrint.open=false">
<section class="modal-card random-print-modal">
<div class="modal-head"><div><span class="eyebrow">RANDOM PAGES</span><h2>Cetak Random Pages</h2><p>Pilih sumber halaman dan pengaturan cetaknya.</p></div><button class="icon-button" @click="randomPrint.open=false">×</button></div>
<div class="random-print-body">
<div class="random-print-grid">
<label>Mode<select v-model="randomPrint.mode"><option value="planner">Planner — 1 halaman per PDF</option><option value="loose">Loose Leaf — pasangan ganjil/genap</option></select></label>
<label>Ukuran kertas<select v-model="randomPrint.paper"><option>A5</option><option value="B5">B5 JIS</option></select></label>
<label>Jumlah PDF sumber<input type="number" min="1" max="100" v-model.number="randomPrint.count"></label>
</div>
<label class="random-print-exclude">Exclude produk<textarea v-model="randomPrint.exclude" placeholder="Pisahkan dengan koma atau baris baru"></textarea><small>SKU, produk, atau variasi yang cocok tidak akan dipilih.</small></label>
<p class="random-print-hint">Hasil akan ditambahkan sebagai order baru dengan nomor RANDOM-…. Printer dan pengaturan cetak dapat dipilih dari item order setelah PDF selesai dibuat.</p>
</div>
<div class="manual-order-footer"><button class="ghost" @click="randomPrint.open=false">Batal</button><button :disabled="randomPrint.printing" @click="generateRandomFromPopup">{{randomPrint.printing?'Membuat PDF…':'Buat Random Pages'}}</button></div>
</section>
</div>
      </section>

      <section v-if="view==='server-health'" class="content server-health-page">
        <article v-if="serverHealth" class="panel health-overview" :class="serverHealth.status">
          <div><span class="eyebrow">{{(serverHealth.platform||'SERVER')+' HOST'}}</span><h2>Server Health</h2><p>Data dikumpulkan di server dan di-cache selama satu menit.</p></div>
          <strong class="health-badge" :class="serverHealth.status">{{healthStatus(serverHealth.status)}}</strong>
        </article>
        <p v-else class="health-empty">Memuat metrik server…</p>
        <template v-if="serverHealth">
          <p v-if="serverHealth.collector_error" class="health-notice">{{serverHealth.collector_error}}</p>
          <section class="health-metrics">
            <article class="panel health-card"><span>CPU</span><strong>{{healthPercent(serverHealth.cpu_percent)}}</strong><small>Temperatur: {{serverHealth.cpu_temperature===null?'N/A':serverHealth.cpu_temperature+'°C'}}</small></article>
            <article class="panel health-card"><span>Memory</span><strong>{{healthPercent(serverHealth.memory_usage_percent)}}</strong><small>{{bytes(serverHealth.memory_used_bytes)}} / {{bytes(serverHealth.memory_total_bytes)}} · bebas {{bytes(serverHealth.memory_free_bytes)}}</small></article>
            <article class="panel health-card"><span>Uptime</span><strong class="health-uptime">{{uptimeText(serverHealth.uptime_seconds)}}</strong><small>{{serverHealth.hostname||'N/A'}}</small></article>
          </section>
          <article class="panel health-storage"><div class="panel-head"><div><h3>Storage</h3><p>Kapasitas seluruh drive lokal/fixed.</p></div></div><div class="health-disk-grid"><div v-for="disk in serverHealth.disks||[]" :key="disk.letter" class="health-disk"><div><b>{{disk.letter}}</b><strong>{{healthPercent(disk.usage_percent)}}</strong></div><i><em :style="{width:Math.min(100,Number(disk.usage_percent)||0)+'%'}"></em></i><small>{{bytes(disk.used_bytes)}} / {{bytes(disk.total_bytes)}} · bebas {{bytes(disk.free_bytes)}}</small></div><p v-if="!(serverHealth.disks||[]).length">Tidak ada disk yang dapat dibaca.</p></div></article>
          <article class="panel health-hardware"><div class="panel-head"><div><h3>Hardware</h3><p>Sensor yang tidak tersedia ditampilkan sebagai N/A.</p></div></div><dl><div><dt>CPU Temperature</dt><dd>{{serverHealth.cpu_temperature===null?'N/A':serverHealth.cpu_temperature+'°C'}}</dd></div><div v-for="disk in serverHealth.physical_disks||[]" :key="disk.device||disk.name"><dt>{{disk.name||disk.device||'Physical disk'}}</dt><dd>{{disk.health||disk.operational_status||'N/A'}}<template v-if="disk.temperature!==null"> · {{disk.temperature}}°C</template></dd></div><div v-if="!(serverHealth.physical_disks||[]).length"><dt>Disk health</dt><dd>N/A</dd></div></dl></article>
          <article class="panel health-server"><dl><div><dt>Hostname</dt><dd>{{serverHealth.hostname||'N/A'}}</dd></div><div><dt>Server time</dt><dd>{{serverHealth.server_time?new Date(serverHealth.server_time).toLocaleString('id-ID'):'N/A'}}</dd></div><div><dt>Last health check</dt><dd>{{timeText(serverHealth.checked_at)}}<template v-if="serverHealth.age_seconds!==null"> · {{serverHealth.age_seconds}} dtk lalu</template></dd></div></dl></article>
        </template>
      </section>

      <section v-if="view==='stock'" class="content stock-dashboard">
        <article class="panel stock-control-panel">
          <form class="stock-controls" @submit.prevent="applyStockFilters">
            <label class="stock-search">Cari SKU / produk<input v-model="stockFilters.q" placeholder="Contoh: planner A5 atau kode SKU"></label>
            <label>Tahap<select v-model="stockFilters.priority"><option value="all">Semua tahap</option><option value="start">Mulai dulu</option><option value="next">Tahap berikut</option><option value="trial">Uji terbatas</option><option value="wait">Belum perlu</option></select></label>
            <label>Urutkan<select v-model="stockFilters.sort"><option value="score">Skor terbaik</option><option value="sales">Penjualan 30 hari</option><option value="opening">Jumlah stok awal</option><option value="trend">Tren tertinggi</option></select></label>
            <label>Stok awal untuk<input type="number" min="7" max="30" v-model.number="stockFilters.coverDays"><small>hari</small></label>
            <button type="submit" :disabled="loading">Hitung ulang</button>
          </form>
          <div class="stock-formula" v-if="stockRecommendations"><b>Cara memilih</b><span>Skor menggabungkan kecepatan jual, jumlah order, hari aktif terjual, momentum 7 hari, tren 30 hari, dan recency. Terjual, kecepatan, dan stok awal dihitung dalam pak untuk {{stockRecommendations.settings.coverDays}} hari + buffer 3 hari. Saat dicetak, 1 pak = {{stockRecommendations.settings.packSize||20}} lembar.</span></div>
        </article>

        <article v-if="stockRecommendations" class="panel stock-table-panel">
          <div class="stock-table-head"><div><h3>Shortlist stok perdana</h3><p>{{number(stockRecommendations.total)}} SKU rekomendasi berdasarkan penjualan 90 hari terakhir.</p></div><span class="stock-updated">Diperbarui {{stockRecommendations.settings.generatedText}}</span></div>
          <div class="table-wrap stock-table-wrap"><table class="stock-table">
            <thead><tr><th>Ranking</th><th>SKU & produk</th><th>Skor</th><th>Terjual<br><small>pak</small></th><th>Tren 30H</th><th>Kecepatan</th><th>Konsistensi</th><th>Stok terkini</th><th>Alasan</th><th>Stok awal</th><th>Cetak produk<br><small>1 pak = 20 lembar</small></th></tr></thead>
            <tbody>
              <tr v-if="!stockRecommendations.items.length"><td colspan="11" class="empty">Tidak ada SKU yang cocok dengan filter ini.</td></tr>
              <tr v-for="row in stockRecommendations.items" :key="row.sku" :class="'stock-row-'+row.priority">
                <td><b>#{{row.rank}}</b><span class="stock-priority" :class="row.priority"><i></i>{{stockPriorityLabel(row.priority)}}</span><small class="stock-confidence">{{stockConfidenceLabel(row.confidence)}}</small></td>
                <td class="stock-product"><button v-if="row.hasPdf" type="button" class="stock-pdf-link" @click="openStockPdf(row)"><b>{{row.productName}}</b><span>{{row.variationName||'Tanpa varian'}}</span><code>{{row.sku}}<template v-if="row.parentSku"> · Induk {{row.parentSku}}</template></code><em>Preview PDF ↗</em></button><template v-else><b>{{row.productName}}</b><span>{{row.variationName||'Tanpa varian'}}</span><code>{{row.sku}}<template v-if="row.parentSku"> · Induk {{row.parentSku}}</template></code></template><small>Terakhir laku {{row.lastSaleText}}</small></td>
                <td><strong class="stock-current">{{number(row.starterScore)}}</strong><small>dari 100</small></td>
                <td><div class="stock-sales"><b>{{number(row.sold30)}}</b><span>30H</span></div><small>{{number(row.sold7)}} / 7H · {{number(row.sold90)}} / 90H</small></td>
                <td><span class="stock-trend" :class="{up:row.trend>0,down:row.trend<0}">{{row.trend>0?'+':''}}{{number(row.trend)}}%</span><small>vs 30H sebelumnya</small></td>
                <td><b>{{number(row.dailyVelocity)}}</b><small>pak / hari</small></td>
                <td><b>{{number(row.activeDays30)}} hari</b><small>{{number(row.orders30)}} order / 30H</small></td>
                <td><strong class="inventory-stock" :class="{empty:row.stock<=0}">{{number(row.stock)}}</strong><small>pak tersedia untuk varian ini</small><small>{{number(row.unpunchedStock)}} pak belum dilubangi (stok bersama)</small></td>
                <td class="starter-reason">{{row.reason}}</td>
                <td><strong class="stock-recommendation" :class="{zero:!row.openingQty}">{{number(row.openingQty)}}</strong><small>{{row.openingQty?'pak pembukaan · '+number(row.openingSheets)+' lembar':'jangan dulu'}}</small></td>
                <td class="stock-print-cell">
                  <div v-if="row.hasPdf" class="stock-print-controls">
                    <label><span>Qty (pak)</span><input type="number" min="0" step="1" v-model.number="row.printQty" :disabled="row.printing"></label>
                    <label><span>Printer</span><select v-model="row.selectedPrinter" :disabled="row.printing"><option value="" disabled>Pilih printer</option><option v-for="printer in stockRecommendations.printers" :key="printer" :value="printer">{{printer}}</option></select></label>
                    <button type="button" @click="printStockProduct(row)" :disabled="row.printing||!row.selectedPrinter||row.printQty<1">{{row.printing?'Mengantre…':'Cetak'}}</button>
                  </div>
                  <small v-else class="stock-print-unavailable">PDF belum tersedia</small>
                </td>
              </tr>
            </tbody>
          </table></div>
          <pagination :data="stockRecommendations" @change="p=>{page=p;refresh()}"></pagination>
        </article>
      </section>

      <section v-if="view==='stock-management'" class="content stock-management-page">
        <article class="panel sm-hero">
          <div><span class="eyebrow">MARKETPLACE INVENTORY</span><h2>Stock Management</h2><p>Kelola hanya SKU yang Anda tautkan manual. Stok TikTok berlaku bersama untuk TikTok Shop dan Tokopedia.</p></div>
          <div class="sm-hero-actions"><button class="ghost" @click="loadStockManagement" :disabled="stockManagementLoading||stockManagementBusy()">↻ Ambil stok terbaru</button><button @click="stockManagementAdd.open=true" :disabled="stockManagementLoading||stockManagementBusy()">+ Tambah produk</button></div>
        </article>
        <article class="panel sm-table-panel">
          <div class="sm-table-head"><div><h3>SKU terkelola</h3><p>{{(stockManagement.items||[]).length}} SKU dipilih manual.</p></div><button @click="applyStockManagement" :disabled="stockManagementSaving||!stockManagementChanges().length">{{stockManagementSaving?'Menyimpan…':'Simpan semua perubahan ('+stockManagementChanges().length+')'}}</button></div>
          <p class="sm-note">Input adalah stok absolut. Klik Simpan pada item untuk memperbarui stok tanpa menunggu item lain. Pembaruan yang gagal dapat dicoba ulang.</p>
          <div class="table-wrap"><table class="sm-table"><thead><tr><th>Produk & variasi</th><th>Shopee</th><th>TikTok / Tokopedia</th><th>Status</th><th></th></tr></thead><tbody>
            <tr v-if="stockManagementLoading&&!(stockManagement.items||[]).length"><td colspan="5" class="sm-list-loading">Memuat daftar SKU…</td></tr>
            <tr v-else-if="!(stockManagement.items||[]).length"><td colspan="5" class="empty">Belum ada SKU. Tambahkan produk yang ingin Anda kelola.</td></tr>
            <tr v-for="row in stockManagement.items" :key="row.id"><td><b>{{row.label}}</b><small>Shopee: {{row.shopee.model_name||'Tanpa variasi'}} · {{row.shopee.model_id}}</small><small>TikTok SKU: {{row.tiktok.seller_sku||row.tiktok.sku_id}}</small></td>
              <td><div v-if="row.stockLoading" class="sm-stock-skeleton" aria-label="Mengambil stok Shopee"><span></span><span></span></div><div v-else class="sm-stock-control"><strong :class="{'sm-zero':row.shopee.stock===0}">{{row.shopee.stock===null?'—':row.shopee.stock}}</strong><label>Target<input type="number" min="0" v-model.number="row.shopeeTarget" :disabled="row.saving||!!row.shopee.error"></label><small v-if="row.shopee.error" class="sm-error">{{row.shopee.error}}</small></div></td>
              <td><div v-if="row.stockLoading" class="sm-stock-skeleton" aria-label="Mengambil stok TikTok / Tokopedia"><span></span><span></span></div><div v-else class="sm-stock-control"><strong :class="{'sm-zero':row.tiktok.stock===0}">{{row.tiktok.stock===null?'—':row.tiktok.stock}}</strong><label>Target<input type="number" min="0" v-model.number="row.tiktokTarget" :disabled="row.saving||!!row.tiktok.error"></label><small v-if="row.tiktok.error" class="sm-error">{{row.tiktok.error}}</small></div></td>
              <td><span class="sm-status" :class="row.lastStatus||'idle'">{{row.lastStatusText||'Belum ada perubahan'}}</span><small v-if="row.lastError" class="sm-error">{{row.lastError}}</small></td><td><button @click="saveStockManagementItem(row)" :disabled="stockManagementSaving||!stockManagementChanged(row)">{{row.saving?'Menyimpan...':'Simpan'}}</button> <button class="ghost sm-remove" @click="deleteStockManagement(row)" :disabled="stockManagementLoading||stockManagementBusy()">{{row.deleting?'…':'Hapus'}}</button></td></tr>
          </tbody></table></div>
        </article>
        <div v-if="stockManagementAdd.open" class="modal-backdrop" @click.self="stockManagementAdd.open=false"><article class="panel sm-modal"><div class="panel-head"><div><h3>Tambah variasi terkelola</h3><p>Pilih satu variasi Shopee dan satu variasi TikTok / Tokopedia yang merupakan produk yang sama.</p></div><button class="icon-button" @click="stockManagementAdd.open=false">×</button></div>
          <div class="sm-picker-grid"><section><b>1. Variasi Shopee</b><input v-model="stockManagementAdd.shopeeQuery" @input="searchStockManagement('shopee')" placeholder="Cari produk atau variasi"><p v-if="stockManagementAdd.shopeeLoading">Mencari…</p><div class="sm-results"><button v-for="item in stockManagementAdd.shopeeItems" :key="item.item_id+'-'+item.model_id" class="ghost" :class="{selected:stockManagementAdd.shopeeSelected&&stockManagementAdd.shopeeSelected.item_id===item.item_id&&stockManagementAdd.shopeeSelected.model_id===item.model_id}" @click="stockManagementAdd.shopeeSelected=item"><b>{{item.item_name}}</b><small>{{item.model_name||'Tanpa variasi'}} · SKU: {{item.model_sku||'—'}} · Stok {{item.stock===null?'—':item.stock}}</small></button></div></section>
            <section><b>2. Variasi TikTok / Tokopedia</b><input v-model="stockManagementAdd.tiktokQuery" @input="searchStockManagement('tiktok')" placeholder="Cari produk atau variasi"><p v-if="stockManagementAdd.tiktokLoading">Mencari…</p><div class="sm-results"><button v-for="item in stockManagementAdd.tiktokItems" :key="item.product_id+'-'+item.sku_id" class="ghost" :class="{selected:stockManagementAdd.tiktokSelected&&stockManagementAdd.tiktokSelected.product_id===item.product_id&&stockManagementAdd.tiktokSelected.sku_id===item.sku_id}" @click="stockManagementAdd.tiktokSelected=item"><b>{{item.title}}</b><small>{{item.variant_name||'Tanpa variasi'}} · SKU: {{item.seller_sku||'—'}} · Stok {{item.stock===null?'—':item.stock}}</small></button></div></section></div>
          <p class="sm-note">Satu kali simpan menambahkan satu pasangan variasi. Pastikan warna atau jenis variasinya sesuai sebelum menyimpan.</p><div class="sm-modal-actions"><button class="ghost" @click="stockManagementAdd.open=false">Batal</button><button @click="addStockManagement" :disabled="stockManagementAdd.saving||!stockManagementAdd.shopeeSelected||!stockManagementAdd.tiktokSelected">{{stockManagementAdd.saving?'Menyimpan…':'Tambahkan variasi'}}</button></div>
        </article></div>
      </section>

      <section v-if="view==='inventory'" class="content">
        <div class="feature-grid inventory-tools">
          <article class="panel">
            <div class="panel-head">
<div>
<h3>Tambah produk</h3>
<p>Cari produk dari Data Mapping lalu tambahkan stok.</p>
</div>
</div>
            <div class="form-row">
<input v-model="inventoryAdd.query" @input="loadInventorySuggestions" placeholder="Cari SKU, produk, atau varian">
<input type="number" min="1" v-model.number="inventoryAdd.qty">
<button :disabled="!inventoryAdd.selected" @click="addInventoryMapping">Tambah</button>
</div>
            <div v-if="inventorySuggestions.length" class="suggestions">
<button v-for="item in inventorySuggestions" @click="selectInventoryMapping(item)">
<b>{{item.search_alias||item.product_name}}</b>
<small>{{item.sku_id}} · {{item.variation_name}}</small>
</button>
</div>
            <p v-if="inventoryAdd.selected" class="selected-hint">Dipilih: {{inventoryAdd.selected.search_alias||inventoryAdd.selected.product_name}} ({{inventoryAdd.selected.sku_id}})</p>
          </article>
          <article class="panel">
            <div class="panel-head">
<div>
<h3>Tambah dari order</h3>
<p>Untuk retur atau stok dari seluruh item order.</p>
</div>
            </div>
            <div class="form-row">
<input v-model="inventoryOrderSn" @input="inventoryOrderPreview=null" @keyup.enter="lookupInventoryOrder(inventoryOrderSn)" placeholder="Nomor resi atau nomor order">
<button type="button" class="ghost scan-barcode-button" @click="openInventoryScanner">▣ Scan barcode</button>
<button type="button" @click="lookupInventoryOrder(inventoryOrderSn)">Cari order</button>
</div>
            <div v-if="inventoryOrderPreview" class="inventory-order-preview">
              <div class="inventory-order-preview-head">
                <div><span>ORDER DITEMUKAN</span><b>{{inventoryOrderPreview.order_sn}}</b><small v-if="inventoryOrderPreview.tracking_number">Resi {{inventoryOrderPreview.tracking_number}}</small></div>
                <strong>{{inventoryOrderPreview.item_qty}} item</strong>
              </div>
              <div class="inventory-order-preview-lines">
                <div v-for="line in inventoryOrderPreview.lines" :key="line.id" class="inventory-order-preview-line">
                  <div><b>{{line.item_name||line.item_key}}</b><small>{{line.model_name||'Tanpa varian'}} · SKU {{line.model_sku||line.item_sku||line.item_key||'-'}}</small><button v-if="line.has_pdf" type="button" class="link inventory-preview-pdf-link" @click="openProductPdf(line.id,line.file_name)">Preview PDF{{line.file_name?' · '+line.file_name:''}} ↗</button><small v-else class="inventory-preview-pdf-missing">{{line.pdf_reason}}</small></div>
                  <strong>×{{line.qty}}</strong>
                </div>
                <p v-if="!inventoryOrderPreview.lines.length" class="inventory-order-preview-empty">Order ini tidak memiliki item yang dapat ditambahkan.</p>
              </div>
              <button class="inventory-order-add-button" :disabled="!inventoryOrderPreview.lines.length||inventoryOrderAdding" @click="addInventoryOrder">{{inventoryOrderAdding?'Menambahkan…':'Tambahkan semua item ke inventory'}}</button>
            </div>
          </article>
        </div>
        <div class="toolbar search-toolbar">
<div class="search">⌕<input v-model="query" @input="debouncedLoad" placeholder="Cari SKU, No. Ref, atau nama produk…">
</div>
<button class="ghost" @click="loadInventory">↻ Refresh</button>
</div>
        <div class="table-card">
<table>
<thead>
<tr>
<th>Produk</th>
<th>SKU / No. Ref</th>
<th>Kondisi / varian</th>
<th>Stok</th>
<th>Diperbarui</th>
<th>Aksi</th>
</tr>
</thead>
<tbody is="vue:transition-group" name="delete-list">
<tr v-if="loading" key="inventory-loading">
<td colspan="6" class="empty">Memuat inventory…</td>
</tr>
<tr v-for="row in pageData.items" :key="row.item_key" :class="{'is-deleting':row.deleting}">
<td>
<button type="button" class="order-item-thumbnail-button" :aria-label="'Perbesar gambar '+(row.model_name||row.item_name||row.item_key)" title="Klik untuk memperbesar gambar" @click="openInventoryImage(row)"><img class="order-item-thumbnail" :src="'api.php?action=inventory_thumbnail&v=2&item_key='+encodeURIComponent(row.item_key)" :alt="row.model_name||row.item_name" loading="lazy" @error="$event.target.parentElement.style.display='none'"></button>
<b>{{ row.item_name || row.model_name || row.item_key }}</b>
<small>{{ row.item_key }}</small>
</td>
<td>{{ row.model_sku || row.item_sku || '-' }}<small>{{ row.no_ref || '-' }}</small>
</td>
<td><b>{{isUnpunchedStock(row)?'Belum dilubangi':'Sesuai varian'}}</b><small>{{isUnpunchedStock(row)?'Rekomendasi stok / pemisahan stok lama':(row.model_name || '-')}}</small><small v-if="isUnpunchedStock(row)&&/A5/i.test(row.model_sku)">Bisa untuk 6 atau 20 lubang</small></td>
<td>
<div class="qty">
<button @click="setQty(row,row.qty-1)">−</button>
<input type="number" min="0" :value="row.qty" @change="setQty(row,$event.target.value)">
<button @click="setQty(row,+row.qty+1)">+</button>
</div>
</td>
<td>{{ timeText(row.updated_at) }}</td>
<td class="actions">
<button v-if="!isUnpunchedStock(row)&&Number(row.qty)>0" class="ghost" @click="markInventoryUnpunched(row)">Pisahkan belum dilubangi</button>
<button class="ghost" @click="openInventoryHistory(row)">Riwayat</button>
<button class="danger-button" :disabled="row.deleting" @click="deleteInventory(row)">{{row.deleting?'Menghapus…':'Hapus'}}</button>
</td>
</tr>
</tbody>
</table>
<pagination :data="pageData" @change="p=>{page=p;loadInventory()}"/>
</div>
      </section>

      <section v-if="view==='labels'" class="content labels-content">
        <div class="toolbar search-toolbar">
<div class="search">⌕<input v-model="query" @input="debouncedLoad" placeholder="Cari Order SN atau No. Resi…">
</div>
<div class="filters">
<button v-for="f in labelFilters" :class="{active:filter===f.id}" @click="filter=f.id;page=1;loadLabels()">{{ f.label }}</button>
</div>
<div class="filters shipping-due-filter" aria-label="Filter target pengiriman">
<button :class="{active:shippingFilter==='all'}" @click="changeShippingFilter('all')">Semua</button>
<button :class="{active:shippingFilter==='due_today'}" @click="changeShippingFilter('due_today')">{{shippingTargetButtonLabel()}}</button>
</div>
<details v-if="courierFilters.length" class="courier-filter">
<summary>Kurir <span>{{courierFilterLabel()}}</span></summary>
<div class="courier-filter-options">
<label v-for="group in courierFilterGroups()" :key="group.brand"><input type="checkbox" :checked="courierBrandSelected(group)" @change="toggleCourierBrand(group,$event.target.checked)">{{group.brand}}</label>
</div>
</details>
<label class="label-global-printer">Printer label<select v-model="labelPrinter"><option v-for="printer in pageData.printers" :value="printer">{{printer}}</option></select></label>
<button class="label-toolbar-button" :disabled="!selected.size||labelBulkFetching" @click="bulkCommand('fetch_label')">{{labelBulkFetching?'Mengambil PDF…':'Ambil PDF ('+selected.size+')'}}</button>
<button class="label-toolbar-button" :disabled="!selected.size||!labelPrinter||labelBulkPrinting" @click="bulkCommand('print_label')">{{labelBulkPrinting?'Mengantrekan…':'Cetak ('+selected.size+')'}}</button>
</div>
<div class="labels-split">
<div class="labels-list">
        <label class="labels-tablet-select-all">
          <input type="checkbox"
            :checked="pageData.items.length > 0 && pageData.items.every(row => selected.has(row.order_sn))"
            :disabled="loading || !pageData.items.length"
            @change="selectPage($event.target.checked)">
          <span>Pilih semua di halaman</span>
        </label>
        <div class="table-card">
<table>
<thead>
<tr>
<th>
<input type="checkbox" @change="selectPage($event.target.checked)">
</th>
<th>Order</th>
<th>Jumlah Item</th>
<th>No. Resi</th>
<th>Dibuat</th>
<th>PDF</th>
<th>Status label</th>
<th>Aksi</th>
</tr>
</thead>
<tbody is="vue:transition-group" name="delete-list">
<tr v-if="loading" key="labels-loading" class="labels-loading-row">
<td colspan="8" class="empty">Memuat label…</td>
</tr>
<tr v-else-if="!pageData.items.length" key="labels-empty" class="labels-empty-row">
<td colspan="8" class="empty">{{filter==='unprinted'?'Tidak ada resi yang belum dicetak.':filter==='printed'?'Belum ada resi yang sudah dicetak.':filter==='cancelled'?'Tidak ada resi yang dibatalkan.':'Tidak ada resi yang tersedia.'}}</td>
</tr>
<tr v-for="row in pageData.items" :key="row.order_sn" :class="{'is-status-changing':row.statusChanging,'is-previewing':labelPreview?.order_sn===row.order_sn,'shipping-due-today-row':row.shipping_due_today}" @click="openLabelRow(row,$event)">
<td>
<input type="checkbox" :checked="selected.has(row.order_sn)" @change="selectOne(row.order_sn,$event.target.checked)">
</td>
<td>
<b>{{row.order_sn}}</b>
<small>{{row.status}}</small>
<small v-if="isCourierPrintBlocked(row)" class="courier-print-warning" role="alert">{{row.courier_print_warning}}</small>
<small v-if="row.shipping_due_today" class="shipping-due-label">{{shippingDueBadgeText()}}</small>
</td>
<td class="label-item-qty"><b>{{number(row.item_qty)}}</b><small>pcs</small></td>
<td><b class="tracking-number">{{row.tracking_number||'Belum tersedia'}}</b><small v-if="!row.tracking_number" class="badge amber">Nomor resi belum tersedia</small></td>
<td>{{row.createdText}}</td>
<td>
<button v-if="row.hasPdf" class="link" @click="openLabel(row.order_sn)">Buka PDF</button>
<span v-else class="badge" :class="labelFetchBadgeClass(row)" :title="row.label_fetch_error||row.label_fetch_message||''">{{labelFetchBadgeText(row)}}</span>
</td>
<td>
<span class="badge" :class="row.resi_printed?'green':'amber'">{{row.resi_printed?'Sudah cetak':'Belum cetak'}}</span>
<small v-if="row.resi_printed&&row.resi_printed_at">{{timeText(row.resi_printed_at)}}</small>
</td>
<td class="actions">
<button class="ghost" :disabled="row.label_fetching||labelFetches.has(row.order_sn)||(labelFetchActive(row)&&!labelFetchRetryWaiting(row))" :title="row.label_fetch_error||row.label_fetch_message||''" @click="labelFetchRetryWaiting(row)?retryLabelNow(row):queue('fetch_label',row.order_sn)">{{labelFetches.has(row.order_sn)?'Mengambil…':labelFetchButtonText(row,true)}}</button>
<button :disabled="isCourierPrintBlocked(row)||!row.hasPdf||!labelPrinter||row.labelPrinting" @click="queue('print_label',row.order_sn,labelPrinter)">{{row.labelPrinting?'Mengantre…':'Cetak'}}</button>
<button class="ghost mark-printed-button" :class="{revert:row.resi_printed}" :disabled="row.statusChanging" @click="queue('set_label_printed',row.order_sn+'|'+(row.resi_printed?'0':'1'))">{{row.statusChanging?'Menyimpan…':(row.resi_printed?'Belum tercetak':'Sudah dicetak')}}</button>
</td>
</tr>
</tbody>
</table>
<pagination :data="pageData" @change="p=>{page=p;loadLabels()}"/>
</div>
</div>
</div>
      </section>

      <section v-if="view==='mapping'" class="content">
        <div class="toolbar search-toolbar">
<div class="search">⌕<input v-model="query" @input="debouncedLoad" placeholder="Cari SKU, SKU Inti, produk, atau varian">
</div>
<button @click="openMappingForm()">+ Tambah produk</button>
</div>
        <div v-if="mappingData.stats" class="stats compact-stats">
<article>
<span>Total mapping</span>
<strong>{{number(mappingData.stats.total)}}</strong>
</article>
<article>
<span>File tidak ditemukan</span>
<strong>{{number(mappingData.stats.missing_files)}}</strong>
</article>
</div>
        <div class="table-card">
<table>
<thead>
<tr>
<th>SKU</th>
<th>Produk</th>
<th>Aturan cetak</th>
<th>PDF</th>
<th>Printer</th>
<th></th>
</tr>
</thead>
<tbody>
<tr v-for="row in mappingData.items">
<td>
<b>{{row.sku_id}}</b>
<small>SKU Inti: {{row.parent_sku||'-'}}</small>
</td>
<td>{{row.product_name}}<small>{{row.variation_name}}</small>
</td>
<td>{{row.page_from}}-{{row.page_to||'akhir'}} · {{row.duplex||'simplex'}} · {{row.paper}} · {{row.copies}}x</td>
<td>
<span class="badge" :class="row.file_exists?'green':'red'">{{row.file_exists?row.file_name:(row.file_path?'File hilang':'Belum ada PDF')}}</span>
</td>
<td>{{row.printer||'-'}}</td>
<td><button class="ghost" @click="openMappingForm(row)">Ubah</button></td>
</tr>
</tbody>
</table>
<pagination :data="mappingData" @change="p=>{page=p;loadMapping()}"/>
</div>
        <div v-if="mappingForm.open" class="modal-backdrop" @click.self="mappingForm.open=false">
          <article class="panel mapping-modal">
            <div class="panel-head"><div><h3>{{mappingForm.id?'Ubah Data Mapping':'Tambah produk ke Data Mapping'}}</h3><p>Produk langsung tersedia untuk pencarian. Isi path PDF agar siap dicetak.</p></div><button class="icon-button" @click="mappingForm.open=false">×</button></div>
            <form @submit.prevent="saveMapping" class="mapping-form">
              <label>SKU ID *<input v-model.trim="mappingForm.sku_id" required maxlength="255"></label>
              <label>Nama produk *<input v-model.trim="mappingForm.product_name" required></label>
              <label>SKU inti<input v-model.trim="mappingForm.parent_sku" maxlength="255"></label>
              <label>Nama variasi<input v-model.trim="mappingForm.variation_name"></label>
              <label>Grup<input v-model.trim="mappingForm.group_name" maxlength="50" placeholder="Contoh: Planner"></label>
              <label>Ukuran kertas<input v-model.trim="mappingForm.paper" maxlength="30" placeholder="A5 / B5"></label>
              <label>File PDF atau folder<input v-model.trim="mappingForm.file_path" placeholder="Path file di komputer Paperbell"><small>Path harus dapat diakses oleh server Paperbell. Biarkan kosong jika PDF belum tersedia.</small></label>
              <label>Printer<input v-model.trim="mappingForm.printer" maxlength="255"></label>
              <label>Halaman awal<input v-model.number="mappingForm.page_from" type="number" min="1" required></label>
              <label>Halaman akhir<input v-model.number="mappingForm.page_to" type="number" min="0" required><small>Isi 0 untuk halaman terakhir.</small></label>
              <label>Salinan<input v-model.number="mappingForm.copies" type="number" min="1" max="999" required></label>
              <label>Duplex<input v-model.trim="mappingForm.duplex" maxlength="30"></label>
              <label>Kode produk<input v-model.trim="mappingForm.product_code" maxlength="100"></label>
              <label>Variant 1<input v-model.trim="mappingForm.variant_1" maxlength="100"></label>
              <label>Variant 2<input v-model.trim="mappingForm.variant_2" maxlength="100"></label>
              <label>Variasi pencarian<input v-model.trim="mappingForm.variation" maxlength="255"></label>
              <label>Nama pencarian<input v-model.trim="mappingForm.search_product" maxlength="255"></label>
              <label>Varian pencarian<input v-model.trim="mappingForm.search_variant" maxlength="255"></label>
              <label>Alias pencarian<input v-model.trim="mappingForm.search_alias" maxlength="255"></label>
              <div class="mapping-form-actions"><button type="button" class="ghost" @click="mappingForm.open=false">Batal</button><button type="submit" :disabled="mappingForm.saving">{{mappingForm.saving?'Menyimpan…':'Simpan produk'}}</button></div>
            </form>
          </article>
        </div>
      </section>

      <section v-if="view==='manual'" class="content">
        <div class="manual-source-grid">
        <div class="panel upload-panel">
<div>
<h3>Tambah PDF manual</h3>
<p>PDF disimpan di komputer host dan dapat dicetak oleh pengguna web mana pun.</p>
</div>
<label class="upload-button">Pilih PDF<input type="file" accept="application/pdf,.pdf" @change="uploadManualPdf">
</label>
</div>
        <div class="panel mapping-pdf-panel">
<div class="panel-head"><h3>Pilih dari Data Mapping</h3><p>Cari berdasarkan SKU, produk, variasi, atau nama file PDF.</p></div>
<div class="mapping-pdf-search">
<input v-model="mappingPdfPicker.query" @input="searchMappingPdfs" @focus="!mappingPdfPicker.selected&&loadMappingPdfChoices()" placeholder="Ketik untuk mencari PDF mapping…">
<span v-if="mappingPdfPicker.loading" class="mapping-search-state">Mencari…</span>
<div v-if="!mappingPdfPicker.selected&&mappingPdfPicker.items.length" class="mapping-pdf-results">
<button v-for="item in mappingPdfPicker.items" :key="item.id" type="button" @click="selectMappingPdf(item)"><b>{{item.sku_id||item.parent_sku||'-'}} · {{item.product_name||item.file_name}}</b><small>{{item.variation_name||'-'}} · {{item.file_name}}</small></button>
</div>
</div>
<div v-if="mappingPdfPicker.selected" class="mapping-pdf-selection">
<div><b>{{mappingPdfPicker.selected.file_name}}</b><small>{{mappingPdfPicker.selected.sku_id}} · {{mappingPdfPicker.selected.variation_name||mappingPdfPicker.selected.product_name}}</small></div>
<div class="mapping-pdf-settings">
<select v-model="mappingPdfPicker.printer" :disabled="mappingPdfPicker.settings.manual_profile"><option value="">Pilih printer…</option><option v-for="p in manualData.printers" :value="p">{{p}}</option></select>
<select v-if="!mappingPdfPicker.settings.manual_profile" v-model="mappingPdfPicker.settings.paper"><option value="DEFAULT">Default</option><option>A4</option><option>A5</option><option value="B5">B5 JIS</option><option value="PERSONAL">Personal 95 × 171 mm</option></select>
<select v-if="!mappingPdfPicker.settings.manual_profile" v-model="mappingPdfPicker.settings.duplex"><option value="simplex">Simplex</option><option value="duplexlong">Duplex panjang</option><option value="duplexshort">Duplex pendek</option></select>
<input title="Jumlah salinan" type="number" min="1" max="99" v-model.number="mappingPdfPicker.settings.copies">
<button :disabled="mappingPdfPicker.printing" @click="printMappingPdf">{{mappingPdfPicker.printing?'Mengantre…':'Cetak mapping'}}</button>
</div>
<p v-if="mappingPdfPicker.settings.manual_profile" class="personal-manual-note">Manual 2 tahap · Personal 95 × 171 mm · tray atas</p>
<details v-else class="manual-advanced"><summary>Pengaturan halaman</summary><div><label>Dari<input type="number" min="1" v-model.number="mappingPdfPicker.settings.page_from"></label><label>Sampai<input type="number" min="0" v-model.number="mappingPdfPicker.settings.page_to"><small>0 = akhir PDF</small></label><label>Pilihan<select v-model="mappingPdfPicker.settings.parity" @change="mappingPdfPicker.settings.parity!=='all'&&(mappingPdfPicker.settings.duplex='simplex')"><option value="all">Semua halaman</option><option value="odd">Ganjil</option><option value="even">Genap</option></select></label></div></details>
</div>
</div>
</div>
        <transition-group name="delete-list" tag="div" class="document-grid">
<article v-for="doc in manualData.items" :key="doc.id" class="panel document-card" :class="{'is-deleting':doc.deleting}">
<div>
<span class="badge" :class="doc.source_type==='random'?'blue':'gray'">{{doc.source_type}}</span>
<h3>{{doc.original_name}}</h3>
<p>{{doc.page_count}} halaman · {{doc.file_size_text}} · {{doc.createdText}}</p>
<small v-if="doc.summary">{{doc.summary}}</small>
</div>
<div class="document-print-settings">
<select v-model="doc.printer">
<option value="">Pilih printer…</option>
<option v-for="p in manualData.printers" :value="p">{{p}}</option>
</select>
<select v-model="doc.settings.paper">
<option value="DEFAULT">Default</option>
<option>A4</option>
<option>A5</option>
<option value="B5">B5 JIS</option>
</select>
<select v-model="doc.settings.duplex">
<option value="simplex">Simplex</option>
<option value="duplexlong">Duplex panjang</option>
<option value="duplexshort">Duplex pendek</option>
</select>
<input type="number" min="1" max="99" v-model.number="doc.settings.copies">
<button @click="printManual(doc)">Cetak</button>
<button class="ghost" @click="openManualPdf(doc.id,doc.original_name)">Buka</button>
<button class="danger-button" :disabled="doc.deleting" @click="deleteManual(doc)">{{doc.deleting?'Menghapus…':'Hapus'}}</button>
</div>
<details class="manual-advanced"><summary>Pengaturan halaman</summary><div><label>Dari<input type="number" min="1" v-model.number="doc.settings.page_from"></label><label>Sampai<input type="number" min="0" v-model.number="doc.settings.page_to"><small>0 = akhir PDF</small></label><label>Pilihan<select v-model="doc.settings.parity" @change="doc.settings.parity!=='all'&&(doc.settings.duplex='simplex')"><option value="all">Semua halaman</option><option value="odd">Ganjil</option><option value="even">Genap</option></select></label></div></details>
</article>
</transition-group>
      </section>

      <section v-if="view==='random'" class="content">
        <div class="feature-grid">
<article class="panel">
<div class="panel-head">
<div>
<h3>Random Pages</h3>
<p>Sumber PDF diambil langsung dari Data Mapping terbaru.</p>
</div>
</div>
<div class="form-stack">
<label>Mode<select v-model="randomForm.mode">
<option value="planner">Planner - 1 halaman per PDF</option>
<option value="loose">Loose Leaf - pasangan ganjil/genap</option>
</select>
</label>
<label>Ukuran<select v-model="randomForm.paper">
<option>A5</option>
<option value="B5">B5 JIS</option>
</select>
</label>
<label>Jumlah PDF<input type="number" min="1" max="100" v-model.number="randomForm.count">
</label>
<label>Exclude produk<textarea v-model="randomForm.exclude" placeholder="Pisahkan dengan koma atau baris baru">
</textarea>
</label>
<button @click="generateRandom" :disabled="busy">{{busy?'Menggabungkan PDF…':'Buat Random Pages'}}</button>
</div>
</article>
<article class="panel">
<div class="panel-head">
<div>
<h3>Pool tersedia</h3>
<p>File hilang/rusak akan dilewati otomatis.</p>
</div>
</div>
<div class="pool-count">
<div>
<strong>{{randomPool.counts?.planner||0}}</strong>
<span>Planner</span>
</div>
<div>
<strong>{{randomPool.counts?.loose||0}}</strong>
<span>Loose Leaf</span>
</div>
</div>
<p>Hasil akan masuk ke menu PDF Manual sehingga bisa dibuka, dikonfigurasi, lalu dicetak.</p>
</article>
</div>
      </section>

      <section v-if="view==='scanner'" class="content adf-scanner-page">
        <div class="adf-scanner-grid">
          <article class="panel adf-control-card">
            <div class="panel-head">
              <div>
                <span class="eyebrow">TWAIN · WF-5790</span>
                <h3>Scan dan hitung lembar</h3>
                <p>Masukkan kertas ke ADF. Halaman blank tetap discan dan ikut dalam total.</p>
              </div>
              <span class="badge" :class="scannerData.available?'green':'red'">{{scannerData.available?'Scanner siap':'Scanner tidak siap'}}</span>
            </div>

            <div v-if="scannerData.source_error" class="scanner-inline-error">{{scannerData.source_error}}</div>
            <div class="adf-settings">
              <label>TWAIN source
                <select v-model="scannerForm.source" :disabled="scanIsActive(scannerData.current)||scannerStarting">
                  <option v-for="source in scannerData.sources" :key="source" :value="source">{{source}}</option>
                </select>
              </label>
              <label>Batas blank (%)
                <input v-model.number="scannerForm.blank_threshold" type="number" min="0.01" max="5" step="0.01" :disabled="scanIsActive(scannerData.current)||scannerStarting">
                <small>Default 0,18%. Naikkan bila halaman kosong masih dianggap tercetak.</small>
              </label>
            </div>

            <div class="adf-fixed-settings">
              <span><b>A5 landscape</b><small>Ukuran</small></span>
              <span><b>200 dpi</b><small>Resolusi</small></span>
              <span><b>Color</b><small>Mode</small></span>
              <span><b>1 sisi</b><small>ADF</small></span>
            </div>

            <button class="adf-start-button" type="button" @click="startAdfScan" :disabled="!scannerData.available||scannerStarting||scanIsActive(scannerData.current)">
              <span aria-hidden="true">▦</span>
              {{scannerStarting?'Menjalankan…':scanIsActive(scannerData.current)?'Scan sedang berjalan…':'Mulai Scan Sampai Habis'}}
            </button>
            <p class="adf-safety-note">ADF akan berhenti otomatis saat kertas habis. Jangan menutup Epson Scan 2 Utility selama proses.</p>
          </article>

          <article class="panel adf-result-card" v-if="scannerData.current">
            <div class="panel-head">
              <div>
                <span class="eyebrow">HASIL TERKINI</span>
                <h3>{{scannerData.current.message||'Menunggu scanner…'}}</h3>
                <p>{{scannerData.current.source||scannerForm.source}}</p>
              </div>
              <span class="badge" :class="scanStatusClass(scannerData.current.status)">{{scanStatusLabel(scannerData.current.status)}}</span>
            </div>

            <div v-if="scanIsActive(scannerData.current)" class="adf-live-status" role="status" aria-live="polite">
              <span class="status-spinner" aria-hidden="true"></span>
              <div><b>{{scannerData.current.message}}</b><small>{{scannerData.current.captured_pages||0}} halaman sudah diterima</small></div>
              <button class="danger-button" type="button" @click="cancelAdfScan">Batalkan</button>
            </div>
            <div v-if="scannerData.current.status==='failed'" class="scanner-inline-error">
              <b>Scan gagal</b><span>{{scannerData.current.error}}</span>
            </div>

            <div class="adf-counts">
              <div class="total"><strong>{{scannerData.current.total_sheets||scannerData.current.captured_pages||0}}</strong><span>Total lembar</span></div>
              <div><strong>{{scannerData.current.printed_pages||0}}</strong><span>Berisi</span></div>
              <div class="blank"><strong>{{scannerData.current.blank_pages||0}}</strong><span>Blank</span></div>
            </div>

            <div v-if="scannerData.current.status==='completed'" class="adf-blank-summary" :class="{clear:!scannerData.current.blank_pages}">
              <b>{{scannerData.current.blank_pages?scannerData.current.blank_pages+' halaman blank ditemukan':'Tidak ada halaman blank'}}</b>
              <span v-if="scannerData.current.blank_pages">Halaman {{scannerData.current.blank_page_numbers.join(', ')}}</span>
              <span v-else>Semua lembar terdeteksi memiliki isi.</span>
            </div>

            <div v-if="scannerData.current.pdf_url" class="adf-result-actions">
              <a class="button-link" :href="scannerData.current.pdf_url" target="_blank" rel="noopener">Buka PDF hasil ↗</a>
              <a class="button-link ghost" :href="scannerData.current.report_url" download>Unduh report CSV</a>
            </div>
          </article>

          <article v-else class="panel adf-result-card adf-empty-result">
            <span aria-hidden="true">▤</span>
            <h3>Belum ada hasil scan</h3>
            <p>Hasil hitungan dan nomor halaman blank akan muncul di sini.</p>
          </article>
        </div>

        <article v-if="scannerData.current?.pages?.length" class="panel adf-pages-panel">
          <div class="panel-head">
            <div><h3>Pemeriksaan per halaman</h3><p>Kartu merah adalah halaman yang terdeteksi blank.</p></div>
            <span class="badge gray">{{scannerData.current.pages.length}} halaman</span>
          </div>
          <div class="adf-page-list">
            <article v-for="page in scannerData.current.pages" :key="page.number" :class="{blank:page.is_blank}">
              <img :src="page.preview_url" :alt="'Preview halaman '+page.number" loading="lazy">
              <div><b>Halaman {{page.number}}</b><span>{{page.is_blank?'BLANK':'BERISI'}}</span><small>Dark pixel {{Number(page.dark_ratio).toFixed(3)}}%</small></div>
            </article>
          </div>
        </article>

        <article v-if="scannerData.jobs.length" class="panel adf-history-panel">
          <div class="panel-head"><div><h3>Riwayat scan</h3><p>Pilih sesi untuk melihat hasilnya kembali.</p></div></div>
          <div class="adf-history-list">
            <button v-for="job in scannerData.jobs" :key="job.id" type="button" :class="{active:scannerData.current?.id===job.id}" @click="selectAdfJob(job)">
              <span><b>{{new Date(job.created_at).toLocaleString('id-ID')}}</b><small>{{job.source}}</small></span>
              <span><b>{{job.total_sheets||job.captured_pages||0}} lembar</b><small :class="job.blank_pages?'has-blank':''">{{job.blank_pages||0}} blank · {{scanStatusLabel(job.status)}}</small></span>
            </button>
          </div>
        </article>
      </section>

      <section v-if="view==='connections'" class="content marketplace-settings">
        <div class="toolbar connection-toolbar">
<div>
<h2>Koneksi akun marketplace</h2>
<p>Token disimpan terenkripsi di komputer host dan direfresh otomatis sebelum kedaluwarsa.</p>
</div>
</div>
        <div v-if="loading&&!oauthData" class="panel connection-load-state" role="status" aria-live="polite">
          <span class="status-spinner" aria-hidden="true"></span>
          <div><h3>Memeriksa koneksi marketplace</h3><p>Sedang mengambil status Shopee, TikTok Shop, dan Etsy dari server.</p></div>
        </div>
        <div v-else-if="error&&!oauthData" class="panel connection-load-state is-error">
          <span class="status-icon" aria-hidden="true">!</span>
          <div><h3>Status koneksi belum tersedia</h3><p>Terjadi error saat menghubungi server. Gunakan tombol Coba lagi di atas.</p></div>
        </div>
        <div v-if="oauthData" class="connection-grid">
          <article v-for="provider in ['shopee','tiktok','etsy']" :key="provider" class="panel connection-card">
            <div class="connection-head">
<div class="market-logo" :class="provider" :style="provider==='etsy'?{background:'#f1641e'}:{}">{{provider==='shopee'?'S':provider==='etsy'?'E':'T'}}</div>
<div>
<h3>{{provider==='shopee'?'Shopee':provider==='etsy'?'Etsy':'TikTok Shop'}}</h3>
<p v-if="oauthData.items[provider].connected">{{oauthData.items[provider].account_name||oauthData.items[provider].account_id||'Akun terhubung'}}</p>
<p v-else>Belum ada akun aktif</p>
</div>
<span class="badge" :class="oauthStatusClass(oauthData.items[provider])">{{oauthStatusLabel(oauthData.items[provider])}}</span>
</div>
            <div v-if="oauthData.items[provider].last_error" class="connection-error">{{oauthData.items[provider].last_error}}</div>
            <div class="connection-facts">
<div>
<span>Access token</span>
<b>{{oauthData.items[provider].connected?(oauthData.items[provider].access_expires_at?'Aktif s.d. '+timeText(oauthData.items[provider].access_expires_at):'Aktif'):'Tidak aktif'}}</b>
</div>
<div>
<span>Callback URL</span>
<button class="copy-url" @click="copyText(oauthData.items[provider].callback_url)">Salin</button>
<code>{{oauthData.items[provider].callback_url}}</code>
</div>
</div>
            <details class="credential-box" :open="!oauthData.items[provider].configured">
<summary>Konfigurasi aplikasi</summary>
              <div v-if="provider==='shopee'" class="credential-grid">
<label>Partner ID<input v-model="oauthForms.shopee.partner_id" inputmode="numeric" placeholder="Partner ID">
</label>
<label>Partner Key<input v-model="oauthForms.shopee.partner_key" type="password" :placeholder="oauthData.items.shopee.config.has_partner_key?'Tersimpan — kosongkan jika tidak diubah':'Partner Key'">
</label>
<label class="wide">API host<input v-model="oauthForms.shopee.api_host">
</label>
</div>
              <div v-else-if="provider==='tiktok'" class="credential-grid">
<label>App Key<input v-model="oauthForms.tiktok.app_key" placeholder="App Key">
</label>
<label>App Secret<input v-model="oauthForms.tiktok.app_secret" type="password" :placeholder="oauthData.items.tiktok.config.has_app_secret?'Tersimpan — kosongkan jika tidak diubah':'App Secret'">
</label>
<label>Service ID<input v-model="oauthForms.tiktok.service_id" placeholder="Dari Partner Center">
</label>
<label>Market<select v-model="oauthForms.tiktok.market">
<option value="row">Indonesia / ROW</option>
<option value="us">United States</option>
</select>
</label>
<label>Shop ID<input v-model="oauthForms.tiktok.shop_id" placeholder="Opsional">
</label>
<label>Shop cipher<input v-model="oauthForms.tiktok.shop_cipher" placeholder="Opsional">
</label>
</div>
              <div v-else>
                <p>Kredensial Etsy dibaca dari file lokal yang terlindungi. Keystring dan shared secret tidak ditampilkan di browser.</p>
                <p>Daftarkan Callback URL di atas pada pengaturan aplikasi Etsy, lalu klik Hubungkan Etsy dari komputer ini. Gunakan browser yang sama sampai selesai.</p>
              </div>
              <button v-if="provider!=='etsy'" @click="saveOAuthConfig(provider)" :disabled="busy">Simpan konfigurasi</button>
            </details>
            <div class="connection-actions">
<button v-if="!oauthData.items[provider].connected" @click="connectOAuth(provider)" :disabled="busy||!oauthData.items[provider].configured">Hubungkan {{provider==='shopee'?'Shopee':provider==='etsy'?'Etsy':'TikTok'}}</button>
<button v-else class="ghost" @click="connectOAuth(provider)" :disabled="busy">Otorisasi ulang</button>
<button v-if="oauthData.items[provider].connected" class="danger-button" @click="disconnectOAuth(provider)" :disabled="busy">Putuskan</button>
</div>
          </article>
        </div>
      </section>

      <section v-if="view==='printers'" class="content printer-settings">
        <article v-if="printerUsage" class="panel usage-panel">
          <div class="panel-head"><div><h3>Pemakaian WF-C5390</h3><p>{{printerUsage.reason==='refill'?'Sejak refill':'Sejak pencatatan dimulai'}}: {{printerUsage.started_text}}</p></div><span class="badge" :class="printerUsage.needs_check?'red':'blue'">{{printerUsage.needs_check?'Cek tinta / isi bila perlu':'Pencatatan berjalan'}}</span></div>
          <p>1 sisi A5 = 1 poin; 1 sisi B5 = 2 poin. Satu lembar B5 bolak-balik = 4 poin.</p>
          <div class="usage-totals"><div><strong>{{printerUsage.a5.toLocaleString('id-ID')}}</strong><span>Halaman A5</span></div><div><strong>{{printerUsage.b5.toLocaleString('id-ID')}}</strong><span>Halaman B5</span></div><div><strong>{{printerUsage.points.toLocaleString('id-ID')}}</strong><span>Total poin</span></div></div>
          <div v-if="printerUsage.point_limit>0" class="usage-progress"><progress :value="printerUsage.points" :max="printerUsage.point_limit" :aria-label="'Pemakaian '+printerUsage.percent+' persen'"></progress><span><strong>{{printerUsage.percent.toLocaleString('id-ID')}}% terpakai</strong> &middot; {{printerUsage.points.toLocaleString('id-ID')}} / {{printerUsage.point_limit.toLocaleString('id-ID')}} poin</span></div>
          <p v-else class="muted">Batas poin belum ditentukan. Penghitungan tetap berjalan; isi batas untuk mengaktifkan pengingat 50%.</p>
          <p v-if="printerUsage.unresolved_jobs" class="text-warning">{{printerUsage.unresolved_jobs}} job belum terhitung lengkap karena PDF/ukuran tidak terbaca. Periksa riwayat dan catat koreksi manual.</p>
          <div class="usage-actions"><label>Batas pemakaian satu periode (poin)<input type="number" min="0" max="1000000000" step="1" v-model.number="usageLimit" @input="usageLimitDirty=true"><small>0 = pengingat dinonaktifkan. Ini indeks pemakaian, bukan sisa tinta fisik.</small></label><button type="button" :disabled="usageBusy" @click="savePrinterUsage('limit')">Simpan batas</button><button type="button" class="ghost" :disabled="usageBusy" @click="savePrinterUsage('refill')">Sudah refill · mulai dari 0</button></div>
          <p class="muted">Dihitung setelah job selesai diproses antrean, termasuk salinan dan cetak ulang. Cetak di luar Paperbell, hasil macet/batal sebagian, dan test print dapat dicatat melalui koreksi. Cleaning tidak dikonversi menjadi poin otomatis.</p>
          <details class="usage-details"><summary>Koreksi / cetak di luar Paperbell</summary><div class="usage-actions"><label>Tambahan halaman A5<input type="number" step="1" v-model.number="usageAdjustment.a5"></label><label>Tambahan halaman B5<input type="number" step="1" v-model.number="usageAdjustment.b5"></label><label>Alasan<input v-model.trim="usageAdjustment.note" maxlength="255" placeholder="Contoh: cetak di luar Paperbell / kurangi hasil gagal"></label><button type="button" :disabled="usageBusy" @click="savePrinterUsage('adjust')">Catat koreksi</button></div><small>Isi jumlah sisi tercetak. Gunakan angka minus untuk mengurangi hitungan.</small></details>
          <details class="usage-details"><summary>Riwayat periode refill</summary><div class="usage-table-wrap"><table><thead><tr><th>Mulai</th><th>Selesai</th><th>A5</th><th>B5</th><th>Poin</th><th>Batas</th></tr></thead><tbody><tr v-for="period in printerUsage.history" :key="period.id"><td>{{period.started_text}}</td><td>{{period.ended_text}}</td><td>{{period.a5}}</td><td>{{period.b5}}</td><td>{{period.points}}</td><td>{{period.point_limit||'Belum diatur'}}</td></tr><tr v-if="!printerUsage.history.length"><td colspan="6">Belum ada periode selesai.</td></tr></tbody></table></div></details>
          <details class="usage-details"><summary>Aktivitas periode ini (maks. 30; yang perlu koreksi di atas)</summary><div class="usage-table-wrap"><table><thead><tr><th>Waktu</th><th>Sumber</th><th>A5</th><th>B5</th><th>Catatan</th></tr></thead><tbody><tr v-for="event in printerUsage.events" :key="event.id"><td>{{new Date(Number(event.created_at)*1000).toLocaleString('id-ID',{timeZone:'Asia/Jakarta'})}}</td><td>{{event.job_id?'Job #'+event.job_id:'Koreksi manual'}}</td><td>{{event.a5}}</td><td>{{event.b5}}</td><td>{{event.note||'Selesai diproses antrean'}}<span v-if="event.created_by"> · {{event.created_by}}</span></td></tr><tr v-if="!printerUsage.events.length"><td colspan="5">Belum ada aktivitas.</td></tr></tbody></table></div></details>
        </article>
        <div v-if="printerSettings" class="settings-grid">
          <article class="panel printer-list-panel">
            <div class="panel-head">
<div>
<h3>Printer yang ditampilkan</h3>
<p>Hanya printer terpilih yang muncul pada pilihan cetak produk dan label.</p>
</div>
<span class="badge blue">{{printerSettings.visible.length}} / {{printerSettings.installed.length}} aktif</span>
</div>
            <div class="settings-actions">
<button class="ghost" @click="selectAllPrinters(true)">Pilih semua</button>
<button class="ghost" @click="selectAllPrinters(false)">Kosongkan</button>
<button class="ghost" @click="loadPrinterSettings">Deteksi ulang</button>
</div>
            <div v-if="!printerSettings.installed.length" class="empty printer-empty">{{printerSettings.platform==='cups'?'CUPS tidak mendeteksi printer pada host Ubuntu.':'Windows tidak mendeteksi printer pada komputer host.'}}</div>
            <label v-for="printer in printerSettings.installed" :key="printer" class="printer-option">
              <input type="checkbox" :checked="printerSettings.visible.includes(printer)" @change="togglePrinter(printer,$event.target.checked)">
              <span>
<b>{{printer}}</b>
<small>{{printerSettings.visible.includes(printer)?'Ditampilkan di web':'Disembunyikan'}}</small>
</span>
              <i :class="printerSettings.visible.includes(printer)?'online':'muted'">
</i>
            </label>
          </article>
          <article class="panel printer-rules-panel">
            <div class="panel-head">
<div>
<h3>Default dan override</h3>
<p>Aturan ini diterapkan oleh print worker di komputer host.</p>
</div>
</div>
            <label>Printer default label pengiriman
              <select v-model="printerSettings.default_label_printer">
<option value="" disabled>Pilih printer…</option>
<option v-for="printer in printerSettings.visible" :value="printer">{{printer}}</option>
</select>
              <small>Dipilih otomatis untuk PDF label/resi.</small>
            </label>
            <label>Override mapping Brother
              <select v-model="printerSettings.override_brother">
<option value="">Otomatis — ikuti mapping PDF</option>
<option v-for="printer in printerSettings.visible" :value="printer">{{printer}}</option>
</select>
              <small>Mapping dengan nama printer mengandung “Brother” dapat dialihkan ke printer ini.</small>
            </label>
            <label>Override mapping EPSON L3210
              <select v-model="printerSettings.override_l3210">
<option value="">Otomatis — ikuti mapping PDF</option>
<option v-for="printer in printerSettings.visible" :value="printer">{{printer}}</option>
</select>
              <small>Mapping dengan nama printer mengandung “L3210” dapat dialihkan ke printer ini.</small>
            </label>
            <div class="settings-note">
<b>Berlaku global</b>
<p>Perubahan tersimpan di MySQL dan langsung dipakai komputer lain saat membuka atau memperbarui halaman.</p>
</div>
            <button class="save-settings" :disabled="busy||!printerSettings.visible.length||!printerSettings.default_label_printer" @click="savePrinterSettings">{{busy?'Menyimpan…':'Simpan konfigurasi printer'}}</button>
          </article>
        </div>
      </section>

      <div v-if="queueWidgetVisible" class="printer-queue-widget">
        <button v-if="!queuePanelOpen" class="printer-queue-fab" :class="{'has-incident':unacknowledgedPrinterIncidents().length,'usage-check':queueData.printerUsage?.needs_check}" type="button" aria-expanded="false" aria-controls="printer-queue-drawer" @click="openQueuePanel">
          <span class="printer-queue-fab-icon" aria-hidden="true">&#128424;</span>
          <span class="printer-queue-fab-copy">
            <b>{{unacknowledgedPrinterIncidents().length?unacknowledgedPrinterIncidents().length+' masalah':queueWidgetCount+' job berjalan'}}</b>
            <small>{{unacknowledgedPrinterIncidents().length?'Segera periksa printer':(queueData.printerUsage?.needs_check?'WF-C5390: cek tinta':queueWidgetPrinterSummary)}}</small>
          </span>
          <span class="printer-queue-fab-count">{{unacknowledgedPrinterIncidents().length||queueWidgetCount}}</span>
        </button>

        <button v-if="queuePanelOpen" class="printer-queue-scrim" type="button" aria-label="Tutup panel Printer Job" @click="closeQueuePanel"></button>

        <section v-if="queuePanelOpen" id="printer-queue-drawer" class="printer-queue-drawer open" role="dialog" aria-modal="true" aria-label="Printer Job" @scroll.passive="handleWindowScroll">
          <div class="printer-queue-drawer-head">
            <div>
              <span class="eyebrow">PRINTER LIVE</span>
              <h2>Printer Job</h2>
              <p>Diperbarui otomatis dari host.</p>
            </div>
            <button class="printer-queue-close" type="button" aria-label="Tutup panel" @click="closeQueuePanel">&times;</button>
          </div>

          <p v-if="queueWidgetError" class="printer-incident-message" role="alert">{{queueWidgetError}} Status antrean belum diperbarui.</p>
          <article v-for="s in (queueData.manualSessions||[])" :key="'manual-'+s.id" class="panel personal-manual-session">
            <div class="personal-manual-heading"><h3>{{s.replacement?'Cetak pengganti':'Cetak manual'}} #{{s.id}}</h3><span>{{s.sheet_count||30*Number(s.copies)}} lembar</span></div>
            <p v-if="s.replacement" class="personal-manual-prompt">Pengganti lembar {{s.replacement.sheet_from}}–{{s.replacement.sheet_to}} (halaman {{2*Number(s.replacement.sheet_from)-1}}–{{2*Number(s.replacement.sheet_to)}}). {{s.sheet_count}} lembar rusak dicatat: {{s.replacement.note}}. Gunakan kertas baru, pisahkan hasil yang masih bagus.</p>
            <p class="personal-manual-status">{{manualStatus(s)}}</p>
            <p v-if="s.status==='waiting_flip'" class="personal-manual-prompt">Setelah semua kertas keluar, balik seluruh tumpukan kiri–kanan, lalu masukkan kembali.</p>
            <p v-if="s.status==='waiting_check'" class="personal-manual-prompt">{{s.replacement?'Periksa hasil pengganti, lalu gabungkan dengan lembar yang masih bagus. Periksa seluruh pak sebelum selesai.':'Periksa urutan 1–60 per pak; halaman awal dan akhir kosong.'}}</p>
            <p v-if="['failed','cancelled'].includes(s.odd_job_id?s.odd_status:s.even_status)" class="personal-manual-prompt">Periksa printer. Coba ulang lewat job terkait.</p>
            <details class="personal-manual-details">
              <summary>Detail &amp; panduan</summary>
              <p>{{s.order_sn||'Cetak dari mapping'}} · WF-C5390 Custom Color</p>
              <p>Personal 95 × 171 mm · tray atas. Job lain di printer ini menunggu sampai sesi selesai.</p>
              <p>Genap menaik &rarr; balik tumpukan &rarr; ganjil menaik. Balik seperti membuka buku, tanpa menukar atas–bawah atau urutan lembar. Masukkan semua lembar dengan sisi kosong menghadap area cetak.</p>
            </details>
            <div class="personal-manual-actions">
              <button v-if="s.status==='waiting_flip'&&['submitted','completed'].includes(s.even_status)" :disabled="!!queueActionKey" @click="manualSessionAction(s,'continue')">Sudah dibalik · lanjut</button>
              <button v-if="s.status==='waiting_check'&&['submitted','completed'].includes(s.odd_status)" :disabled="!!queueActionKey" @click="manualSessionAction(s,'finish')">Hasil sesuai · selesai</button>
              <button v-if="s.status==='waiting_check'" class="ghost" :disabled="!!queueActionKey||s.even_status!=='completed'||s.odd_status!=='completed'" @click="openPersonalReplacement(s)">Cetak pengganti</button>
              <small v-if="s.status==='waiting_check'&&(s.even_status!=='completed'||s.odd_status!=='completed')">Cetak pengganti tersedia setelah kedua job selesai di antrean printer.</small>
              <button class="ghost" :disabled="!!queueActionKey" @click="manualSessionAction(s,'cancel')">Batalkan</button>
            </div>
          </article>
          <details v-if="queueData.personalReplacementHistory?.length" class="personal-manual-details">
            <summary>Riwayat penggantian Personal (20 terakhir)</summary>
            <p v-for="r in queueData.personalReplacementHistory" :key="r.id">{{timeText(r.created_at)}} · {{r.order_sn||'Mapping'}} · sesi #{{r.session_id}} · lembar {{r.sheet_from}}–{{r.sheet_to}} · {{r.damaged_sheets}} lembar rusak · {{r.note}} · {{r.created_by}} · {{manualStatus(r)}}</p>
          </details>
          <div v-if="queueData.printerUsage" class="usage-queue-summary" :class="{'usage-check':queueData.printerUsage.needs_check}">
            <div class="usage-queue-head"><b>WF-C5390</b><button type="button" class="link" @click="closeQueuePanel();go('printers')">Detail</button></div>
            <div v-if="queueData.printerUsage.point_limit>0" class="usage-progress"><progress :value="queueData.printerUsage.points" :max="queueData.printerUsage.point_limit" :aria-label="'Pemakaian WF-C5390 '+queueData.printerUsage.percent+' persen'"></progress><span><strong>{{queueData.printerUsage.percent.toLocaleString('id-ID')}}% terpakai</strong> &middot; {{queueData.printerUsage.points.toLocaleString('id-ID')}} / {{queueData.printerUsage.point_limit.toLocaleString('id-ID')}} poin</span></div>
            <strong v-if="queueData.printerUsage.needs_check" role="status">Cek tinta / isi bila perlu · sudah mencapai 50% batas</strong>
            <span v-else-if="!queueData.printerUsage.point_limit">Atur batas poin untuk pengingat 50%.</span>
            <span v-if="queueData.printerUsage.unresolved_jobs">Ada job yang perlu koreksi manual.</span>
          </div>
          <div class="printer-queue-totals">
            <div><strong>{{queueWidgetAppJobs.length}}</strong><span>Job Paperbell</span></div>
            <div v-if="unmatchedSpoolerJobs().length"><strong>{{unmatchedSpoolerJobs().length}}</strong><span><?= PHP_OS_FAMILY === 'Windows' ? 'Windows lainnya' : 'CUPS lainnya' ?></span></div>
          </div>

          <div v-if="(queueData.incidents||[]).length" class="printer-queue-section printer-incident-section">
            <h3>Masalah aktif</h3>
            <div class="printer-incidents">
              <article v-for="incident in (queueData.incidents||[])" :key="incident.id" class="printer-incident-card" :class="{acknowledged:incident.acknowledged_at}">
                <div class="printer-incident-card-head">
                  <span class="status-icon" aria-hidden="true">!</span>
                  <div>
                    <b>{{incident.title}}</b>
                    <small>{{incident.printer||'Komputer host'}} · {{incident.createdText}}</small>
                  </div>
                  <span class="badge" :class="incident.acknowledged_at?'gray':'red'">{{incident.acknowledged_at?'Diperiksa':'Perlu tindakan'}}</span>
                </div>
                <p v-if="incident.order_sn||incident.original_name" class="printer-incident-document">{{incident.order_sn||incident.original_name}}</p>
                <p class="printer-incident-message">{{incident.technical_message}}</p>
                <p class="printer-incident-guidance"><b>Yang perlu dicek:</b> {{incident.guidance}}</p>
                <div class="printer-queue-job-actions">
                  <button v-if="incident.print_job_id" type="button" :disabled="!!queueActionKey" @click="retryIncident(incident)">Coba lagi</button>
                  <button v-if="!incident.acknowledged_at" class="ghost" type="button" :disabled="!!queueActionKey" @click="acknowledgeIncident(incident)">Sudah diperiksa</button>
                </div>
              </article>
            </div>
          </div>

          <div class="printer-queue-section">
            <h3>Printer aktif / tujuan</h3>
            <div class="printer-queue-printers">
              <article v-for="printer in visibleQueuePrinters()" :key="printer.name">
                <span class="dot" :class="printer.active?'online':'danger'"></span>
                <div>
                  <b>{{printer.name}}</b>
                  <small>{{printer.status}} · {{printer.queue_count||0}} di spooler</small>
                </div>
                <div class="printer-queue-printer-actions">
                  <span class="badge" :class="printer.active?'green':'red'">{{printer.active?'Aktif':'Masalah'}}</span>
                  <button v-if="printer.error_type==='paused'" type="button" :disabled="!!queueActionKey" @click="enablePrinter(printer)">{{queueActionKey===`printer-${printer.name}`?'Mengaktifkan…':'Aktifkan printer'}}</button>
                </div>
              </article>
            </div>
          </div>

          <div class="printer-queue-section">
            <h3>Job Paperbell</h3>
            <div class="printer-queue-jobs">
              <article v-for="job in queueWidgetAppJobs" :key="job.id" class="printer-queue-job">
                <div class="printer-queue-job-copy">
                  <b>No. Order: {{job.order_sn||'-'}}</b>
                  <small class="printer-queue-job-name" :title="spoolerProductLabel(job,false)">{{spoolerProductLabel(job)}}</small>
                </div>
                <div class="printer-queue-job-status">
                  <span class="badge" :class="appJobStatusClass(job)">{{appJobStatusLabel(job)}}</span>
                  <small :title="job.printer||''">{{job.printer||'Printer belum dipilih'}}</small>
                  <small v-if="appJobProgressText(job)" class="printer-queue-progress">{{appJobProgressText(job)}}</small>
                </div>
                <div v-if="appJobMoveTargets(job).length" class="printer-queue-move">
                  <select :value="appJobSpooler(job)?.move_printer||''" :disabled="!!queueActionKey" aria-label="Printer tujuan" @focus="beginQueueMoveSelection" @change="selectAppJobMove(job,$event)" @blur="endQueueMoveSelection">
                    <option value="">Pilih printer tujuan…</option>
                    <option v-for="printer in appJobMoveTargets(job)" :key="printer.name" :value="printer.name">{{printer.name}}</option>
                  </select>
                  <button type="button" :disabled="!!queueActionKey||!appJobSpooler(job)?.move_printer" @click="moveAppJob(job)">Pindah</button>
                </div>
                <div v-if="appJobCanCancel(job)" class="printer-queue-job-actions">
                  <button class="danger-button" type="button" :disabled="!!queueActionKey" @click="cancelAppJob(job)">Cancel</button>
                </div>
              </article>
              <p v-if="!queueWidgetAppJobs.length" class="printer-queue-empty">Tidak ada job yang sedang berjalan.</p>
            </div>
          </div>

          <div v-if="unmatchedSpoolerJobs().length" class="printer-queue-section">
            <h3>Antrean <?= PHP_OS_FAMILY === 'Windows' ? 'Windows' : 'CUPS' ?> lainnya</h3>
            <p class="printer-queue-empty">Job lain yang terdeteksi pada printer host.</p>
            <div class="printer-queue-jobs">
              <article v-for="job in unmatchedSpoolerJobs()" :key="job.printer+'-'+job.job_id" class="printer-queue-job">
                <div>
                  <b>Spooler #{{job.job_id}}</b>
                  <small class="printer-queue-job-name">No. Order: {{job.order_sn||'-'}}</small>
                  <small :title="spoolerProductLabel(job,false)">{{spoolerProductLabel(job)}}</small>
                </div>
                <span class="badge blue">{{job.status||'Queued'}}</span>
                <div v-if="job.print_job_id&&spoolerMoveTargets(job).length" class="printer-queue-move">
                  <select v-model="job.move_printer" :disabled="!!queueActionKey" aria-label="Printer tujuan" @focus="beginQueueMoveSelection" @change="endQueueMoveSelection" @blur="endQueueMoveSelection">
                    <option value="">Pilih printer tujuan…</option>
                    <option v-for="printer in spoolerMoveTargets(job)" :key="printer.name" :value="printer.name">{{printer.name}}</option>
                  </select>
                  <button type="button" :disabled="!!queueActionKey||!job.move_printer" @click="moveSpoolerJob(job)">Pindah</button>
                </div>
                <div class="printer-queue-job-actions">
                  <button class="ghost" type="button" :disabled="!!queueActionKey" @click="spoolerAction(job,'pause')">Pause</button>
                  <button class="ghost" type="button" :disabled="!!queueActionKey" @click="spoolerAction(job,'resume')">Resume</button>
                  <button class="danger-button" type="button" :disabled="!!queueActionKey" @click="spoolerAction(job,'cancel')">Cancel</button>
                </div>
              </article>
            </div>
          </div>
        </section>
      </div>
      <div v-if="personalReplacement.open" class="modal-backdrop personal-replacement-modal" @click.self="!personalReplacement.busy&&(personalReplacement.open=false)">
        <form class="modal-card manual-order-modal" role="dialog" aria-modal="true" aria-labelledby="replacement-title" @submit.prevent="submitPersonalReplacement">
          <div class="modal-head"><div><span class="eyebrow">PERSONAL 30 LEMBAR</span><h2 id="replacement-title">Cetak pengganti</h2><p>{{personalReplacement.line?.mapping_sku_id||personalReplacement.line?.item_key||personalReplacement.session?.order_sn||'Sesi manual'}} · satu pak per penggantian</p></div><button type="button" class="icon-button" aria-label="Tutup" :disabled="personalReplacement.busy" @click="personalReplacement.open=false">×</button></div>
          <div class="manual-order-body">
            <p>Pilih nomor lembar fisik yang rusak. Setiap lembar berisi dua halaman; hasil yang masih bagus tetap dipakai.</p>
            <div class="mapping-pdf-settings"><label>Lembar awal<input type="number" min="1" max="30" step="1" required v-model.number="personalReplacement.sheet_from" :disabled="personalReplacement.busy"></label><label>Lembar akhir<input type="number" :min="personalReplacement.sheet_from||1" max="30" step="1" required v-model.number="personalReplacement.sheet_to" :disabled="personalReplacement.busy"></label></div>
            <p v-if="personalReplacement.sheet_from>=1&&personalReplacement.sheet_to>=personalReplacement.sheet_from&&personalReplacement.sheet_to<=30"><b>{{personalReplacement.sheet_to-personalReplacement.sheet_from+1}} lembar baru</b> · halaman {{2*personalReplacement.sheet_from-1}}–{{2*personalReplacement.sheet_to}}. Fase genap → balik tumpukan → fase ganjil. Halaman kosong tetap ikut.</p>
            <label>Alasan salah cetak<input required maxlength="255" v-model.trim="personalReplacement.note" :disabled="personalReplacement.busy" placeholder="Contoh: salah orientasi 8 lembar awal"></label>
            <p class="muted">Jumlah lembar rusak dan alasan disimpan di riwayat penggantian. Hasil akhirnya tetap satu pak. Siapkan hanya kertas pengganti di tray atas WF-C5390 Custom Color.</p>
          </div>
          <div class="manual-order-footer"><button type="button" class="ghost" :disabled="personalReplacement.busy" @click="personalReplacement.open=false">Batal</button><button type="submit" :disabled="personalReplacement.busy||!!queueActionKey">{{personalReplacement.busy?'Mengantre…':'Mulai fase genap'}}</button></div>
        </form>
      </div>

      <div v-if="orderNoteDialog" class="modal-backdrop" @click.self="closeOrderNote()">
        <section class="modal-card order-note-modal" role="dialog" aria-modal="true" aria-labelledby="order-note-title">
          <div class="modal-head"><div><span class="eyebrow">CATATAN ORDER</span><h2 id="order-note-title">Baca sebelum cetak</h2><p>Order {{orderNoteDialog.order_sn}}</p></div></div>
          <p class="order-note-content">{{orderNoteDialog.note}}</p>
          <div class="order-note-actions"><button type="button" class="ghost" :disabled="orderNoteSaving" @click="closeOrderNote()">Batal</button><button type="button" :disabled="orderNoteSaving" @click="acknowledgeOrderNote">{{orderNoteSaving?'Menyimpan…':'Saya sudah baca, lanjut cetak'}}</button></div>
        </section>
      </div>
      <dialog ref="orderImageDialog" class="order-image-dialog" aria-labelledby="order-image-title" @cancel.stop="orderImagePreview=null" @keydown.esc.stop @click.self="closeOrderImage">
        <article v-if="orderImagePreview" class="order-image-content">
          <header class="modal-head"><div><h2 id="order-image-title">{{orderImagePreview.title}}</h2><p>{{orderImagePreview.variant}}</p></div><button type="button" class="icon-button" aria-label="Tutup gambar" autofocus @click="closeOrderImage">×</button></header>
          <img class="order-image-large" :src="orderImagePreview.url" :alt="orderImagePreview.variant">
        </article>
      </dialog>
      <div v-if="customerHistory" class="modal-backdrop" @click.self="customerHistory=null">
        <article class="modal-card history-modal">
<div class="modal-head">
<div>
<span class="eyebrow">CUSTOMER HISTORY</span>
<div class="customer-detail-name"><h2>{{customerHistory.buyer}}</h2>
<span v-if="customerHistory.loyalty" class="customer-loyalty-badges">
<span v-if="customerHistory.loyalty.primary" class="loyalty-badge loyalty-primary" :class="'loyalty-'+customerHistory.loyalty.primary.key" tabindex="0" :aria-label="customerHistory.loyalty.primary.title+': '+customerHistory.loyalty.primary.tooltipDetail">
<span aria-hidden="true">{{customerHistory.loyalty.primary.icon}}</span> {{customerHistory.loyalty.primary.label}}
<span class="loyalty-tooltip" role="tooltip"><strong>{{customerHistory.loyalty.primary.icon}} {{customerHistory.loyalty.primary.title}}</strong><span>{{customerHistory.loyalty.primary.description}}</span><small>{{customerHistory.loyalty.primary.tooltipDetail}}</small></span>
</span>
<span v-for="badge in customerHistory.loyalty.secondary" :key="badge.key" class="loyalty-badge loyalty-secondary" :class="'loyalty-'+badge.key" tabindex="0" :aria-label="badge.title+': '+badge.tooltipDetail">
<span aria-hidden="true">{{badge.icon}}</span> {{badge.label}}
<span class="loyalty-tooltip" role="tooltip"><strong>{{badge.icon}} {{badge.title}}</strong><small>{{badge.tooltipDetail}}</small></span>
</span>
</span></div>
<p>1 tahun terakhir: {{customerHistory.summary.orders}} order · {{customerHistory.summary.lines}} item · total {{customerHistory.summary.qty}} pcs</p>
</div>
<button class="icon-button" @click="customerHistory=null">×</button>
</div>
<div class="table-card modal-table">
<table>
<thead>
<tr>
<th>Tanggal</th>
<th>Order</th>
<th>Produk</th>
<th>Variasi</th>
<th>Qty</th>
</tr>
</thead>
<tbody>
<tr v-if="!customerHistory.items.length">
<td colspan="5" class="empty">Belum ada riwayat customer.</td>
</tr>
<tr v-for="row in customerHistory.items">
<td>{{row.createdText}}</td>
<td>{{row.order_sn}}</td>
<td>{{row.item_name}}</td>
<td>{{row.model_name||'-'}}</td>
<td>{{row.qty}}</td>
</tr>
</tbody>
</table>
</div>
</article>
      </div>
      <div v-if="inventoryHistory" class="modal-backdrop" @click.self="inventoryHistory=null">
        <article class="modal-card history-modal">
<div class="modal-head">
<div>
<span class="eyebrow">INVENTORY HISTORY</span>
<h2>{{inventoryHistory.name}}</h2>
</div>
<button class="icon-button" @click="inventoryHistory=null">×</button>
</div>
<div class="table-card modal-table">
<table>
<thead>
<tr>
<th>Waktu</th>
<th>Aktivitas</th>
<th>Perubahan</th>
<th>Stok akhir</th>
<th>Order / Catatan</th>
<th>Pengguna</th>
</tr>
</thead>
<tbody>
<tr v-for="row in inventoryHistory.items">
<td>{{row.createdText}}</td>
<td>{{row.movement_type}}</td>
<td :class="row.qty_delta>=0?'text-success':'text-error'">{{row.qty_delta>0?'+':''}}{{row.qty_delta}}</td>
<td>{{row.qty_after}}</td>
<td>{{row.order_sn||row.note}}</td>
<td>{{row.created_by}}</td>
</tr>
</tbody>
</table>
</div>
</article>
      </div>

      <div v-if="scannerOpen" class="modal-backdrop barcode-backdrop" @click.self="closeInventoryScanner">
        <article class="modal-card barcode-modal">
          <div class="modal-head">
            <div><span class="eyebrow">SCAN ORDER</span><h2>Scan barcode label</h2><p>Arahkan kamera ke barcode atau QR pada label pengiriman.</p></div>
            <button class="icon-button" @click="closeInventoryScanner">×</button>
          </div>
          <div class="barcode-body">
            <div id="inventory-barcode-reader" class="barcode-reader"></div>
            <p class="barcode-status" :class="{error:scannerError}">{{scannerStatus}}</p>
            <div v-if="!scannerSecureContext" class="barcode-certificate-notice">
              <b>Kamera live memerlukan sertifikat di Android</b>
              <span>Instal sertifikat sekali, lalu buka versi HTTPS dan izinkan akses kamera.</span>
              <a href="http://app.paperbell.id/paperbell-local-ca.crt" download="paperbell-local-ca.crt">Unduh sertifikat kamera</a>
            </div>
            <label class="barcode-photo-button">
              <input type="file" accept="image/*" capture="environment" @change="scanInventoryPhoto">
              Ambil foto barcode
            </label>
            <div v-if="scannerMatches.length" class="barcode-matches">
              <p v-if="scannerMatches.length>1">Ada beberapa order yang cocok. Pilih order:</p>
              <button v-for="order in scannerMatches" :key="order.order_sn" class="barcode-match" @click="selectScannedOrder(order)">
                <b>{{order.order_sn}}</b><span>{{order.tracking_number?'Resi '+order.tracking_number+' · ':''}}{{order.buyer_username||'Tanpa nama pembeli'}} · {{order.item_qty}} item</span>
              </button>
            </div>
          </div>
        </article>
      </div>

      <transition name="pdf-drawer">
        <div v-if="labelPreview" class="pdf-drawer-backdrop" @click.self="closeLabelPreview">
          <aside class="pdf-drawer-panel" :class="{'is-swiping':pdfDrawerSwipe.tracking}" :style="{'--pdf-drawer-drag':pdfDrawerSwipe.deltaX+'px'}" role="dialog" aria-modal="true" :aria-label="'Preview PDF '+(labelPreview.title||labelPreview.order_sn)">
            <div class="label-preview-content">
              <div class="pdf-drawer-swipe-handle" aria-hidden="true" @touchstart="startPdfDrawerSwipe" @touchmove="movePdfDrawerSwipe" @touchend="endPdfDrawerSwipe" @touchcancel="cancelPdfDrawerSwipe"><i></i></div>
              <div class="label-preview-head">
                <div><span class="eyebrow">{{labelPreview.order_sn?'RESI PENGIRIMAN':'PREVIEW PDF'}}</span><b>{{labelPreview.title||labelPreview.order_sn}}</b></div>
                <div class="label-preview-head-actions"><button class="ghost" @click="openLabelNewTab">Buka tab baru ↗</button><button class="ghost label-preview-close" type="button" aria-label="Tutup preview" @click="closeLabelPreview">&times;</button></div>
              </div>
              <div class="pdf-viewer-toolbar" v-if="labelPdfState.pages">
                <div v-if="labelPreview.order_sn&&view==='labels'" class="pdf-order-controls">
                  <button class="ghost" type="button" aria-label="Order sebelumnya" :disabled="labelPdfState.loading||labelPreviewIndex<=0" @click="openAdjacentLabel(-1)">&larr;</button>
                  <span>Order {{labelPreviewIndex+1}} / {{labelPreviewRows.length}}</span>
                  <button class="ghost" type="button" aria-label="Order berikutnya" :disabled="labelPdfState.loading||labelPreviewIndex<0||labelPreviewIndex>=labelPreviewRows.length-1" @click="openAdjacentLabel(1)">&rarr;</button>
                </div>
                <div class="pdf-page-controls">
                  <span>Halaman {{labelPdfState.page}} / {{labelPdfState.pages}}</span>
                </div>
                <div class="pdf-zoom-controls">
                  <button class="ghost" type="button" aria-label="Perkecil PDF" :disabled="labelPdfState.loading||labelPdfState.zoom<=60" @click="labelPdfZoom(0.8)">&minus;</button>
                  <button class="ghost pdf-zoom-value" type="button" title="Pas ke lebar" :disabled="labelPdfState.loading" @click="labelPdfFit">{{labelPdfState.zoom}}%</button>
                  <button class="ghost" type="button" aria-label="Perbesar PDF" :disabled="labelPdfState.loading||labelPdfState.zoom>=250" @click="labelPdfZoom(1.25)">+</button>
                </div>
              </div>
              <div ref="labelPdfViewport" class="pdf-viewer-viewport" :class="{loading:labelPdfState.loading}">
                <div class="pdf-page-stack"><canvas ref="labelPdfCanvas" :aria-label="'Preview PDF '+(labelPreview.title||labelPreview.order_sn)"></canvas></div>
                <div v-if="labelPdfState.loading" class="pdf-viewer-message" role="status"><span class="pdf-spinner"></span>Memuat preview&hellip;</div>
                <div v-else-if="labelPdfState.error" class="pdf-viewer-message error" role="alert"><b>Preview gagal</b><span>{{labelPdfState.error}}</span><button type="button" @click="openLabelNewTab">Buka PDF</button></div>
              </div>
              <div v-if="labelPreviewRow" class="label-preview-actions">
                <button type="button" :disabled="!labelPrinter||labelPreviewRow.labelPrinting" @click="printPreviewLabel">{{labelPreviewRow.labelPrinting?'Mengantre…':'Cetak label'}}</button>
                <button class="ghost" type="button" :class="{revert:labelPreviewRow.resi_printed}" :disabled="labelPreviewRow.statusChanging" @click="togglePreviewPrinted">{{labelPreviewRow.resi_printed?'Tandai belum cetak':'Tandai sudah cetak'}}</button>
              </div>
            </div>
          </aside>
        </div>
      </transition>
    </main>
  </div>

</div>
<script src="assets/vue.global.prod.js">
</script>
<script src="assets/product-traffic.js?v=3"></script>
<script src="assets/boost-history.js?v=1"></script>
<script src="assets/instagram-reels.js?v=1"></script>
<script src="assets/app.js?v=192">
</script>
</body>
</html>
