<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Admin AI Agent - EPINDO</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    {!! \Illuminate\Support\Facades\Vite::fonts() !!}
    <style>
        .bg-navy { background-color: #1B2A4A; }
        .text-navy { color: #1B2A4A; }
        .bg-teal { background-color: #008B8B; }
        .text-teal { color: #008B8B; }
        .border-teal { border-color: #008B8B; }
        .bg-coral { background-color: #E86C5A; }
        .bg-gold { background-color: #F0A53A; }
        .bg-light { background-color: #F7F9FC; }
        .hover\:bg-teal:hover { background-color: #008B8B; }
        .hover\:bg-navy:hover { background-color: #1B2A4A; }
        .focus\:border-teal:focus { border-color: #008B8B; }
        * { font-family: 'Inter', system-ui, -apple-system, sans-serif; }
        .scroll-smooth { scroll-behavior: smooth; }
        .chat-message { animation: fadeIn 0.3s ease-out; }
        @keyframes fadeIn { from { opacity: 0; transform: translateY(10px); } to { opacity: 1; transform: translateY(0); } }
        .typing-indicator span { display: inline-block; width: 8px; height: 8px; border-radius: 50%; background: #008B8B; margin: 0 2px; animation: bounce 1.4s infinite ease-in-out both; }
        .typing-indicator span:nth-child(1) { animation-delay: -0.32s; }
        .typing-indicator span:nth-child(2) { animation-delay: -0.16s; }
        @keyframes bounce { 0%, 80%, 100% { transform: scale(0); } 40% { transform: scale(1); } }
        .scrollbar-thin::-webkit-scrollbar { width: 6px; }
        .scrollbar-thin::-webkit-scrollbar-track { background: #F7F9FC; }
        .scrollbar-thin::-webkit-scrollbar-thumb { background: #008B8B; border-radius: 3px; }
        .mic-btn.recording { background: #E86C5A; animation: pulse 1.5s infinite; }
        @keyframes pulse { 0%, 100% { box-shadow: 0 0 0 0 rgba(232,108,90,0.7); } 50% { box-shadow: 0 0 0 10px rgba(232,108,90,0); } }
    </style>
</head>
<body class="bg-light font-sans min-h-screen flex flex-col">
    <!-- Header -->
    <header class="bg-navy text-white shadow-lg">
        <div class="max-w-7xl mx-auto px-4 py-4 flex items-center justify-between">
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 bg-teal rounded-xl flex items-center justify-center">
                    <svg class="w-6 h-6 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9.663 17h4.673M12 3v1m6.364 1.636l-.707.707M21 12h-1M4 12H3m3.343-5.657l-.707-.707m2.828 9.9a5 5 0 117.072 0l-.548.547A3.374 3.374 0 0014 18.469V19a2 2 0 11-4 0v-.541c0-.895-.356-1.754-.988-2.386l-.548-.547z"/>
                    </svg>
                </div>
                <div>
                    <h1 class="text-xl font-bold">Admin AI Agent</h1>
                    <p class="text-xs text-teal-200">EPINDO - Administrasi Lintas Divisi</p>
                </div>
            </div>
            <div class="flex items-center gap-3">
                <div class="hidden sm:block bg-white/10 px-3 py-1 rounded-full text-xs">
                    <span class="text-gold">●</span> Online
                </div>
                <div class="w-8 h-8 bg-white/10 rounded-full flex items-center justify-center text-sm font-medium">
                    {{ auth()->user()->name[0] ?? 'U' }}
                </div>
            </div>
        </div>
    </header>

    <!-- Main Chat Area -->
    <main class="flex-1 flex flex-col max-w-7xl mx-auto w-full p-4">
        <!-- Division Selector & Stats -->
        <div class="mb-4 flex flex-wrap gap-3">
            <select id="divisionSelect" class="bg-white border border-gray-200 rounded-lg px-4 py-2 text-sm focus:ring-2 focus:ring-teal focus:border-teal">
                <option value="ALL">🏢 Semua Divisi</option>
                <option value="ADMINISTRASI">📋 Administrasi</option>
                <option value="HCM">👥 HCM</option>
                <option value="MAINTENANCE">🔧 Maintenance</option>
                <option value="QA, QC, WAREHOUSE">📦 QA/QC/Warehouse</option>
                <option value="PRODUKSI">🏭 Produksi</option>
                <option value="MARKETING, CSO">💰 Marketing/CSO</option>
                <option value="PLANT MANAGER">👔 Plant Manager</option>
            </select>
            <div class="flex-1 flex items-center justify-end gap-2 text-sm text-gray-500">
                <span class="bg-green-100 text-green-700 px-2 py-1 rounded-full">AI Ready</span>
                <span class="text-gray-400">|</span>
                <span id="currentTime" class="font-mono"></span>
            </div>
        </div>

        <!-- Quick Action Buttons -->
        <div class="mb-4 flex flex-wrap gap-2" id="quickActions">
            <!-- Dynamic suggestions will be inserted here -->
        </div>

        <!-- Chat Messages -->
        <div id="chatContainer" class="flex-1 overflow-y-auto scrollbar-thin space-y-4 pb-20" role="log" aria-live="polite">
            <!-- Welcome Message -->
            <div class="chat-message flex gap-3">
                <div class="w-8 h-8 bg-teal rounded-xl flex items-center justify-center flex-shrink-0">
                    <svg class="w-5 h-5 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9.663 17h4.673M12 3v1m6.364 1.636l-.707.707M21 12h-1M4 12H3m3.343-5.657l-.707-.707m2.828 9.9a5 5 0 117.072 0l-.548.547A3.374 3.374 0 0014 18.469V19a2 2 0 11-4 0v-.541c0-.895-.356-1.754-.988-2.386l-.548-.547z"/>
                    </svg>
                </div>
                <div class="bg-white rounded-2xl p-4 shadow-sm border border-gray-100 max-w-2xl">
                    <p class="text-gray-700 leading-relaxed">
                        Halo! Saya <strong>Admin AI Agent EPINDO</strong> 🤖 — asisten administrasi lintas divisi.
                    </p>
                    <p class="mt-2 text-gray-600 text-sm">Saya bisa bantu tugas administrasi di semua divisi:</p>
                    <div class="mt-2 grid grid-cols-2 sm:grid-cols-3 gap-2 text-xs">
                        <button class="quick-btn bg-teal-50 text-teal-700 px-3 py-1.5 rounded-lg hover:bg-teal-100 transition" data-action="generate_surat">📝 Surat & Dokumen</button>
                        <button class="quick-btn bg-blue-50 text-blue-700 px-3 py-1.5 rounded-lg hover:bg-blue-100 transition" data-action="pengajuan_cuti">🏖️ Cuti & Absensi</button>
                        <button class="quick-btn bg-purple-50 text-purple-700 px-3 py-1.5 rounded-lg hover:bg-purple-100 transition" data-action="laporan_harian">📊 Laporan Admin</button>
                        <button class="quick-btn bg-rose-50 text-rose-700 px-3 py-1.5 rounded-lg hover:bg-rose-100 transition" data-prompt="Buat laporan harian produksi line PZ6 hari ini">🏭 Produksi Harian</button>
                        <button class="quick-btn bg-orange-50 text-orange-700 px-3 py-1.5 rounded-lg hover:bg-orange-100 transition" data-action="generate_quotation">💰 Quotation & Sales</button>
                        <button class="quick-btn bg-green-50 text-green-700 px-3 py-1.5 rounded-lg hover:bg-green-100 transition" data-action="tracking_inventaris">📦 Inventaris & Kualitas</button>
                        <button class="quick-btn bg-red-50 text-red-700 px-3 py-1.5 rounded-lg hover:bg-red-100 transition" data-action="jadwal_pm">🔧 Maintenance</button>
                        <button class="quick-btn bg-indigo-50 text-indigo-700 px-3 py-1.5 rounded-lg hover:bg-indigo-100 transition" data-action="dashboard_eksekutif">📊 Dashboard Eksekutif</button>
                        <button class="quick-btn bg-pink-50 text-pink-700 px-3 py-1.5 rounded-lg hover:bg-pink-100 transition" data-action="onboarding">👥 HRD & Onboarding</button>
                        <button class="quick-btn bg-amber-50 text-amber-700 px-3 py-1.5 rounded-lg hover:bg-amber-100 transition" data-action="jadwal_meeting">📅 Meeting & Notif</button>
                    </div>
                    <p class="mt-3 text-xs text-gray-500">Ketik pertanyaan atau klik tombol di atas. Contoh: <em>"Buat laporan harian produksi line PZ6 hari ini"</em>, <em>"Buat surat cuti untuk Budi di Produksi 5 hari mulai 15 Des"</em>, atau <em>"Generate quotation PT. ABC Metal Chrome 20 micron 500 pcs"</em></p>
                </div>
            </div>
        </div>

        <!-- Typing Indicator -->
        <div id="typingIndicator" class="hidden flex items-center gap-3 chat-message">
            <div class="w-8 h-8 bg-teal rounded-xl flex items-center justify-center flex-shrink-0">
                <svg class="w-5 h-5 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9.663 17h4.673M12 3v1m6.364 1.636l-.707.707M21 12h-1M4 12H3m3.343-5.657l-.707-.707m2.828 9.9a5 5 0 117.072 0l-.548.547A3.374 3.374 0 0014 18.469V19a2 2 0 11-4 0v-.541c0-.895-.356-1.754-.988-2.386l-.548-.547z"/>
                </svg>
            </div>
            <div class="bg-white rounded-2xl p-4 shadow-sm border border-gray-100 max-w-2xl typing-indicator">
                <span></span><span></span><span></span>
            </div>
        </div>
    </main>

    <!-- Input Area -->
    <footer class="bg-white border-t border-gray-200 sticky bottom-0">
        <div class="max-w-7xl mx-auto px-4 py-3">
            <div class="flex items-end gap-2">
                <!-- Division indicator -->
                <div class="hidden sm:block mr-2">
                    <select id="divisionSelectInput" class="bg-gray-50 border border-gray-200 rounded-lg px-3 py-1.5 text-xs focus:ring-2 focus:ring-teal focus:border-teal">
                        <option value="ALL">🏢 Semua Divisi</option>
                        <option value="ADMINISTRASI">📋 Administrasi</option>
                        <option value="HCM">👥 HCM</option>
                        <option value="MAINTENANCE">🔧 Maintenance</option>
                        <option value="QA, QC, WAREHOUSE">📦 QA/QC/Warehouse</option>
                        <option value="PRODUKSI">🏭 Produksi</option>
                        <option value="MARKETING, CSO">💰 Marketing/CSO</option>
                        <option value="PLANT MANAGER">👔 Plant Manager</option>
                    </select>
                </div>
                
                <!-- Text Input -->
                <div class="flex-1 relative">
                    <textarea 
                        id="messageInput" 
                        rows="1" 
                        placeholder="Ketik pertanyaan administrasi... (contoh: Buat laporan harian produksi line PZ6 hari ini)"
                        class="w-full bg-gray-50 border border-gray-200 rounded-2xl px-4 py-3 pr-14 text-sm focus:ring-2 focus:ring-teal focus:border-teal resize-none"
                        placeholder="Ketik pertanyaan administrasi... (contoh: Buat laporan harian produksi line PZ6 hari ini)"
                    ></textarea>
                    <button id="micBtn" class="mic-btn absolute right-3 bottom-3 w-10 h-10 bg-teal rounded-full flex items-center justify-center text-white hover:bg-teal-600 transition" title="Voice Input (Coming Soon)" aria-label="Voice input">
                        <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24"><path d="M12 14c1.66 0 3-1.34 3-3V5c0-1.66-1.34-3-3-3S9 2 9 5v6c0 1.66 1.34 3 3 3zm5.3-3c.38 1.58-1.07 2.94-2.5 3.5V20c0 .55-.45 1-1 1s-1-.45-1-1v-2.5c-1.5-.5-3-1.74-3-3.5C7 7.12 9.12 5 12 5c2.89 0 5 2.12 5 5z"/></svg>
                    </button>
                </div>
                
                <!-- Send Button -->
                <button id="sendBtn" class="ml-2 w-12 h-12 bg-teal rounded-full flex items-center justify-center text-white hover:bg-teal-600 transition focus:ring-2 focus:ring-teal focus:ring-offset-2" aria-label="Kirim pesan">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8"/>
                    </svg>
                </button>
            </div>
            
            <!-- Hint -->
            <p class="text-xs text-gray-400 text-center mt-2">Tekan Enter untuk kirim • Shift+Enter untuk baris baru • Pilih divisi untuk konteks spesifik</p>
        </div>
    </footer>

    <!-- Toast Container -->
    <div id="toastContainer" class="fixed bottom-6 right-6 z-50 flex flex-col gap-2"></div>
</body>
</html>
<script>
    // ===== CONFIG =====
    // Pakai route web (session + CSRF) agar tidak kena 401 dari group middleware "api".
    const API_BASE = '';
    const ASK_URL = '/admin-ai/ask';
    const CSRF_TOKEN = document.querySelector('meta[name="csrf-token"]')?.content || '';
    
    // ===== STATE =====
    let currentDivision = 'ALL';
    let isLoading = false;
    let messageHistory = [];
    
    // ===== DOM ELEMENTS =====
    const chatContainer = document.getElementById('chatContainer');
    const messageInput = document.getElementById('messageInput');
    const sendBtn = document.getElementById('sendBtn');
    const micBtn = document.getElementById('micBtn');
    const divisionSelect = document.getElementById('divisionSelect');
    const divisionSelectInput = document.getElementById('divisionSelectInput');
    const typingIndicator = document.getElementById('typingIndicator');
    const quickActions = document.getElementById('quickActions');
    const toastContainer = document.getElementById('toastContainer');
    const currentTimeEl = document.getElementById('currentTime');
    
    // ===== INIT =====
    document.addEventListener('DOMContentLoaded', () => {
        updateTime();
        setInterval(updateTime, 1000);
        setupEventListeners();
        syncDivisionSelects();
        loadQuickActions('ALL');
    });
    
    function updateTime() {
        const now = new Date();
        currentTimeEl.textContent = now.toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' });
    }
    
    function setupEventListeners() {
        // Send message
        sendBtn.addEventListener('click', sendMessage);
        messageInput.addEventListener('keydown', (e) => {
            if (e.key === 'Enter' && !e.shiftKey) {
                e.preventDefault();
                sendMessage();
            }
        });
        
        // Auto-resize textarea
        messageInput.addEventListener('input', () => {
            messageInput.style.height = 'auto';
            messageInput.style.height = Math.min(messageInput.scrollHeight, 120) + 'px';
        });
        
        // Division select sync
        divisionSelect.addEventListener('change', (e) => {
            currentDivision = e.target.value;
            divisionSelectInput.value = e.target.value;
            loadQuickActions(e.target.value);
            showToast(`Divisi diubah ke: ${e.target.options[e.target.selectedIndex].text}`, 'info');
        });
        
        divisionSelectInput.addEventListener('change', (e) => {
            currentDivision = e.target.value;
            divisionSelect.value = e.target.value;
            loadQuickActions(e.target.value);
        });
        
        // Quick action buttons (delegated)
        document.addEventListener('click', (e) => {
            const btn = e.target.closest('.quick-btn');
            if (!btn) return;

            // Tombol dari suggestion/quick action membawa data-prompt.
            const prompt = btn.dataset.prompt || btn.dataset.action || '';
            if (prompt) {
                messageInput.value = prompt;
                messageInput.style.height = 'auto';
                messageInput.style.height = Math.min(messageInput.scrollHeight, 120) + 'px';
                messageInput.focus();
            }
        });
        
        // Enter to send
        messageInput.addEventListener('keydown', (e) => {
            if (e.key === 'Enter' && !e.shiftKey) {
                e.preventDefault();
                sendMessage();
            }
        });
    }
    
    function syncDivisionSelects() {
        divisionSelectInput.value = divisionSelect.value;
    }
    
    // ===== API CALLS =====
    async function sendMessage() {
        const message = messageInput.value.trim();
        if (!message || isLoading) return;
        
        // Add user message to chat
        addMessage('user', message);
        messageInput.value = '';
        messageInput.style.height = 'auto';
        isLoading = true;
        sendBtn.disabled = true;
        showTyping(true);
        
        try {
            const response = await fetch(ASK_URL, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': CSRF_TOKEN,
                    'Accept': 'application/json',
                },
                body: JSON.stringify({
                    message,
                    year: 2026,
                    month: 12,
                    division: currentDivision,
                }),
            });
            
            if (!response.ok) {
                throw new Error(`HTTP ${response.status}`);
            }
            
            const data = await response.json();
            hideTyping();
            
            if (data.ok) {
                addMessage('assistant', data.reply, data);
                updateQuickActions(data.suggestions || []);
            } else {
                throw new Error(data.message || 'Unknown error');
            }
        } catch (error) {
            hideTyping();
            console.error('Chat error:', error);
            addMessage('assistant', `Maaf, terjadi kesalahan: ${error.message}. Silakan coba lagi.`, { intent: 'error' });
            showToast('Gagal mengirim pesan: ' + error.message, 'error');
        } finally {
            isLoading = false;
            sendBtn.disabled = false;
            messageInput.focus();
        }
    }
    
    function addMessage(role, content, data = {}) {
        const div = document.createElement('div');
        div.className = `chat-message flex gap-3 ${role === 'user' ? 'flex-row-reverse' : ''}`;
        
        const avatarClass = role === 'user' 
            ? 'bg-gradient-to-br from-teal to-blue' 
            : 'bg-gradient-to-br from-teal to-emerald';
        
        div.innerHTML = `
            <div class="w-8 h-8 rounded-xl flex items-center justify-center flex-shrink-0 ${avatarClass}">
                ${role === 'user' 
                    ? '<svg class="w-5 h-5 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h18a7 7 0 00-7-7z"/></svg>'
                    : '<svg class="w-5 h-5 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9.663 17h4.673M12 3v1m6.364 1.636l-.707.707M21 12h-1M4 12H3m3.343-5.657l-.707-.707m2.828 9.9a5 5 0 117.072 0l-.548.547A3.374 3.374 0 0014 18.469V19a2 2 0 11-4 0v-.541c0-.895-.356-1.754-.988-2.386l-.548-.547z"/></svg>'}
            </div>
            <div class="${role === 'user' ? 'bg-teal-600 text-white' : 'bg-white rounded-2xl shadow-sm border border-gray-100'} rounded-2xl p-4 shadow-sm ${role === 'user' ? '' : 'border border-gray-100'} max-w-[75%] ${role === 'user' ? 'rounded-bl-none' : 'rounded-br-none'}">
                <div class="prose prose-sm max-w-none ${role === 'user' ? 'text-white' : 'text-gray-700'}">${formatMarkdown(content)}</div>
                ${data.metrics && data.metrics.length ? renderMetrics(data.metrics) : ''}
                ${data.suggestions && data.suggestions.length ? renderSuggestions(data.suggestions) : ''}
                <div class="mt-2 flex items-center gap-2 text-xs ${role === 'user' ? 'text-teal-100' : 'text-gray-400'}">
                    <span>${new Date().toLocaleTimeString('id-ID', {hour:'2-digit',minute:'2-digit'})}</span>
                    ${data.intent ? `<span class="px-2 py-0.5 bg-white/20 rounded">${data.intent}</span>` : ''}
                    ${data.division ? `<span class="px-2 py-0.5 bg-white/20 rounded">${data.division}</span>` : ''}
                </div>
            </div>
        `;
        
        chatContainer.appendChild(div);
        chatContainer.scrollTop = chatContainer.scrollHeight;
    }
    
    function renderMetrics(metrics) {
        return `
            <div class="mt-3 flex flex-wrap gap-2">
                ${metrics.map(m => `<span class="px-2 py-1 bg-gray-100 rounded text-xs">${m.label}: <span class="font-medium">${m.value}</span></span>`).join('')}
            </div>
        `;
    }
    
    function renderSuggestions(suggestions) {
        if (!suggestions.length) return '';
        return `
            <div class="mt-3 flex flex-wrap gap-1">
                ${suggestions.map(s => `<button class="quick-btn bg-teal-50 text-teal-700 px-2 py-1 rounded text-xs hover:bg-teal-100" data-prompt="${s}">${s}</button>`).join('')}
            </div>
        `;
    }
    
    function formatMarkdown(text) {
        const escaped = String(text ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;');

        return escaped
            .replace(/\[([^\]]+)\]\((https?:\/\/[^\s)]+|\/[^\s)]+)\)/g, '<a href="$2" target="_blank" rel="noopener" class="text-teal-700 underline font-medium">$1</a>')
            .replace(/\*\*(.+?)\*\*/g, '<strong>$1</strong>')
            .replace(/\*(.+?)\*/g, '<em>$1</em>')
            .replace(/`(.+?)`/g, '<code class="bg-gray-100 px-1 rounded">$1</code>')
            .replace(/\n/g, '<br>')
            .replace(/•/g, '•&nbsp;');
    }
    
    function updateQuickActions(suggestions) {
        if (!suggestions.length) return;
        quickActions.innerHTML = suggestions.map(s => 
            `<button class="quick-btn bg-teal-50 text-teal-700 px-3 py-1.5 rounded-lg hover:bg-teal-100 transition text-sm" data-prompt="${s}">${s}</button>`
        ).join('');
    }
    
    function loadQuickActions(division) {
        const defaults = {
            'ALL': ['Buat laporan harian produksi line PZ6 hari ini', 'Buat laporan semua line hari ini', 'Cek tindak lanjut produksi', 'Buat cuti Sudadi 5 hari kedepan', 'Dashboard eksekutif'],
            'ADMINISTRASI': ['Buat surat cuti', 'Laporan harian', 'Tracking surat', 'Laporan bulanan'],
            'HCM': ['Ajukan cuti', 'Verifikasi cuti', 'Laporan kehadiran', 'Onboarding'],
            'MAINTENANCE': ['Jadwal PM', 'Sparepart', 'Laporan kerusakan', 'Downtime'],
            'QA, QC, WAREHOUSE': ['Tracking inventaris', 'Non-konformitas', 'Laporan kualitas', 'Sertifikat'],
            'PRODUKSI': ['Buat laporan harian produksi line PZ6 hari ini', 'Buat laporan semua line hari ini', 'Cek tindak lanjut produksi', 'Laporan harian', 'OEE'],
            'MARKETING, CSO': ['Generate quotation', 'Follow-up pelanggan', 'Data pelanggan', 'Laporan penjualan'],
            'PLANT MANAGER': ['Dashboard eksekutif', 'Rekap divisi', 'OEE plant', 'Revenue target'],
        };
        const actions = defaults[currentDivision] || defaults['ALL'];
        quickActions.innerHTML = actions.map(a => 
            `<button class="quick-btn bg-teal-50 text-teal-700 px-3 py-1.5 rounded-lg hover:bg-teal-100 transition text-sm" data-prompt="${a}">${a}</button>`
        ).join('');
    }
    
    function showTyping(show) {
        typingIndicator.classList.toggle('hidden', !show);
        if (show) chatContainer.scrollTop = chatContainer.scrollHeight;
    }
    
    function hideTyping() {
        typingIndicator.classList.add('hidden');
    }
    
    function showToast(message, type = 'info') {
        const colors = { info: 'bg-teal-600', success: 'bg-green-600', error: 'bg-red-600', warning: 'bg-yellow-600' };
        const toast = document.createElement('div');
        toast.className = `px-4 py-3 rounded-lg shadow-lg text-white ${colors[type] || colors.info} animate-slide-in`;
        toast.textContent = message;
        toastContainer.appendChild(toast);
        setTimeout(() => toast.remove(), 4000);
    }
    
    // ===== INIT =====
    document.addEventListener('DOMContentLoaded', () => {
        loadQuickActions('ALL');
    });
</script>

<style>
@keyframes slide-in {
    from { opacity: 0; transform: translateX(100%); }
    to { opacity: 1; transform: translateX(0); }
}
.animate-slide-in { animation: slide-in 0.3s ease-out; }
</style>