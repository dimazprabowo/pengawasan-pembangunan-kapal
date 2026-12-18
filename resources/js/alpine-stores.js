/**
 * Alpine.js Store Definitions
 * Shared between app and guest layouts to avoid duplication.
 */

document.addEventListener('alpine:init', () => {
    if (!Alpine.store('layout')) {
        Alpine.store('layout', {
            mode: localStorage.getItem('layoutMode') || 'sidebar',
            toggleMode() {
                this.mode = this.mode === 'sidebar' ? 'navbar' : 'sidebar';
                localStorage.setItem('layoutMode', this.mode);
            },
            isSidebar() { return this.mode === 'sidebar'; },
            isNavbar() { return this.mode === 'navbar'; },
        });
    }

    if (!Alpine.store('sidebar')) {
        Alpine.store('sidebar', {
            open: false,
            collapsed: localStorage.getItem('sidebarCollapsed') === 'true',
            toggle() { this.open = !this.open; },
            close() { this.open = false; },
            toggleCollapse() {
                this.collapsed = !this.collapsed;
                localStorage.setItem('sidebarCollapsed', this.collapsed);
            },
        });
    }

    if (!Alpine.store('notification')) {
        Alpine.store('notification', {
            items: [],
            nextId: 0,
            maxVisible: 5,
            duration: 5000,

            add(type, message, title) {
                const id = this.nextId++;
                const defaultTitle = type === 'success' ? 'Berhasil'
                    : type === 'failed' ? 'Gagal'
                    : type === 'error' ? 'Error'
                    : type === 'warning' ? 'Peringatan'
                    : 'Informasi';

                this.items.push({ id, type, message, title: title || defaultTitle, timeout: null, startTime: 0, remaining: this.duration, paused: false });

                if (this.items.length > this.maxVisible) {
                    const removed = this.items.shift();
                    if (removed.timeout) clearTimeout(removed.timeout);
                }

                this._startTimer(id);
            },

            _startTimer(id) {
                const item = this.items.find(i => i.id === id);
                if (!item) return;
                item.paused = false;
                item.startTime = Date.now();
                clearTimeout(item.timeout);
                item.timeout = setTimeout(() => this.remove(id), item.remaining);
            },

            pause(id) {
                const item = this.items.find(i => i.id === id);
                if (!item || item.paused) return;
                item.paused = true;
                item.remaining -= Date.now() - item.startTime;
                clearTimeout(item.timeout);
            },

            resume(id) {
                const item = this.items.find(i => i.id === id);
                if (!item || !item.paused) return;
                this._startTimer(id);
            },

            remove(id) {
                const item = this.items.find(i => i.id === id);
                if (item && item.timeout) clearTimeout(item.timeout);
                this.items = this.items.filter(i => i.id !== id);
            }
        });

        // Listen for Livewire notify events
        window.addEventListener('notify', (e) => {
            const notification = Array.isArray(e.detail) ? e.detail[0] : e.detail;
            Alpine.store('notification').add(notification.type || 'success', notification.message || '', notification.title);
        });
    }

    if (!Alpine.store('darkMode')) {
        Alpine.store('darkMode', {
            dark: resolveDarkMode(),
            toggle() {
                this.dark = !this.dark;
                localStorage.setItem('darkMode', this.dark);
            },
        });
    }

    // Freeze panes ala Excel untuk tabel: header & body = 2 tabel dengan colgroup identik.
    // Header (x-ref="headScroll") sticky tepat di bawah navbar; scroll horizontal
    // disinkronkan dari body (x-ref="bodyScroll"). Pasang @resize.window & @scroll.window
    // -> updateNavH(), @scroll.passive body -> syncScroll(), @wheel header -> forwardWheel().
    Alpine.data('freezeHeader', () => {
        let resizeObserver = null;

        return {
            navH: 0,

            init() {
                this.updateNavH();
                // Lebar tabel berubah (kolom bertambah/berkurang) -> scrollLeft body bisa ter-clamp
                const table = this.$refs.bodyScroll?.firstElementChild;
                if (table && typeof ResizeObserver !== 'undefined') {
                    resizeObserver = new ResizeObserver(() => this.syncScroll());
                    resizeObserver.observe(table);
                }
            },

            updateNavH() {
                const nav = document.querySelector('nav.sticky');
                this.navH = nav ? Math.max(0, Math.round(nav.getBoundingClientRect().bottom)) : 0;
            },

            syncScroll() {
                if (this.$refs.headScroll && this.$refs.bodyScroll) {
                    this.$refs.headScroll.scrollLeft = this.$refs.bodyScroll.scrollLeft;
                }
            },

            forwardWheel(e) {
                const dx = e.deltaX || (e.shiftKey ? e.deltaY : 0);
                if (!dx) return;
                e.preventDefault();
                this.$refs.bodyScroll.scrollLeft += dx;
            },

            destroy() {
                resizeObserver?.disconnect();
                resizeObserver = null;
            },
        };
    });

    // Kurva S Chart component for global use
    let chartJsLoader = null; // Shared promise — lazy-load Chart.js once saat komponen muncul via morph Livewire
    const ensureChartJs = () => {
        if (typeof Chart !== 'undefined') return Promise.resolve();
        if (!chartJsLoader) {
            chartJsLoader = new Promise((resolve) => {
                const script = document.createElement('script');
                script.src = 'https://cdn.jsdelivr.net/npm/chart.js@4.4.4/dist/chart.umd.min.js';
                script.onload = () => resolve();
                script.onerror = () => resolve(); // init() tetap bail aman bila CDN gagal
                document.head.appendChild(script);
            });
        }
        return chartJsLoader;
    };

    Alpine.data('kurvaSChart', (chartData = null, canvasId = null) => {
        let chartInstance = null; // Plain closure variable — NOT Alpine-reactive, prevents Proxy recursion

        return {
            chartData: chartData,
            canvasId: canvasId,

            isDark() {
                return document.documentElement.classList.contains('dark');
            },

            getColors() {
                const dark = this.isDark();
                return {
                    gridColor  : dark ? 'rgba(255,255,255,0.08)' : 'rgba(0,0,0,0.07)',
                    tickColor  : dark ? '#9ca3af' : '#6b7280',
                    rencana    : { border: '#3b82f6', bg: 'rgba(59,130,246,0.08)' },
                    aktual     : { border: '#10b981', bg: 'rgba(16,185,129,0.08)' },
                };
            },

            buildDatasets(c, rawData) {
                const src = (rawData !== undefined) ? rawData : this.chartData;
                if (!src || !src.rencana) return [];
                const rencanaStyle = {
                    borderColor    : c.rencana.border,
                    backgroundColor: c.rencana.bg,
                    borderWidth    : 2.5,
                    pointRadius    : 4,
                    pointHoverRadius: 6,
                    pointBackgroundColor: c.rencana.border,
                    fill           : true,
                    tension        : 0.35,
                    spanGaps       : false,
                };
                const datasets = [
                    { label: 'Rencana (%)',        data: [...(src.rencana || [])],         ...rencanaStyle },
                ];
                // Seri rencana adendum = segmen TERPISAH dari rencana kontrak
                // (berpangkal di minggu kontrak terakhir) — tidak disambung.
                if ((src.rencana_adendum || []).some(v => v !== null)) {
                    datasets.push({ label: 'Rencana Adendum (%)', data: [...src.rencana_adendum], ...rencanaStyle });
                }
                datasets.push({
                    label          : 'Aktual (%)',
                    data           : [...(src.aktual || [])],
                    borderColor    : c.aktual.border,
                    backgroundColor: c.aktual.bg,
                    borderWidth    : 2.5,
                    pointRadius    : 4,
                    pointHoverRadius: 6,
                    pointBackgroundColor: c.aktual.border,
                    fill           : true,
                    tension        : 0.35,
                    spanGaps       : false,
                });
                return datasets;
            },

            init() {
                if (!this.chartData || !this.chartData.labels || !this.chartData.has_rencana) return;
                if (typeof Chart === 'undefined') {
                    // Chart.js belum termuat (script @push termuat async setelah morph Livewire) — load lalu retry sekali
                    ensureChartJs().then(() => this.init());
                    return;
                }
                this.$nextTick(() => {
                    const ctx = this.canvasId ? document.getElementById(this.canvasId) : this.$el.querySelector('canvas');
                    if (!ctx || typeof Chart === 'undefined') return;

                    const existingChart = Chart.getChart(ctx);
                    if (existingChart) existingChart.destroy();
                    if (chartInstance) { chartInstance.destroy(); chartInstance = null; }

                    const c = this.getColors();
                    const isDark = () => document.documentElement.classList.contains('dark');

                    // Plugin: shading area adendum di sisi kanan grafik — mulai
                    // dari tick minggu kontrak TERAKHIR (adendum_from - 1), tepat
                    // di titik handover: rencana kontrak berakhir 100% dan plan
                    // adendum berpangkal di progress real pada minggu itu.
                    const adendumAreaPlugin = {
                        id: 'adendumArea',
                        beforeDraw(chart) {
                            const from = chart.config.options.adendumFrom;
                            if (from == null) return;
                            const unit = chart.config.options.adendumUnit || 'Minggu';
                            const idx = (chart.data.labels || []).indexOf(unit + ' ' + from);
                            if (idx < 0) return;
                            const { ctx: c2, chartArea, scales } = chart;
                            const x = scales.x;
                            const xStart = idx === 0
                                ? chartArea.left
                                : x.getPixelForValue(idx - 1);

                            c2.save();
                            c2.fillStyle = isDark() ? 'rgba(251,191,36,0.10)' : 'rgba(251,191,36,0.12)';
                            c2.fillRect(xStart, chartArea.top, chartArea.right - xStart, chartArea.bottom - chartArea.top);
                            c2.strokeStyle = isDark() ? 'rgba(251,191,36,0.55)' : 'rgba(217,119,6,0.55)';
                            c2.lineWidth = 1.5;
                            c2.setLineDash([5, 4]);
                            c2.beginPath();
                            c2.moveTo(xStart, chartArea.top);
                            c2.lineTo(xStart, chartArea.bottom);
                            c2.stroke();
                            c2.setLineDash([]);
                            c2.restore();
                        },
                    };

                    chartInstance = new Chart(ctx, {
                        type: 'line',
                        data: {
                            labels  : [...(this.chartData.labels || [])],
                            datasets: this.buildDatasets(c),
                        },
                        plugins: [adendumAreaPlugin],
                        options: {
                            adendumFrom       : this.chartData.adendum_from ?? null,
                            adendumUnit       : this.chartData.unit_label ?? 'Minggu',
                            responsive        : true,
                            maintainAspectRatio: false,
                            interaction: { mode: 'index', intersect: false },
                            plugins: {
                                legend: { display: false },
                                tooltip: {
                                    backgroundColor: this.isDark() ? '#1f2937' : '#ffffff',
                                    titleColor      : this.isDark() ? '#f9fafb' : '#111827',
                                    bodyColor       : this.isDark() ? '#d1d5db' : '#374151',
                                    borderColor     : this.isDark() ? '#374151' : '#e5e7eb',
                                    borderWidth     : 1,
                                    padding         : 10,
                                    callbacks: {
                                        label: (ctx) => ` ${ctx.dataset.label}: ${ctx.parsed.y !== null ? ctx.parsed.y.toFixed(2).replace('.', ',') + '%' : 'N/A'}`,
                                    }
                                }
                            },
                            scales: {
                                x: {
                                    grid : { color: c.gridColor },
                                    ticks: { color: c.tickColor, maxRotation: 45, font: { size: 11 } },
                                },
                                y: {
                                    min  : 0,
                                    max  : 100,
                                    grid : { color: c.gridColor },
                                    ticks: {
                                        color   : c.tickColor,
                                        font    : { size: 11 },
                                        callback: (v) => v + '%',
                                    },
                                }
                            }
                        }
                    });
                });
            },

            updateData(newChartData) {
                if (!newChartData || !newChartData.labels) return;
                if (!chartInstance) {
                    this.chartData = newChartData;
                    this.init();
                    return;
                }
                const c = this.getColors();
                chartInstance.data.labels   = [...(newChartData.labels || [])];
                chartInstance.data.datasets = this.buildDatasets(c, newChartData);
                chartInstance.options.adendumFrom = newChartData.adendum_from ?? null;
                chartInstance.options.adendumUnit = newChartData.unit_label ?? 'Minggu';
                chartInstance.update('none');
                this.chartData = newChartData;
            },

            updateColors() {
                if (!chartInstance) return;
                const c = this.getColors();
                chartInstance.data.datasets = this.buildDatasets(c);
                chartInstance.options.scales.x.grid.color  = c.gridColor;
                chartInstance.options.scales.x.ticks.color = c.tickColor;
                chartInstance.options.scales.y.grid.color  = c.gridColor;
                chartInstance.options.scales.y.ticks.color = c.tickColor;
                chartInstance.options.plugins.tooltip.backgroundColor = this.isDark() ? '#1f2937' : '#ffffff';
                chartInstance.options.plugins.tooltip.titleColor      = this.isDark() ? '#f9fafb' : '#111827';
                chartInstance.options.plugins.tooltip.bodyColor       = this.isDark() ? '#d1d5db' : '#374151';
                chartInstance.options.plugins.tooltip.borderColor     = this.isDark() ? '#374151' : '#e5e7eb';
                chartInstance.update();
            },

            destroy() {
                if (chartInstance) {
                    chartInstance.destroy();
                    chartInstance = null;
                }
            },
        };
    });
});

