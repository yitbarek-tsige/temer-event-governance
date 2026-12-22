# Temer Events — Mobile App (Capacitor)

This project wraps the server-rendered **Temer Events** Laravel application in native **Android** and **iOS** shells using **Capacitor** (`com.temer.events`).

## Architecture

- **Native Shell (`android/`, `ios/`)**: Built with `@capacitor/android` and `@capacitor/ios`, configured via `capacitor.config.json`.
- **Live Server + Offline Fallback (`mobile/www/`)**: Loads your Laravel backend (`server.url`) inside the native WebView so Blade views, session auth, CSRF protection, and SQLite/database workflows run directly against your Laravel server. If the server is unreachable, Capacitor displays the branded offline screen at `mobile/www/offline.html`.
- **Native Bridge (`public/js/capacitor-bridge.js`)**: Automatically activates only inside the native app (`window.Capacitor.isNativePlatform()`):
  - Configures the native status bar (`#202b12`) and hides the splash screen once the page is ready
  - Handles the Android hardware back button cleanly
  - Displays an offline banner via `@capacitor/network` when connectivity drops
  - Adds subtle haptic feedback on navigation and primary actions
  - Opens external links in the system in-app browser (`@capacitor/browser`)

## Quick Start (Local Development)

1. **Start the Laravel server** (accessible from the emulator/device):
   ```sh
   php artisan serve --host=0.0.0.0 --port=8000
   ```
2. **Point Capacitor to your server URL**:
   - **Android Emulator** (default in `capacitor.config.json`):
     ```sh
     npm run cap:url -- http://10.0.2.2:8000
     ```
   - **iOS Simulator**:
     ```sh
     npm run cap:url -- http://localhost:8000
     ```
   - **Physical device on the same Wi-Fi**:
     ```sh
     npm run cap:url -- http://<YOUR_LAN_IP>:8000
     ```
3. **Open the native IDE**:
   - Android Studio: `npm run cap:android`
   - Xcode (macOS): `npm run cap:ios`

## Production Release Build

1. **Point Capacitor to your HTTPS production URL** (automatically disables `cleartext` HTTP):
   ```sh
   npm run cap:url -- https://events.yourdomain.com
   ```
2. **Ensure Laravel session cookies work in mobile WebViews**:
   In your production `.env`, set:
   ```env
   APP_URL=https://events.yourdomain.com
   SESSION_SECURE_COOKIE=true
   ```
3. **Build Android APK / Play Store AAB**:
   - Open `android/` in Android Studio (`npm run cap:android`), or run Gradle from `android/`:
     ```sh
     cd android
     ./gradlew assembleRelease   # APK
     ./gradlew bundleRelease     # Play Store AAB
     ```
4. **Build iOS App Store Archive (macOS + Xcode)**:
   - Open `ios/App/App.xcworkspace` (`npm run cap:ios`), select your Team & Signing Certificate, and choose **Product → Archive**.

## Regenerating App Icons & Splash Screens

Replace `assets/icon-only.png` and `assets/splash.png` (recommended `1024x1024` and `2732x2732` PNGs), then run:

```sh
npm run cap:assets
npm run cap:sync
```
