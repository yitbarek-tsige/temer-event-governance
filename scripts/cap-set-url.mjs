import fs from 'node:fs';
import path from 'node:path';
import { execSync } from 'node:child_process';

const targetUrl = process.argv[2];

if (!targetUrl) {
    console.error('Usage: npm run cap:url -- <url>');
    console.error('Example (Android emulator): npm run cap:url -- http://10.0.2.2:8000');
    console.error('Example (Production):       npm run cap:url -- https://events.temer.example');
    process.exit(1);
}

let parsed;
try {
    parsed = new URL(targetUrl);
} catch {
    console.error(`Invalid URL: ${targetUrl}`);
    process.exit(1);
}

const configPath = path.resolve('capacitor.config.json');
const config = JSON.parse(fs.readFileSync(configPath, 'utf8'));

config.server = config.server || {};
config.server.url = parsed.toString().replace(/\/$/, '');
config.server.cleartext = parsed.protocol === 'http:';

fs.writeFileSync(configPath, `${JSON.stringify(config, null, 2)}\n`);
console.log(`Updated capacitor.config.json server.url = ${config.server.url} (cleartext=${config.server.cleartext})`);

execSync('npx cap sync', { stdio: 'inherit' });