/**
 * Dark mode sync — keeps <html> class in sync with localStorage.
 * Resolver shared with the anti-FOUC script (x-theme-init): user preference
 * first, then APP_THEME_DEFAULT ("light"|"dark"|"system").
 */
function resolveDarkMode() {
    if (typeof window.resolveDarkMode === 'function') {
        return window.resolveDarkMode();
    }
    return localStorage.getItem('darkMode') === 'true';
}

function syncDarkMode() {
    document.documentElement.classList.toggle('dark', resolveDarkMode());
}

syncDarkMode();
document.addEventListener('livewire:navigated', syncDarkMode);
window.addEventListener('storage', function (e) {
    if (e.key === 'darkMode') syncDarkMode();
});

/**
 * Cleanup orphaned x-teleport elements on Livewire SPA navigation.
 * Prevents stuck tooltips/flyouts and layout glitches after wire:navigate.
 */
document.addEventListener('livewire:navigating', () => {
    document.querySelectorAll('body > [x-teleport-target]').forEach(el => el.remove());
    document.querySelectorAll('body > .fixed').forEach(el => {
        if (!el.closest('[wire\\:id]') && !el.closest('.min-h-screen') && !el.matches('[x-data]')) {
            el.remove();
        }
    });
});

/**
 * After Livewire SPA navigation completes, dispatch event to reset Alpine component states.
 * Also scroll to hash anchor if present (e.g. #impersonate).
 */
document.addEventListener('livewire:navigated', () => {
    window.dispatchEvent(new Event('resize'));

    if (window.location.hash) {
        const target = document.querySelector(window.location.hash);
        if (target) {
            setTimeout(() => target.scrollIntoView({ behavior: 'smooth' }), 100);
        }
    }
});
