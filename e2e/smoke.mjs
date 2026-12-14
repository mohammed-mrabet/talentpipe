// End-to-end scenario on a running stack. Exits non-zero at the first broken step.
// Env: GATEWAY_URL, NOTIFICATIONS_URL, CORE_API_URL, ADMIN_EMAIL, ADMIN_PASSWORD, MAILBOX_FILE (optional)
import { io } from 'socket.io-client';
import { readFileSync, existsSync } from 'node:fs';

const GW = process.env.GATEWAY_URL ?? 'http://localhost:3000';
const NOTIF = process.env.NOTIFICATIONS_URL ?? 'http://localhost:3002';
const CORE = process.env.CORE_API_URL ?? 'http://localhost:8000';
// In docker compose the core API sits on an internal network: from outside it must be unreachable.
const EXPECT_CORE_UNREACHABLE = process.env.EXPECT_CORE_UNREACHABLE === '1';
const ADMIN = { email: process.env.ADMIN_EMAIL ?? 'admin@talentpipe.local', password: process.env.ADMIN_PASSWORD ?? 'Admin-Demo-2027!' };
const run = Date.now().toString(36);
let step = 0;

function check(cond, label) {
  step += 1;
  if (!cond) {
    console.error(`✗ ${step}. ${label}`);
    process.exit(1);
  }
  console.log(`✓ ${step}. ${label}`);
}

async function call(method, path, { token, body, form, base = GW } = {}) {
  const headers = {};
  if (token) headers.Authorization = `Bearer ${token}`;
  if (body) headers['Content-Type'] = 'application/json';
  const res = await fetch(base + path, { method, headers, body: form ?? (body ? JSON.stringify(body) : undefined) });
  const text = await res.text();
  return { status: res.status, body: text ? JSON.parse(text) : null };
}

async function login(email, password) {
  const r = await call('POST', '/auth/login', { body: { email, password } });
  check(r.status === 200, `login ${email}`);
  return { token: r.body.accessToken, id: r.body.user.id };
}

async function move(appId, transition, token, reason) {
  const { body } = await call('GET', `/api/applications/${appId}`, { token });
  return call('POST', `/api/applications/${appId}/transitions`, { token, body: { transition, expectedVersion: body.version, reason } });
}

/** A small but real PDF with extractable text (fictitious CV), xref offsets computed. */
function cvPdf(text) {
  const objs = [
    '<< /Type /Catalog /Pages 2 0 R >>',
    '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
    '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>',
    null,
    '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
  ];
  const stream = `BT /F1 11 Tf 40 780 Td (${text.replace(/[()\\]/g, '')}) Tj ET`;
  objs[3] = `<< /Length ${stream.length} >>\nstream\n${stream}\nendstream`;
  let pdf = '%PDF-1.7\n';
  const offsets = objs.map((body, i) => {
    const at = pdf.length;
    pdf += `${i + 1} 0 obj\n${body}\nendobj\n`;
    return at;
  });
  const xref = pdf.length;
  pdf += `xref\n0 ${objs.length + 1}\n0000000000 65535 f \n${offsets.map((o) => `${String(o).padStart(10, '0')} 00000 n \n`).join('')}`;
  pdf += `trailer << /Size ${objs.length + 1} /Root 1 0 R >>\nstartxref\n${xref}\n%%EOF\n`;
  return pdf;
}

const waitFor = (fn, ms = 10_000) =>
  new Promise((resolve, reject) => {
    const start = Date.now();
    const tick = () => (fn() ? resolve(true) : Date.now() - start > ms ? reject(new Error('timeout')) : setTimeout(tick, 200));
    tick();
  });

// 1. Accounts
const admin = await login(ADMIN.email, ADMIN.password);
const pwd = `E2e-Password-${run}`;
for (const [name, roles] of [['recruiter', ['RECRUITER']], ['manager', ['HIRING_MANAGER']]]) {
  const r = await call('POST', '/auth/users', { token: admin.token, body: { email: `${name}.${run}@talentpipe.test`, fullName: `E2E ${name}`, password: pwd, roles } });
  check(r.status === 201, `admin creates the ${name} account`);
}
const recruiter = await login(`recruiter.${run}@talentpipe.test`, pwd);
const manager = await login(`manager.${run}@talentpipe.test`, pwd);

// 2. Real-time channel
const live = [];
const socket = io(NOTIF, { path: '/ws', auth: { token: recruiter.token }, transports: ['websocket'] });
socket.on('notification', (n) => live.push(n));
await new Promise((resolve) => socket.once('ready', resolve));
check(true, 'recruiter connected to the real-time channel');

