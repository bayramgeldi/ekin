// Explicitly authorized project setup. Never prints access tokens or private keys.
import fs from 'node:fs';
import crypto from 'node:crypto';
import path from 'node:path';

const credentialPath = process.argv.find((arg, i) => i > 1 && !arg.startsWith('--'));
if (!credentialPath) throw Error('Usage: node scripts/firebase-setup.mjs <server-credential.json> [--register]');
const credential = JSON.parse(fs.readFileSync(credentialPath, 'utf8'));
const project = credential.project_id;
const now = Math.floor(Date.now() / 1000);
const encode = (value) => Buffer.from(JSON.stringify(value)).toString('base64url');
const unsigned = encode({ alg: 'RS256', typ: 'JWT' }) + '.' + encode({ iss: credential.client_email, scope: 'https://www.googleapis.com/auth/cloud-platform', aud: 'https://oauth2.googleapis.com/token', iat: now, exp: now + 3600 });
const assertion = unsigned + '.' + crypto.sign('RSA-SHA256', Buffer.from(unsigned), credential.private_key).toString('base64url');
const tokenResponse = await fetch('https://oauth2.googleapis.com/token', { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: new URLSearchParams({ grant_type: 'urn:ietf:params:oauth:grant-type:jwt-bearer', assertion }) });
if (!tokenResponse.ok) throw Error('Service-account authentication failed: HTTP ' + tokenResponse.status);
const { access_token: accessToken } = await tokenResponse.json();
async function api(url, body) {
  const result = await fetch(url, { method: body ? 'POST' : 'GET', headers: { Authorization: 'Bearer ' + accessToken, ...(body ? { 'Content-Type': 'application/json' } : {}) }, ...(body ? { body: JSON.stringify(body) } : {}) });
  return { status: result.status, ok: result.ok, data: await result.json() };
}
async function waitOperation(operation) {
  for (let i = 0; i < 30; i++) {
    if (operation.done) {
      if (operation.error) throw Error('Firebase registration failed with code ' + operation.error.code);
      return operation.response;
    }
    await new Promise((resolve) => setTimeout(resolve, 2000));
    const next = await api('https://firebase.googleapis.com/v1beta1/' + operation.name);
    if (!next.ok) throw Error('Firebase operation lookup failed: HTTP ' + next.status);
    operation = next.data;
  }
  throw Error('Firebase registration is still pending; rerun setup to retrieve the app.');
}
const settings = {};
function upsertEnv(values) {
  const file = path.resolve('mobile/.env');
  let text = fs.existsSync(file) ? fs.readFileSync(file, 'utf8') : '';
  for (const [key, value] of Object.entries(values)) {
    if (!value) continue;
    const line = key + '=' + String(value);
    const pattern = new RegExp('^' + key + '=.*$', 'm');
    text = pattern.test(text) ? text.replace(pattern, line) : text.trimEnd() + '\n' + line + '\n';
  }
  fs.writeFileSync(file, text);
}
for (const [kind, displayName, identity] of [
  ['webApps', 'Ekin Web', {}],
  ['iosApps', 'Ekin iOS', { bundleId: 'com.myekin.app' }],
  ['androidApps', 'Ekin Android', { packageName: 'com.ekin.app' }],
]) {
  const base = 'https://firebase.googleapis.com/v1beta1/projects/' + project + '/' + kind;
  const listed = await api(base);
  if (!listed.ok) throw Error('Cannot list ' + kind + ': HTTP ' + listed.status);
  let app = (listed.data.apps || []).find((item) => kind === 'webApps' ? item.displayName === displayName : item.bundleId === identity.bundleId && identity.bundleId || item.packageName === identity.packageName && identity.packageName);
  if (!app && process.argv.includes('--register')) {
    const created = await api(base, { displayName, ...identity });
    if (!created.ok) throw Error('Cannot register ' + kind + ': HTTP ' + created.status);
    app = await waitOperation(created.data);
    console.log('Registered ' + displayName);
  }
  if (!app) { console.log('Not registered: ' + displayName); continue; }
  const config = await api('https://firebase.googleapis.com/v1beta1/' + app.name + '/config');
  if (!config.ok) throw Error('Cannot read ' + displayName + ' config: HTTP ' + config.status);
  if (kind === 'webApps') {
    fs.writeFileSync('mobile/firebase-web-config.local.json', JSON.stringify(config.data, null, 2));
    Object.assign(settings, { EXPO_PUBLIC_FIREBASE_API_KEY: config.data.apiKey, EXPO_PUBLIC_FIREBASE_AUTH_DOMAIN: config.data.authDomain || project + '.firebaseapp.com', EXPO_PUBLIC_FIREBASE_PROJECT_ID: project, EXPO_PUBLIC_FIREBASE_APP_ID: config.data.appId });
  } else {
    const contents = Buffer.from(config.data.configFileContents, 'base64').toString('utf8');
    fs.writeFileSync('mobile/' + (kind === 'iosApps' ? 'GoogleService-Info.plist' : 'google-services.json'), contents);
    if (kind === 'iosApps') {
      const match = contents.match(/<key>CLIENT_ID<\/key>\s*<string>([^<]+)<\/string>/);
      if (match) settings.EXPO_PUBLIC_GOOGLE_IOS_CLIENT_ID = match[1];
    } else {
      const clients = JSON.parse(contents).client || [];
      const oauth = clients.flatMap((client) => client.oauth_client || []).find((client) => client.client_type === 3);
      if (oauth) settings.EXPO_PUBLIC_GOOGLE_WEB_CLIENT_ID = oauth.client_id;
    }
  }
}
const google = await api('https://identitytoolkit.googleapis.com/admin/v2/projects/' + project + '/defaultSupportedIdpConfigs/google.com');
if (google.ok && google.data.clientId) settings.EXPO_PUBLIC_GOOGLE_WEB_CLIENT_ID = google.data.clientId;
upsertEnv(settings);
console.log(JSON.stringify({ project, publicClientConfigSaved: !!settings.EXPO_PUBLIC_FIREBASE_API_KEY, googleProviderStatus: google.status, googleProviderEnabled: google.data.enabled === true, webOAuthClientAvailable: !!settings.EXPO_PUBLIC_GOOGLE_WEB_CLIENT_ID, iosOAuthClientAvailable: !!settings.EXPO_PUBLIC_GOOGLE_IOS_CLIENT_ID }));
