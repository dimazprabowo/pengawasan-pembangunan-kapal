const register = () => {
    window.Alpine.data('cctvPlayer', () => ({
        hls: null, loading: false, playing: false, error: '', generation: 0,
        stop() {
            this.generation++;
            this.hls?.destroy();
            this.hls = null;
            const video = this.$refs.video;
            if (video) {
                video.pause();
                video.removeAttribute('src');
                video.load();
            }
            this.playing = false;
            this.loading = false;
        },
        togglePlayback(id) {
            if (this.loading) return;
            return this.playing ? this.stop() : this.play(id);
        },
        async play(id) {
            this.stop();
            const generation = this.generation;
            this.error = '';
            this.loading = true;
            try {
                const url = await this.$wire.play(id);
                if (generation !== this.generation) return;
                if (!url) {
                    this.error = 'Tayangan belum tersedia. Periksa notifikasi atau hubungi pengelola CCTV.';
                    return;
                }
                const video = this.$refs.video;
                if (video.canPlayType('application/vnd.apple.mpegurl')) {
                    video.src = url;
                } else {
                    const { default: Hls } = await import('hls.js');
                    if (generation !== this.generation) return;
                    if (!Hls.isSupported()) {
                        this.error = 'Browser ini belum mendukung pemutaran HLS.';
                        return;
                    }
                    this.hls = new Hls({ maxBufferLength: 15 });
                    this.hls.loadSource(url);
                    this.hls.attachMedia(video);
                    this.hls.on(Hls.Events.ERROR, (_, data) => {
                        if (data.fatal) {
                            this.stop();
                            this.error = 'Tayangan terputus atau URL kedaluwarsa. Klik Tonton untuk mencoba lagi.';
                        }
                    });
                }
                this.playing = true;
                video.play().catch(() => {
                    if (generation === this.generation) this.error = 'Tekan tombol putar pada video untuk memulai tayangan.';
                });
            } catch (_) {
                if (generation === this.generation) this.error = 'Tayangan belum dapat dimuat. Silakan coba lagi.';
            } finally {
                if (generation === this.generation) this.loading = false;
            }
        },
        destroy() { this.stop(); },
    }));
};

if (window.Alpine) register();
else document.addEventListener('alpine:init', register, { once: true });
