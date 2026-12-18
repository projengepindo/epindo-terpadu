@verbatim
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>EPINDO CBD Calculator — Line PBR, PZ6 &amp; PN1</title>
  @endverbatim
  @vite(['resources/css/app.css'])
  {!! \Illuminate\Support\Facades\Vite::fonts() !!}
  <script src="{{ asset('vendor/chartjs/chart-4.4.1.umd.min.js') }}"></script>
  <script src="{{ asset('vendor/xlsx/xlsx-0.18.5.full.min.js') }}"></script>
  <script src="{{ asset('vendor/pdfjs/pdf-3.11.174.min.js') }}"></script>
  <script>
    window.__PDFJS_WORKER_SRC = @json(asset('vendor/pdfjs/pdf.worker-3.11.174.min.js'));
    window.__CBD_NEW_PARTS = @json($cbdNewParts ?? []);
    window.__CBD_SELECTED_NEW_PART_ID = @json($selectedNewPartId ?? 0);
    window.__CSRF_TOKEN = @json(csrf_token());
  </script>
  @verbatim
  <style>
    body { font-family: 'Inter', system-ui, -apple-system, sans-serif; }
    .stamp-badge {
      border: 3px double #C00000;
      background-color: #FDEDEC;
      color: #C00000;
      font-weight: 800;
      letter-spacing: 0.04em;
      user-select: none;
    }
    @media print {
      body { background: #fff !important; }
      .no-print { display: none !important; }
      .print-only-sheet {
        box-shadow: none !important;
        border: none !important;
        margin: 0 !important;
        padding: 0 !important;
        max-width: 100% !important;
      }
    }
  </style>
</head>
<body class="bg-slate-100 text-slate-800 min-h-screen flex flex-col">

  <!-- Top Header -->
  <header class="bg-[#1B365D] text-white shadow-md no-print sticky top-0 z-30">
    <div class="max-w-7xl mx-auto px-3 sm:px-5 py-3 flex flex-wrap items-center justify-between gap-3">
      <div class="flex items-center gap-3">
        <div class="w-10 h-10 rounded-lg bg-white/15 border border-white/25 flex items-center justify-center font-extrabold text-sm tracking-tight">
          EP
        </div>
        <div>
          <h1 class="text-sm sm:text-base font-bold leading-tight">EPINDO CBD &amp; Quotation App</h1>
          <p class="text-[11px] sm:text-xs text-slate-300">PT. Elektroplating Superindo — Terintegrasi 3 Line Produksi</p>
        </div>
      </div>

      <!-- Line Switcher -->
      <div class="flex items-center gap-1.5 bg-slate-900/40 p-1 rounded-lg">
        <button type="button" data-line="PBR" class="line-btn px-3 py-1.5 rounded-md text-xs font-semibold transition">Line PBR (Barrel)</button>
        <button type="button" data-line="PZ6" class="line-btn px-3 py-1.5 rounded-md text-xs font-semibold transition">Line PZ6 (Rack)</button>
        <button type="button" data-line="PN1" class="line-btn px-3 py-1.5 rounded-md text-xs font-semibold transition">Line PN1 (Nickel)</button>
      </div>

      <!-- User Role / Login Session (4 Levels) + Notification Bell -->
      <div class="flex items-center gap-2">
        <a href="/marketing-cso/new-parts/pipeline" class="px-3 py-1.5 rounded-lg text-xs font-semibold bg-white/10 hover:bg-white/20 border border-white/20 text-white transition" title="Kembali ke Dashboard Pipeline New Part">&larr; Dashboard Pipeline</a>
        <button type="button" id="btnNotifBell" class="relative px-2.5 py-1.5 rounded-lg text-xs font-bold bg-red-600/90 hover:bg-red-700 text-white border border-red-400/50 transition flex items-center gap-1" title="Lihat dokumen menunggu tanda tangan">
          <span>🔔</span>
          <span id="notifBellCount" class="text-[11px]">0</span>
        </button>
        <button type="button" id="btnAdminToggle" class="px-3 py-1.5 rounded-lg text-xs font-semibold bg-blue-500/25 hover:bg-blue-500/35 border border-blue-300/40 text-white transition flex items-center gap-1.5">
          <span id="hdrUserBadge">👤 Staff Marketing (Lv.1)</span>
        </button>
      </div>
    </div>

    <!-- Navigation Tabs -->
    <div class="bg-[#122645] border-t border-white/10">
      <div class="max-w-7xl mx-auto px-3 sm:px-5 flex overflow-x-auto gap-1 py-1.5">
        <button type="button" data-tab="calc" class="tab-btn whitespace-nowrap px-3.5 py-2 rounded-md text-xs font-semibold transition">1. Input &amp; Kalkulator</button>
        <button type="button" data-tab="sim" class="tab-btn whitespace-nowrap px-3.5 py-2 rounded-md text-xs font-semibold transition">2. Simulasi Shift &amp; Loading</button>
        <button type="button" data-tab="form" class="tab-btn whitespace-nowrap px-3.5 py-2 rounded-md text-xs font-semibold transition">3. Cetak Form Analisa</button>
        <button type="button" data-tab="quot" class="tab-btn whitespace-nowrap px-3.5 py-2 rounded-md text-xs font-semibold transition">4. Form Penawaran</button>
        <button type="button" data-tab="master" class="tab-btn whitespace-nowrap px-3.5 py-2 rounded-md text-xs font-semibold transition">5. Master Parameter</button>
        <button type="button" data-tab="db" class="tab-btn whitespace-nowrap px-3.5 py-2 rounded-md text-xs font-semibold transition">6. Database &amp; Export Excel</button>
      </div>
    </div>
  </header>

  <!-- Persistent Pending Signature Notification Banner (Always Shown When Pending > 0) -->
  <div id="pendingSignBanner" class="no-print hidden bg-amber-50 border-b-2 border-amber-400 text-amber-950">
    <div class="max-w-7xl mx-auto px-3 sm:px-5 py-2.5 flex flex-wrap items-center justify-between gap-2 text-xs">
      <div class="flex items-center gap-2">
        <span class="inline-flex items-center justify-center w-6 h-6 rounded-full bg-red-600 text-white font-extrabold text-[11px] shrink-0" id="bannerCountBadge">!</span>
        <div>
          <span class="font-extrabold text-red-700">NOTIFIKASI TANDA TANGAN:</span>
          <span id="bannerMsgText" class="font-medium ml-1">Ada dokumen yang menunggu tanda tangan Anda.</span>
        </div>
      </div>
      <div class="flex items-center gap-2">
        <button type="button" id="btnBannerViewAll" class="px-3 py-1 rounded-lg text-xs font-bold bg-amber-600 hover:bg-amber-700 text-white transition">Lihat Daftar (<span id="bannerBtnCount">0</span>)</button>
        <button type="button" id="btnBannerSignFirst" class="px-3 py-1 rounded-lg text-xs font-bold bg-red-600 hover:bg-red-700 text-white transition">✍️ Tanda Tangani Sekarang</button>
      </div>
    </div>
  </div>

  <!-- Notification Queue Modal -->
  <div id="notifModal" class="fixed inset-0 z-50 hidden bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4 no-print">
    <div class="bg-white rounded-2xl shadow-2xl max-w-2xl w-full p-5 border border-slate-200 max-h-[85vh] flex flex-col">
      <div class="flex items-center justify-between border-b border-slate-200 pb-3">
        <div>
          <h2 id="notifModalTitle" class="text-base font-bold text-slate-900">Notifikasi Antrean Tanda Tangan</h2>
          <p id="notifModalSub" class="text-xs text-slate-500 mt-0.5">Daftar seluruh dokumen yang masih perlu ditandatangani.</p>
        </div>
        <button type="button" id="btnCloseNotif" class="px-3 py-1.5 rounded-lg text-xs font-semibold bg-slate-100 hover:bg-slate-200 text-slate-700">Tutup</button>
      </div>
      <div id="notifListBody" class="mt-3 space-y-2 overflow-y-auto flex-1 pr-1"></div>
    </div>
  </div>

  <!-- Toast Notification -->
  <div id="toast" class="fixed bottom-4 right-4 z-50 hidden bg-slate-900 text-white text-xs font-medium px-4 py-2.5 rounded-lg shadow-lg border border-slate-700 no-print"></div>

  <!-- 4-Level User Login & Change Password Modal -->
  <div id="adminModal" class="fixed inset-0 z-50 hidden bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4 no-print">
    <div class="bg-white rounded-2xl shadow-2xl max-w-md w-full p-5 border border-slate-200">
      <div class="flex items-center justify-between border-b border-slate-200 pb-2.5">
        <h2 class="text-base font-bold text-slate-900">Akun User &amp; Password</h2>
        <div class="flex gap-1 bg-slate-100 p-0.5 rounded-lg text-[11px]">
          <button type="button" id="btnModalTabLogin" class="px-2.5 py-1 rounded-md font-bold bg-[#1B365D] text-white">Ganti User</button>
          <button type="button" id="btnModalTabChPass" class="px-2.5 py-1 rounded-md font-semibold text-slate-600 hover:bg-slate-200">Ganti Password</button>
        </div>
      </div>

      <!-- Sub-panel 1: Login / Switch Account -->
      <div id="modalPaneLogin" class="mt-4 space-y-3">
        <p class="text-xs text-slate-500">Pilih akun user terdaftar lalu masukkan password untuk login. Default awal: Staff Mkt (<code>1111</code>), Mgr. Eng (<code>2222</code>), Mgr. Mkt (<code>3333</code>), Admin (<code>12345</code>).</p>
        <div>
          <label for="loginRoleSelect" class="block text-xs font-semibold text-slate-700 mb-1">Pilih Akun User</label>
          <select id="loginRoleSelect" class="w-full px-3 py-2 text-xs font-semibold border border-slate-300 rounded-lg bg-white"></select>
        </div>
        <div>
          <label for="adminPwdInput" class="block text-xs font-semibold text-slate-700 mb-1">Password Akun</label>
          <input id="adminPwdInput" type="password" placeholder="Masukkan password..." class="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-600" />
          <p id="adminPwdErr" class="text-xs text-red-600 mt-1 hidden">Password tidak cocok untuk akun yang dipilih.</p>
        </div>
        <div class="pt-1 flex justify-end gap-2">
          <button type="button" id="btnCancelAdmin" class="px-3.5 py-2 rounded-lg text-xs font-semibold text-slate-600 hover:bg-slate-100">Batal</button>
          <button type="button" id="btnConfirmAdmin" class="px-4 py-2 rounded-lg text-xs font-semibold bg-[#1B365D] text-white hover:bg-[#142947]">Masuk</button>
        </div>
      </div>

      <!-- Sub-panel 2: Change Own Password -->
      <div id="modalPaneChPass" class="mt-4 space-y-3 hidden">
        <p id="chPassUserInfo" class="text-xs text-slate-600 font-medium">Mengubah password untuk user aktif.</p>
        <div>
          <label for="chPassOld" class="block text-xs font-semibold text-slate-700 mb-1">Password Lama</label>
          <input id="chPassOld" type="password" placeholder="Masukkan password saat ini..." class="w-full px-3 py-2 text-xs border border-slate-300 rounded-lg" />
        </div>
        <div>
          <label for="chPassNew" class="block text-xs font-semibold text-slate-700 mb-1">Password Baru (min. 4 karakter)</label>
          <input id="chPassNew" type="password" placeholder="Masukkan password baru..." class="w-full px-3 py-2 text-xs border border-slate-300 rounded-lg" />
        </div>
        <div>
          <label for="chPassConfirm" class="block text-xs font-semibold text-slate-700 mb-1">Konfirmasi Password Baru</label>
          <input id="chPassConfirm" type="password" placeholder="Ulangi password baru..." class="w-full px-3 py-2 text-xs border border-slate-300 rounded-lg" />
        </div>
        <p id="chPassErr" class="text-xs text-red-600 hidden"></p>
        <div class="pt-1 flex justify-end gap-2">
          <button type="button" id="btnCancelChPass" class="px-3.5 py-2 rounded-lg text-xs font-semibold text-slate-600 hover:bg-slate-100">Batal</button>
          <button type="button" id="btnSaveOwnPass" class="px-4 py-2 rounded-lg text-xs font-bold bg-emerald-700 text-white hover:bg-emerald-800">Simpan Password Baru</button>
        </div>
      </div>
    </div>
  </div>

  <!-- Digital Signature Modal (Handwritten Canvas + Password + Timestamp) -->
  <div id="signModal" class="fixed inset-0 z-50 hidden bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4 no-print">
    <div class="bg-white rounded-2xl shadow-2xl max-w-md w-full p-5 border border-slate-200 space-y-3">
      <div class="flex items-center justify-between">
        <h2 id="signModalTitle" class="text-base font-bold text-slate-900">Tanda Tangan Digital</h2>
        <span id="signRoleBadge" class="text-[11px] font-bold px-2.5 py-0.5 rounded-full bg-blue-50 text-blue-700">Role</span>
      </div>
      <p class="text-xs text-slate-500">Goreskan tanda tangan manual di kotak bawah (atau upload gambar TTD), lalu konfirmasi password Anda. Jam &amp; tanggal akan dicetak otomatis di Form Analisa &amp; Penawaran.</p>

      <div>
        <label for="signNameInput" class="block text-xs font-semibold text-slate-700 mb-1">Nama Lengkap Penandatangan</label>
        <input id="signNameInput" type="text" class="w-full px-3 py-1.5 text-xs font-semibold border border-slate-300 rounded-lg" />
      </div>

      <div>
        <div class="flex items-center justify-between mb-1">
          <label class="text-xs font-semibold text-slate-700">Tanda Tangan Manual (Gores dengan Mouse / Jari)</label>
          <div class="flex gap-1.5">
            <label class="text-[11px] font-semibold text-blue-700 hover:underline cursor-pointer">
              Upload PNG
              <input id="signUploadPng" type="file" accept="image/*" class="hidden" />
            </label>
            <button type="button" id="btnClearSigPad" class="text-[11px] font-semibold text-red-600 hover:underline">Bersihkan</button>
          </div>
        </div>
        <div class="border-2 border-dashed border-slate-300 rounded-xl bg-slate-50 overflow-hidden touch-none">
          <canvas id="sigCanvas" width="380" height="130" class="w-full h-32 cursor-crosshair block"></canvas>
        </div>
      </div>

      <div>
        <label for="signPwdInput" class="block text-xs font-semibold text-slate-700 mb-1">Verifikasi Password Digital</label>
        <input id="signPwdInput" type="password" placeholder="Masukkan password Anda untuk menandatangani..." class="w-full px-3 py-2 text-xs border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-emerald-600" />
        <p id="signPwdErr" class="text-xs text-red-600 mt-1 hidden">Password salah atau tanda tangan masih kosong.</p>
      </div>

      <div class="flex justify-end gap-2 pt-1">
        <button type="button" id="btnCancelSign" class="px-3.5 py-2 rounded-lg text-xs font-semibold text-slate-600 hover:bg-slate-100">Batal</button>
        <button type="button" id="btnConfirmSign" class="px-4 py-2 rounded-lg text-xs font-bold bg-emerald-700 text-white hover:bg-emerald-800">✍️ Tanda Tangani &amp; Approve</button>
      </div>
    </div>
  </div>

  <!-- Main Content -->
  <main class="max-w-7xl w-full mx-auto px-3 sm:px-5 py-5 flex-1">

    <!-- TAB 1: INPUT & KALKULATOR -->
    <section id="tab-calc" class="tab-panel space-y-5">
      <!-- Antrean New Part dari Marketing & CSO (Tahap b: Hitung Harga) -->
      <div id="newPartQueueSection" class="hidden bg-white rounded-xl border-2 border-amber-300 shadow-xs overflow-hidden no-print">
        <div class="px-4 py-3 bg-amber-50/90 border-b border-amber-200 flex flex-wrap items-center justify-between gap-2">
          <div class="flex items-center gap-2">
            <span class="inline-flex items-center justify-center w-6 h-6 rounded-full bg-amber-500 text-white text-xs font-extrabold" id="npQueueCount">0</span>
            <div>
              <h2 class="text-sm font-extrabold text-amber-950">Daftar Item New Part — Tahap b: Hitung Harga</h2>
              <p class="text-[11px] text-amber-800">Part baru yang dicatat di Marketing &amp; CSO otomatis masuk ke tabel ini dan langsung dimuat ke form perhitungan. Klik item untuk melengkapi data yang belum terisi.</p>
            </div>
          </div>
          <a href="/marketing-cso?tab=new-part" class="px-3 py-1.5 rounded-lg text-xs font-bold bg-white border border-amber-300 text-amber-900 hover:bg-amber-100 transition">← Marketing &amp; CSO</a>
        </div>
        <div class="overflow-x-auto">
          <table class="w-full text-left border-collapse text-xs">
            <thead>
              <tr class="bg-slate-50 text-slate-600 font-bold border-b border-slate-200">
                <th class="py-2 px-3">Kode</th>
                <th class="py-2 px-3">Customer</th>
                <th class="py-2 px-3">Nama Part / No. Part</th>
                <th class="py-2 px-3">Line</th>
                <th class="py-2 px-3">Spesifikasi</th>
                <th class="py-2 px-3 text-center">Status</th>
                <th class="py-2 px-3 text-right">Aksi</th>
              </tr>
            </thead>
            <tbody id="npQueueTableBody" class="divide-y divide-slate-100"></tbody>
          </table>
        </div>
      </div>

      <!-- KPI Row -->
      <div class="grid grid-cols-2 lg:grid-cols-5 gap-3">
        <div class="bg-white rounded-xl p-3.5 border border-slate-200 shadow-xs">
          <div class="text-[11px] font-semibold text-slate-500 uppercase">HPP / Mfg Cost</div>
          <div id="kpiHpp" class="text-lg sm:text-xl font-extrabold text-slate-900 mt-1">Rp 0</div>
          <div id="kpiHppSub" class="text-[11px] text-slate-500 mt-0.5">per pcs</div>
        </div>
        <div class="bg-white rounded-xl p-3.5 border border-slate-200 shadow-xs">
          <div class="text-[11px] font-semibold text-slate-500 uppercase">Harga Tahun Ini</div>
          <div id="kpiPriceNow" class="text-lg sm:text-xl font-extrabold text-blue-700 mt-1">Rp 0</div>
          <div id="kpiPriceDm2" class="text-[11px] text-slate-500 mt-0.5">Rp 0 / dm²</div>
        </div>
        <div class="bg-emerald-50 rounded-xl p-3.5 border border-emerald-200 shadow-xs">
          <div class="text-[11px] font-bold text-emerald-800 uppercase">Harga Mass Prod.</div>
          <div id="kpiPriceMp" class="text-lg sm:text-xl font-extrabold text-emerald-700 mt-1">Rp 0</div>
          <div id="kpiMpSub" class="text-[11px] text-emerald-700 mt-0.5">Eskalasi +5%/tahun</div>
        </div>
        <div class="bg-white rounded-xl p-3.5 border border-slate-200 shadow-xs">
          <div class="text-[11px] font-semibold text-slate-500 uppercase">Est. Sales / Bulan</div>
          <div id="kpiSales" class="text-lg sm:text-xl font-extrabold text-slate-900 mt-1">Rp 0</div>
          <div id="kpiForecast" class="text-[11px] text-slate-500 mt-0.5">0 pcs/bln</div>
        </div>
        <div class="bg-white rounded-xl p-3.5 border border-slate-200 shadow-xs col-span-2 lg:col-span-1">
          <div id="kpiCapLbl" class="text-[11px] font-semibold text-slate-500 uppercase">Qty Aktual / Hanger</div>
          <div id="kpiQtyAktual" class="text-lg sm:text-xl font-extrabold text-slate-900 mt-1">0 pcs</div>
          <div id="kpiExtra" class="text-[11px] text-slate-500 mt-0.5">-</div>
        </div>
      </div>

      <!-- Part List + Editor Grid -->
      <div class="grid grid-cols-1 lg:grid-cols-12 gap-5">
        <!-- Left: Part List & Editor -->
        <div class="lg:col-span-7 space-y-4">
          <!-- Part Selector Bar -->
          <div class="bg-white rounded-xl p-4 border border-slate-200 shadow-xs">
            <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
              <div>
                <h2 id="lineTitleBadge" class="text-sm font-bold text-slate-900">Daftar Part — Line PN1</h2>
                <p class="text-xs text-slate-500">Klik part untuk melihat &amp; mengedit perhitungan. Penambahan part baru hanya melalui <strong>Form Tambah New Part</strong>.</p>
              </div>
              <div class="flex items-center gap-1.5">
                <button type="button" id="btnSaveToDb" class="px-3 py-1.5 rounded-lg text-xs font-semibold bg-emerald-700 text-white hover:bg-emerald-800 transition">💾 Simpan ke DB</button>
                <a href="/marketing-cso/new-parts/create" id="btnGoNewPartForm" style="background:#1B365D; color:#ffffff; padding:6px 12px; border-radius:8px; font-size:12px; font-weight:700; text-decoration:none; display:inline-flex; align-items:center; gap:4px;">+ Tambah Part Baru (Form New Part) →</a>
                <button type="button" id="btnDelPart" class="px-2.5 py-1.5 rounded-lg text-xs font-semibold bg-red-50 text-red-700 hover:bg-red-100 transition">Hapus</button>
              </div>
            </div>
            <div id="partListContainer" class="flex flex-wrap gap-2"></div>
          </div>

          <!-- Part Input Form -->
          <div class="bg-white rounded-xl p-4 sm:p-5 border border-slate-200 shadow-xs space-y-4">
            <div class="flex items-center justify-between border-b border-slate-100 pb-2.5">
              <h3 class="text-sm font-bold text-slate-900">Data Input Part Aktif</h3>
              <span class="text-[11px] font-semibold px-2.5 py-1 rounded-full bg-blue-50 text-blue-700">Hitung Otomatis Real-Time</span>
            </div>

            <!-- Context Banner for Marketing New Part -->
            <div id="newPartContextBanner" class="hidden rounded-xl border border-amber-300 bg-amber-50/90 p-3 flex flex-wrap items-center justify-between gap-2 text-xs">
              <div class="space-y-0.5">
                <div class="flex flex-wrap items-center gap-1.5">
                  <span id="npBannerCode" class="font-mono font-extrabold text-[#1B365D]">NP-XXXX</span>
                  <span id="npBannerStatus" class="px-2 py-0.5 rounded-full text-[10px] font-extrabold bg-amber-200 text-amber-950">Menunggu dihitung harga</span>
                </div>
                <div id="npBannerMissing" class="text-[11px] text-amber-900">Lengkapi data yang belum terisi oleh Staff Marketing, lalu simpan harga ke Marketing.</div>
              </div>
              <button type="button" id="btnSyncNewPartPrice" class="px-3.5 py-2 rounded-lg text-xs font-extrabold bg-emerald-700 hover:bg-emerald-800 text-white shadow-xs transition shrink-0">
                💾 Simpan Harga ke Marketing (Tahap b)
              </button>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 gap-3">
              <div class="sm:col-span-2">
                <label class="block text-[11px] font-semibold text-slate-600 mb-1">Nama Customer</label>
                <input id="inCustomer" type="text" class="part-input w-full px-3 py-2 text-xs border border-slate-300 rounded-lg focus:ring-2 focus:ring-blue-500 outline-none" />
              </div>
              <div>
                <label class="block text-[11px] font-semibold text-slate-600 mb-1">Tanggal Hitung</label>
                <input id="inDate" type="text" class="part-input w-full px-3 py-2 text-xs border border-slate-300 rounded-lg focus:ring-2 focus:ring-blue-500 outline-none" />
              </div>
              <div>
                <label class="block text-[11px] font-semibold text-slate-600 mb-1">Contact Person</label>
                <input id="inPic" type="text" class="part-input w-full px-3 py-2 text-xs border border-slate-300 rounded-lg focus:ring-2 focus:ring-blue-500 outline-none" />
              </div>
              <div>
                <label class="block text-[11px] font-semibold text-slate-600 mb-1">No. Telp / Fax</label>
                <input id="inPhone" type="text" class="part-input w-full px-3 py-2 text-xs border border-slate-300 rounded-lg focus:ring-2 focus:ring-blue-500 outline-none" />
              </div>
              <div>
                <label class="block text-[11px] font-semibold text-slate-600 mb-1">Model / Kode Cust</label>
                <input id="inModel" type="text" class="part-input w-full px-3 py-2 text-xs border border-slate-300 rounded-lg focus:ring-2 focus:ring-blue-500 outline-none" />
              </div>
              <div>
                <label class="block text-[11px] font-semibold text-slate-600 mb-1">Nomor Part</label>
                <input id="inPartNo" type="text" class="part-input w-full px-3 py-2 text-xs font-semibold border border-slate-300 rounded-lg focus:ring-2 focus:ring-blue-500 outline-none" />
              </div>
              <div>
                <label class="block text-[11px] font-semibold text-slate-600 mb-1">Nama Part</label>
                <input id="inPartName" type="text" class="part-input w-full px-3 py-2 text-xs font-semibold border border-slate-300 rounded-lg focus:ring-2 focus:ring-blue-500 outline-none" />
              </div>
              <div>
                <label class="block text-[11px] font-semibold text-slate-600 mb-1">Spesifikasi</label>
                <input id="inSpec" type="text" class="part-input w-full px-3 py-2 text-xs border border-slate-300 rounded-lg focus:ring-2 focus:ring-blue-500 outline-none" />
              </div>

              <div>
                <label class="block text-[11px] font-semibold text-slate-600 mb-1">Ketebalan (µm)</label>
                <input id="inMicron" type="number" step="0.5" min="1" class="part-input w-full px-3 py-2 text-xs font-semibold bg-blue-50/60 border border-blue-200 rounded-lg focus:ring-2 focus:ring-blue-500 outline-none" />
              </div>
              <div>
                <label class="block text-[11px] font-semibold text-slate-600 mb-1">Luas Permukaan (dm²)</label>
                <input id="inArea" type="number" step="0.0001" min="0.0001" class="part-input w-full px-3 py-2 text-xs font-semibold bg-blue-50/60 border border-blue-200 rounded-lg focus:ring-2 focus:ring-blue-500 outline-none" />
              </div>
              <div>
                <label class="block text-[11px] font-semibold text-slate-600 mb-1">Berat Part (gr/pcs)</label>
                <input id="inWeight" type="number" step="0.1" min="0" class="part-input w-full px-3 py-2 text-xs bg-blue-50/60 border border-blue-200 rounded-lg focus:ring-2 focus:ring-blue-500 outline-none" />
              </div>

              <div>
                <label class="block text-[11px] font-semibold text-slate-600 mb-1">Forecast / Order (pcs/bln)</label>
                <input id="inForecast" type="number" step="100" min="0" class="part-input w-full px-3 py-2 text-xs font-semibold bg-blue-50/60 border border-blue-200 rounded-lg focus:ring-2 focus:ring-blue-500 outline-none" />
              </div>
              <div>
                <label class="block text-[11px] font-semibold text-slate-600 mb-1">Tahun Mass Prod.</label>
                <input id="inMassProd" type="number" step="1" min="2025" max="2035" class="part-input w-full px-3 py-2 text-xs font-bold bg-amber-50 border border-amber-300 rounded-lg focus:ring-2 focus:ring-amber-500 outline-none" />
              </div>
              <div>
                <label id="lblQtyMax" class="block text-[11px] font-semibold text-slate-600 mb-1">Qty Max / Hanger (Auto)</label>
                <div class="flex gap-1.5">
                  <input id="inQtyMax" type="number" min="1" class="part-input w-full px-3 py-2 text-xs font-semibold border border-slate-300 rounded-lg focus:ring-2 focus:ring-blue-500 outline-none" />
                  <button type="button" id="btnAutoQty" title="Hitung ulang Qty Max otomatis" class="px-2.5 py-1.5 rounded-lg text-[11px] font-semibold bg-slate-100 hover:bg-slate-200 text-slate-700 shrink-0">Auto</button>
                </div>
              </div>

              <!-- Loading Slider -->
              <div class="sm:col-span-2 md:col-span-3 bg-amber-50/70 border border-amber-200 rounded-lg p-3">
                <div class="flex items-center justify-between mb-1">
                  <label for="inLoading" class="text-xs font-semibold text-amber-900">Simulasi % Loading Aktual</label>
                  <span id="lblLoadingVal" class="text-xs font-extrabold text-amber-900">90%</span>
                </div>
                <input id="inLoading" type="range" min="40" max="100" step="5" value="90" class="w-full accent-amber-600 cursor-pointer" />
              </div>

              <!-- Line-specific options -->
              <div id="wrapChromate" class="hidden">
                <label class="block text-[11px] font-semibold text-slate-600 mb-1">Chromate</label>
                <select id="inChromate" class="part-input w-full px-3 py-2 text-xs border border-slate-300 rounded-lg bg-white">
                  <option value="Blue 3+">Blue 3+</option>
                  <option value="Yellow 3+">Yellow 3+</option>
                  <option value="Yellow 6+">Yellow 6+</option>
                  <option value="Black 3+">Black 3+</option>
                  <option value="None">None</option>
                </select>
              </div>
              <div id="wrapSealing" class="hidden">
                <label class="block text-[11px] font-semibold text-slate-600 mb-1">Sealing</label>
                <select id="inSealing" class="part-input w-full px-3 py-2 text-xs border border-slate-300 rounded-lg bg-white">
                  <option value="Tidak">Tidak</option>
                  <option value="Ya">Ya</option>
                </select>
              </div>
              <div id="wrapBakingYn" class="hidden">
                <label class="block text-[11px] font-semibold text-slate-600 mb-1">Baking (PBR)</label>
                <select id="inBakingYn" class="part-input w-full px-3 py-2 text-xs border border-slate-300 rounded-lg bg-white">
                  <option value="Tidak">Tidak</option>
                  <option value="Ya">Ya</option>
                </select>
              </div>
              <div id="wrapPartType" class="hidden">
                <label class="block text-[11px] font-semibold text-slate-600 mb-1">Tipe Part (Yield PZ6)</label>
                <select id="inPartType" class="part-input w-full px-3 py-2 text-xs border border-slate-300 rounded-lg bg-white">
                  <option value="Normal">Normal (Yield 98%)</option>
                  <option value="Welding">Welding (Yield 95%)</option>
                </select>
              </div>
              <div id="wrapChrome" class="hidden">
                <label class="block text-[11px] font-semibold text-slate-600 mb-1">Chrome Plating (PN1)</label>
                <select id="inChrome" class="part-input w-full px-3 py-2 text-xs border border-slate-300 rounded-lg bg-white">
                  <option value="Tidak">Tidak (Nickel Only)</option>
                  <option value="Ya">Ya (Nickel-Chrome)</option>
                </select>
              </div>
              <div id="wrapBakingHours" class="hidden">
                <label class="block text-[11px] font-semibold text-slate-600 mb-1">Baking Oven (Jam)</label>
                <input id="inBakingHours" type="number" step="0.5" min="0" class="part-input w-full px-3 py-2 text-xs font-semibold bg-blue-50/60 border border-blue-200 rounded-lg" />
              </div>
              <div id="wrapJig">
                <label class="block text-[11px] font-semibold text-slate-600 mb-1">Investasi Jig</label>
                <select id="inJigNeed" class="part-input w-full px-3 py-2 text-xs border border-slate-300 rounded-lg bg-white">
                  <option value="Tidak Perlu">Tidak Perlu</option>
                  <option value="Perlu">Perlu</option>
                </select>
              </div>
              <div id="wrapJigOwner" class="hidden">
                <label class="block text-[11px] font-semibold text-blue-700 mb-1">Investasi Jig Oleh</label>
                <select id="inJigOwner" class="part-input w-full px-3 py-2 text-xs font-semibold border border-blue-300 rounded-lg bg-blue-50/50 text-slate-900">
                  <option value="PT. ELEKTROPLATING SUPERINDO">Investasi oleh PT. ELEKTROPLATING SUPERINDO</option>
                  <option value="Customer">Investasi oleh Customer</option>
                </select>
              </div>
              <div id="wrapJigQty">
                <label id="lblJigQty" class="block text-[11px] font-semibold text-slate-600 mb-1">Jig / Hanger</label>
                <input id="inJigQty" type="number" min="0" step="1" class="part-input w-full px-3 py-2 text-xs border border-slate-300 rounded-lg" />
              </div>
              <div>
                <label class="block text-[11px] font-semibold text-slate-600 mb-1">Biaya Material (Rp/pcs)</label>
                <input id="inMaterial" type="number" min="0" step="1" class="part-input w-full px-3 py-2 text-xs border border-slate-300 rounded-lg" />
              </div>
            </div>

            <!-- Lampiran Drawing / Spesifikasi (PDF/Gambar) & Drawing Jig / Foto Produk -->
            <div class="border-t border-slate-200 pt-3.5 space-y-2.5">
              <div class="flex items-center justify-between">
                <h4 class="text-xs font-bold text-slate-800">Lampiran Drawing &amp; Foto Part (Otomatis Tampil di Printout Form Analisa)</h4>
                <span class="text-[10px] font-semibold text-slate-500">Mendukung PDF &amp; Gambar (JPG/PNG)</span>
              </div>
              <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <!-- Slot 1: Drawing & Spesifikasi Part -->
                <div class="border border-slate-200 rounded-lg p-3 bg-slate-50/70 space-y-2">
                  <div class="flex items-center justify-between gap-2">
                    <span class="text-[11px] font-bold text-slate-700">1. Drawing / Spec Produk</span>
                    <div class="flex items-center gap-1">
                      <label class="px-2.5 py-1 rounded text-[11px] font-semibold bg-blue-600 text-white hover:bg-blue-700 cursor-pointer">
                        Upload PDF/Img
                        <input id="inUploadPartDoc" type="file" accept="image/*,.pdf,application/pdf" class="hidden" />
                      </label>
                      <button type="button" id="btnClearPartDoc" class="px-2 py-1 rounded text-[11px] font-semibold bg-red-50 text-red-600 hover:bg-red-100 hidden">Hapus</button>
                    </div>
                  </div>
                  <div id="previewPartDoc" class="h-24 rounded border border-dashed border-slate-300 bg-white flex items-center justify-center text-[11px] text-slate-400 overflow-hidden px-2 text-center">
                    Belum ada file drawing/spesifikasi
                  </div>
                  <div id="namePartDoc" class="text-[10px] text-slate-500 truncate">Format: PDF (hal. 1 otomatis dirender) atau JPG/PNG</div>
                </div>

                <!-- Slot 2: Drawing Jig / Foto Produk -->
                <div class="border border-slate-200 rounded-lg p-3 bg-slate-50/70 space-y-2">
                  <div class="flex items-center justify-between gap-2">
                    <span class="text-[11px] font-bold text-slate-700">2. Drawing Jig / Foto Produk</span>
                    <div class="flex items-center gap-1">
                      <label class="px-2.5 py-1 rounded text-[11px] font-semibold bg-indigo-600 text-white hover:bg-indigo-700 cursor-pointer">
                        Upload PDF/Img
                        <input id="inUploadJigDoc" type="file" accept="image/*,.pdf,application/pdf" class="hidden" />
                      </label>
                      <button type="button" id="btnClearJigDoc" class="px-2 py-1 rounded text-[11px] font-semibold bg-red-50 text-red-600 hover:bg-red-100 hidden">Hapus</button>
                    </div>
                  </div>
                  <div id="previewJigDoc" class="h-24 rounded border border-dashed border-slate-300 bg-white flex items-center justify-center text-[11px] text-slate-400 overflow-hidden px-2 text-center">
                    Belum ada file drawing jig / foto produk
                  </div>
                  <div id="nameJigDoc" class="text-[10px] text-slate-500 truncate">Format: PDF (hal. 1 otomatis dirender) atau JPG/PNG</div>
                </div>
              </div>
            </div>

            <!-- Permanent Locked Stamp Banner -->
            <div class="stamp-badge rounded-lg px-3 py-2 text-center text-xs mt-2">
              ★ TAHUN MASS PRODUCTION MEMPENGARUHI HARGA (+5% / TAHUN) ★
            </div>
          </div>
        </div>

        <!-- Right: Cost Breakdown Table & Chart -->
        <div class="lg:col-span-5 space-y-4">
          <div class="bg-white rounded-xl p-4 sm:p-5 border border-slate-200 shadow-xs">
            <div class="flex items-center justify-between mb-3">
              <h3 class="text-sm font-bold text-slate-900">Rincian Struktur Biaya (CBD)</h3>
              <span id="cbdLineTag" class="text-[11px] font-bold px-2.5 py-0.5 rounded-full bg-slate-100 text-slate-700">PN1</span>
            </div>
            <div class="overflow-x-auto">
              <table class="w-full text-xs">
                <thead>
                  <tr class="bg-slate-50 border-y border-slate-200 text-slate-600">
                    <th class="py-2 px-2 text-left font-semibold">Komponen</th>
                    <th class="py-2 px-2 text-right font-semibold">Rp / pcs</th>
                    <th class="py-2 px-2 text-right font-semibold">Porsi</th>
                  </tr>
                </thead>
                <tbody id="cbdTableBody" class="divide-y divide-slate-100"></tbody>
              </table>
            </div>
          </div>

          <div class="bg-white rounded-xl p-4 sm:p-5 border border-slate-200 shadow-xs">
            <h3 class="text-sm font-bold text-slate-900 mb-3">Grafik Komposisi Harga (Rp/pcs)</h3>
            <div class="relative h-64">
              <canvas id="cbdChart"></canvas>
            </div>
          </div>
        </div>
      </div>
    </section>

    <!-- TAB 2: SIMULASI SHIFT & LOADING -->
    <section id="tab-sim" class="tab-panel hidden space-y-5">
      <div class="bg-white rounded-xl p-4 sm:p-5 border border-slate-200 shadow-xs">
        <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
          <div>
            <h2 class="text-sm sm:text-base font-bold text-slate-900">Simulasi 35 Skenario: Jam Kerja (Shift 1–3) vs % Loading (40%–100%)</h2>
            <p id="simPartSubtitle" class="text-xs text-slate-500 mt-0.5">Part aktif: -</p>
          </div>
          <div class="text-xs font-semibold px-3 py-1.5 rounded-lg bg-emerald-50 text-emerald-800 border border-emerald-200">
            Basis 1 Shift = 173 Jam/Bln (Standar Depnaker)
          </div>
        </div>
        <div class="overflow-x-auto">
          <table class="w-full text-xs border-collapse">
            <thead>
              <tr class="bg-[#1B365D] text-white">
                <th class="py-2.5 px-2.5 text-center">% Loading</th>
                <th class="py-2.5 px-2.5 text-center">Qty Aktual</th>
                <th class="py-2.5 px-2.5 text-right">1 Shift (173j)</th>
                <th class="py-2.5 px-2.5 text-right">1S + OT (213j)</th>
                <th class="py-2.5 px-2.5 text-right">2 Shift (346j)</th>
                <th class="py-2.5 px-2.5 text-right">2S + OT (394j)</th>
                <th class="py-2.5 px-2.5 text-right">3 Shift (519j)</th>
                <th class="py-2.5 px-2.5 text-right">Selisih 3S vs 1S</th>
              </tr>
            </thead>
            <tbody id="simTableBody" class="divide-y divide-slate-200"></tbody>
          </table>
        </div>
      </div>

      <div class="bg-white rounded-xl p-4 sm:p-5 border border-slate-200 shadow-xs">
        <h3 class="text-sm font-bold text-slate-900 mb-3">Kurva Harga Jual (Rp/pcs) Berdasarkan % Loading &amp; Shift</h3>
        <div class="relative h-72">
          <canvas id="simChart"></canvas>
        </div>
      </div>
    </section>

    <!-- TAB 3: CETAK FORM ANALISA (FES-AMK-1-003) -->
    <section id="tab-form" class="tab-panel hidden space-y-4">
      <div class="flex flex-wrap items-center justify-between gap-2 no-print bg-white p-3.5 rounded-xl border border-slate-200">
        <div class="flex flex-wrap items-center gap-2">
          <span class="text-xs font-semibold text-slate-700">Tampilan Harga:</span>
          <button type="button" id="btnFormModePcs" class="px-3 py-1.5 rounded-lg text-xs font-semibold bg-[#1B365D] text-white">Rp / Pcs</button>
          <button type="button" id="btnFormModeKg" class="px-3 py-1.5 rounded-lg text-xs font-semibold bg-slate-100 text-slate-700 hover:bg-slate-200">Rp / Kg (PBR)</button>
          <label class="px-3 py-1.5 rounded-lg text-xs font-semibold bg-blue-50 text-blue-700 hover:bg-blue-100 cursor-pointer border border-blue-200">
            📄 Upload Drawing/Spec Part (PDF/Img)
            <input id="uploadSketchPart" type="file" accept="image/*,.pdf,application/pdf" class="hidden" />
          </label>
          <label class="px-3 py-1.5 rounded-lg text-xs font-semibold bg-indigo-50 text-indigo-700 hover:bg-indigo-100 cursor-pointer border border-indigo-200">
            📷 Upload Drawing Jig / Foto Produk (PDF/Img)
            <input id="uploadSketchJig" type="file" accept="image/*,.pdf,application/pdf" class="hidden" />
          </label>
        </div>
        <button type="button" id="btnPrintForm" class="px-4 py-2 rounded-lg text-xs font-bold bg-emerald-700 text-white hover:bg-emerald-800 transition">
          🖨️ Cetak / Simpan PDF (A4)
        </button>
      </div>

      <!-- Workflow Approval & Digital Signature Bar (3 Tahap) -->
      <div class="no-print bg-white p-3.5 rounded-xl border border-slate-200 flex flex-wrap items-center justify-between gap-3">
        <div class="flex flex-wrap items-center gap-2 text-xs">
          <span class="font-bold text-slate-700 mr-1">Alur Approval TTD Digital:</span>
          <button type="button" id="btnSignDibuat" class="px-3 py-1.5 rounded-lg font-semibold border transition">1. Dibuat (Staff Mkt)</button>
          <span class="text-slate-400">→</span>
          <button type="button" id="btnSignDiperiksa" class="px-3 py-1.5 rounded-lg font-semibold border transition">2. Diperiksa (Mgr. Eng)</button>
          <span class="text-slate-400">→</span>
          <button type="button" id="btnSignDisetujui" class="px-3 py-1.5 rounded-lg font-semibold border transition">3. Disetujui (Mgr. Mkt)</button>
        </div>
        <button type="button" id="btnResetApprovals" class="px-2.5 py-1.5 rounded-lg text-[11px] font-semibold bg-red-50 text-red-700 hover:bg-red-100 hidden">Reset TTD (Admin)</button>
      </div>

      <!-- Printable A4 Sheet -->
      <div id="printableFormAnalisa" class="print-only-sheet bg-white max-w-4xl mx-auto rounded-xl border border-slate-300 shadow-md p-5 sm:p-7 text-slate-900">
        <!-- Header Box -->
        <div class="grid grid-cols-12 border-2 border-slate-800 text-xs">
          <div class="col-span-3 p-3 border-r border-slate-800 flex flex-col items-center justify-center text-center">
            <div class="font-extrabold text-base text-[#1B365D] tracking-wide">EPINDO</div>
            <div class="text-[10px] font-semibold text-slate-600 mt-0.5">ISO 9001 &amp; 14001</div>
          </div>
          <div class="col-span-5 p-3 border-r border-slate-800 flex items-center justify-center text-center">
            <div>
              <div class="font-extrabold text-sm sm:text-base leading-tight">DATA HASIL ANALISA PERHITUNGAN PRODUK BARU</div>
              <div id="faSubtitle" class="text-[11px] font-semibold text-slate-600 mt-1">Line PN1</div>
            </div>
          </div>
          <div class="col-span-4 grid grid-cols-3 text-center text-[9px]">
            <div class="border-r border-slate-800 flex flex-col justify-between">
              <div class="border-b border-slate-800 py-1 font-semibold bg-slate-50">Disetujui</div>
              <div id="faSigDisetujui" class="min-h-14 p-1 flex flex-col items-center justify-center"></div>
              <div class="border-t border-slate-800 py-0.5 font-semibold">Mgr. Marketing</div>
            </div>
            <div class="border-r border-slate-800 flex flex-col justify-between">
              <div class="border-b border-slate-800 py-1 font-semibold bg-slate-50">Diperiksa</div>
              <div id="faSigDiperiksa" class="min-h-14 p-1 flex flex-col items-center justify-center"></div>
              <div class="border-t border-slate-800 py-0.5 font-semibold">Mgr. Engineering</div>
            </div>
            <div class="flex flex-col justify-between">
              <div class="border-b border-slate-800 py-1 font-semibold bg-slate-50">Dibuat</div>
              <div id="faSigDibuat" class="min-h-14 p-1 flex flex-col items-center justify-center"></div>
              <div class="border-t border-slate-800 py-0.5 font-semibold">Staff Marketing</div>
            </div>
          </div>
        </div>

        <!-- Metadata 2 Columns -->
        <div id="faMetaGrid" class="grid grid-cols-1 sm:grid-cols-2 border-x-2 border-b-2 border-slate-800 text-xs"></div>

        <!-- Sketch + Calculation Grid -->
        <div class="grid grid-cols-1 sm:grid-cols-2 border-x-2 border-b-2 border-slate-800 text-xs">
          <!-- Left: 2 Visual Boxes (Part Drawing/Spec & Jig Drawing/Product Photo) + Locked Bottom-Left Stamp -->
          <div class="border-b sm:border-b-0 sm:border-r border-slate-800 flex flex-col justify-between">
            <div class="flex-1 flex flex-col">
              <div class="bg-slate-200 font-bold text-center py-1.5 border-b border-slate-800">SCETCH / DRAWING &amp; SPESIFIKASI PART</div>
              <div id="faSketchBox" class="p-3 min-h-40 flex-1 flex flex-col items-center justify-center text-center text-slate-400 border-b border-slate-800">
                <span>[Area Drawing / Spesifikasi Part (PDF / Gambar)]</span>
              </div>
              <div class="bg-slate-200 font-bold text-center py-1.5 border-b border-slate-800">SCETCH JIG / FOTO PRODUK</div>
              <div id="faJigBox" class="p-3 min-h-40 flex-1 flex flex-col items-center justify-center text-center text-slate-400">
                <span>[Area Drawing Jig / Foto Produk (PDF / Gambar)]</span>
              </div>
            </div>
            <!-- Permanent Non-Removable Bottom-Left Stamp -->
            <div class="p-2.5 border-t border-slate-800">
              <div class="stamp-badge rounded px-2.5 py-2 text-center text-[11px] sm:text-xs">
                ★ TAHUN MASS PRODUCTION MEMPENGARUHI HARGA ★
              </div>
            </div>
          </div>

          <!-- Right: Calculation Summary -->
          <div>
            <div class="bg-slate-200 font-bold text-center py-1.5 border-b border-slate-800">PERHITUNGAN BIAYA (OTOMATIS)</div>
            <div id="faCalcRows" class="divide-y divide-slate-300"></div>
          </div>
        </div>

        <!-- Footer -->
        <div class="flex items-center justify-between text-[11px] font-bold text-[#1B365D] mt-2">
          <span id="faDocCode">FES-AMK-1-003</span>
          <span>PT. Elektroplating Superindo</span>
        </div>
      </div>
    </section>

    <!-- TAB 4: FORM PENAWARAN (QUOTATION) -->
    <section id="tab-quot" class="tab-panel hidden space-y-4">
      <div class="flex flex-wrap items-center justify-between gap-2 no-print bg-white p-3.5 rounded-xl border border-slate-200">
        <div class="flex flex-wrap items-center gap-2">
          <input id="qNoSurat" type="text" placeholder="Nomor Surat" class="px-3 py-1.5 text-xs border border-slate-300 rounded-lg" />
          <input id="qTanggal" type="text" placeholder="Tanggal Surat" class="px-3 py-1.5 text-xs border border-slate-300 rounded-lg" />
          <input id="qPicMkt" type="text" placeholder="PIC Marketing" class="px-3 py-1.5 text-xs border border-slate-300 rounded-lg w-32" />
        </div>
        <div class="flex items-center gap-2">
          <button type="button" id="btnExportJson" class="px-3 py-2 rounded-lg text-xs font-semibold bg-slate-100 text-slate-700 hover:bg-slate-200">💾 Backup JSON</button>
          <button type="button" id="btnApproveQuot" class="px-3.5 py-2 rounded-lg text-xs font-bold bg-blue-700 text-white hover:bg-blue-800">✍️ Approval Mgr. Marketing</button>
          <button type="button" id="btnPrintQuot" class="px-4 py-2 rounded-lg text-xs font-bold bg-emerald-700 text-white hover:bg-emerald-800">🖨️ Cetak Penawaran (PDF)</button>
        </div>
      </div>

      <!-- Filter Form Penawaran: Part, Tanggal, Customer, Status Approval -->
      <div class="no-print bg-white p-3.5 sm:p-4 rounded-xl border border-slate-200 space-y-3">
        <div class="flex flex-wrap items-center justify-between gap-2">
          <div>
            <h3 class="text-sm font-bold text-slate-900">Filter Form Penawaran</h3>
            <p class="text-[11px] text-slate-500">Saring part berdasarkan nama/nomor part, rentang tanggal analisa, nama customer, dan status approval tiap posisi.</p>
          </div>
          <button type="button" id="btnResetQuotFilter" class="px-3 py-1.5 rounded-lg text-xs font-semibold bg-slate-100 text-slate-700 hover:bg-slate-200">Reset Filter</button>
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3 items-end">
          <div>
            <label for="qFilterPart" class="block text-[11px] font-semibold text-slate-600 mb-1">Filter Part (Nama / No. Part)</label>
            <input id="qFilterPart" type="text" placeholder="Cari nama / nomor part..." class="w-full px-3 py-2 text-xs border border-slate-300 rounded-lg" />
          </div>
          <div>
            <label for="qFilterCust" class="block text-[11px] font-semibold text-slate-600 mb-1">Nama Customer (Penawaran)</label>
            <select id="qFilterCust" class="w-full px-3 py-2 text-xs font-semibold border border-slate-300 rounded-lg bg-white"></select>
          </div>
          <div>
            <label for="qFilterFrom" class="block text-[11px] font-semibold text-slate-600 mb-1">Dari Tanggal</label>
            <input id="qFilterFrom" type="date" class="w-full px-3 py-2 text-xs border border-slate-300 rounded-lg bg-white" />
          </div>
          <div>
            <label for="qFilterTo" class="block text-[11px] font-semibold text-slate-600 mb-1">Sampai Tanggal</label>
            <input id="qFilterTo" type="date" class="w-full px-3 py-2 text-xs border border-slate-300 rounded-lg bg-white" />
          </div>
          <div>
            <label for="qFilterApproval" class="block text-[11px] font-semibold text-slate-600 mb-1">Status Approval</label>
            <select id="qFilterApproval" class="w-full px-3 py-2 text-xs border border-slate-300 rounded-lg bg-white">
              <option value="ALL">Semua Status</option>
              <option value="APPROVED">Sudah Approved Lengkap (3 Posisi)</option>
              <option value="PENDING">Belum Approved Lengkap</option>
              <option value="DIBUAT">Sudah Dibuat (Staff Mkt)</option>
              <option value="DIPERIKSA">Sudah Diperiksa (Mgr Eng)</option>
              <option value="DISETUJUI">Sudah Disetujui (Mgr Mkt)</option>
            </select>
          </div>
        </div>
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 pt-1">
          <div class="bg-slate-50 rounded-lg p-2.5 border border-slate-200">
            <div class="text-[10px] font-semibold text-slate-500 uppercase">Part Tersaring</div>
            <div id="qKpiItems" class="text-base font-extrabold text-slate-900 mt-0.5">0 part</div>
          </div>
          <div class="bg-emerald-50 rounded-lg p-2.5 border border-emerald-200">
            <div class="text-[10px] font-bold text-emerald-800 uppercase">Approved Lengkap</div>
            <div id="qKpiApproved" class="text-base font-extrabold text-emerald-700 mt-0.5">0 part</div>
          </div>
          <div class="bg-amber-50 rounded-lg p-2.5 border border-amber-200">
            <div class="text-[10px] font-bold text-amber-800 uppercase">Belum Approved</div>
            <div id="qKpiPending" class="text-base font-extrabold text-amber-700 mt-0.5">0 part</div>
          </div>
          <div class="bg-blue-50 rounded-lg p-2.5 border border-blue-200">
            <div class="text-[10px] font-bold text-blue-800 uppercase">Jumlah Customer</div>
            <div id="qKpiCust" class="text-base font-extrabold text-blue-700 mt-0.5">0 customer</div>
          </div>
        </div>
      </div>

      <!-- Pemisahan perhitungan part: sudah approved vs belum, per posisi -->
      <div class="no-print grid grid-cols-1 md:grid-cols-3 gap-3">
        <div class="bg-white rounded-xl border border-slate-200 p-3.5">
          <div id="qApprovalPanel_dibuat"></div>
        </div>
        <div class="bg-white rounded-xl border border-slate-200 p-3.5">
          <div id="qApprovalPanel_diperiksa"></div>
        </div>
        <div class="bg-white rounded-xl border border-slate-200 p-3.5">
          <div id="qApprovalPanel_disetujui"></div>
        </div>
      </div>

      <div class="print-only-sheet bg-white max-w-4xl mx-auto rounded-xl border border-slate-300 shadow-md p-6 sm:p-8 text-slate-900 text-xs space-y-4">
        <div class="flex items-center justify-between border-b-2 border-[#1B365D] pb-3">
          <div>
            <div class="text-lg font-extrabold text-[#1B365D]">PT. ELEKTROPLATING SUPERINDO</div>
            <div class="text-[11px] text-slate-600">ISO 9001 &amp; ISO 14001 Certified — Industrial Electroplating Specialist</div>
          </div>
          <div class="text-right text-[11px]">
            <div class="font-bold">No. Dok: FES-AMK-0-008</div>
            <div id="qDateDisplay">Cikarang, 24 November 2026</div>
          </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
          <div class="space-y-0.5">
            <div><span class="font-semibold">No. Surat:</span> <span id="qNoDisplay">-</span></div>
            <div><span class="font-semibold">Perihal:</span> Penawaran Harga Jasa Electroplating</div>
          </div>
          <div class="space-y-0.5">
            <div class="font-semibold">Kepada Yth,</div>
            <div id="qCustName" class="font-bold text-sm">-</div>
            <div id="qCustPic">Up. -</div>
          </div>
        </div>

        <p>Dengan hormat, bersama ini kami ajukan penawaran harga jasa proses electroplating untuk produk yang telah kami analisa dengan rincian sebagai berikut:</p>

        <div class="overflow-x-auto">
          <table class="w-full border border-slate-400 text-xs">
            <thead>
              <tr class="bg-[#1B365D] text-white">
                <th class="py-2 px-2 border border-slate-400 text-center">No</th>
                <th class="py-2 px-2 border border-slate-400 text-left">Nama Part / No. Part</th>
                <th class="py-2 px-2 border border-slate-400 text-left">Spesifikasi</th>
                <th class="py-2 px-2 border border-slate-400 text-center">Line / Mass Prod.</th>
                <th class="py-2 px-2 border border-slate-400 text-right">Est. Order/Bln</th>
                <th class="py-2 px-2 border border-slate-400 text-right">Harga (Rp/pcs)</th>
                <th class="py-2 px-2 border border-slate-400 text-center no-print">Status Approval</th>
              </tr>
            </thead>
            <tbody id="qTableBody" class="divide-y divide-slate-300"></tbody>
          </table>
        </div>

        <div class="space-y-1.5 text-[11px] text-slate-700">
          <div class="flex flex-wrap items-center justify-between gap-2">
            <div class="font-bold text-slate-900">Syarat &amp; Ketentuan Penawaran:</div>
            <div id="qTermsControls" class="no-print flex items-center gap-2">
              <span id="qTermsRoleHint" class="text-[10px] font-semibold px-2 py-0.5 rounded bg-blue-50 text-blue-700">Dapat diedit oleh Staff Marketing</span>
              <button type="button" id="btnResetQuotTerms" class="px-2 py-0.5 rounded text-[10px] font-semibold bg-slate-100 hover:bg-slate-200 text-slate-700 transition">Reset Default</button>
            </div>
          </div>
          <textarea id="qTermsInput" rows="5" class="no-print w-full px-3 py-2 text-[11px] leading-relaxed text-slate-700 bg-slate-50/70 border border-slate-300 rounded-lg focus:bg-white focus:ring-2 focus:ring-blue-500 outline-none resize-y" placeholder="Tulis syarat &amp; ketentuan penawaran (1 poin per baris)..."></textarea>
          <div id="qTermsPrint" class="hidden print:block space-y-0.5 leading-relaxed"></div>
        </div>

        <div class="grid grid-cols-2 gap-6 pt-4">
          <div>
            <div>Hormat kami,</div>
            <div class="font-bold mt-0.5">PT. Elektroplating Superindo</div>
            <div id="qSigBox" class="min-h-16 my-1 flex flex-col items-start justify-center">
              <span class="text-[10px] italic text-amber-700">[Menunggu Approval Digital Mgr. Marketing]</span>
            </div>
            <div id="qPicDisplay" class="font-bold underline">Zulham</div>
            <div class="text-[11px] text-slate-600">Manager Marketing</div>
          </div>
          <div class="flex flex-col justify-end items-end">
            <div class="stamp-badge rounded px-3 py-2 text-center text-[11px] w-full sm:w-auto">
              ★ TAHUN MASS PRODUCTION MEMPENGARUHI HARGA ★
            </div>
          </div>
        </div>

        <div class="border-t border-slate-300 pt-2 flex flex-wrap justify-between text-[10px] text-slate-500">
          <span>Form 4.2-5G — Jl. Karet 3 Blok H No. 24 Delta Silicon 2 Lippo Cikarang Bekasi 17532</span>
          <span>www.epindo.co.id</span>
        </div>
      </div>
    </section>

    <!-- TAB 5: MASTER PARAMETER (ADMIN LOCKED) -->
    <section id="tab-master" class="tab-panel hidden space-y-4">
      <div class="bg-white rounded-xl p-4 sm:p-5 border border-slate-200 shadow-xs">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 pb-3 mb-4">
          <div>
            <h2 id="masterTitle" class="text-sm sm:text-base font-bold text-slate-900">Master Parameter &amp; Tarif — Line PN1</h2>
            <p id="masterLockHint" class="text-xs text-amber-700 mt-0.5">🔒 Mode Baca Saja. Klik tombol user di kanan atas lalu login sebagai Level 4 Admin (password: 12345) untuk mengubah parameter.</p>
          </div>
          <div class="flex items-center gap-2">
            <button type="button" id="btnResetDefault" class="px-3 py-1.5 rounded-lg text-xs font-semibold bg-red-50 text-red-700 hover:bg-red-100 disabled:opacity-40" disabled>Reset Default</button>
          </div>
        </div>

        <div id="masterFieldsGrid" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3"></div>
      </div>

      <!-- Manajemen User & Password (Admin Lv.4 Only) -->
      <div class="bg-white rounded-xl p-4 sm:p-5 border border-slate-200 shadow-xs space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 pb-3">
          <div>
            <h3 class="text-sm sm:text-base font-bold text-slate-900">Manajemen Akun User &amp; Password (Khusus Admin Lv.4)</h3>
            <p id="userMgmtHint" class="text-xs text-amber-700 mt-0.5">🔒 Login sebagai Level 4 Admin untuk menambah user baru, mereset password, atau menghapus akun.</p>
          </div>
          <span id="userCountBadge" class="text-xs font-bold px-2.5 py-1 rounded-full bg-slate-100 text-slate-700">4 User</span>
        </div>

        <!-- Add User Form (Admin Only) -->
        <div id="addUserFormWrap" class="hidden bg-blue-50/50 border border-blue-200 rounded-xl p-3.5 space-y-2.5">
          <div class="text-xs font-bold text-slate-800">+ Tambah User Baru</div>
          <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-2.5 items-end">
            <div>
              <label class="block text-[11px] font-semibold text-slate-600 mb-1">Nama Lengkap</label>
              <input id="newUserName" type="text" placeholder="Contoh: Budi Santoso" class="w-full px-2.5 py-1.5 text-xs bg-white border border-slate-300 rounded-lg" />
            </div>
            <div>
              <label class="block text-[11px] font-semibold text-slate-600 mb-1">Username</label>
              <input id="newUserUsername" type="text" placeholder="Contoh: budi_mkt" class="w-full px-2.5 py-1.5 text-xs bg-white border border-slate-300 rounded-lg" />
            </div>
            <div>
              <label class="block text-[11px] font-semibold text-slate-600 mb-1">Level / Hak Akses</label>
              <select id="newUserRole" class="w-full px-2.5 py-1.5 text-xs bg-white border border-slate-300 rounded-lg">
                <option value="staff_mkt">Lv.1 — Staff Marketing</option>
                <option value="mgr_eng">Lv.2 — Manager Engineering</option>
                <option value="mgr_mkt">Lv.3 — Manager Marketing</option>
                <option value="admin">Lv.4 — Admin (Full)</option>
              </select>
            </div>
            <div>
              <label class="block text-[11px] font-semibold text-slate-600 mb-1">Password Awal</label>
              <input id="newUserPass" type="text" placeholder="Min. 4 karakter" class="w-full px-2.5 py-1.5 text-xs bg-white border border-slate-300 rounded-lg" />
            </div>
            <button type="button" id="btnAddUser" class="px-3.5 py-1.5 rounded-lg text-xs font-bold bg-[#1B365D] hover:bg-[#142947] text-white h-[30px]">+ Tambah User</button>
          </div>
        </div>

        <!-- User List Table -->
        <div class="overflow-x-auto">
          <table class="w-full text-xs border-collapse">
            <thead>
              <tr class="bg-slate-800 text-white">
                <th class="py-2 px-2.5 text-left">Nama Lengkap</th>
                <th class="py-2 px-2.5 text-left">Username</th>
                <th class="py-2 px-2.5 text-left">Level / Jabatan</th>
                <th class="py-2 px-2.5 text-left">Reset / Ganti Password (Admin)</th>
                <th class="py-2 px-2.5 text-center">Aksi</th>
              </tr>
            </thead>
            <tbody id="userMgmtTableBody" class="divide-y divide-slate-200"></tbody>
          </table>
        </div>
      </div>

      <div class="bg-blue-50 border border-blue-200 rounded-xl p-4 text-xs text-blue-900 space-y-1.5">
        <div class="font-bold">Cara Install di HP Android &amp; Laptop Windows:</div>
        <p>1. Simpan halaman ini ke hosting web (Netlify / Vercel / server internal EPINDO) atau buka langsung di browser Chrome/Edge.</p>
        <p>2. Di <strong>Laptop Windows (Chrome/Edge)</strong>: klik ikon <em>Install</em> di address bar atau menu <strong>Apps → Install this site as an app</strong>.</p>
        <p>3. Di <strong>HP Android (Chrome)</strong>: klik menu titik tiga → <strong>Add to Home screen / Install App</strong> (atau bungkus menjadi file <code>.apk</code> melalui <strong>PWABuilder.com</strong>).</p>
      </div>
    </section>


    <!-- TAB 6: DATABASE & EXPORT EXCEL -->
    <section id="tab-db" class="tab-panel hidden space-y-5">
      <!-- Filter & Action Bar -->
      <div class="bg-white rounded-xl p-4 sm:p-5 border border-slate-200 shadow-xs space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 pb-3">
          <div>
            <h2 class="text-sm sm:text-base font-bold text-slate-900">Database Hasil Perhitungan CBD (Semua Line)</h2>
            <p class="text-xs text-slate-500 mt-0.5">Filter berdasarkan nama customer, line produksi, atau rentang tanggal lalu export rangkuman ke file Excel (.xlsx).</p>
          </div>
          <div class="flex flex-wrap items-center gap-2">
            <button type="button" id="btnSyncAllDb" class="px-3 py-2 rounded-lg text-xs font-semibold bg-slate-100 text-slate-700 hover:bg-slate-200 transition">🔄 Sinkron Semua Part</button>
            <button type="button" id="btnExportCsv" class="px-3 py-2 rounded-lg text-xs font-semibold bg-blue-50 text-blue-700 hover:bg-blue-100 border border-blue-200 transition">📄 Export CSV</button>
            <button type="button" id="btnExportXlsx" class="px-4 py-2 rounded-lg text-xs font-bold bg-emerald-700 text-white hover:bg-emerald-800 transition shadow-xs">📊 Export Excel (.xlsx)</button>
          </div>
        </div>

        <!-- Filters -->
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3 items-end">
          <div>
            <label for="dbFilterCust" class="block text-[11px] font-semibold text-slate-600 mb-1">Filter Nama Customer</label>
            <select id="dbFilterCust" class="w-full px-3 py-2 text-xs border border-slate-300 rounded-lg bg-white">
              <option value="ALL">Semua Customer</option>
            </select>
          </div>
          <div>
            <label for="dbFilterLine" class="block text-[11px] font-semibold text-slate-600 mb-1">Filter Line Proses</label>
            <select id="dbFilterLine" class="w-full px-3 py-2 text-xs border border-slate-300 rounded-lg bg-white">
              <option value="ALL">Semua Line (PBR, PZ6, PN1)</option>
              <option value="PBR">Line PBR (Barrel)</option>
              <option value="PZ6">Line PZ6 (Rack)</option>
              <option value="PN1">Line PN1 (Nickel)</option>
            </select>
          </div>
          <div>
            <label for="dbFilterApproval" class="block text-[11px] font-semibold text-slate-600 mb-1">Status Approval</label>
            <select id="dbFilterApproval" class="w-full px-3 py-2 text-xs border border-slate-300 rounded-lg bg-white">
              <option value="ALL">Semua Status</option>
              <option value="APPROVED">Approved Lengkap (3 Posisi)</option>
              <option value="PENDING">Belum Approved Lengkap</option>
              <option value="DIBUAT">Sudah Dibuat (Staff Mkt)</option>
              <option value="DIPERIKSA">Sudah Diperiksa (Mgr Eng)</option>
              <option value="DISETUJUI">Sudah Disetujui (Mgr Mkt)</option>
            </select>
          </div>
          <div>
            <label for="dbFilterFrom" class="block text-[11px] font-semibold text-slate-600 mb-1">Dari Tanggal</label>
            <input id="dbFilterFrom" type="date" class="w-full px-3 py-2 text-xs border border-slate-300 rounded-lg bg-white" />
          </div>
          <div>
            <label for="dbFilterTo" class="block text-[11px] font-semibold text-slate-600 mb-1">Sampai Tanggal</label>
            <input id="dbFilterTo" type="date" class="w-full px-3 py-2 text-xs border border-slate-300 rounded-lg bg-white" />
          </div>
          <div class="flex gap-2">
            <input id="dbSearchText" type="text" placeholder="Cari part / customer..." class="w-full px-3 py-2 text-xs border border-slate-300 rounded-lg" />
            <button type="button" id="btnResetDbFilter" class="px-3 py-2 rounded-lg text-xs font-semibold bg-slate-100 hover:bg-slate-200 text-slate-700 shrink-0">Reset</button>
          </div>
        </div>

        <!-- Filtered KPI Summary -->
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 pt-1">
          <div class="bg-slate-50 rounded-lg p-3 border border-slate-200">
            <div class="text-[10px] font-semibold text-slate-500 uppercase">Total Item (Tersaring)</div>
            <div id="dbKpiItems" class="text-lg font-extrabold text-slate-900 mt-0.5">0 item</div>
          </div>
          <div class="bg-slate-50 rounded-lg p-3 border border-slate-200">
            <div class="text-[10px] font-semibold text-slate-500 uppercase">Jumlah Customer</div>
            <div id="dbKpiCusts" class="text-lg font-extrabold text-blue-700 mt-0.5">0 customer</div>
          </div>
          <div class="bg-slate-50 rounded-lg p-3 border border-slate-200">
            <div class="text-[10px] font-semibold text-slate-500 uppercase">Total Forecast / Bln</div>
            <div id="dbKpiOrder" class="text-lg font-extrabold text-slate-900 mt-0.5">0 pcs</div>
          </div>
          <div class="bg-emerald-50 rounded-lg p-3 border border-emerald-200">
            <div class="text-[10px] font-bold text-emerald-800 uppercase">Total Est. Sales / Bln</div>
            <div id="dbKpiSales" class="text-lg font-extrabold text-emerald-700 mt-0.5">Rp 0</div>
          </div>
        </div>
      </div>

      <!-- Rangkuman Per Customer -->
      <div class="bg-white rounded-xl p-4 sm:p-5 border border-slate-200 shadow-xs">
        <div class="flex items-center justify-between mb-3">
          <h3 class="text-sm font-bold text-slate-900">1. Rangkuman Per Customer</h3>
          <span class="text-[11px] text-slate-500">Ikut ter-export di Sheet "Rangkuman_Customer"</span>
        </div>
        <div class="overflow-x-auto">
          <table class="w-full text-xs border-collapse">
            <thead>
              <tr class="bg-[#1B365D] text-white">
                <th class="py-2 px-2.5 text-left">Nama Customer</th>
                <th class="py-2 px-2.5 text-center">Line</th>
                <th class="py-2 px-2.5 text-center">Jml Item</th>
                <th class="py-2 px-2.5 text-right">Total Order / Bln</th>
                <th class="py-2 px-2.5 text-right">Rata-rata Harga</th>
                <th class="py-2 px-2.5 text-right">Total Est. Sales / Bln</th>
                <th class="py-2 px-2.5 text-right">Porsi Sales</th>
              </tr>
            </thead>
            <tbody id="dbCustBody" class="divide-y divide-slate-200"></tbody>
          </table>
        </div>
      </div>

      <!-- Rincian Per Item Barang -->
      <div class="bg-white rounded-xl p-4 sm:p-5 border border-slate-200 shadow-xs">
        <div class="flex items-center justify-between mb-3">
          <h3 class="text-sm font-bold text-slate-900">2. Rincian Per Item Barang</h3>
          <span class="text-[11px] text-slate-500">Ikut ter-export di Sheet "Rincian_Per_Item"</span>
        </div>
        <div class="overflow-x-auto">
          <table class="w-full text-xs border-collapse">
            <thead>
              <tr class="bg-slate-800 text-white">
                <th class="py-2 px-2 text-left">Tanggal</th>
                <th class="py-2 px-2 text-center">Line</th>
                <th class="py-2 px-2 text-left">Customer</th>
                <th class="py-2 px-2 text-left">Part / No. Part</th>
                <th class="py-2 px-2 text-left">Spec</th>
                <th class="py-2 px-2 text-right">Order/Bln</th>
                <th class="py-2 px-2 text-center">Mass Prod</th>
                <th class="py-2 px-2 text-right">HPP/pcs</th>
                <th class="py-2 px-2 text-right">Harga Mass Prod</th>
                <th class="py-2 px-2 text-right">Est. Sales/Bln</th>
                <th class="py-2 px-2 text-center">Status Approval</th>
                <th class="py-2 px-2 text-center">Aksi</th>
              </tr>
            </thead>
            <tbody id="dbItemBody" class="divide-y divide-slate-200"></tbody>
          </table>
        </div>
      </div>
    </section>

  </main>

  <script>
    const ROLE_CONFIG = {
      staff_mkt: { level: 1, label: "Staff Marketing", short: "Staff Mkt (Lv.1)", defaultName: "Staff Marketing", pass: "1111" },
      mgr_eng:   { level: 2, label: "Manager Engineering", short: "Mgr. Eng (Lv.2)", defaultName: "Manager Engineering", pass: "2222" },
      mgr_mkt:   { level: 3, label: "Manager Marketing", short: "Mgr. Mkt (Lv.3)", defaultName: "Zulham (Mgr. Mkt)", pass: "3333" },
      admin:     { level: 4, label: "Admin (Full Access)", short: "Admin (Lv.4)", defaultName: "Administrator", pass: "12345" }
    };
    const STORAGE_KEY = "epindo_cbd_app_state_v4";

    function createDefaultState() {
      return {
        activeLine: "PN1",
        activeTab: "calc",
        formMode: "pcs",
        adminUnlocked: false,
        users: [
          { id: "u-staff1", username: "staff_mkt", name: "Staff Marketing", role: "staff_mkt", pass: "1111" },
          { id: "u-eng1",   username: "mgr_eng",   name: "Manager Engineering", role: "mgr_eng", pass: "2222" },
          { id: "u-mkt1",   username: "mgr_mkt",   name: "Zulham (Mgr. Mkt)", role: "mgr_mkt", pass: "3333" },
          { id: "u-admin1", username: "admin",     name: "Administrator", role: "admin", pass: "12345" }
        ],
        currentUser: { id: "u-staff1", username: "staff_mkt", role: "staff_mkt", name: "Staff Marketing" },
        savedRoleSigs: {},
        sketchDataUrl: "",
        activePartIdx: { PBR: 0, PZ6: 0, PN1: 0 },
        dbRecords: [],
        dbFilters: { cust: "ALL", line: "ALL", from: "", to: "", q: "", approval: "ALL" },
        qFilters: { part: "", cust: "ALL", from: "", to: "", approval: "ALL" },
        meta: {
          PBR: { noSurat: "263/MKT-EPD/XI/26", tanggal: "19 November 2026", picMkt: "Zulham" },
          PZ6: { noSurat: "264/MKT-EPD/XI/26", tanggal: "19 November 2026", picMkt: "Zulham" },
          PN1: { noSurat: "265/MKT-EPD/XI/26", tanggal: "24 November 2026", picMkt: "Zulham" }
        },
        params: {
          PBR: {
            label: "Line PBR (Zinc Barrel)",
            unitLabel: "Barrel",
            jamShift: 173,
            hariKerja: 20,
            taktTime: 5.5,
            oee: 0.85,
            maxWeightKg: 50,
            maxAreaDm2: 400,
            machineInv: 4500000000,
            machineLife: 96,
            barrelInv: 10000000,
            barrelLife: 6,
            processCostPerUnit: 69556.74173,
            bakingPerBarrel: 24094.25,
            chemBase: 147.4726,
            chemBlue3: 91.04127551,
            chemYellow3: 20.72040816,
            chemYellow6: 6.66061224,
            chemBlack3: 140.10072888,
            chemSealing: 75.76598857,
            zincRatePerDm2Um: 7.32501,
            packPct: 0.05,
            packCap: 50,
            transPct: 0.05,
            fohPct: 0.375,
            escalationPct: 0.05
          },
          PZ6: {
            label: "Line PZ6 (Zinc Rack/Hanger)",
            unitLabel: "Hanger",
            jamShift: 173,
            hariKerja: 20,
            taktTime: 3.5,
            oee: 0.85,
            maxWeightKg: 150,
            maxAreaDm2: 150,
            machineInv: 5000000000,
            machineLife: 96,
            jigInv: 2500000,
            jigLife: 6,
            processCostPerUnit: 76629.57182,
            chemBaseNorm: 125.56828806,
            chemBaseWeld: 129.53360242,
            zincPriceKg: 75500,
            zincDensity: 7140,
            zincSF: 1.10,
            yieldNorm: 0.98,
            yieldWeld: 0.95,
            chemYellow3Norm: 46.97763265,
            chemYellow3Weld: 48.46113684,
            chemBlue3Norm: 16.14661020,
            chemBlue3Weld: 16.65650316,
            chemBlack3Norm: 79.98674796,
            chemBlack3Weld: 82.51264526,
            chemSealNorm: 11.80174694,
            chemSealWeld: 12.17443368,
            chemLabPct: 0.10,
            packPct: 0.05,
            packCap: 50,
            transPct: 0.05,
            fohPct: 0.375,
            escalationPct: 0.05
          },
          PN1: {
            label: "Line PN1 (Nickel-Chrome)",
            unitLabel: "Hanger",
            jamShift: 173,
            hariKerja: 20,
            taktTime: 6.0,
            oee: 0.81,
            maxWeightKg: 50,
            maxAreaDm2: 150,
            machineInv: 4000000000,
            machineLife: 60,
            jigInv: 2500000,
            jigLife: 6,
            jigRoundsPerDay: 3,
            processCostPerUnit: 130998.93532,
            bakingPerHangerHour: 25000,
            chemBase: 625.32026939,
            nickelPriceKg: 430000,
            nickelDensity: 8900,
            nickelKurasKgDm2: 0.000344,
            nickelSF: 1.05,
            yieldNorm: 0.98,
            chemChrome: 50.30481531,
            chemLabPct: 0.10,
            packPct: 0.05,
            packCap: 50,
            transPct: 0.05,
            fohPct: 0.375,
            escalationPct: 0.05
          }
        },
        parts: {
          PBR: [
            {
              id: "pbr-1", date: "17 November 2026", customer: "PT. TECHNO HOEI", pic: "BAPAK TUKIMIN",
              phone: "021 2956 6043", model: "600D", partNo: "7X749-X7513", partName: "PIN SEAT BACK LOCK",
              spec: "BSDH6524-BC", micron: 5, area: 0.0843, weight: 10, forecast: 8834, massProd: 2029,
              qtyMax: 4744, loading: 90, chromate: "Blue 3+", sealing: "Tidak", bakingYn: "Tidak",
              jigNeed: "Tidak Perlu", jigQty: 0, material: 0
            },
            {
              id: "pbr-2", date: "17 November 2026", customer: "PT. TECHNO HOEI", pic: "BAPAK TUKIMIN",
              phone: "021 2956 6043", model: "600D", partNo: "7X691-X7506", partName: "BUSH RR SEAT LOCK",
              spec: "BSDH6524-BC", micron: 5, area: 0.2124, weight: 19.1, forecast: 8834, massProd: 2029,
              qtyMax: 1883, loading: 90, chromate: "Blue 3+", sealing: "Tidak", bakingYn: "Tidak",
              jigNeed: "Tidak Perlu", jigQty: 0, material: 0
            },
            {
              id: "pbr-3", date: "17 November 2026", customer: "PT. TECHNO HOEI", pic: "BAPAK TUKIMIN",
              phone: "021 2956 6043", model: "600D", partNo: "7X692-X7503", partName: "BUSH RR SEAT LOCK",
              spec: "BSDH6524-BC", micron: 5, area: 0.2251, weight: 20.8, forecast: 8834, massProd: 2029,
              qtyMax: 1776, loading: 90, chromate: "Blue 3+", sealing: "Tidak", bakingYn: "Tidak",
              jigNeed: "Tidak Perlu", jigQty: 0, material: 0
            }
          ],
          PZ6: [
            {
              id: "pz6-1", date: "19 November 2026", customer: "PT. KARYA HIDUP SENTOSA", pic: "-",
              phone: "0811 2545 908", model: "KHS", partNo: "AAB1B00011AZ-0", partName: "STOPPER PLATE G1000",
              spec: "MFZn8-3.C", partType: "Normal", micron: 8, area: 0.3854, weight: 35, forecast: 1200,
              massProd: 2027, qtyMax: 370, loading: 90, chromate: "Yellow 3+", sealing: "Tidak",
              jigNeed: "Perlu", jigQty: 1, material: 0
            }
          ],
          PN1: [
            {
              id: "pn1-1", date: "24 November 2026", customer: "PT. KOMPINDO WIRATAMA", pic: "BAPAK MERIDIAN",
              phone: "(031) 399 0508 / (031) 399 0507", model: "KWT", partNo: "7K0576-001", partName: "PLATE TONGUE",
              spec: "Ep/Fe/Ni 10.b. (Baking 4 jam)", micron: 10, area: 0.4301, weight: 0, forecast: 93000,
              massProd: 2026, qtyMax: 348, loading: 90, chrome: "Tidak", bakingHours: 4,
              jigNeed: "Perlu", jigQty: 3, material: 0
            }
          ]
        }
      };
    }

    let state = createDefaultState();
    try {
      const saved = localStorage.getItem(STORAGE_KEY);
      if (saved) {
        const parsed = JSON.parse(saved);
        if (parsed && parsed.parts && parsed.params) {
          state = Object.assign(createDefaultState(), parsed);
          state.adminUnlocked = false;
          if (!state._defaultLoading90Migrated) {
            ["PBR", "PZ6", "PN1"].forEach(ln => {
              (state.parts[ln] || []).forEach(pt => {
                if (Number(pt.loading) === 100 || !pt.loading) pt.loading = 90;
              });
            });
            state._defaultLoading90Migrated = true;
          }
        }
      }
    } catch (e) {}

    function saveState() {
      try {
        const copy = Object.assign({}, state, { adminUnlocked: false });
        localStorage.setItem(STORAGE_KEY, JSON.stringify(copy));
      } catch (e) {}
    }

    function mapNewPartLineToCbd(rawLine) {
      const ln = String(rawLine || "PZ6").toUpperCase().trim();
      if (ln === "PBR" || ln === "PZ6" || ln === "PN1") return ln;
      if (ln === "PZIR") return "PZ6";
      return "PN1";
    }

    function inferChromateFromColor(warna) {
      const w = String(warna || "").toLowerCase();
      if (w.includes("black") || w.includes("hitam")) return "Black 3+";
      if (w.includes("yellow") || w.includes("kuning")) return "Yellow 3+";
      if (w.includes("blue") || w.includes("biru") || w.includes("silver") || w.includes("putih")) return "Blue 3+";
      return "Blue 3+";
    }

    let cbdNewPartsQueue = Array.isArray(window.__CBD_NEW_PARTS) ? window.__CBD_NEW_PARTS : [];

    function hydrateNewPartsIntoState() {
      if (!cbdNewPartsQueue.length) return;
      let autoSelectTarget = null;
      const requestedId = Number(window.__CBD_SELECTED_NEW_PART_ID || 0);

      cbdNewPartsQueue.forEach(np => {
        const cbdLine = mapNewPartLineToCbd(np.standar_line);
        if (!Array.isArray(state.parts[cbdLine])) state.parts[cbdLine] = [];
        const list = state.parts[cbdLine];
        const partId = `np-${np.id}`;
        let existingIdx = list.findIndex(pt => pt.id === partId || Number(pt.newPartId) === Number(np.id));

        const specText = [np.spesifikasi, np.warna ? `Warna: ${np.warna}` : ""].filter(Boolean).join(" · ") || (cbdLine === "PN1" ? "Ep/Fe/Ni" : "MFZn");
        const basePart = {
          id: partId,
          newPartId: np.id,
          newPartCode: np.code,
          origLine: np.standar_line || cbdLine,
          isPendingPrice: !!np.is_pending_price,
          newPartStatus: np.status_label || (np.is_pending_price ? "Menunggu dihitung harga" : "Sudah dihitung harga"),
          hargaHitungDb: np.harga_hitung || null,
          syncUrl: np.sync_url || "",
          date: np.tgl_terima_gambar || new Date().toLocaleDateString("id-ID", { day: "2-digit", month: "long", year: "numeric" }),
          customer: np.customer_name || "",
          pic: "",
          phone: "",
          model: np.customer_code || np.code || "",
          partNo: np.part_no || np.code || "",
          partName: np.part_name || "",
          spec: specText,
          partType: "Normal",
          micron: Number(np.mikron) > 0 ? Number(np.mikron) : (cbdLine === "PBR" ? 5 : 8),
          area: Number(np.luas_dm2) > 0 ? Number(np.luas_dm2) : 0.5,
          weight: 0,
          forecast: Number(np.forecast_bln) > 0 ? Number(np.forecast_bln) : 0,
          massProd: Number(np.target_masspro) > 0 ? Number(np.target_masspro) : new Date().getFullYear(),
          qtyMax: 1,
          loading: 90,
          chromate: inferChromateFromColor(np.warna),
          sealing: "Tidak",
          bakingYn: "Tidak",
          chrome: "Tidak",
          bakingHours: 0,
          jigNeed: np.jig_need || (cbdLine === "PBR" ? "Tidak Perlu" : "Perlu"),
          jigOwner: np.jig_owner || "PT. ELEKTROPLATING SUPERINDO",
          jigQty: np.jig_qty !== null && np.jig_qty !== undefined ? Number(np.jig_qty) : (cbdLine === "PBR" ? 0 : 1),
          material: 0
        };
        basePart.qtyMax = calcAutoQtyMax(cbdLine, basePart);

        if (existingIdx >= 0) {
          const prev = list[existingIdx];
          list[existingIdx] = Object.assign({}, basePart, prev, {
            id: partId,
            newPartId: np.id,
            newPartCode: np.code,
            origLine: np.standar_line || cbdLine,
            isPendingPrice: !!np.is_pending_price,
            newPartStatus: np.status_label || (np.is_pending_price ? "Menunggu dihitung harga" : "Sudah dihitung harga"),
            hargaHitungDb: np.harga_hitung || null,
            syncUrl: np.sync_url || ""
          });
        } else {
          list.unshift(basePart);
          existingIdx = 0;
        }

        if (requestedId > 0 && Number(np.id) === requestedId) {
          autoSelectTarget = { line: cbdLine, idx: existingIdx };
        } else if (!autoSelectTarget && np.is_pending_price) {
          autoSelectTarget = { line: cbdLine, idx: existingIdx };
        }
      });

      if (autoSelectTarget) {
        state.activeLine = autoSelectTarget.line;
        state.activePartIdx[autoSelectTarget.line] = autoSelectTarget.idx;
        const urlTab = new URLSearchParams(window.location.search).get("tab");
        state.activeTab = ["calc", "sim", "form", "quot", "master", "db"].includes(urlTab) ? urlTab : "calc";
        const selPart = state.parts[autoSelectTarget.line][autoSelectTarget.idx];
        if (selPart) {
          state.qFilters = Object.assign(emptyQuoteFilters(), state.qFilters || {}, { cust: (selPart.customer || "").trim() });
        }
        saveState();
      }
    }

    function selectNewPartInCbd(npId) {
      const targetNp = cbdNewPartsQueue.find(x => Number(x.id) === Number(npId));
      if (!targetNp) return;
      const cbdLine = mapNewPartLineToCbd(targetNp.standar_line);
      const list = state.parts[cbdLine] || [];
      const idx = list.findIndex(pt => Number(pt.newPartId) === Number(npId) || pt.id === `np-${npId}`);
      if (idx >= 0) {
        state.activeLine = cbdLine;
        state.activePartIdx[cbdLine] = idx;
        state.activeTab = "calc";
        state.qFilters = Object.assign(emptyQuoteFilters(), state.qFilters || {}, { cust: (list[idx].customer || "").trim() });
        saveState();
        renderAll();
        showToast(`Memuat ${targetNp.code} (${targetNp.part_name}) ke form perhitungan.`);
      }
    }

    function renderNewPartQueueTable() {
      const sec = document.getElementById("newPartQueueSection");
      const tbody = document.getElementById("npQueueTableBody");
      const badge = document.getElementById("npQueueCount");
      if (!sec || !tbody) return;

      if (!cbdNewPartsQueue.length) {
        sec.classList.add("hidden");
        return;
      }
      sec.classList.remove("hidden");

      const pendingCount = cbdNewPartsQueue.filter(x => x.is_pending_price).length;
      if (badge) badge.textContent = String(pendingCount > 0 ? pendingCount : cbdNewPartsQueue.length);

      const activePt = getActivePart();
      tbody.innerHTML = "";
      cbdNewPartsQueue.forEach(np => {
        const cbdLine = mapNewPartLineToCbd(np.standar_line);
        const isActive = activePt && Number(activePt.newPartId) === Number(np.id);
        const tr = document.createElement("tr");
        tr.className = (isActive ? "bg-amber-50/90 font-semibold" : "hover:bg-slate-50") + " cursor-pointer transition";
        const statusHtml = np.is_pending_price
          ? `<span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-extrabold bg-amber-100 text-amber-900 border border-amber-300">⏳ Menunggu dihitung harga</span>`
          : `<span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-extrabold bg-emerald-100 text-emerald-800 border border-emerald-300">✓ Sudah dihitung (${fmtRp(np.harga_hitung, 0)})</span>`;

        tr.innerHTML = `
          <td class="py-2 px-3 font-mono font-bold text-[#1B365D]">${np.code}</td>
          <td class="py-2 px-3 text-slate-800">${np.customer_name || "-"}</td>
          <td class="py-2 px-3">
            <div class="font-bold text-slate-900">${np.part_name || "-"}</div>
            <div class="text-[10px] font-mono text-slate-500">${np.part_no || "-"}</div>
          </td>
          <td class="py-2 px-3">
            <span class="px-2 py-0.5 rounded bg-blue-50 text-blue-800 font-mono font-bold text-[10.5px]">${np.standar_line || cbdLine}</span>
            ${np.standar_line && np.standar_line !== cbdLine ? `<span class="text-[10px] text-slate-400 ml-1">→ ${cbdLine}</span>` : ""}
          </td>
          <td class="py-2 px-3 text-slate-600">${np.warna || "-"} · ${np.mikron || 0} µm · ${np.luas_dm2 || 0} dm²</td>
          <td class="py-2 px-3 text-center">${statusHtml}</td>
          <td class="py-2 px-3 text-right">
            <button type="button" data-select-np="${np.id}" class="px-2.5 py-1 rounded-lg text-[11px] font-bold ${isActive ? "bg-[#1B365D] text-white" : "bg-amber-600 hover:bg-amber-700 text-white"} transition">
              ${isActive ? "Sedang Dihitung" : "Hitung & Lengkapi"}
            </button>
          </td>
        `;
        tr.addEventListener("click", () => selectNewPartInCbd(np.id));
        tbody.appendChild(tr);
      });
    }

    function renderActiveNewPartBanner(part) {
      const banner = document.getElementById("newPartContextBanner");
      if (!banner) return;
      if (!part || !part.newPartId) {
        banner.classList.add("hidden");
        return;
      }
      banner.classList.remove("hidden");
      const codeEl = document.getElementById("npBannerCode");
      const statusEl = document.getElementById("npBannerStatus");
      const missingEl = document.getElementById("npBannerMissing");

      if (codeEl) codeEl.textContent = `${part.newPartCode || "NEW PART"} — ${part.partName || ""}`;
      if (statusEl) {
        if (part.isPendingPrice) {
          statusEl.textContent = "⏳ Menunggu dihitung harga";
          statusEl.className = "px-2 py-0.5 rounded-full text-[10px] font-extrabold bg-amber-200 text-amber-950";
        } else {
          statusEl.textContent = `✓ Sudah dihitung (${fmtRp(part.hargaHitungDb || 0, 0)})`;
          statusEl.className = "px-2 py-0.5 rounded-full text-[10px] font-extrabold bg-emerald-200 text-emerald-900";
        }
      }

      const missing = [];
      if (!part.pic || part.pic === "-") missing.push("Contact Person");
      if (!part.phone || part.phone === "-") missing.push("No. Telp");
      if (!Number(part.weight)) missing.push("Berat Part (gr)");
      if (!Number(part.forecast)) missing.push("Forecast/Bln");

      if (missingEl) {
        missingEl.textContent = missing.length
          ? `Data belum lengkap (silakan dilengkapi Staff Marketing): ${missing.join(", ")}.`
          : "Data utama sudah lengkap. Klik tombol di samping untuk menyimpan hasil harga ke tahap b Marketing.";
      }
    }

    function showToast(msg) {
      const el = document.getElementById("toast");
      el.textContent = msg;
      el.classList.remove("hidden");
      clearTimeout(window._toastTimer);
      window._toastTimer = setTimeout(() => el.classList.add("hidden"), 2600);
    }

    function fmtRp(val, dec = 2) {
      if (!isFinite(val)) return "Rp 0";
      return "Rp " + Number(val).toLocaleString("id-ID", { minimumFractionDigits: dec, maximumFractionDigits: dec });
    }
    function fmtNum(val, dec = 0) {
      if (!isFinite(val)) return "0";
      return Number(val).toLocaleString("id-ID", { minimumFractionDigits: dec, maximumFractionDigits: dec });
    }

    function parseYearFromDate(str) {
      const m = String(str || "").match(/(20\d{2})/);
      return m ? parseInt(m[1], 10) : 2026;
    }

    function calcAutoQtyMax(line, part) {
      const p = state.params[line];
      const area = Number(part.area) || 0;
      const weight = Number(part.weight) || 0;
      const micron = Number(part.micron) || 0;
      if (area <= 0) return 1;
      let maxArea = p.maxAreaDm2;
      if (line === "PBR") {
        maxArea = micron <= 5 ? 400 : (micron <= 8 ? 320 : 280);
      }
      const byArea = Math.floor(maxArea / area);
      const byWeight = weight > 0 ? Math.floor((p.maxWeightKg * 1000) / weight) : 9999999;
      return Math.max(1, Math.min(byArea, byWeight));
    }

    function calculatePart(line, part, overrideHours = null, overrideLoading = null) {
      const p = state.params[line];
      const hours = overrideHours !== null ? overrideHours : p.jamShift;
      const loadingPct = (overrideLoading !== null ? overrideLoading : (Number(part.loading) || 90)) / 100;
      const qtyMax = Math.max(1, Number(part.qtyMax) || calcAutoQtyMax(line, part));
      const qtyAktual = Math.max(1, Math.round(qtyMax * loadingPct));
      const area = Number(part.area) || 0;
      const micron = Number(part.micron) || 0;
      const weight = Number(part.weight) || 0;
      const forecast = Number(part.forecast) || 0;
      const material = Number(part.material) || 0;
      const capPerMonth = (hours * 60 / p.taktTime) * p.oee;

      let rows = [];
      let hpp = 0, pack = 0, trans = 0, foh = 0, priceNow = 0;
      let totalJigs = 0, totalSets = 0;

      if (line === "PBR") {
        const chrMap = {
          "Blue 3+": p.chemBlue3, "Yellow 3+": p.chemYellow3,
          "Yellow 6+": p.chemYellow6, "Black 3+": p.chemBlack3, "None": 0
        };
        const chemA1 = area * (p.chemBase + (chrMap[part.chromate] || 0) + (part.sealing === "Ya" ? p.chemSealing : 0));
        const zincA2 = area * micron * p.zincRatePerDm2Um;
        const procC = p.processCostPerUnit / qtyAktual;
        const depPerBarrel = (p.machineInv / p.machineLife + p.barrelInv / p.barrelLife) / capPerMonth;
        const depD = depPerBarrel / qtyAktual;
        hpp = material + chemA1 + zincA2 + procC + depD;
        const baking = part.bakingYn === "Ya" ? (p.bakingPerBarrel / qtyAktual) : 0;
        pack = Math.min(hpp * p.packPct, p.packCap);
        trans = hpp * p.transPct;
        foh = hpp * p.fohPct;
        priceNow = hpp + baking + pack + trans + foh;
        rows = [
          { lbl: "Material Cost (A)", val: material },
          { lbl: "Chemical Base + Chromate + Seal (A1)", val: chemA1 },
          { lbl: "Zinc Anode (A2)", val: zincA2 },
          { lbl: "Process + Tools Lab 10% (C)", val: procC },
          { lbl: "Depresiasi Mesin & Barrel (D)", val: depD },
          { lbl: "HPP / Manufacturing Cost", val: hpp, bold: true },
          { lbl: "Baking / Dehydrogenation", val: baking },
          { lbl: "Packing (5%, Cap Rp 50)", val: pack },
          { lbl: "Transportation (5% HPP)", val: trans },
          { lbl: `FOH + Profit (${(p.fohPct * 100).toFixed(1)}%)`, val: foh }
        ];
      } else if (line === "PZ6") {
        const isWeld = part.partType === "Welding";
        const yld = isWeld ? p.yieldWeld : p.yieldNorm;
        const baseChem = area * (isWeld ? p.chemBaseWeld : p.chemBaseNorm);
        const zincChem = area * (micron * (p.zincDensity / 1e8) * p.zincSF / yld) * p.zincPriceKg;
        const chrMap = {
          "Yellow 3+": isWeld ? p.chemYellow3Weld : p.chemYellow3Norm,
          "Blue 3+": isWeld ? p.chemBlue3Weld : p.chemBlue3Norm,
          "Black 3+": isWeld ? p.chemBlack3Weld : p.chemBlack3Norm,
          "None": 0
        };
        const chrChem = area * (chrMap[part.chromate] || 0);
        const sealChem = part.sealing === "Ya" ? area * (isWeld ? p.chemSealWeld : p.chemSealNorm) : 0;
        const chemLab = (baseChem + zincChem + chrChem + sealChem) * p.chemLabPct;
        const subChem = baseChem + zincChem + chrChem + sealChem + chemLab;
        const procC = p.processCostPerUnit / qtyAktual;
        const depMesin = (p.machineInv / p.machineLife / capPerMonth) / qtyAktual;
        const isJigByEpindo = part.jigNeed === "Perlu" && (part.jigOwner || "PT. ELEKTROPLATING SUPERINDO") !== "Customer";
        const depJig = isJigByEpindo ? ((Number(part.jigQty) || 0) * (p.jigInv / p.jigLife / capPerMonth)) / qtyAktual : 0;
        totalJigs = part.jigNeed === "Perlu" ? (Number(part.jigQty) || 0) : 0;
        hpp = material + subChem + procC + depMesin + depJig;
        pack = Math.min(hpp * p.packPct, p.packCap);
        trans = hpp * p.transPct;
        foh = hpp * p.fohPct;
        priceNow = hpp + pack + trans + foh;
        rows = [
          { lbl: "Material Cost (A)", val: material },
          { lbl: "Chemical Base + Chromate + Seal", val: baseChem + chrChem + sealChem },
          { lbl: "Zinc Anode (Dinamis µm)", val: zincChem },
          { lbl: "Chem Lab & WWT (10%)", val: chemLab },
          { lbl: "Process + Tools Lab 10% (C)", val: procC },
          { lbl: "Depresiasi Mesin Line PZ6 (D1)", val: depMesin },
          { lbl: "Depresiasi Jig (D2)", val: depJig },
          { lbl: "HPP / Manufacturing Cost", val: hpp, bold: true },
          { lbl: "Packing (5%, Cap Rp 50)", val: pack },
          { lbl: "Transportation (5% HPP)", val: trans },
          { lbl: `FOH + Profit (${(p.fohPct * 100).toFixed(1)}%)`, val: foh }
        ];
      } else {
        // Line PN1 (Nickel-Chrome)
        const baseChem = area * p.chemBase;
        const niChem = area * (((2 * micron * p.nickelDensity / 1e8) + p.nickelKurasKgDm2) * p.nickelSF / p.yieldNorm) * p.nickelPriceKg;
        const crChem = part.chrome === "Ya" ? area * p.chemChrome : 0;
        const chemLab = (baseChem + niChem + crChem) * p.chemLabPct;
        const subChem = baseChem + niChem + crChem + chemLab;
        const procC1 = p.processCostPerUnit / qtyAktual;
        const bakingC2 = ((Number(part.bakingHours) || 0) * p.bakingPerHangerHour) / qtyAktual;
        const depMesin = (p.machineInv / p.machineLife / capPerMonth) / qtyAktual;
        let depJig = 0;
        if (part.jigNeed === "Perlu" && forecast > 0 && (Number(part.jigQty) || 0) > 0) {
          const capSetMonth = p.hariKerja * p.jigRoundsPerDay;
          totalSets = Math.ceil((forecast / qtyAktual) / capSetMonth);
          totalJigs = totalSets * (Number(part.jigQty) || 0);
          if ((part.jigOwner || "PT. ELEKTROPLATING SUPERINDO") !== "Customer") {
            depJig = (totalJigs * p.jigInv / p.jigLife) / forecast;
          }
        }
        hpp = material + subChem + procC1 + bakingC2 + depMesin + depJig;
        pack = Math.min(hpp * p.packPct, p.packCap);
        trans = hpp * p.transPct;
        foh = hpp * p.fohPct;
        priceNow = hpp + pack + trans + foh;
        rows = [
          { lbl: "Material Cost (A)", val: material },
          { lbl: "Chemical Base (SB + BN + Pre)", val: baseChem },
          { lbl: "Nickel Square (Dinamis µm)", val: niChem },
          { lbl: "Chemical Chrome", val: crChem },
          { lbl: "Chem Lab & WWT (10%)", val: chemLab },
          { lbl: "Process + Tools Lab 10% (C1)", val: procC1 },
          { lbl: `Baking Oven (${Number(part.bakingHours) || 0} jam) (C2)`, val: bakingC2 },
          { lbl: "Depresiasi Mesin Line PN1 (D1)", val: depMesin },
          { lbl: totalJigs > 0 ? `Depresiasi Jig (${totalJigs} unit / ${totalSets} set) (D2)` : "Depresiasi Jig (D2)", val: depJig },
          { lbl: "HPP / Manufacturing Cost", val: hpp, bold: true },
          { lbl: "Packing (5%, Cap Rp 50)", val: pack },
          { lbl: "Transportation (5% HPP)", val: trans },
          { lbl: `FOH + Profit (${(p.fohPct * 100).toFixed(1)}%)`, val: foh }
        ];
      }

      const calcYear = parseYearFromDate(part.date);
      const mpYear = Number(part.massProd) || calcYear;
      const diffYears = Math.max(0, mpYear - calcYear);
      const priceMp = priceNow * Math.pow(1 + p.escalationPct, diffYears);
      const priceDm2 = area > 0 ? priceMp / area : 0;
      const salesMonth = priceMp * forecast;
      const loadKg = (weight * qtyAktual) / 1000;
      const pricePerKg = weight > 0 ? (priceMp * 1000 / weight) : 0;

      return {
        qtyMax, qtyAktual, loadKg, capPerMonth,
        hpp, pack, trans, foh, priceNow, priceMp, diffYears,
        priceDm2, salesMonth, pricePerKg, totalJigs, totalSets, rows
      };
    }

    function getActivePart() {
      const list = state.parts[state.activeLine];
      if (!list.length) return null;
      const idx = Math.min(state.activePartIdx[state.activeLine] || 0, list.length - 1);
      state.activePartIdx[state.activeLine] = idx;
      return list[idx];
    }

    let cbdChartInst = null;
    let simChartInst = null;


    const MONTH_ID = {
      januari: "01", februari: "02", maret: "03", april: "04", mei: "05", juni: "06",
      juli: "07", agustus: "08", september: "09", oktober: "10", november: "11", desember: "12"
    };

    function parseDateToIso(str) {
      const s = String(str || "").trim();
      if (/^\d{4}-\d{2}-\d{2}$/.test(s)) return s;
      const m = s.match(/(\d{1,2})\s+([A-Za-z]+)\s+(20\d{2})/);
      if (m) {
        const dd = m[1].padStart(2, "0");
        const mm = MONTH_ID[m[2].toLowerCase()] || "01";
        return `${m[3]}-${mm}-${dd}`;
      }
      return "2026-11-24";
    }

    function buildDbRecord(line, part) {
      renderAttachmentPreviews(part);
      const res = calculatePart(line, part);
      const dateIso = parseDateToIso(part.date);
      return {
        dbId: `${line}|${part.partNo || part.id}|${dateIso}`,
        savedAt: new Date().toISOString().slice(0, 10),
        dateText: part.date || dateIso,
        dateIso,
        line,
        customer: (part.customer || "-").trim(),
        pic: part.pic || "-",
        partNo: part.partNo || "-",
        partName: part.partName || "-",
        spec: part.spec || "-",
        micron: Number(part.micron) || 0,
        area: Number(part.area) || 0,
        weight: Number(part.weight) || 0,
        qtyAktual: res.qtyAktual,
        loading: Number(part.loading) || 90,
        forecast: Number(part.forecast) || 0,
        massProd: Number(part.massProd) || 2026,
        totalJigs: res.totalJigs || 0,
        hpp: Number(res.hpp.toFixed(2)),
        priceNow: Number(res.priceNow.toFixed(2)),
        priceMp: Number(res.priceMp.toFixed(2)),
        priceDm2: Number(res.priceDm2.toFixed(2)),
        salesMonth: Math.round(res.salesMonth),
        partSnapshot: JSON.parse(JSON.stringify(part))
      };
    }

    function upsertDbRecord(line, part) {
      const rec = buildDbRecord(line, part);
      const idx = state.dbRecords.findIndex(r => r.dbId === rec.dbId);
      if (idx >= 0) state.dbRecords[idx] = rec;
      else state.dbRecords.unshift(rec);
    }

    function ensureInitialDatabase() {
      if (!Array.isArray(state.dbRecords) || state.dbRecords.length === 0) {
        state.dbRecords = [];
        ["PN1", "PZ6", "PBR"].forEach(ln => {
          (state.parts[ln] || []).forEach(pt => upsertDbRecord(ln, pt));
        });
      }
    }
    ensureInitialDatabase();

    function getFilteredDbRecords() {
      const f = state.dbFilters || { cust: "ALL", line: "ALL", from: "", to: "", q: "", approval: "ALL" };
      const q = (f.q || "").toLowerCase().trim();
      const mode = f.approval || "ALL";
      return (state.dbRecords || []).filter(r => {
        if (f.cust !== "ALL" && r.customer !== f.cust) return false;
        if (f.line !== "ALL" && r.line !== f.line) return false;
        if (f.from && r.dateIso < f.from) return false;
        if (f.to && r.dateIso > f.to) return false;
        if (q && !(r.customer.toLowerCase().includes(q) || r.partName.toLowerCase().includes(q) || r.partNo.toLowerCase().includes(q) || r.spec.toLowerCase().includes(q))) {
          return false;
        }
        if (mode !== "ALL") {
          const ap = getPartApprovalState(r.partSnapshot || {});
          const full = ap.dibuat && ap.diperiksa && ap.disetujui;
          if (mode === "APPROVED" && !full) return false;
          if (mode === "PENDING" && full) return false;
          if (mode === "DIBUAT" && !ap.dibuat) return false;
          if (mode === "DIPERIKSA" && !ap.diperiksa) return false;
          if (mode === "DISETUJUI" && !ap.disetujui) return false;
        }
        return true;
      });
    }

    function aggregateByCustomer(records) {
      const map = new Map();
      records.forEach(r => {
        if (!map.has(r.customer)) {
          map.set(r.customer, { customer: r.customer, lines: new Set(), itemCount: 0, totalOrder: 0, totalSales: 0, sumPrice: 0 });
        }
        const g = map.get(r.customer);
        g.lines.add(r.line);
        g.itemCount += 1;
        g.totalOrder += r.forecast;
        g.totalSales += r.salesMonth;
        g.sumPrice += r.priceMp;
      });
      const totalAllSales = records.reduce((s, r) => s + r.salesMonth, 0);
      return Array.from(map.values()).map(g => ({
        customer: g.customer,
        lines: Array.from(g.lines).join(", "),
        itemCount: g.itemCount,
        totalOrder: g.totalOrder,
        avgPrice: g.itemCount > 0 ? g.sumPrice / g.itemCount : 0,
        totalSales: g.totalSales,
        sharePct: totalAllSales > 0 ? (g.totalSales / totalAllSales * 100) : 0
      })).sort((a, b) => b.totalSales - a.totalSales);
    }

    function renderDatabase() {
      const f = state.dbFilters;
      const custSelect = document.getElementById("dbFilterCust");
      const allCusts = Array.from(new Set(state.dbRecords.map(r => r.customer))).sort();
      const prevCust = f.cust || "ALL";
      custSelect.innerHTML = '<option value="ALL">Semua Customer</option>';
      allCusts.forEach(c => {
        const opt = document.createElement("option");
        opt.value = c;
        opt.textContent = c;
        custSelect.appendChild(opt);
      });
      custSelect.value = allCusts.includes(prevCust) ? prevCust : "ALL";
      f.cust = custSelect.value;

      document.getElementById("dbFilterLine").value = f.line || "ALL";
      document.getElementById("dbFilterApproval").value = f.approval || "ALL";
      document.getElementById("dbFilterFrom").value = f.from || "";
      document.getElementById("dbFilterTo").value = f.to || "";
      document.getElementById("dbSearchText").value = f.q || "";

      const filtered = getFilteredDbRecords();
      const grouped = aggregateByCustomer(filtered);

      const totOrder = filtered.reduce((s, r) => s + r.forecast, 0);
      const totSales = filtered.reduce((s, r) => s + r.salesMonth, 0);
      document.getElementById("dbKpiItems").textContent = `${fmtNum(filtered.length)} item`;
      document.getElementById("dbKpiCusts").textContent = `${fmtNum(grouped.length)} customer`;
      document.getElementById("dbKpiOrder").textContent = `${fmtNum(totOrder)} pcs`;
      document.getElementById("dbKpiSales").textContent = fmtRp(totSales, 0);

      // Customer Summary Table
      const cBody = document.getElementById("dbCustBody");
      cBody.innerHTML = "";
      if (!grouped.length) {
        cBody.innerHTML = '<tr><td colspan="7" class="py-5 text-center text-slate-400">Tidak ada data yang cocok dengan filter.</td></tr>';
      } else {
        grouped.forEach(g => {
          const tr = document.createElement("tr");
          tr.className = "hover:bg-slate-50";
          tr.innerHTML = `
            <td class="py-2 px-2.5 font-semibold text-slate-900">${g.customer}</td>
            <td class="py-2 px-2.5 text-center"><span class="px-2 py-0.5 rounded bg-blue-50 text-blue-700 font-semibold">${g.lines}</span></td>
            <td class="py-2 px-2.5 text-center font-semibold">${g.itemCount}</td>
            <td class="py-2 px-2.5 text-right font-mono">${fmtNum(g.totalOrder)} pcs</td>
            <td class="py-2 px-2.5 text-right font-mono">${fmtRp(g.avgPrice)}</td>
            <td class="py-2 px-2.5 text-right font-mono font-bold text-emerald-700">${fmtRp(g.totalSales, 0)}</td>
            <td class="py-2 px-2.5 text-right font-semibold text-slate-600">${g.sharePct.toFixed(1)}%</td>
          `;
          cBody.appendChild(tr);
        });
      }

      // Item Detail Table
      const iBody = document.getElementById("dbItemBody");
      iBody.innerHTML = "";
      if (!filtered.length) {
        iBody.innerHTML = '<tr><td colspan="12" class="py-5 text-center text-slate-400">Tidak ada item tersimpan pada filter ini.</td></tr>';
      } else {
        filtered.forEach(r => {
          const tr = document.createElement("tr");
          tr.className = "hover:bg-slate-50";
          tr.innerHTML = `
            <td class="py-2 px-2 whitespace-nowrap text-slate-600">${r.dateIso}</td>
            <td class="py-2 px-2 text-center"><span class="px-2 py-0.5 rounded text-[11px] font-bold bg-slate-100 text-slate-800">${r.line}</span></td>
            <td class="py-2 px-2 font-medium text-slate-800">${r.customer}</td>
            <td class="py-2 px-2"><div class="font-semibold text-slate-900">${r.partName}</div><div class="text-[10px] text-slate-500">${r.partNo}</div></td>
            <td class="py-2 px-2 text-slate-600">${r.spec}</td>
            <td class="py-2 px-2 text-right font-mono">${fmtNum(r.forecast)}</td>
            <td class="py-2 px-2 text-center font-semibold">${r.massProd}</td>
            <td class="py-2 px-2 text-right font-mono">${fmtRp(r.hpp)}</td>
            <td class="py-2 px-2 text-right font-mono font-bold text-emerald-700">${fmtRp(r.priceMp)}</td>
            <td class="py-2 px-2 text-right font-mono font-semibold">${fmtRp(r.salesMonth, 0)}</td>
            <td class="py-2 px-2 text-center">${renderApprovalBadges(getPartApprovalState(r.partSnapshot || {}))}</td>
            <td class="py-2 px-2 text-center whitespace-nowrap">
              <button type="button" data-load-db="${r.dbId}" class="px-2 py-1 rounded bg-blue-50 text-blue-700 hover:bg-blue-100 font-semibold mr-1">Buka</button>
              <button type="button" data-del-db="${r.dbId}" class="px-2 py-1 rounded bg-red-50 text-red-700 hover:bg-red-100 font-semibold">Hapus</button>
            </td>
          `;
          iBody.appendChild(tr);
        });

        iBody.querySelectorAll("[data-load-db]").forEach(btn => {
          btn.addEventListener("click", () => {
            const rec = state.dbRecords.find(x => x.dbId === btn.dataset.loadDb);
            if (!rec || !rec.partSnapshot) return;
            state.activeLine = rec.line;
            const list = state.parts[rec.line];
            let pIdx = list.findIndex(p => p.partNo === rec.partNo);
            if (pIdx < 0) {
              list.push(JSON.parse(JSON.stringify(rec.partSnapshot)));
              pIdx = list.length - 1;
            } else {
              list[pIdx] = JSON.parse(JSON.stringify(rec.partSnapshot));
            }
            state.activePartIdx[rec.line] = pIdx;
            state.activeTab = "calc";
            saveState();
            renderAll();
            showToast(`Memuat ${rec.partName} (${rec.line}) ke kalkulator.`);
          });
        });

        iBody.querySelectorAll("[data-del-db]").forEach(btn => {
          btn.addEventListener("click", () => {
            if (!state.adminUnlocked) {
              showToast("Akses ditolak: Hanya Level Admin (Lv.4) yang dapat menghapus data database.");
              return;
            }
            state.dbRecords = state.dbRecords.filter(x => x.dbId !== btn.dataset.delDb);
            saveState();
            renderDatabase();
            showToast("Item dihapus dari database.");
          });
        });
      }
    }

    function exportDatabaseToExcel() {
      const filtered = getFilteredDbRecords();
      if (!filtered.length) {
        showToast("Tidak ada data untuk di-export.");
        return;
      }
      const grouped = aggregateByCustomer(filtered);
      const itemRows = filtered.map((r, i) => ({
        "No": i + 1,
        "Tanggal": r.dateIso,
        "Line": r.line,
        "Nama Customer": r.customer,
        "PIC": r.pic,
        "Nomor Part": r.partNo,
        "Nama Part": r.partName,
        "Spesifikasi": r.spec,
        "Micron (um)": r.micron,
        "Area (dm2)": r.area,
        "Berat (gr)": r.weight,
        "Qty Aktual": r.qtyAktual,
        "Loading (%)": r.loading,
        "Forecast/Bln (pcs)": r.forecast,
        "Tahun Mass Prod": r.massProd,
        "Total Jig (unit)": r.totalJigs,
        "HPP (Rp/pcs)": r.hpp,
        "Harga Thn Ini (Rp/pcs)": r.priceNow,
        "Harga Mass Prod (Rp/pcs)": r.priceMp,
        "Harga / dm2 (Rp/dm2)": r.priceDm2,
        "Est. Sales / Bln (Rp)": r.salesMonth
      }));
      const custRows = grouped.map((g, i) => ({
        "No": i + 1,
        "Nama Customer": g.customer,
        "Line Produksi": g.lines,
        "Jumlah Item": g.itemCount,
        "Total Order / Bln (pcs)": g.totalOrder,
        "Rata-rata Harga (Rp/pcs)": Number(g.avgPrice.toFixed(2)),
        "Total Est. Sales / Bln (Rp)": g.totalSales,
        "Kontribusi Sales (%)": Number(g.sharePct.toFixed(1))
      }));

      const todayStr = new Date().toISOString().slice(0, 10);
      if (typeof XLSX !== "undefined") {
        const wb = XLSX.utils.book_new();
        const ws1 = XLSX.utils.json_to_sheet(custRows);
        const ws2 = XLSX.utils.json_to_sheet(itemRows);
        ws1["!cols"] = [{ wch: 5 }, { wch: 30 }, { wch: 15 }, { wch: 12 }, { wch: 20 }, { wch: 20 }, { wch: 22 }, { wch: 18 }];
        ws2["!cols"] = [{ wch: 5 }, { wch: 12 }, { wch: 8 }, { wch: 28 }, { wch: 16 }, { wch: 18 }, { wch: 24 }, { wch: 26 }, { wch: 11 }, { wch: 11 }, { wch: 11 }, { wch: 11 }, { wch: 11 }, { wch: 16 }, { wch: 14 }, { wch: 13 }, { wch: 15 }, { wch: 18 }, { wch: 20 }, { wch: 16 }, { wch: 20 }];
        XLSX.utils.book_append_sheet(wb, ws1, "Rangkuman_Customer");
        XLSX.utils.book_append_sheet(wb, ws2, "Rincian_Per_Item");
        XLSX.writeFile(wb, `EPINDO_Database_CBD_${todayStr}.xlsx`);
        showToast(`Berhasil export ${filtered.length} item & ${grouped.length} customer ke Excel (.xlsx).`);
      } else {
        exportDatabaseToCsv();
      }
    }

    function exportDatabaseToCsv() {
      const filtered = getFilteredDbRecords();
      if (!filtered.length) {
        showToast("Tidak ada data untuk di-export.");
        return;
      }
      const headers = ["Tanggal", "Line", "Customer", "Nomor Part", "Nama Part", "Spesifikasi", "Micron", "Area_dm2", "Qty_Aktual", "Order_Bln", "Mass_Prod", "HPP_pcs", "Harga_Thn_Ini", "Harga_Mass_Prod", "Est_Sales_Bln"];
      const lines = [headers.join(",")];
      filtered.forEach(r => {
        const vals = [r.dateIso, r.line, `"${r.customer.replace(/"/g, '""')}"`, `"${r.partNo}"`, `"${r.partName.replace(/"/g, '""')}"`, `"${r.spec.replace(/"/g, '""')}"`, r.micron, r.area, r.qtyAktual, r.forecast, r.massProd, r.hpp, r.priceNow, r.priceMp, r.salesMonth];
        lines.push(vals.join(","));
      });
      const blob = new Blob([lines.join("\n")], { type: "text/csv;charset=utf-8;" });
      const url = URL.createObjectURL(blob);
      const a = document.createElement("a");
      a.href = url;
      a.download = `EPINDO_Database_CBD_${new Date().toISOString().slice(0, 10)}.csv`;
      a.click();
      URL.revokeObjectURL(url);
      showToast("File CSV berhasil diunduh.");
    }


    if (typeof pdfjsLib !== "undefined" && pdfjsLib.GlobalWorkerOptions && window.__PDFJS_WORKER_SRC) {
      pdfjsLib.GlobalWorkerOptions.workerSrc = window.__PDFJS_WORKER_SRC;
    }

    async function processUploadedFile(file) {
      const isPdf = file.type === "application/pdf" || file.name.toLowerCase().endsWith(".pdf");
      if (isPdf) {
        if (typeof pdfjsLib === "undefined") {
          throw new Error("Library pembaca PDF belum termuat. Coba refresh atau upload format gambar (JPG/PNG).");
        }
        const buf = await file.arrayBuffer();
        const pdf = await pdfjsLib.getDocument({ data: buf }).promise;
        const page = await pdf.getPage(1);
        const viewport = page.getViewport({ scale: 1.6 });
        const canvas = document.createElement("canvas");
        const ctx = canvas.getContext("2d");
        canvas.width = viewport.width;
        canvas.height = viewport.height;
        await page.render({ canvasContext: ctx, viewport }).promise;
        return { dataUrl: canvas.toDataURL("image/png"), name: file.name, isPdf: true, pages: pdf.numPages };
      }
      return new Promise((resolve, reject) => {
        const reader = new FileReader();
        reader.onload = () => resolve({ dataUrl: reader.result, name: file.name, isPdf: false, pages: 1 });
        reader.onerror = () => reject(new Error("Gagal membaca file gambar."));
        reader.readAsDataURL(file);
      });
    }

    async function handleAttachmentUpload(file, slotKey) {
      const part = getActivePart();
      if (!part || !file) return;
      showToast(`Memproses ${file.name}...`);
      try {
        const result = await processUploadedFile(file);
        if (!part.attachments) part.attachments = {};
        part.attachments[slotKey] = result;
        saveState();
        renderAll();
        showToast(`${result.isPdf ? "PDF (Hal. 1)" : "Gambar"} "${result.name}" berhasil dipasang ke Form Analisa.`);
      } catch (err) {
        showToast(err.message || "Gagal memproses file.");
      }
    }

    function renderAttachmentPreviews(part) {
      const att = (part && part.attachments) || {};
      const pDoc = att.partDoc || null;
      const jDoc = att.jigDoc || null;

      const pPrev = document.getElementById("previewPartDoc");
      const pName = document.getElementById("namePartDoc");
      const pClear = document.getElementById("btnClearPartDoc");
      if (pDoc && pDoc.dataUrl) {
        pPrev.innerHTML = `<img src="${pDoc.dataUrl}" alt="Drawing Part" class="max-h-24 max-w-full object-contain" />`;
        pName.textContent = `${pDoc.isPdf ? "PDF" : "IMG"}: ${pDoc.name}${pDoc.pages > 1 ? ` (Hal. 1/${pDoc.pages})` : ""}`;
        pClear.classList.remove("hidden");
      } else {
        pPrev.innerHTML = `Belum ada file drawing/spesifikasi`;
        pName.textContent = "Format: PDF (hal. 1 otomatis dirender) atau JPG/PNG";
        pClear.classList.add("hidden");
      }

      const jPrev = document.getElementById("previewJigDoc");
      const jName = document.getElementById("nameJigDoc");
      const jClear = document.getElementById("btnClearJigDoc");
      if (jDoc && jDoc.dataUrl) {
        jPrev.innerHTML = `<img src="${jDoc.dataUrl}" alt="Drawing Jig / Foto" class="max-h-24 max-w-full object-contain" />`;
        jName.textContent = `${jDoc.isPdf ? "PDF" : "IMG"}: ${jDoc.name}${jDoc.pages > 1 ? ` (Hal. 1/${jDoc.pages})` : ""}`;
        jClear.classList.remove("hidden");
      } else {
        jPrev.innerHTML = `Belum ada file drawing jig / foto produk`;
        jName.textContent = "Format: PDF (hal. 1 otomatis dirender) atau JPG/PNG";
        jClear.classList.add("hidden");
      }
    }


    function getPendingSignaturesForUser(role) {
      const pending = [];
      ["PN1", "PZ6", "PBR"].forEach(ln => {
        (state.parts[ln] || []).forEach((pt, idx) => {
          const app = pt.approvals || {};
          const sDibuat = !!(app.dibuat && app.dibuat.signed);
          const sDiperiksa = !!(app.diperiksa && app.diperiksa.signed);
          const sDisetujui = !!(app.disetujui && app.disetujui.signed);

          if (role === "staff_mkt") {
            if (!sDibuat) {
              pending.push({ line: ln, idx, part: pt, slot: "dibuat", slotLbl: "Dibuat (Staff Marketing)", ready: true, note: "Menunggu TTD Staff Marketing" });
            }
          } else if (role === "mgr_eng") {
            if (!sDiperiksa) {
              pending.push({ line: ln, idx, part: pt, slot: "diperiksa", slotLbl: "Diperiksa (Mgr. Engineering)", ready: sDibuat, note: sDibuat ? "Siap diperiksa & di-approve" : "Menunggu TTD Staff Marketing terlebih dahulu" });
            }
          } else if (role === "mgr_mkt") {
            if (!sDisetujui) {
              pending.push({ line: ln, idx, part: pt, slot: "disetujui", slotLbl: "Disetujui (Mgr. Marketing)", ready: sDiperiksa, note: sDiperiksa ? "Siap persetujuan total & penawaran" : "Menunggu approval Mgr. Engineering" });
            }
          } else if (role === "admin") {
            if (!sDibuat) pending.push({ line: ln, idx, part: pt, slot: "dibuat", slotLbl: "Dibuat (Staff Mkt)", ready: true, note: "Belum TTD Staff Marketing" });
            if (!sDiperiksa) pending.push({ line: ln, idx, part: pt, slot: "diperiksa", slotLbl: "Diperiksa (Mgr. Eng)", ready: sDibuat, note: "Belum TTD Mgr. Engineering" });
            if (!sDisetujui) pending.push({ line: ln, idx, part: pt, slot: "disetujui", slotLbl: "Disetujui (Mgr. Mkt)", ready: sDiperiksa, note: "Belum TTD Mgr. Marketing" });
          }
        });
      });
      return pending;
    }

    function jumpAndSign(item) {
      document.getElementById("notifModal").classList.add("hidden");
      state.activeLine = item.line;
      state.activePartIdx[item.line] = item.idx;
      state.activeTab = "form";
      saveState();
      renderAll();
      openSignModal(item.slot);
    }

    function renderNotifications() {
      const cur = state.currentUser || { role: "staff_mkt", name: "Staff Marketing" };
      const rCfg = ROLE_CONFIG[cur.role] || ROLE_CONFIG.staff_mkt;
      const pending = getPendingSignaturesForUser(cur.role);

      // Update Header Bell
      const bell = document.getElementById("btnNotifBell");
      document.getElementById("notifBellCount").textContent = String(pending.length);
      if (pending.length > 0) {
        bell.className = "relative px-2.5 py-1.5 rounded-lg text-xs font-bold bg-red-600 hover:bg-red-700 text-white border border-red-400/60 transition flex items-center gap-1";
      } else {
        bell.className = "relative px-2.5 py-1.5 rounded-lg text-xs font-bold bg-emerald-600/80 hover:bg-emerald-700 text-white border border-emerald-400/50 transition flex items-center gap-1";
      }

      // Persistent Banner — ALWAYS visible while pending.length > 0
      const banner = document.getElementById("pendingSignBanner");
      if (pending.length > 0) {
        banner.classList.remove("hidden");
        document.getElementById("bannerCountBadge").textContent = String(pending.length);
        document.getElementById("bannerBtnCount").textContent = String(pending.length);
        const first = pending[0];
        document.getElementById("bannerMsgText").textContent =
          `Halo ${cur.name} (${rCfg.label}), ada ${pending.length} dokumen menunggu tanda tangan Anda — termasuk ${first.part.partName} (${first.line}).`;
      } else {
        banner.classList.add("hidden");
      }

      // Populate Notification Queue Modal
      document.getElementById("notifModalTitle").textContent = `Antrean Tanda Tangan — ${rCfg.label}`;
      document.getElementById("notifModalSub").textContent = pending.length > 0
        ? `Terdapat ${pending.length} dokumen yang masih menunggu tanda tangan digital.`
        : "Semua dokumen untuk level Anda sudah selesai ditandatangani.";

      const listEl = document.getElementById("notifListBody");
      listEl.innerHTML = "";
      if (!pending.length) {
        listEl.innerHTML = `<div class="p-6 text-center text-xs text-emerald-700 bg-emerald-50 rounded-xl border border-emerald-200 font-semibold">✓ Tidak ada antrean. Seluruh dokumen sudah ditandatangani.</div>`;
      } else {
        pending.forEach((item, i) => {
          const card = document.createElement("div");
          card.className = "p-3 rounded-xl border flex flex-wrap items-center justify-between gap-2 " +
            (item.ready ? "bg-amber-50/70 border-amber-300" : "bg-slate-50 border-slate-200");
          card.innerHTML = `
            <div class="space-y-0.5">
              <div class="flex items-center gap-1.5">
                <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-[#1B365D] text-white">${item.line}</span>
                <span class="text-xs font-bold text-slate-900">${item.part.partName}</span>
                <span class="text-[11px] text-slate-500">(${item.part.partNo})</span>
              </div>
              <div class="text-[11px] text-slate-600">${item.part.customer} • Tahap: <strong class="text-red-700">${item.slotLbl}</strong></div>
              <div class="text-[10px] ${item.ready ? "text-emerald-700 font-semibold" : "text-slate-500"}">${item.note}</div>
            </div>
            <button type="button" data-sign-idx="${i}" class="px-3 py-1.5 rounded-lg text-xs font-bold bg-emerald-700 hover:bg-emerald-800 text-white shrink-0">✍️ Tanda Tangani</button>
          `;
          listEl.appendChild(card);
        });
        listEl.querySelectorAll("[data-sign-idx]").forEach(btn => {
          btn.addEventListener("click", () => {
            const it = pending[parseInt(btn.dataset.signIdx, 10)];
            if (it) jumpAndSign(it);
          });
        });
      }
    }


    function getActiveUserObj() {
      const list = Array.isArray(state.users) && state.users.length ? state.users : createDefaultState().users;
      state.users = list;
      const found = list.find(u => state.currentUser && (u.id === state.currentUser.id || u.username === state.currentUser.username));
      if (found) return found;
      return list[0];
    }

    function renderUserManagement() {
      const users = state.users || [];
      const cur = getActiveUserObj();
      const isAdmin = (cur.role === "admin");
      document.getElementById("userCountBadge").textContent = `${users.length} User`;
      document.getElementById("userMgmtHint").textContent = isAdmin
        ? "🔓 Mode Admin Aktif — Anda dapat menambah user baru, mengubah password user mana pun, atau menghapus akun."
        : "🔒 Login sebagai Level 4 Admin untuk menambah user baru, mereset password user lain, atau menghapus akun. (Untuk ganti password sendiri, klik tombol nama Anda di pojok kanan atas.)";
      document.getElementById("addUserFormWrap").classList.toggle("hidden", !isAdmin);

      const tbody = document.getElementById("userMgmtTableBody");
      tbody.innerHTML = "";
      users.forEach(u => {
        const cfg = ROLE_CONFIG[u.role] || ROLE_CONFIG.staff_mkt;
        const isSelf = (u.id === cur.id);
        const tr = document.createElement("tr");
        tr.className = isSelf ? "bg-blue-50/60" : "hover:bg-slate-50";
        tr.innerHTML = `
          <td class="py-2 px-2.5 font-semibold text-slate-900">${u.name} ${isSelf ? '<span class="ml-1 text-[10px] px-1.5 py-0.5 rounded bg-blue-600 text-white">Aktif</span>' : ""}</td>
          <td class="py-2 px-2.5 font-mono text-slate-600">${u.username}</td>
          <td class="py-2 px-2.5"><span class="px-2 py-0.5 rounded text-[11px] font-semibold bg-slate-100 text-slate-700">${cfg.label}</span></td>
          <td class="py-2 px-2.5">
            ${isAdmin
              ? `<div class="flex items-center gap-1.5">
                  <input type="text" data-reset-inp="${u.id}" placeholder="Password baru..." class="px-2 py-1 text-xs border border-slate-300 rounded w-32 bg-white" />
                  <button type="button" data-reset-btn="${u.id}" class="px-2.5 py-1 rounded text-[11px] font-bold bg-emerald-600 hover:bg-emerald-700 text-white">Simpan</button>
                 </div>`
              : `<span class="text-slate-400 italic">Terkunci (Admin)</span>`}
          </td>
          <td class="py-2 px-2.5 text-center">
            ${isAdmin && !isSelf
              ? `<button type="button" data-del-user="${u.id}" class="px-2.5 py-1 rounded text-[11px] font-semibold bg-red-50 text-red-700 hover:bg-red-100">Hapus</button>`
              : `<span class="text-slate-300">-</span>`}
          </td>
        `;
        tbody.appendChild(tr);
      });

      if (isAdmin) {
        tbody.querySelectorAll("[data-reset-btn]").forEach(btn => {
          btn.addEventListener("click", () => {
            const uid = btn.dataset.resetBtn;
            const inp = tbody.querySelector(`[data-reset-inp="${uid}"]`);
            const newP = (inp && inp.value || "").trim();
            if (newP.length < 4) {
              showToast("Password baru minimal 4 karakter.");
              return;
            }
            const target = state.users.find(x => x.id === uid);
            if (target) {
              target.pass = newP;
              saveState();
              inp.value = "";
              showToast(`Password untuk ${target.name} berhasil diubah.`);
            }
          });
        });

        tbody.querySelectorAll("[data-del-user]").forEach(btn => {
          btn.addEventListener("click", () => {
            const uid = btn.dataset.delUser;
            const target = state.users.find(x => x.id === uid);
            if (!target) return;
            const adminsLeft = state.users.filter(x => x.role === "admin" && x.id !== uid).length;
            if (target.role === "admin" && adminsLeft < 1) {
              showToast("Minimal harus tersisa 1 akun Admin.");
              return;
            }
            state.users = state.users.filter(x => x.id !== uid);
            saveState();
            renderUserManagement();
            showToast(`Akun "${target.name}" telah dihapus.`);
          });
        });
      }
    }

    function renderAll() {
      const line = state.activeLine;
      const p = state.params[line];
      const part = getActivePart();

      // Update header buttons
      document.querySelectorAll(".line-btn").forEach(btn => {
        const active = btn.dataset.line === line;
        btn.className = "line-btn px-3 py-1.5 rounded-md text-xs font-semibold transition " +
          (active ? "bg-white text-[#1B365D] shadow-xs" : "text-slate-200 hover:bg-white/10");
      });

      document.querySelectorAll(".tab-btn").forEach(btn => {
        const active = btn.dataset.tab === state.activeTab;
        btn.className = "tab-btn whitespace-nowrap px-3.5 py-2 rounded-md text-xs font-semibold transition " +
          (active ? "bg-blue-600 text-white" : "text-slate-300 hover:bg-white/10");
      });

      document.querySelectorAll(".tab-panel").forEach(panel => {
        panel.classList.toggle("hidden", panel.id !== `tab-${state.activeTab}`);
      });

      // 4-Level User Role Badge & Permission Enforcement
      const curUser = state.currentUser || { role: "staff_mkt", name: "Staff Marketing" };
      const rCfg = ROLE_CONFIG[curUser.role] || ROLE_CONFIG.staff_mkt;
      state.adminUnlocked = (curUser.role === "admin");
      const btnAdmin = document.getElementById("btnAdminToggle");
      const badgeEl = document.getElementById("hdrUserBadge");
      if (badgeEl) badgeEl.textContent = `👤 ${curUser.name} — ${rCfg.short}`;
      btnAdmin.className = "px-3 py-1.5 rounded-lg text-xs font-semibold border transition flex items-center gap-1.5 " +
        (curUser.role === "admin"
          ? "bg-emerald-500/25 hover:bg-emerald-500/35 border-emerald-300/50 text-emerald-100"
          : "bg-blue-500/25 hover:bg-blue-500/35 border-blue-300/40 text-white");

      // Only Admin can delete parts; Staff Mkt & Admin can add/edit parts
      const canEditInput = (curUser.role === "staff_mkt" || curUser.role === "admin");
      const canDelete = (curUser.role === "admin");
      const btnDelEl = document.getElementById("btnDelPart");
      if (btnDelEl) btnDelEl.classList.toggle("opacity-40", !canDelete);
      const btnAddEl = document.getElementById("btnAddPart");
      if (btnAddEl) btnAddEl.classList.toggle("opacity-40", !canEditInput);
      const btnDupEl = document.getElementById("btnDupPart");
      if (btnDupEl) btnDupEl.classList.toggle("opacity-40", !canEditInput);
      document.querySelectorAll(".part-input").forEach(inp => { inp.disabled = !canEditInput; });

      // Render Part List Chips
      document.getElementById("lineTitleBadge").textContent = `Daftar Part — ${p.label}`;
      document.getElementById("cbdLineTag").textContent = line;
      document.getElementById("lblQtyMax").textContent = `Qty Max / ${p.unitLabel}`;
      document.getElementById("kpiCapLbl").textContent = `Qty Aktual / ${p.unitLabel}`;

      const listEl = document.getElementById("partListContainer");
      listEl.innerHTML = "";
      state.parts[line].forEach((pt, idx) => {
        const active = idx === state.activePartIdx[line];
        const b = document.createElement("button");
        b.type = "button";
        b.className = "px-3 py-1.5 rounded-lg text-xs font-semibold border transition flex items-center gap-1.5 " +
          (active ? "bg-[#1B365D] text-white border-[#1B365D]" : "bg-slate-50 text-slate-700 border-slate-200 hover:bg-slate-100");
        b.innerHTML = `<span>#${idx + 1} ${pt.partName || pt.partNo}</span>` +
          (pt.isPendingPrice ? `<span class="px-1.5 py-0.5 rounded text-[9px] font-extrabold ${active ? "bg-amber-400 text-slate-900" : "bg-amber-100 text-amber-900"}">Menunggu harga</span>` : "");
        b.addEventListener("click", () => {
          state.activePartIdx[line] = idx;
          state.qFilters = Object.assign(emptyQuoteFilters(), state.qFilters || {}, { cust: (pt.customer || "").trim() });
          saveState();
          renderAll();
        });
        listEl.appendChild(b);
      });

      // Toggle line-specific form inputs
      document.getElementById("wrapChromate").classList.toggle("hidden", line === "PN1");
      document.getElementById("wrapSealing").classList.toggle("hidden", line === "PN1");
      document.getElementById("wrapBakingYn").classList.toggle("hidden", line !== "PBR");
      document.getElementById("wrapPartType").classList.toggle("hidden", line !== "PZ6");
      document.getElementById("wrapChrome").classList.toggle("hidden", line !== "PN1");
      document.getElementById("wrapBakingHours").classList.toggle("hidden", line !== "PN1");
      document.getElementById("wrapJig").classList.toggle("hidden", line === "PBR");
      document.getElementById("wrapJigQty").classList.toggle("hidden", line === "PBR");
      document.getElementById("lblJigQty").textContent = line === "PN1" ? "Jig / Hanger" : "Qty Jig (Unit)";

      if (!part) return;

      // Sync input fields
      document.getElementById("inCustomer").value = part.customer || "";
      document.getElementById("inDate").value = part.date || "";
      document.getElementById("inPic").value = part.pic || "";
      document.getElementById("inPhone").value = part.phone || "";
      document.getElementById("inModel").value = part.model || "";
      document.getElementById("inPartNo").value = part.partNo || "";
      document.getElementById("inPartName").value = part.partName || "";
      document.getElementById("inSpec").value = part.spec || "";
      document.getElementById("inMicron").value = part.micron ?? 0;
      document.getElementById("inArea").value = part.area ?? 0;
      document.getElementById("inWeight").value = part.weight ?? 0;
      document.getElementById("inForecast").value = part.forecast ?? 0;
      document.getElementById("inMassProd").value = part.massProd ?? 2026;
      document.getElementById("inQtyMax").value = part.qtyMax ?? 1;
      document.getElementById("inLoading").value = part.loading ?? 90;
      document.getElementById("lblLoadingVal").textContent = `${part.loading ?? 90}%`;
      if (line !== "PN1") {
        document.getElementById("inChromate").value = part.chromate || "Blue 3+";
        document.getElementById("inSealing").value = part.sealing || "Tidak";
      }
      if (line === "PBR") document.getElementById("inBakingYn").value = part.bakingYn || "Tidak";
      if (line === "PZ6") document.getElementById("inPartType").value = part.partType || "Normal";
      if (line === "PN1") {
        document.getElementById("inChrome").value = part.chrome || "Tidak";
        document.getElementById("inBakingHours").value = part.bakingHours ?? 0;
      }
      if (line !== "PBR") {
        const jNeed = part.jigNeed || "Tidak Perlu";
        document.getElementById("inJigNeed").value = jNeed;
        document.getElementById("inJigOwner").value = part.jigOwner || "PT. ELEKTROPLATING SUPERINDO";
        document.getElementById("wrapJigOwner").classList.toggle("hidden", jNeed !== "Perlu");
        document.getElementById("inJigQty").value = part.jigQty ?? 0;
      } else {
        document.getElementById("wrapJigOwner").classList.add("hidden");
      }
      document.getElementById("inMaterial").value = part.material ?? 0;

      const res = calculatePart(line, part);

      // Update KPI Cards
      document.getElementById("kpiHpp").textContent = fmtRp(res.hpp);
      document.getElementById("kpiHppSub").textContent = `FOH ${(p.fohPct * 100).toFixed(1)}%`;
      document.getElementById("kpiPriceNow").textContent = fmtRp(res.priceNow);
      document.getElementById("kpiPriceDm2").textContent = `${fmtRp(res.priceDm2)} / dm²`;
      document.getElementById("kpiPriceMp").textContent = fmtRp(res.priceMp);
      document.getElementById("kpiMpSub").textContent = res.diffYears > 0
        ? `Mass Prod ${part.massProd} (+${res.diffYears} thn)`
        : `Mass Prod ${part.massProd} (tahun ini)`;
      document.getElementById("kpiSales").textContent = fmtRp(res.salesMonth, 0);
      document.getElementById("kpiForecast").textContent = `${fmtNum(part.forecast)} pcs/bln`;
      document.getElementById("kpiQtyAktual").textContent = `${fmtNum(res.qtyAktual)} pcs`;
      if (line === "PN1" && res.totalJigs > 0) {
        document.getElementById("kpiExtra").textContent = `Jig: ${res.totalJigs} unit (${res.totalSets} set)`;
      } else {
        document.getElementById("kpiExtra").textContent = `Beban: ${fmtNum(res.loadKg, 2)} kg`;
      }

      // Render CBD Breakdown Table
      const tbody = document.getElementById("cbdTableBody");
      tbody.innerHTML = "";
      res.rows.forEach(item => {
        const pct = res.priceNow > 0 ? (item.val / res.priceNow * 100) : 0;
        const tr = document.createElement("tr");
        tr.className = item.bold ? "bg-blue-50/70 font-bold" : "hover:bg-slate-50";
        tr.innerHTML = `
          <td class="py-1.5 px-2 text-slate-700">${item.lbl}</td>
          <td class="py-1.5 px-2 text-right font-mono">${fmtRp(item.val)}</td>
          <td class="py-1.5 px-2 text-right text-slate-500">${pct.toFixed(1)}%</td>
        `;
        tbody.appendChild(tr);
      });
      const trDm2 = document.createElement("tr");
      trDm2.className = "bg-emerald-50/60 font-bold text-emerald-900";
      trDm2.innerHTML = `
        <td class="py-1.5 px-2">HARGA / dm² (Mass Prod.)</td>
        <td class="py-1.5 px-2 text-right font-mono">${fmtRp(res.priceDm2)} /dm²</td>
        <td class="py-1.5 px-2 text-right text-slate-500">${fmtNum(part.area, 4)} dm²</td>
      `;
      tbody.appendChild(trDm2);

      const trTot = document.createElement("tr");
      trTot.className = "bg-emerald-50 font-extrabold text-emerald-900 border-t-2 border-emerald-300";
      trTot.innerHTML = `
        <td class="py-2 px-2">HARGA MASS PROD. (${part.massProd})</td>
        <td class="py-2 px-2 text-right font-mono">${fmtRp(res.priceMp)}</td>
        <td class="py-2 px-2 text-right">${res.diffYears > 0 ? `+${((Math.pow(1 + p.escalationPct, res.diffYears) - 1) * 100).toFixed(1)}%` : "100%"}</td>
      `;
      tbody.appendChild(trTot);

      // Render CBD Chart
      renderCbdChart(res);

      // Render Simulation Tab
      if (state.activeTab === "sim") renderSimulation(line, part);

      // Render Form Analisa Tab
      renderFormAnalisa(line, part, res);

      // Render Quotation Tab
      renderQuotation(line);

      // Render Master Tab & User Management
      renderMaster(line);
      renderUserManagement();

      // Render Database Tab
      renderDatabase();

      // Render New Part Queue Table & Active Context Banner
      renderNewPartQueueTable();
      renderActiveNewPartBanner(part);

      // Render Role-Aware Pending Signature Notifications
      renderNotifications();
    }

    function renderCbdChart(res) {
      const ctx = document.getElementById("cbdChart");
      if (!ctx || typeof Chart === "undefined") return;
      const chartItems = res.rows.filter(r => !r.bold && r.val > 0);
      const labels = chartItems.map(r => r.lbl.replace(/\s*\(.*?\)/g, ""));
      const data = chartItems.map(r => Number(r.val.toFixed(2)));

      if (cbdChartInst) cbdChartInst.destroy();
      cbdChartInst = new Chart(ctx, {
        type: "bar",
        data: {
          labels,
          datasets: [{
            label: "Rp / pcs",
            data,
            backgroundColor: ["#1B365D", "#2563EB", "#0284C7", "#0D9488", "#D97706", "#7C3AED", "#059669", "#475569", "#DC2626"],
            borderRadius: 6
          }]
        },
        options: {
          responsive: true,
          maintainAspectRatio: false,
          plugins: { legend: { display: false } },
          scales: {
            y: { beginAtZero: true, ticks: { font: { size: 10 } } },
            x: { ticks: { font: { size: 9 }, maxRotation: 30 } }
          }
        }
      });
    }

    function renderSimulation(line, part) {
      document.getElementById("simPartSubtitle").textContent =
        `Part aktif: ${part.partName} (${part.partNo}) — ${part.customer} | Harga Mass Prod. ${part.massProd}`;
      const shifts = [
        { name: "1 Shift (173j)", hrs: 173 },
        { name: "1S+OT (213j)", hrs: 213 },
        { name: "2 Shift (346j)", hrs: 346 },
        { name: "2S+OT (394j)", hrs: 394 },
        { name: "3 Shift (519j)", hrs: 519 }
      ];
      const loads = [40, 50, 60, 70, 80, 90, 100];
      const tbody = document.getElementById("simTableBody");
      tbody.innerHTML = "";

      const series1S = [], series2S = [], series3S = [];
      loads.forEach(ld => {
        const prices = shifts.map(s => calculatePart(line, part, s.hrs, ld).priceMp);
        const qtyAk = calculatePart(line, part, 173, ld).qtyAktual;
        series1S.push(Number(prices[0].toFixed(2)));
        series2S.push(Number(prices[2].toFixed(2)));
        series3S.push(Number(prices[4].toFixed(2)));
        const diff = prices[4] - prices[0];
        const tr = document.createElement("tr");
        tr.className = ld === 90 ? "bg-emerald-50 font-bold" : "hover:bg-slate-50";
        tr.innerHTML = `
          <td class="py-2 px-2.5 text-center font-semibold">${ld}%</td>
          <td class="py-2 px-2.5 text-center">${fmtNum(qtyAk)} pcs</td>
          <td class="py-2 px-2.5 text-right font-mono">${fmtRp(prices[0])}</td>
          <td class="py-2 px-2.5 text-right font-mono">${fmtRp(prices[1])}</td>
          <td class="py-2 px-2.5 text-right font-mono">${fmtRp(prices[2])}</td>
          <td class="py-2 px-2.5 text-right font-mono">${fmtRp(prices[3])}</td>
          <td class="py-2 px-2.5 text-right font-mono text-emerald-700">${fmtRp(prices[4])}</td>
          <td class="py-2 px-2.5 text-right font-mono text-blue-700">${fmtRp(diff)}</td>
        `;
        tbody.appendChild(tr);
      });

      const ctx = document.getElementById("simChart");
      if (!ctx || typeof Chart === "undefined") return;
      if (simChartInst) simChartInst.destroy();
      simChartInst = new Chart(ctx, {
        type: "line",
        data: {
          labels: loads.map(l => `${l}%`),
          datasets: [
            { label: "1 Shift (173 Jam)", data: series1S, borderColor: "#DC2626", backgroundColor: "#DC2626", tension: 0.25 },
            { label: "2 Shift (346 Jam)", data: series2S, borderColor: "#2563EB", backgroundColor: "#2563EB", tension: 0.25 },
            { label: "3 Shift (519 Jam)", data: series3S, borderColor: "#059669", backgroundColor: "#059669", tension: 0.25 }
          ]
        },
        options: {
          responsive: true,
          maintainAspectRatio: false,
          scales: { y: { beginAtZero: false } }
        }
      });
    }

    function renderFormAnalisa(line, part, res) {
      const p = state.params[line];
      const isKg = state.formMode === "kg" && part.weight > 0;
      document.getElementById("btnFormModePcs").className = "px-3 py-1.5 rounded-lg text-xs font-semibold " + (!isKg ? "bg-[#1B365D] text-white" : "bg-slate-100 text-slate-700");
      document.getElementById("btnFormModeKg").className = "px-3 py-1.5 rounded-lg text-xs font-semibold " + (isKg ? "bg-[#1B365D] text-white" : "bg-slate-100 text-slate-700");

      document.getElementById("faSubtitle").textContent = `${p.label}${isKg ? " — Basis Rp / Kg" : ""}`;
      document.getElementById("faDocCode").textContent = isKg ? "FES-AMK-1-003 (Rp/Kg)" : "FES-AMK-1-003";

      const mult = isKg ? (1000 / part.weight) : 1;
      const unitTxt = isKg ? "/kg" : "/pcs";

      const leftMeta = [
        ["Nama Customer", part.customer],
        ["Contact Person", part.pic],
        ["No. Telp / Fax", part.phone],
        ["Nama Part", part.partName],
        ["Nomor Part", part.partNo],
        ["Spesifikasi", part.spec],
        ["Forecast / Month", `${fmtNum(part.forecast)} pcs`],
        ["Mass Prod.", `${part.massProd}`],
        ["Estimasi Harga", `${fmtRp(res.priceMp * mult)} ${unitTxt}`]
      ];
      const rightMeta = [
        ["Tanggal", part.date],
        ["Berat Part", `${fmtNum(part.weight, 2)} gr`],
        ["Luas Permukaan", `${fmtNum(part.area, 4)} dm²`],
        ["Line Proses", line],
        ["Ketebalan", `${part.micron} µm`],
        [`Standart Pcs/${p.unitLabel}`, `${fmtNum(res.qtyAktual)} pcs (${part.loading}%)`],
        ["Investasi Jig", part.jigNeed === "Perlu" ? `Perlu (${part.jigOwner || "PT. ELEKTROPLATING SUPERINDO"})` : "Tidak Perlu"],
        ["Kebutuhan Jig", res.totalJigs > 0 ? `${res.totalJigs} Unit${res.totalSets ? ` (${part.jigQty}/Hgr × ${res.totalSets} Set)` : ""}` : "-"],
        [`Beban / ${p.unitLabel}`, `${fmtNum(res.loadKg, 2)} kg`]
      ];

      const grid = document.getElementById("faMetaGrid");
      grid.innerHTML = "";
      for (let i = 0; i < leftMeta.length; i++) {
        const dL = document.createElement("div");
        dL.className = "grid grid-cols-12 border-b border-slate-300 sm:border-r sm:border-slate-800";
        dL.innerHTML = `<div class="col-span-5 px-2.5 py-1.5 bg-slate-50 font-semibold border-r border-slate-300">${leftMeta[i][0]}</div>
                        <div class="col-span-7 px-2.5 py-1.5 ${i === 8 ? "font-extrabold text-emerald-700 bg-emerald-50" : ""}">${leftMeta[i][1]}</div>`;
        const dR = document.createElement("div");
        dR.className = "grid grid-cols-12 border-b border-slate-300";
        dR.innerHTML = `<div class="col-span-5 px-2.5 py-1.5 bg-slate-50 font-semibold border-r border-slate-300">${rightMeta[i][0]}</div>
                        <div class="col-span-7 px-2.5 py-1.5">${rightMeta[i][1]}</div>`;
        grid.appendChild(dL);
        grid.appendChild(dR);
      }

      const att = (part && part.attachments) || {};
      const sketchBox = document.getElementById("faSketchBox");
      if (att.partDoc && att.partDoc.dataUrl) {
        sketchBox.innerHTML = `<img src="${att.partDoc.dataUrl}" alt="Drawing Part" class="max-h-48 max-w-full object-contain rounded" />
          <div class="text-[10px] text-slate-500 mt-1">${att.partDoc.name}</div>`;
      } else {
        sketchBox.innerHTML = `<span>[Area Drawing / Spesifikasi Part (PDF / Gambar)]</span>`;
      }
      const jigBox = document.getElementById("faJigBox");
      if (att.jigDoc && att.jigDoc.dataUrl) {
        jigBox.innerHTML = `<img src="${att.jigDoc.dataUrl}" alt="Drawing Jig / Foto Produk" class="max-h-48 max-w-full object-contain rounded" />
          <div class="text-[10px] text-slate-500 mt-1">${att.jigDoc.name}</div>`;
      } else {
        jigBox.innerHTML = `<span>[Area Drawing Jig / Foto Produk (PDF / Gambar)]</span>`;
      }

      const calcEl = document.getElementById("faCalcRows");
      calcEl.innerHTML = "";
      res.rows.forEach(r => {
        const rowDiv = document.createElement("div");
        rowDiv.className = "flex justify-between px-3 py-1.5 " + (r.bold ? "bg-blue-50 font-bold" : "");
        rowDiv.innerHTML = `<span>${r.lbl}</span><span class="font-mono">${fmtRp(r.val * mult)}</span>`;
        calcEl.appendChild(rowDiv);
      });
      const finalRows = [
        { lbl: `Harga Tahun Ini (${unitTxt})`, val: fmtRp(res.priceNow * mult), cls: "bg-slate-100 font-bold" },
        { lbl: `Harga Mass Prod. ${part.massProd} (+5%/Thn)`, val: fmtRp(res.priceMp * mult), cls: "bg-emerald-50 font-extrabold text-emerald-800" },
        { lbl: "Harga / dm² (Mass Prod.)", val: `${fmtRp(res.priceDm2)} /dm²`, cls: "" },
        { lbl: "Estimasi Sales / Bulan", val: fmtRp(res.salesMonth, 0), cls: "bg-emerald-50 font-extrabold text-emerald-800" }
      ];
      finalRows.forEach(fr => {
        const d = document.createElement("div");
        d.className = "flex justify-between px-3 py-1.5 " + fr.cls;
        d.innerHTML = `<span>${fr.lbl}</span><span class="font-mono">${fr.val}</span>`;
        calcEl.appendChild(d);
      });

      // Render 3-Stage Digital Handwritten Signatures + Timestamps on Form Analisa Printout
      const app = (part && part.approvals) || {};
      const slots = [
        { key: "dibuat", boxId: "faSigDibuat", btnId: "btnSignDibuat", lbl: "1. Dibuat (Staff Mkt)" },
        { key: "diperiksa", boxId: "faSigDiperiksa", btnId: "btnSignDiperiksa", lbl: "2. Diperiksa (Mgr. Eng)" },
        { key: "disetujui", boxId: "faSigDisetujui", btnId: "btnSignDisetujui", lbl: "3. Disetujui (Mgr. Mkt)" }
      ];
      slots.forEach(s => {
        const rec = app[s.key];
        const box = document.getElementById(s.boxId);
        const btn = document.getElementById(s.btnId);
        if (rec && rec.signed) {
          box.innerHTML = `
            <img src="${rec.sigDataUrl}" alt="TTD ${rec.name}" class="max-h-10 max-w-full object-contain" />
            <div class="font-bold text-[8.5px] text-slate-900 leading-tight mt-0.5">${rec.name}</div>
            <div class="text-[7.5px] text-emerald-700 font-mono leading-tight">${rec.timestamp}</div>
          `;
          btn.textContent = `✓ ${s.lbl}`;
          btn.className = "px-3 py-1.5 rounded-lg font-semibold border bg-emerald-50 text-emerald-800 border-emerald-300";
        } else {
          box.innerHTML = `<span class="text-[8px] text-slate-400 italic">Belum TTD</span>`;
          btn.textContent = `✍️ ${s.lbl}`;
          btn.className = "px-3 py-1.5 rounded-lg font-semibold border bg-amber-50 text-amber-800 border-amber-300 hover:bg-amber-100";
        }
      });
      document.getElementById("btnResetApprovals").classList.toggle("hidden", !state.adminUnlocked);
    }

    // ===== Filter Form Penawaran + pemisahan approval per posisi =====
    const DEFAULT_QUOTATION_TERMS = [
      "1. Harga tersebut belum termasuk PPN 11%.",
      "2. Pembayaran: 30 hari setelah invoice diterima.",
      "3. Toleransi NG proses plating = 1% dari total material masuk.",
      "4. Harga berlaku 1 (satu) tahun dan mengikuti tahun Mass Production (+5%/tahun bila berbeda tahun).",
      "5. Lead time pengerjaan 1 hari kerja terhitung sejak part diterima. Masa berlaku penawaran 30 hari."
    ].join("\n");

    function getQuotationTermsKey(line, cust) {
      return `${line}::${String(cust || "").trim()}`;
    }

    function getQuotationTerms(line, cust) {
      if (!state.qTermsByCust || typeof state.qTermsByCust !== "object") {
        state.qTermsByCust = {};
      }
      const key = getQuotationTermsKey(line, cust);
      if (typeof state.qTermsByCust[key] === "string" && state.qTermsByCust[key].trim() !== "") {
        return state.qTermsByCust[key];
      }
      return DEFAULT_QUOTATION_TERMS;
    }

    function emptyQuoteFilters() {
      const activeCust = ((getActivePart() && getActivePart().customer) || "").trim();
      return { part: "", cust: activeCust, from: "", to: "", approval: "ALL" };
    }

    function getPartApprovalState(part) {
      const app = (part && part.approvals) || {};
      return {
        dibuat: !!(app.dibuat && app.dibuat.signed),
        diperiksa: !!(app.diperiksa && app.diperiksa.signed),
        disetujui: !!(app.disetujui && app.disetujui.signed)
      };
    }

    function isPartFullyApproved(part) {
      const a = getPartApprovalState(part);
      return a.dibuat && a.diperiksa && a.disetujui;
    }

    function getFilteredQuotationParts(line, ignoreApproval = false) {
      const f = Object.assign(emptyQuoteFilters(), state.qFilters || {});
      const q = (f.part || "").toLowerCase().trim();
      const targetCust = (f.cust || "").trim();
      return (state.parts[line] || [])
        .map((pt, idx) => ({
          pt,
          idx,
          iso: parseDateToIso(pt.date),
          approval: getPartApprovalState(pt)
        }))
        .filter(x => {
          if (targetCust && targetCust !== "ALL" && (x.pt.customer || "").trim() !== targetCust) return false;
          if (f.from && x.iso < f.from) return false;
          if (f.to && x.iso > f.to) return false;
          if (q && !(`${x.pt.partName || ""} ${x.pt.partNo || ""}`.toLowerCase().includes(q))) return false;
          if (ignoreApproval) return true;
          const mode = f.approval || "ALL";
          const full = x.approval.dibuat && x.approval.diperiksa && x.approval.disetujui;
          if (mode === "APPROVED" && !full) return false;
          if (mode === "PENDING" && full) return false;
          if (mode === "DIBUAT" && !x.approval.dibuat) return false;
          if (mode === "DIPERIKSA" && !x.approval.diperiksa) return false;
          if (mode === "DISETUJUI" && !x.approval.disetujui) return false;
          return true;
        });
    }

    function renderApprovalBadges(approval) {
      const badge = (ok, label) => `<span class="inline-flex items-center px-1.5 py-0.5 rounded text-[9px] font-bold ${ok ? "bg-emerald-50 text-emerald-700 border border-emerald-200" : "bg-slate-100 text-slate-400 border border-slate-200"}">${ok ? "✓" : "○"} ${label}</span>`;
      return `<div class="flex flex-wrap gap-1">${badge(approval.dibuat, "Dibuat")}${badge(approval.diperiksa, "Diperiksa")}${badge(approval.disetujui, "Disetujui")}</div>`;
    }

    function renderQuotationApprovalPanels(line, items) {
      const positions = [
        { key: "dibuat", title: "1. Dibuat", sub: "Staff Marketing (Lv.1)" },
        { key: "diperiksa", title: "2. Diperiksa", sub: "Manager Engineering (Lv.2)" },
        { key: "disetujui", title: "3. Disetujui", sub: "Manager Marketing (Lv.3)" }
      ];
      positions.forEach(pos => {
        const el = document.getElementById(`qApprovalPanel_${pos.key}`);
        if (!el) return;
        const done = items.filter(x => x.approval[pos.key]);
        const waiting = items.filter(x => !x.approval[pos.key]);
        const row = x => {
          const res = calculatePart(line, x.pt);
          return `<li class="flex items-start justify-between gap-2 py-1 border-b border-slate-100 last:border-0">
            <span class="min-w-0">
              <span class="block font-semibold text-slate-800 truncate">${x.pt.partName || "-"}</span>
              <span class="block text-[10px] text-slate-500">${x.pt.partNo || "-"} · ${x.pt.customer || "-"}</span>
            </span>
            <span class="font-mono text-[10.5px] font-bold text-slate-700 shrink-0">${fmtRp(Math.round(res.priceMp), 0)}</span>
          </li>`;
        };
        el.innerHTML = `
          <div class="flex items-center justify-between mb-1.5">
            <div>
              <div class="text-xs font-bold text-slate-900">${pos.title}</div>
              <div class="text-[10px] text-slate-500">${pos.sub}</div>
            </div>
            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">${done.length}/${items.length}</span>
          </div>
          <div class="text-[10px] font-bold uppercase tracking-wide text-emerald-700 mt-1">Sudah Approved (${done.length})</div>
          <ul class="mb-2">${done.length ? done.map(row).join("") : '<li class="text-[10px] italic text-slate-400 py-1">Belum ada part.</li>'}</ul>
          <div class="text-[10px] font-bold uppercase tracking-wide text-amber-700 mt-1">Belum Approved (${waiting.length})</div>
          <ul>${waiting.length ? waiting.map(row).join("") : '<li class="text-[10px] italic text-slate-400 py-1">Semua part sudah approved.</li>'}</ul>
        `;
      });
    }

    function renderQuotation(line) {
      const m = state.meta[line];
      const list = state.parts[line] || [];
      state.qFilters = Object.assign(emptyQuoteFilters(), state.qFilters || {});

      document.getElementById("qNoSurat").value = m.noSurat;
      document.getElementById("qTanggal").value = m.tanggal;
      document.getElementById("qPicMkt").value = m.picMkt;

      // Isi dropdown customer dari part pada line aktif — selalu fokus ke 1 customer agar penawaran tidak tercampur.
      const custSelect = document.getElementById("qFilterCust");
      const activePtForCust = getActivePart();
      const activeCustName = ((activePtForCust && activePtForCust.customer) || "").trim();
      const customers = Array.from(new Set(list.map(pt => (pt.customer || "-").trim()))).filter(Boolean).sort();
      const prevCust = (state.qFilters.cust || "").trim();
      let selectedCust = "";
      if (prevCust && prevCust !== "ALL" && customers.includes(prevCust)) {
        selectedCust = prevCust;
      } else if (activeCustName && customers.includes(activeCustName)) {
        selectedCust = activeCustName;
      } else {
        selectedCust = customers[0] || "";
      }
      state.qFilters.cust = selectedCust;

      if (custSelect) {
        custSelect.innerHTML = "";
        customers.forEach(c => {
          const opt = document.createElement("option");
          opt.value = c;
          opt.textContent = c;
          custSelect.appendChild(opt);
        });
        custSelect.value = selectedCust;
      }
      document.getElementById("qFilterPart").value = state.qFilters.part || "";
      document.getElementById("qFilterFrom").value = state.qFilters.from || "";
      document.getElementById("qFilterTo").value = state.qFilters.to || "";
      document.getElementById("qFilterApproval").value = state.qFilters.approval || "ALL";

      const items = getFilteredQuotationParts(line);
      const panelItems = getFilteredQuotationParts(line, true);
      const approved = items.filter(x => x.approval.dibuat && x.approval.diperiksa && x.approval.disetujui);
      const pending = items.filter(x => !(x.approval.dibuat && x.approval.diperiksa && x.approval.disetujui));

      const chipItems = document.getElementById("qKpiItems");
      const chipApproved = document.getElementById("qKpiApproved");
      const chipPending = document.getElementById("qKpiPending");
      const chipCust = document.getElementById("qKpiCust");
      if (chipItems) chipItems.textContent = `${fmtNum(items.length)} part`;
      if (chipApproved) chipApproved.textContent = `${fmtNum(approved.length)} part`;
      if (chipPending) chipPending.textContent = `${fmtNum(pending.length)} part`;
      if (chipCust) chipCust.textContent = `${fmtNum(new Set(items.map(x => (x.pt.customer || "-").trim())).size)} customer`;

      document.getElementById("qNoDisplay").textContent = m.noSurat;
      document.getElementById("qDateDisplay").textContent = `Cikarang, ${m.tanggal}`;
      document.getElementById("qPicDisplay").textContent = m.picMkt;
      const headPart = items.length ? items[0].pt : (list[0] || null);
      if (headPart) {
        document.getElementById("qCustName").textContent = headPart.customer || "-";
        document.getElementById("qCustPic").textContent = `Up. ${headPart.pic || "-"}`;
      }

      const tbody = document.getElementById("qTableBody");
      tbody.innerHTML = "";
      if (!items.length) {
        tbody.innerHTML = '<tr><td colspan="7" class="py-5 px-2 border border-slate-300 text-center text-slate-400">Tidak ada part yang cocok dengan filter penawaran.</td></tr>';
      } else {
        items.forEach((x, i) => {
          const pt = x.pt;
          const res = calculatePart(line, pt);
          const tr = document.createElement("tr");
          tr.innerHTML = `
            <td class="py-2 px-2 border border-slate-300 text-center">${i + 1}</td>
            <td class="py-2 px-2 border border-slate-300 font-semibold">${pt.partName}<div class="text-[10px] text-slate-500 font-normal">${pt.partNo}</div></td>
            <td class="py-2 px-2 border border-slate-300">${pt.spec}</td>
            <td class="py-2 px-2 border border-slate-300 text-center">${line} (${pt.massProd})</td>
            <td class="py-2 px-2 border border-slate-300 text-right">${fmtNum(pt.forecast)} pcs</td>
            <td class="py-2 px-2 border border-slate-300 text-right font-bold font-mono">${fmtRp(Math.round(res.priceMp), 0)}</td>
            <td class="py-2 px-2 border border-slate-300 no-print">${renderApprovalBadges(x.approval)}</td>
          `;
          tbody.appendChild(tr);
        });
      }

      renderQuotationApprovalPanels(line, panelItems);

      // Syarat & Ketentuan Penawaran (dapat diedit oleh Staff Marketing & Admin)
      const curUserForTerms = state.currentUser || { role: "staff_mkt" };
      const canEditTerms = (curUserForTerms.role === "staff_mkt" || curUserForTerms.role === "admin");
      const termsText = getQuotationTerms(line, selectedCust);
      const qTermsInput = document.getElementById("qTermsInput");
      const qTermsPrint = document.getElementById("qTermsPrint");
      const qTermsRoleHint = document.getElementById("qTermsRoleHint");
      const btnResetTerms = document.getElementById("btnResetQuotTerms");

      if (qTermsPrint) {
        qTermsPrint.innerHTML = "";
        termsText.split(/\r?\n/).forEach(ln => {
          const div = document.createElement("div");
          div.textContent = ln;
          qTermsPrint.appendChild(div);
        });
      }
      if (qTermsInput) {
        if (qTermsInput.value !== termsText) qTermsInput.value = termsText;
        qTermsInput.disabled = !canEditTerms;
        qTermsInput.classList.toggle("hidden", !canEditTerms);
      }
      if (qTermsPrint) {
        qTermsPrint.classList.toggle("hidden", canEditTerms);
      }
      if (btnResetTerms) {
        btnResetTerms.classList.toggle("hidden", !canEditTerms);
      }
      if (qTermsRoleHint) {
        qTermsRoleHint.textContent = canEditTerms
          ? "✏️ Dapat diedit (Staff Marketing)"
          : "🔒 Hanya Staff Marketing yang dapat mengedit";
        qTermsRoleHint.className = canEditTerms
          ? "text-[10px] font-semibold px-2 py-0.5 rounded bg-blue-50 text-blue-700"
          : "text-[10px] font-semibold px-2 py-0.5 rounded bg-slate-100 text-slate-500";
      }

      const qSigBox = document.getElementById("qSigBox");
      const activePt = getActivePart();
      const mgrSig = activePt && activePt.approvals && activePt.approvals.disetujui;
      if (mgrSig && mgrSig.signed) {
        qSigBox.innerHTML = `
          <img src="${mgrSig.sigDataUrl}" alt="TTD Mgr Marketing" class="max-h-14 max-w-44 object-contain" />
          <div class="text-[9.5px] text-emerald-700 font-mono font-semibold mt-0.5">✓ Approved Digital: ${mgrSig.timestamp}</div>
        `;
        document.getElementById("qPicDisplay").textContent = mgrSig.name;
      } else {
        qSigBox.innerHTML = `<span class="text-[10px] italic text-amber-700">[Menunggu Approval Digital Mgr. Marketing]</span>`;
      }
    }

    function renderMaster(line) {
      const p = state.params[line];
      document.getElementById("masterTitle").textContent = `Master Parameter & Tarif — ${p.label}`;
      document.getElementById("masterLockHint").textContent = state.adminUnlocked
        ? "🔓 Mode Admin Aktif — Perubahan langsung memperbarui seluruh perhitungan & tersimpan di perangkat."
        : "🔒 Mode Baca Saja. Klik tombol user di kanan atas lalu login sebagai Level 4 Admin (password: 12345) untuk mengubah parameter.";
      document.getElementById("btnResetDefault").disabled = !state.adminUnlocked;

      const editableMap = [
        { key: "jamShift", lbl: "Jam Kerja / Bulan / Shift", step: "1" },
        { key: "hariKerja", lbl: "Hari Kerja / Bulan", step: "1" },
        { key: "taktTime", lbl: `Takt Time (Menit / ${p.unitLabel})`, step: "0.1" },
        { key: "oee", lbl: "Efisiensi Line (OEE, desimal)", step: "0.01" },
        { key: "maxWeightKg", lbl: `Max Beban / ${p.unitLabel} (kg)`, step: "1" },
        { key: "maxAreaDm2", lbl: `Standar Luas / ${p.unitLabel} (dm²)`, step: "1" },
        { key: "processCostPerUnit", lbl: `Biaya Proses + Tools Lab / ${p.unitLabel} (Rp)`, step: "100" },
        { key: "machineInv", lbl: "Investasi Mesin Line (Rp)", step: "10000000" },
        { key: "machineLife", lbl: "Umur Depresiasi Mesin (Bln)", step: "1" },
        { key: "fohPct", lbl: "FOH + Profit (% desimal, mis. 0.375)", step: "0.005" },
        { key: "packCap", lbl: "Batas Maksimal Packing (Rp/pcs)", step: "1" },
        { key: "escalationPct", lbl: "Eskalasi Tahun Mass Prod. (desimal)", step: "0.01" }
      ];
      if (line === "PN1") {
        editableMap.push(
          { key: "bakingPerHangerHour", lbl: "Tarif Baking Oven (Rp/Hanger/Jam)", step: "1000" },
          { key: "jigInv", lbl: "Harga 1 Unit Jig (Rp)", step: "100000" },
          { key: "jigLife", lbl: "Umur Depresiasi Jig (Bulan)", step: "1" },
          { key: "jigRoundsPerDay", lbl: "Pemakaian Jig / Hari (Round)", step: "1" },
          { key: "nickelPriceKg", lbl: "Harga Nickel Square (Rp/kg)", step: "1000" },
          { key: "chemBase", lbl: "Chemical Base PN1 (Rp/dm²)", step: "1" }
        );
      } else if (line === "PZ6") {
        editableMap.push(
          { key: "jigInv", lbl: "Harga 1 Unit Jig (Rp)", step: "100000" },
          { key: "jigLife", lbl: "Umur Depresiasi Jig (Bulan)", step: "1" },
          { key: "zincPriceKg", lbl: "Harga Zinc Anode (Rp/kg)", step: "500" },
          { key: "chemBaseNorm", lbl: "Chemical Base Normal (Rp/dm²)", step: "1" }
        );
      } else {
        editableMap.push(
          { key: "bakingPerBarrel", lbl: "Biaya Baking / Barrel (Rp)", step: "500" },
          { key: "chemBase", lbl: "Chemical Base + Lab 10% (Rp/dm²)", step: "1" },
          { key: "zincRatePerDm2Um", lbl: "Tarif Zinc Anode (Rp/dm²/µm)", step: "0.01" }
        );
      }

      const grid = document.getElementById("masterFieldsGrid");
      grid.innerHTML = "";
      editableMap.forEach(item => {
        const div = document.createElement("div");
        div.className = "p-3 rounded-lg border " + (state.adminUnlocked ? "bg-blue-50/40 border-blue-200" : "bg-slate-50 border-slate-200");
        div.innerHTML = `
          <label class="block text-[11px] font-semibold text-slate-600 mb-1">${item.lbl}</label>
          <input type="number" step="${item.step}" data-pkey="${item.key}" value="${p[item.key]}" ${state.adminUnlocked ? "" : "disabled"}
            class="master-in w-full px-2.5 py-1.5 text-xs font-bold rounded border ${state.adminUnlocked ? "bg-white border-blue-300 text-slate-900" : "bg-slate-100 border-slate-200 text-slate-500"}" />
        `;
        grid.appendChild(div);
      });

      grid.querySelectorAll(".master-in").forEach(inp => {
        inp.addEventListener("input", e => {
          const val = parseFloat(e.target.value);
          if (isFinite(val)) {
            state.params[line][e.target.dataset.pkey] = val;
            saveState();
            renderAll();
          }
        });
      });
    }

    // Event Listeners
    document.querySelectorAll(".line-btn").forEach(btn => {
      btn.addEventListener("click", () => {
        state.activeLine = btn.dataset.line;
        if (state.activeLine !== "PBR") state.formMode = "pcs";
        saveState();
        renderAll();
      });
    });

    document.querySelectorAll(".tab-btn").forEach(btn => {
      btn.addEventListener("click", () => {
        state.activeTab = btn.dataset.tab;
        renderAll();
      });
    });

    function bindPartInputs() {
      const map = {
        inCustomer: "customer", inDate: "date", inPic: "pic", inPhone: "phone",
        inModel: "model", inPartNo: "partNo", inPartName: "partName", inSpec: "spec",
        inMicron: "micron", inArea: "area", inWeight: "weight", inForecast: "forecast",
        inMassProd: "massProd", inQtyMax: "qtyMax", inLoading: "loading",
        inChromate: "chromate", inSealing: "sealing", inBakingYn: "bakingYn",
        inPartType: "partType", inChrome: "chrome", inBakingHours: "bakingHours",
        inJigNeed: "jigNeed", inJigOwner: "jigOwner", inJigQty: "jigQty", inMaterial: "material"
      };
      const numKeys = new Set(["micron", "area", "weight", "forecast", "massProd", "qtyMax", "loading", "bakingHours", "jigQty", "material"]);
      Object.entries(map).forEach(([elId, field]) => {
        const el = document.getElementById(elId);
        if (!el) return;
        const ev = el.tagName === "SELECT" ? "change" : "input";
        el.addEventListener(ev, () => {
          const part = getActivePart();
          if (!part) return;
          part[field] = numKeys.has(field) ? (parseFloat(el.value) || 0) : el.value;
          if (field === "area" || field === "weight" || field === "micron") {
            part.qtyMax = calcAutoQtyMax(state.activeLine, part);
          }
          saveState();
          renderAll();
        });
      });
    }
    bindPartInputs();

    document.getElementById("btnAutoQty").addEventListener("click", () => {
      const part = getActivePart();
      if (!part) return;
      part.qtyMax = calcAutoQtyMax(state.activeLine, part);
      saveState();
      renderAll();
      showToast(`Qty Max dihitung otomatis: ${part.qtyMax} pcs`);
    });

    // Penambahan part baru di modul CBD hanya diperbolehkan melalui /marketing-cso/new-parts/create
    const btnAddPartLegacy = document.getElementById("btnAddPart");
    if (btnAddPartLegacy) {
      btnAddPartLegacy.addEventListener("click", () => {
        window.location.href = "/marketing-cso/new-parts/create";
      });
    }
    const btnDupPartLegacy = document.getElementById("btnDupPart");
    if (btnDupPartLegacy) {
      btnDupPartLegacy.addEventListener("click", () => {
        window.location.href = "/marketing-cso/new-parts/create";
      });
    }

    document.getElementById("btnDelPart").addEventListener("click", () => {
      if (!state.adminUnlocked) {
        showToast("Akses ditolak: Hanya Level Admin (Lv.4) yang dapat menghapus data.");
        return;
      }
      const line = state.activeLine;
      if (state.parts[line].length <= 1) {
        showToast("Minimal harus ada 1 part pada setiap line.");
        return;
      }
      state.parts[line].splice(state.activePartIdx[line], 1);
      state.activePartIdx[line] = Math.max(0, state.activePartIdx[line] - 1);
      saveState();
      renderAll();
      showToast("Part dihapus.");
    });

    // Form Analisa controls
    document.getElementById("btnFormModePcs").addEventListener("click", () => {
      state.formMode = "pcs";
      renderAll();
    });
    document.getElementById("btnFormModeKg").addEventListener("click", () => {
      const part = getActivePart();
      if (!part || !part.weight) {
        showToast("Isi berat part (gr/pcs) terlebih dahulu untuk tampilan Rp/Kg.");
        return;
      }
      state.formMode = "kg";
      renderAll();
    });
    document.getElementById("uploadSketchPart").addEventListener("change", e => {
      const file = e.target.files && e.target.files[0];
      if (file) handleAttachmentUpload(file, "partDoc");
      e.target.value = "";
    });
    document.getElementById("uploadSketchJig").addEventListener("change", e => {
      const file = e.target.files && e.target.files[0];
      if (file) handleAttachmentUpload(file, "jigDoc");
      e.target.value = "";
    });
    document.getElementById("inUploadPartDoc").addEventListener("change", e => {
      const file = e.target.files && e.target.files[0];
      if (file) handleAttachmentUpload(file, "partDoc");
      e.target.value = "";
    });
    document.getElementById("inUploadJigDoc").addEventListener("change", e => {
      const file = e.target.files && e.target.files[0];
      if (file) handleAttachmentUpload(file, "jigDoc");
      e.target.value = "";
    });
    document.getElementById("btnClearPartDoc").addEventListener("click", () => {
      const part = getActivePart();
      if (part && part.attachments) {
        delete part.attachments.partDoc;
        saveState();
        renderAll();
        showToast("Drawing / spesifikasi part dihapus.");
      }
    });
    document.getElementById("btnClearJigDoc").addEventListener("click", () => {
      const part = getActivePart();
      if (part && part.attachments) {
        delete part.attachments.jigDoc;
        saveState();
        renderAll();
        showToast("Drawing jig / foto produk dihapus.");
      }
    });
    document.getElementById("btnPrintForm").addEventListener("click", () => window.print());
    document.getElementById("btnPrintQuot").addEventListener("click", () => window.print());

    // Quotation meta inputs
    ["qNoSurat", "qTanggal", "qPicMkt"].forEach((id, i) => {
      const key = ["noSurat", "tanggal", "picMkt"][i];
      document.getElementById(id).addEventListener("input", e => {
        state.meta[state.activeLine][key] = e.target.value;
        saveState();
        renderQuotation(state.activeLine);
      });
    });

    document.getElementById("btnExportJson").addEventListener("click", () => {
      const blob = new Blob([JSON.stringify(state, null, 2)], { type: "application/json" });
      const url = URL.createObjectURL(blob);
      const a = document.createElement("a");
      a.href = url;
      a.download = `EPINDO_CBD_Backup_${state.activeLine}.json`;
      a.click();
      URL.revokeObjectURL(url);
      showToast("Backup JSON berhasil diunduh.");
    });

    // 4-Level User Login & Change Password Modal controls
    const loginRoleSel = document.getElementById("loginRoleSelect");

    function populateLoginDropdown() {
      const cur = getActiveUserObj();
      loginRoleSel.innerHTML = "";
      (state.users || []).forEach(u => {
        const cfg = ROLE_CONFIG[u.role] || ROLE_CONFIG.staff_mkt;
        const opt = document.createElement("option");
        opt.value = u.id;
        opt.textContent = `${u.name} (${u.username}) — ${cfg.short}`;
        loginRoleSel.appendChild(opt);
      });
      loginRoleSel.value = cur.id;
    }

    function setModalSubTab(tab) {
      const isLogin = tab === "login";
      document.getElementById("modalPaneLogin").classList.toggle("hidden", !isLogin);
      document.getElementById("modalPaneChPass").classList.toggle("hidden", isLogin);
      document.getElementById("btnModalTabLogin").className = "px-2.5 py-1 rounded-md font-bold " + (isLogin ? "bg-[#1B365D] text-white" : "text-slate-600 hover:bg-slate-200");
      document.getElementById("btnModalTabChPass").className = "px-2.5 py-1 rounded-md font-bold " + (!isLogin ? "bg-[#1B365D] text-white" : "text-slate-600 hover:bg-slate-200");
      if (!isLogin) {
        const cur = getActiveUserObj();
        document.getElementById("chPassUserInfo").textContent = `Mengubah password untuk: ${cur.name} (${cur.username})`;
        document.getElementById("chPassOld").value = "";
        document.getElementById("chPassNew").value = "";
        document.getElementById("chPassConfirm").value = "";
        document.getElementById("chPassErr").classList.add("hidden");
      }
    }

    document.getElementById("btnModalTabLogin").addEventListener("click", () => setModalSubTab("login"));
    document.getElementById("btnModalTabChPass").addEventListener("click", () => setModalSubTab("chpass"));

    document.getElementById("btnAdminToggle").addEventListener("click", () => {
      populateLoginDropdown();
      setModalSubTab("login");
      document.getElementById("adminPwdInput").value = "";
      document.getElementById("adminPwdErr").classList.add("hidden");
      document.getElementById("adminModal").classList.remove("hidden");
      setTimeout(() => document.getElementById("adminPwdInput").focus(), 50);
    });
    document.getElementById("btnCancelAdmin").addEventListener("click", () => {
      document.getElementById("adminModal").classList.add("hidden");
    });
    document.getElementById("btnCancelChPass").addEventListener("click", () => {
      document.getElementById("adminModal").classList.add("hidden");
    });

    function submitAdmin() {
      const uid = loginRoleSel.value;
      const target = (state.users || []).find(u => u.id === uid);
      const pwd = document.getElementById("adminPwdInput").value;
      if (target && pwd === target.pass) {
        state.currentUser = { id: target.id, username: target.username, role: target.role, name: target.name };
        state.adminUnlocked = (target.role === "admin");
        document.getElementById("adminModal").classList.add("hidden");
        saveState();
        renderAll();
        showToast(`Login berhasil: ${target.name} (${ROLE_CONFIG[target.role].label})`);
      } else {
        document.getElementById("adminPwdErr").classList.remove("hidden");
      }
    }

    document.getElementById("btnSaveOwnPass").addEventListener("click", () => {
      const cur = getActiveUserObj();
      const oldP = document.getElementById("chPassOld").value;
      const newP = document.getElementById("chPassNew").value.trim();
      const cfmP = document.getElementById("chPassConfirm").value.trim();
      const errEl = document.getElementById("chPassErr");
      if (oldP !== cur.pass) {
        errEl.textContent = "Password lama tidak sesuai.";
        errEl.classList.remove("hidden");
        return;
      }
      if (newP.length < 4) {
        errEl.textContent = "Password baru minimal 4 karakter.";
        errEl.classList.remove("hidden");
        return;
      }
      if (newP !== cfmP) {
        errEl.textContent = "Konfirmasi password baru tidak cocok.";
        errEl.classList.remove("hidden");
        return;
      }
      cur.pass = newP;
      saveState();
      document.getElementById("adminModal").classList.add("hidden");
      showToast(`Password untuk ${cur.name} berhasil diganti.`);
    });

    document.getElementById("btnAddUser").addEventListener("click", () => {
      if (!state.adminUnlocked) return;
      const name = (document.getElementById("newUserName").value || "").trim();
      const username = (document.getElementById("newUserUsername").value || "").trim().toLowerCase().replace(/\s+/g, "_");
      const role = document.getElementById("newUserRole").value;
      const pass = (document.getElementById("newUserPass").value || "").trim();
      if (!name || !username || pass.length < 4) {
        showToast("Lengkapi nama, username, dan password (min. 4 karakter).");
        return;
      }
      if (state.users.some(u => u.username === username)) {
        showToast(`Username "${username}" sudah digunakan.`);
        return;
      }
      state.users.push({ id: `u-${Date.now()}`, username, name, role, pass });
      document.getElementById("newUserName").value = "";
      document.getElementById("newUserUsername").value = "";
      document.getElementById("newUserPass").value = "";
      saveState();
      renderUserManagement();
      showToast(`User baru "${name}" (${ROLE_CONFIG[role].short}) berhasil ditambahkan.`);
    });
    document.getElementById("btnConfirmAdmin").addEventListener("click", submitAdmin);
    document.getElementById("adminPwdInput").addEventListener("keydown", e => {
      if (e.key === "Enter") submitAdmin();
    });

    // Digital Signature Pad & Verification Logic
    const sigCanvas = document.getElementById("sigCanvas");
    const sigCtx = sigCanvas.getContext("2d");
    let sigDrawing = false;
    let sigHasInk = false;
    let activeSignSlot = null;

    function clearSigPad() {
      sigCtx.clearRect(0, 0, sigCanvas.width, sigCanvas.height);
      sigHasInk = false;
    }

    function getCanvasPoint(e) {
      const rect = sigCanvas.getBoundingClientRect();
      return {
        x: (e.clientX - rect.left) * (sigCanvas.width / rect.width),
        y: (e.clientY - rect.top) * (sigCanvas.height / rect.height)
      };
    }

    sigCanvas.addEventListener("pointerdown", e => {
      sigDrawing = true;
      sigHasInk = true;
      const pt = getCanvasPoint(e);
      sigCtx.beginPath();
      sigCtx.moveTo(pt.x, pt.y);
      sigCtx.lineWidth = 2.4;
      sigCtx.lineCap = "round";
      sigCtx.lineJoin = "round";
      sigCtx.strokeStyle = "#0F172A";
    });
    sigCanvas.addEventListener("pointermove", e => {
      if (!sigDrawing) return;
      const pt = getCanvasPoint(e);
      sigCtx.lineTo(pt.x, pt.y);
      sigCtx.stroke();
    });
    window.addEventListener("pointerup", () => { sigDrawing = false; });

    document.getElementById("btnClearSigPad").addEventListener("click", clearSigPad);
    document.getElementById("signUploadPng").addEventListener("change", e => {
      const file = e.target.files && e.target.files[0];
      if (!file) return;
      const reader = new FileReader();
      reader.onload = () => {
        const img = new Image();
        img.onload = () => {
          clearSigPad();
          const scale = Math.min(sigCanvas.width / img.width, sigCanvas.height / img.height) * 0.9;
          const w = img.width * scale, h = img.height * scale;
          sigCtx.drawImage(img, (sigCanvas.width - w) / 2, (sigCanvas.height - h) / 2, w, h);
          sigHasInk = true;
        };
        img.src = reader.result;
      };
      reader.readAsDataURL(file);
      e.target.value = "";
    });

    const SLOT_ROLE_REQ = {
      dibuat: { reqRole: "staff_mkt", title: "Tanda Tangan Dibuat — Staff Marketing" },
      diperiksa: { reqRole: "mgr_eng", title: "Approval Pemeriksaan — Manager Engineering" },
      disetujui: { reqRole: "mgr_mkt", title: "Persetujuan Total & Penawaran — Manager Marketing" }
    };

    function openSignModal(slotKey) {
      const req = SLOT_ROLE_REQ[slotKey];
      const cur = state.currentUser || { role: "staff_mkt", name: "Staff Marketing" };
      if (cur.role !== req.reqRole && cur.role !== "admin") {
        const reqLabel = ROLE_CONFIG[req.reqRole].label;
        showToast(`Hanya ${reqLabel} (atau Admin) yang dapat menandatangani kolom ini. Silakan ganti user di pojok kanan atas.`);
        return;
      }
      activeSignSlot = slotKey;
      document.getElementById("signModalTitle").textContent = req.title;
      document.getElementById("signRoleBadge").textContent = ROLE_CONFIG[cur.role].label;
      document.getElementById("signNameInput").value = cur.name || ROLE_CONFIG[cur.role].defaultName;
      document.getElementById("signPwdInput").value = "";
      document.getElementById("signPwdErr").classList.add("hidden");
      clearSigPad();
      // Pre-load saved signature for this role if available
      const savedSig = state.savedRoleSigs && (state.savedRoleSigs[cur.id] || state.savedRoleSigs[cur.role]);
      if (savedSig) {
        const img = new Image();
        img.onload = () => { sigCtx.drawImage(img, 0, 0); sigHasInk = true; };
        img.src = savedSig;
      }
      document.getElementById("signModal").classList.remove("hidden");
    }

    function formatNowWib() {
      const d = new Date();
      const pad = n => String(n).padStart(2, "0");
      return `${pad(d.getDate())}/${pad(d.getMonth() + 1)}/${d.getFullYear()} ${pad(d.getHours())}:${pad(d.getMinutes())} WIB`;
    }

    document.getElementById("btnCancelSign").addEventListener("click", () => {
      document.getElementById("signModal").classList.add("hidden");
    });

    document.getElementById("btnConfirmSign").addEventListener("click", () => {
      const cur = getActiveUserObj();
      const pwd = document.getElementById("signPwdInput").value;
      const validPass = cur.pass;
      if (pwd !== validPass || !sigHasInk) {
        document.getElementById("signPwdErr").classList.remove("hidden");
        return;
      }
      const part = getActivePart();
      if (!part || !activeSignSlot) return;
      const sigDataUrl = sigCanvas.toDataURL("image/png");
      const signerName = (document.getElementById("signNameInput").value || "").trim() || cur.name;
      if (!part.approvals) part.approvals = {};
      part.approvals[activeSignSlot] = {
        signed: true,
        name: signerName,
        role: ROLE_CONFIG[cur.role].label,
        sigDataUrl,
        timestamp: formatNowWib()
      };
      if (!state.savedRoleSigs) state.savedRoleSigs = {};
      state.savedRoleSigs[cur.id || cur.role] = sigDataUrl;
      document.getElementById("signModal").classList.add("hidden");
      saveState();
      renderAll();
      showToast(`Tanda tangan digital ${signerName} berhasil disahkan (${part.approvals[activeSignSlot].timestamp}).`);
    });

    document.getElementById("btnSignDibuat").addEventListener("click", () => openSignModal("dibuat"));
    document.getElementById("btnSignDiperiksa").addEventListener("click", () => openSignModal("diperiksa"));
    document.getElementById("btnSignDisetujui").addEventListener("click", () => openSignModal("disetujui"));
    document.getElementById("btnApproveQuot").addEventListener("click", () => openSignModal("disetujui"));
    document.getElementById("btnResetApprovals").addEventListener("click", () => {
      if (!state.adminUnlocked) return;
      const part = getActivePart();
      if (part) {
        part.approvals = {};
        saveState();
        renderAll();
        showToast("Seluruh tanda tangan pada part aktif telah direset.");
      }
    });

    document.getElementById("btnResetDefault").addEventListener("click", () => {
      if (!state.adminUnlocked) return;
      const curLine = state.activeLine;
      const curTab = state.activeTab;
      state = createDefaultState();
      state.activeLine = curLine;
      state.activeTab = curTab;
      state.adminUnlocked = true;
      saveState();
      renderAll();
      showToast("Data & parameter dikembalikan ke standar EPINDO.");
    });

    // Database buttons & filters
    document.getElementById("btnSaveToDb").addEventListener("click", () => {
      const part = getActivePart();
      if (!part) return;
      upsertDbRecord(state.activeLine, part);
      saveState();
      renderDatabase();
      showToast(`"${part.partName}" (${state.activeLine}) disimpan ke Database.`);
    });

    document.getElementById("btnSyncAllDb").addEventListener("click", () => {
      let count = 0;
      ["PN1", "PZ6", "PBR"].forEach(ln => {
        (state.parts[ln] || []).forEach(pt => {
          upsertDbRecord(ln, pt);
          count++;
        });
      });
      saveState();
      renderDatabase();
      showToast(`${count} part dari 3 line disinkronkan ke Database.`);
    });

    document.getElementById("dbFilterCust").addEventListener("change", e => {
      state.dbFilters.cust = e.target.value;
      renderDatabase();
    });
    document.getElementById("dbFilterLine").addEventListener("change", e => {
      state.dbFilters.line = e.target.value;
      renderDatabase();
    });
    document.getElementById("dbFilterApproval").addEventListener("change", e => {
      state.dbFilters.approval = e.target.value;
      renderDatabase();
    });
    document.getElementById("dbFilterFrom").addEventListener("change", e => {
      state.dbFilters.from = e.target.value;
      renderDatabase();
    });
    document.getElementById("dbFilterTo").addEventListener("change", e => {
      state.dbFilters.to = e.target.value;
      renderDatabase();
    });
    document.getElementById("dbSearchText").addEventListener("input", e => {
      state.dbFilters.q = e.target.value;
      renderDatabase();
    });
    document.getElementById("btnResetDbFilter").addEventListener("click", () => {
      state.dbFilters = { cust: "ALL", line: "ALL", from: "", to: "", q: "", approval: "ALL" };
      renderDatabase();
    });

    // Filter Form Penawaran: part, tanggal, customer, status approval
    document.getElementById("qFilterPart").addEventListener("input", e => {
      state.qFilters.part = e.target.value;
      renderQuotation(state.activeLine);
    });
    document.getElementById("qFilterCust").addEventListener("change", e => {
      state.qFilters.cust = e.target.value;
      renderQuotation(state.activeLine);
    });
    document.getElementById("qFilterFrom").addEventListener("change", e => {
      state.qFilters.from = e.target.value;
      renderQuotation(state.activeLine);
    });
    document.getElementById("qFilterTo").addEventListener("change", e => {
      state.qFilters.to = e.target.value;
      renderQuotation(state.activeLine);
    });
    document.getElementById("qFilterApproval").addEventListener("change", e => {
      state.qFilters.approval = e.target.value;
      renderQuotation(state.activeLine);
    });
    document.getElementById("btnResetQuotFilter").addEventListener("click", () => {
      state.qFilters = emptyQuoteFilters();
      renderQuotation(state.activeLine);
      showToast("Filter form penawaran direset ke customer aktif.");
    });

    const qTermsInputEl = document.getElementById("qTermsInput");
    if (qTermsInputEl) {
      qTermsInputEl.addEventListener("input", e => {
        const curUser = state.currentUser || { role: "staff_mkt" };
        if (curUser.role !== "staff_mkt" && curUser.role !== "admin") return;
        const cust = (state.qFilters && state.qFilters.cust) || ((getActivePart() && getActivePart().customer) || "");
        if (!state.qTermsByCust || typeof state.qTermsByCust !== "object") state.qTermsByCust = {};
        state.qTermsByCust[getQuotationTermsKey(state.activeLine, cust)] = e.target.value;
        saveState();
        const qTermsPrint = document.getElementById("qTermsPrint");
        if (qTermsPrint) {
          qTermsPrint.innerHTML = "";
          e.target.value.split(/\r?\n/).forEach(ln => {
            const div = document.createElement("div");
            div.textContent = ln;
            qTermsPrint.appendChild(div);
          });
        }
      });
    }

    const btnResetQuotTermsEl = document.getElementById("btnResetQuotTerms");
    if (btnResetQuotTermsEl) {
      btnResetQuotTermsEl.addEventListener("click", () => {
        const curUser = state.currentUser || { role: "staff_mkt" };
        if (curUser.role !== "staff_mkt" && curUser.role !== "admin") return;
        const cust = (state.qFilters && state.qFilters.cust) || ((getActivePart() && getActivePart().customer) || "");
        if (state.qTermsByCust) {
          delete state.qTermsByCust[getQuotationTermsKey(state.activeLine, cust)];
        }
        saveState();
        renderQuotation(state.activeLine);
        showToast("Syarat & ketentuan dikembalikan ke teks standar.");
      });
    }
    document.getElementById("btnExportXlsx").addEventListener("click", exportDatabaseToExcel);
    document.getElementById("btnExportCsv").addEventListener("click", exportDatabaseToCsv);

    // Notification Bell & Banner controls
    document.getElementById("btnNotifBell").addEventListener("click", () => {
      renderNotifications();
      document.getElementById("notifModal").classList.remove("hidden");
    });
    document.getElementById("btnBannerViewAll").addEventListener("click", () => {
      renderNotifications();
      document.getElementById("notifModal").classList.remove("hidden");
    });
    document.getElementById("btnCloseNotif").addEventListener("click", () => {
      document.getElementById("notifModal").classList.add("hidden");
    });
    document.getElementById("btnBannerSignFirst").addEventListener("click", () => {
      const cur = state.currentUser || { role: "staff_mkt", name: "Staff Marketing" };
      const pending = getPendingSignaturesForUser(cur.role);
      if (pending.length) jumpAndSign(pending[0]);
    });

    const btnSyncNp = document.getElementById("btnSyncNewPartPrice");
    if (btnSyncNp) {
      btnSyncNp.addEventListener("click", async () => {
        const part = getActivePart();
        if (!part || !part.newPartId || !part.syncUrl) return;
        const res = calculatePart(state.activeLine, part);
        const priceToSave = Math.round(res.priceMp || res.priceNow || 0);
        if (priceToSave <= 0) {
          showToast("Harga perhitungan masih Rp 0. Lengkapi luas/mikron/qty terlebih dahulu.");
          return;
        }
        btnSyncNp.disabled = true;
        btnSyncNp.textContent = "Menyimpan...";
        try {
          const resp = await fetch(part.syncUrl, {
            method: "POST",
            headers: {
              "Content-Type": "application/json",
              "Accept": "application/json",
              "X-CSRF-TOKEN": window.__CSRF_TOKEN || ""
            },
            body: JSON.stringify({
              harga_hitung: priceToSave,
              spesifikasi: part.spec || "",
              mikron: Number(part.micron) || 0.1,
              luas_dm2: Number(part.area) || 0,
              part_no: part.partNo || "",
              part_name: part.partName || "",
              customer_name: part.customer || "",
              qty_max: Math.max(1, Math.round(Number(part.qtyMax) || calcAutoQtyMax(state.activeLine, part))),
              weight_gr: Number(part.weight) || 0,
              jig_need: state.activeLine === "PBR" ? "Tidak Perlu" : (part.jigNeed || "Tidak Perlu"),
              jig_owner: (state.activeLine !== "PBR" && part.jigNeed === "Perlu") ? (part.jigOwner || "PT. ELEKTROPLATING SUPERINDO") : "",
              jig_qty: state.activeLine === "PBR" ? 0 : (Number(part.jigQty) || 0),
              total_jigs: Number(res.totalJigs) || 0,
              target_masspro: Number(part.massProd) || new Date().getFullYear(),
              forecast_bln: Number(part.forecast) || 0
            })
          });
          const data = await resp.json();
          if (!resp.ok || !data.ok) {
            throw new Error(data.message || "Gagal menyimpan harga ke Marketing.");
          }
          part.isPendingPrice = false;
          part.newPartStatus = "Sudah dihitung harga";
          part.hargaHitungDb = priceToSave;
          const qItem = cbdNewPartsQueue.find(x => Number(x.id) === Number(part.newPartId));
          if (qItem) {
            qItem.is_pending_price = false;
            qItem.status_label = "Sudah dihitung harga";
            qItem.harga_hitung = priceToSave;
          }
          upsertDbRecord(state.activeLine, part);
          saveState();
          renderAll();
          showToast(data.message || "Harga berhasil disimpan ke Marketing (Tahap b).");
        } catch (err) {
          showToast(err.message || "Gagal menyimpan harga ke Marketing.");
        } finally {
          btnSyncNp.disabled = false;
          btnSyncNp.textContent = "💾 Simpan Harga ke Marketing (Tahap b)";
        }
      });
    }

    hydrateNewPartsIntoState();
    renderAll();
  </script>
</body>
</html>
@endverbatim