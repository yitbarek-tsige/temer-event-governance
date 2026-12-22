(() => {
    const cap = window.Capacitor;
    if (!cap || typeof cap.isNativePlatform !== 'function' || !cap.isNativePlatform()) {
        return;
    }

    document.documentElement.classList.add('capacitor-native');
    const plugins = cap.Plugins || {};
    const platform = typeof cap.getPlatform === 'function' ? cap.getPlatform() : 'web';

    const initStatusBar = async () => {
        if (!plugins.StatusBar) return;
        try {
            await plugins.StatusBar.setStyle({ style: 'DARK' });
            if (platform === 'android') {
                await plugins.StatusBar.setBackgroundColor({ color: '#202b12' });
            }
        } catch {}
    };

    const hideSplash = async () => {
        if (!plugins.SplashScreen) return;
        try {
            await plugins.SplashScreen.hide({ fadeOutDuration: 250 });
        } catch {}
    };

    const initBackButton = () => {
        if (!plugins.App || platform !== 'android') return;
        plugins.App.addListener('backButton', ({ canGoBack }) => {
            const path = window.location.pathname;
            if (canGoBack && path !== '/' && path !== '/login') {
                window.history.back();
            } else {
                plugins.App.exitApp();
            }
        });
    };

    const initNetworkBanner = () => {
        const banner = document.getElementById('cap-offline-banner');
        if (!banner) return;

        const setOffline = (offline) => {
            banner.hidden = !offline;
        };

        if (plugins.Network) {
            plugins.Network.getStatus()
                .then((status) => setOffline(!status.connected))
                .catch(() => setOffline(!navigator.onLine));
            plugins.Network.addListener('networkStatusChange', (status) => {
                setOffline(!status.connected);
            });
        } else {
            setOffline(!navigator.onLine);
            window.addEventListener('online', () => setOffline(false));
            window.addEventListener('offline', () => setOffline(true));
        }
    };

    const initHaptics = () => {
        if (!plugins.Haptics) return;
        document.addEventListener(
            'click',
            (event) => {
                const target = event.target.closest('nav a, nav button, button[type="submit"], .btn');
                if (!target) return;
                try {
                    plugins.Haptics.impact({ style: 'LIGHT' });
                } catch {}
            },
            { passive: true }
        );
    };

    const initExternalLinks = () => {
        if (!plugins.Browser) return;
        document.addEventListener('click', (event) => {
            const link = event.target.closest('a[href]');
            if (!link) return;
            const href = link.getAttribute('href');
            if (!href || href.startsWith('#') || href.startsWith('/')) return;
            try {
                const url = new URL(href, window.location.href);
                if (url.origin !== window.location.origin && (url.protocol === 'http:' || url.protocol === 'https:')) {
                    event.preventDefault();
                    plugins.Browser.open({ url: url.toString() });
                }
            } catch {}
        });
    };

    const boot = () => {
        initStatusBar();
        initBackButton();
        initNetworkBanner();
        initHaptics();
        initExternalLinks();
        requestAnimationFrame(() => hideSplash());
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot, { once: true });
    } else {
        boot();
    }
})();
