{{-- Class-based light/dark theme: default light; persist choice in localStorage (key: theme). --}}
<style id="serenity-theme-boot-css">
    html { color-scheme: light; }
    html.dark { color-scheme: dark; }
    /* Prevent color/background morph flash while the .dark class flips */
    html.theme-switching,
    html.theme-switching *,
    html.theme-switching *::before,
    html.theme-switching *::after {
        transition: none !important;
        animation: none !important;
    }
</style>
<script>
    (function () {
        try {
            var saved = localStorage.getItem('theme');
            var theme = saved === 'dark' ? 'dark' : 'light';
            var root = document.documentElement;
            root.classList.toggle('dark', theme === 'dark');
            root.dataset.theme = theme;
        } catch (e) {}
    })();
</script>
<script>
    document.addEventListener('alpine:init', () => {
        if (window.__serenityThemeStore) return;
        window.__serenityThemeStore = true;

        Alpine.store('theme', {
            theme: 'light',
            _switchToken: 0,
            init() {
                const saved = localStorage.getItem('theme');
                this.theme = saved === 'dark' ? 'dark' : 'light';
                this.apply(false);
            },
            toggle() {
                this.set(this.theme === 'dark' ? 'light' : 'dark');
            },
            set(theme) {
                if (theme !== 'dark' && theme !== 'light') return;
                const alreadyApplied = theme === this.theme
                    && document.documentElement.classList.contains('dark') === (theme === 'dark');
                this.theme = theme;
                try {
                    localStorage.setItem('theme', theme);
                } catch (e) {}
                if (alreadyApplied) return;
                this.apply(true);
            },
            apply(animate) {
                const root = document.documentElement;
                const nextDark = this.theme === 'dark';

                const run = () => {
                    root.classList.toggle('dark', nextDark);
                    root.dataset.theme = this.theme;
                };

                if (!animate) {
                    run();
                    return;
                }

                // Instant class swap without CSS transition morphing (the usual "glitch").
                const token = ++this._switchToken;
                root.classList.add('theme-switching');
                run();
                requestAnimationFrame(() => {
                    requestAnimationFrame(() => {
                        if (token === this._switchToken) {
                            root.classList.remove('theme-switching');
                        }
                    });
                });
            },
            get isDark() {
                return this.theme === 'dark';
            },
            // Back-compat for older templates that read `$store.theme.dark`
            get dark() {
                return this.theme === 'dark';
            },
        });
    });
</script>
