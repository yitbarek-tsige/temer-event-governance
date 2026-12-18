const serverUrl = process.env.CAPACITOR_SERVER_URL || 'http://10.0.2.2:8000';
const isLocalHttp = serverUrl.startsWith('http://');

/** @type {import('@capacitor/cli').CapacitorConfig} */
const config = {
    appId: 'et.temer.events',
    appName: 'Temer Events',
    webDir: 'mobile-www',
    backgroundColor: '#202b12',
    server: {
        url: serverUrl,
        cleartext: isLocalHttp,
        errorPath: 'offline.html',
    },
    android: {
        backgroundColor: '#202b12',
        allowMixedContent: false,
        webContentsDebuggingEnabled: isLocalHttp,
    },
    plugins: {
        CapacitorCookies: {
            disabled: true,
        },
        SystemBars: {
            insetsHandling: 'css',
            initialViewportFitValueHint: 'cover',
            style: 'DARK',
        },
        StatusBar: {
            style: 'DARK',
            backgroundColor: '#202b12',
        },
        SplashScreen: {
            launchShowDuration: 1200,
            launchAutoHide: true,
            launchFadeOutDuration: 250,
            backgroundColor: '#202b12',
            showSpinner: false,
        },
    },
};

export default config;
