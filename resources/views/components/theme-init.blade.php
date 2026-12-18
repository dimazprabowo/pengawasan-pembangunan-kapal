{{-- Satu sumber resolusi tema: preferensi user (localStorage) > APP_THEME_DEFAULT (light|dark|system).
     Dipasang di <head> sebelum @vite agar class "dark" terpasang sebelum render (anti-FOUC). --}}
<script>
    (function () {
        window.themeDefault = @js(config('app.theme_default'));
        window.resolveDarkMode = function () {
            var stored = localStorage.getItem('darkMode');
            if (stored !== null) {
                return stored === 'true';
            }
            if (window.themeDefault === 'system') {
                return window.matchMedia('(prefers-color-scheme: dark)').matches;
            }
            return window.themeDefault === 'dark';
        };
        document.documentElement.classList.toggle('dark', window.resolveDarkMode());
    })();
</script>