// 3. Offer
const job = await call('POST', '/api/jobs', {
  token: recruiter.token,
  body: {
    title: `Stage PFE microservices ${run}`, department: 'Engineering', location: 'Toulouse', contractType: 'STAGE', workMode: 'hybrid',
    description: 'Concevoir des microservices Symfony et NestJS sécurisés.', requirements: 'PHP, TypeScript', hiringManagerId: manager.id,
  },
});
check(job.status === 201, 'recruiter creates an offer');
check((await call('POST', `/api/jobs/${job.body.id}/publish`, { token: recruiter.token })).status === 200, 'offer published');
const board = await call('GET', `/api/public/jobs?q=${run}`);
check(board.body.total === 1, 'offer visible on the public job board');

// 4. Public application with a PDF
const email = `candidate.${run}@example.com`;
const form = new FormData();
form.set('fullName', 'Camille Test');
form.set('email', email);
form.set('consent', '1');
form.set('cv', new Blob([cvPdf('Camille Test - Developpeuse PHP 8, Symfony 7, PostgreSQL, Docker, microservices, Git')], { type: 'application/pdf' }), 'cv.pdf');
const applied = await call('POST', `/api/public/jobs/${job.body.id}/applications`, { form });
check(applied.status === 201 && /^[A-F0-9]{10}$/.test(applied.body.reference), 'candidate applies with a PDF CV');

const evil = new FormData();
evil.set('fullName', 'Mallory'); evil.set('email', `mallory.${run}@example.com`); evil.set('consent', '1');
evil.set('cv', new Blob(['%PDF-1.7 << /OpenAction << /S /JavaScript /JS (app.alert(1)) >> >> %%EOF'], { type: 'application/pdf' }), 'cv.pdf');
check((await call('POST', `/api/public/jobs/${job.body.id}/applications`, { form: evil })).status === 422, 'a PDF with JavaScript is refused');

// 5. Event → RabbitMQ → notifications
await waitFor(() => live.some((n) => n.type === 'application.submitted' && n.jobTitle.includes(run)));
check(true, 'recruiter receives the new application in real time (outbox → RabbitMQ → WebSocket)');

// 6. Workflow with separation of duties
const list = await call('GET', `/api/applications?jobId=${job.body.id}`, { token: recruiter.token });
const appId = list.body.items[0].id;

if (process.env.EXPECT_MATCHING === '1') {
  // The matching service consumed the event, read the CV and stored an explained score.
  let match = null;
  await waitFor(() => {
    void call('GET', `/api/applications/${appId}`, { token: recruiter.token }).then((r) => (match = r.body.match));
    return match !== null;
  }, 20_000);
  check(match.score >= 0 && match.score <= 100 && Array.isArray(match.matchedSkills), `CV analysed by the matching service (score ${match.score}, ${match.matchedSkills.join(', ')})`);
}
check((await move(appId, 'screen', recruiter.token)).status === 200, 'recruiter screens the application');
check((await move(appId, 'invite', recruiter.token)).status === 200, 'recruiter invites to interview');
check((await move(appId, 'make_offer', recruiter.token)).status === 403, 'recruiter cannot make the offer');
check((await move(appId, 'make_offer', manager.token)).status === 200, 'hiring manager makes the offer');
check((await move(appId, 'hire', manager.token)).status === 200, 'hiring manager hires');
const history = await call('GET', `/api/applications/${appId}/history`, { token: admin.token });
check(history.body.length === 4, 'audit trail records every step');

// 7. E-mail to the candidate (Mailpit API in docker compose, or a local mailbox file)
const mailbox = process.env.MAILBOX_FILE;
const mailpit = process.env.MAILPIT_URL;
if (mailbox) {
  await waitFor(() => existsSync(mailbox) && readFileSync(mailbox, 'utf8').includes(email));
  check(true, 'candidate receives the acknowledgement e-mail');
} else if (mailpit) {
  let found = false;
  const poll = async () => {
    const r = await fetch(`${mailpit}/api/v1/search?query=${encodeURIComponent(`to:"${email}"`)}`);
    found = r.ok && ((await r.json()).messages_count ?? 0) > 0;
  };
  await waitFor(() => (void poll(), found), 15_000);
  check(found, 'candidate receives the acknowledgement e-mail');
}

// 8. Defence in depth
if (EXPECT_CORE_UNREACHABLE) {
  const reached = await fetch(`${CORE}/health`, { signal: AbortSignal.timeout(3000) }).then(() => true, () => false);
  check(!reached, 'core API is not reachable from the public network (network segmentation)');
} else {
  check((await call('GET', '/api/jobs', { base: CORE })).status === 401, 'core API refuses calls without a token, even from inside the network');
}
// Real tampering: the recruiter promotes themself to ADMIN in the payload and keeps the original signature.
const [header, payload, signature] = recruiter.token.split('.');
const claims = JSON.parse(Buffer.from(payload, 'base64url').toString());
const forged = [header, Buffer.from(JSON.stringify({ ...claims, roles: ['ADMIN'] })).toString('base64url'), signature].join('.');
check((await call('GET', '/auth/users', { token: forged })).status === 401, 'token with forged roles refused by the gateway');

socket.close();
console.log(`\nAll ${step} checks passed.`);
