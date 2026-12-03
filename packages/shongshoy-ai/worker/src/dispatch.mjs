// @ts-check
import inference from './inference.mjs';

const encoder = new TextEncoder();
const ID = /^[a-f0-9]{32}$/;
const SIGNATURE = /^[a-f0-9]{64}$/;

async function sign(secret, input) {
  const key = await crypto.subtle.importKey('raw', encoder.encode(secret), { name: 'HMAC', hash: 'SHA-256' }, false, ['sign']);
  const bytes = new Uint8Array(await crypto.subtle.sign('HMAC', key, encoder.encode(input)));
  return Array.from(bytes, byte => byte.toString(16).padStart(2, '0')).join('');
}

function equal(left, right) {
  if (!SIGNATURE.test(left)) return false;
  return [...left].reduce((difference, letter, index) => difference | (letter.charCodeAt(0) ^ right.charCodeAt(index)), 0) === 0;
}

async function encryptionKey(secret) {
  const material = await crypto.subtle.digest('SHA-256', encoder.encode('shai-dispatch-v1\n' + secret));
  return crypto.subtle.importKey('raw', material, 'AES-GCM', false, ['encrypt', 'decrypt']);
}

function encode(bytes) {
  let value = '';
  for (const byte of bytes) value += String.fromCharCode(byte);
  return btoa(value);
}

function decode(value) {
  return Uint8Array.from(atob(value), byte => byte.charCodeAt(0));
}

function originFor(env) {
  try { return new URL(env.WORDPRESS_ORIGIN).origin; } catch { return ''; }
}

export async function prepareDispatch(input, env) {
  if (!ID.test(input?.id || '') || !input.payload || typeof input.payload !== 'object') return null;
  const payload = JSON.stringify(input.payload);
  if (encoder.encode(payload).byteLength > 60000 || !originFor(env) || !env.API_SECRET) return null;
  const expires = Math.floor(Date.now() / 1000) + 25;
  const claims = `dispatch\n${originFor(env)}\n${input.id}\n${expires}`;
  const iv = crypto.getRandomValues(new Uint8Array(12));
  const boxed = new Uint8Array(await crypto.subtle.encrypt(
    { name: 'AES-GCM', iv, additionalData: encoder.encode(claims) }, await encryptionKey(env.SYNC_SECRET), encoder.encode(payload),
  ));
  const signature = await sign(env.SYNC_SECRET, claims);
  return { id: input.id, expires, signature, sealed: encode(iv) + '.' + encode(boxed) };
}

export async function handleDispatch(request, env, readJson) {
  const origin = originFor(env);
  if (!origin || request.headers.get('origin') !== origin) return new Response(null, { status: 403 });
  const headers = {
    'access-control-allow-origin': origin,
    'access-control-allow-methods': 'POST, OPTIONS',
    'access-control-allow-headers': 'Content-Type',
    'cache-control': 'no-store',
    'x-content-type-options': 'nosniff',
    vary: 'Origin',
  };
  const error = status => Response.json({ code: 'dispatch_unavailable' }, { headers, status });
  if (request.method === 'OPTIONS') return new Response(null, { status: 204, headers });
  if (request.method !== 'POST') return error(405);
  try {
    if (!env.SYNC_SECRET || !env.API_SECRET) return error(503);
    const input = await readJson(request, 82000);
    const { id, expires, signature, sealed } = input || {};
    const now = Math.floor(Date.now() / 1000);
    const claims = `dispatch\n${origin}\n${id}\n${expires}`;
    if (!ID.test(id || '') || !Number.isSafeInteger(expires) || expires <= now || expires > now + 25 ||
        typeof sealed !== 'string' || !/^[a-z0-9+/]{16}\.[a-z0-9+/]+={0,2}$/i.test(sealed) ||
        !equal(signature || '', await sign(env.SYNC_SECRET, claims))) return error(403);
    const [iv, boxed] = sealed.split('.').map(decode);
    let payload;
    try {
      const contents = await crypto.subtle.decrypt({ name: 'AES-GCM', iv, additionalData: encoder.encode(claims) }, await encryptionKey(env.SYNC_SECRET), boxed);
      payload = new TextDecoder('utf-8', { fatal: true, ignoreBOM: false }).decode(contents);
    } catch { return error(403); }
    const consumed = await env.DB.prepare('INSERT OR IGNORE INTO chat_dispatch (id,expires) VALUES (?,?)').bind(id, expires).run();
    if (consumed.meta.changes !== 1) return error(409);
    const complete = async () => {
      const response = await inference.fetch(new Request(new URL('/chat', request.url), {
        method: 'POST', headers: { authorization: 'Bearer ' + env.API_SECRET, 'content-type': 'application/json' }, body: payload,
      }), env);
      const result = await response.text();
      const proof = await sign(env.SYNC_SECRET, `result\n${id}\n${response.status}\n${result}`);
      return { id, status: response.status, result, proof };
    };
    if (!(request.headers.get('accept') || '').includes('text/event-stream')) return Response.json(await complete(), { headers });
    let cancelled = false;
    const stream = new ReadableStream({
      start(controller) {
        const event = (name, data) => {
          if (!cancelled) controller.enqueue(encoder.encode(`event: ${name}\ndata: ${JSON.stringify(data)}\n\n`));
        };
        event('progress', { state: 'generating' });
        void complete().then(receipt => event('result', receipt), () => event('error', { code: 'dispatch_unavailable' }))
          .finally(() => { if (!cancelled) controller.close(); });
      },
      cancel() { cancelled = true; },
    });
    return new Response(stream, { headers: { ...headers, 'content-type': 'text/event-stream; charset=utf-8' } });
  } catch (failure) {
    return error(failure?.status >= 400 && failure.status < 500 ? failure.status : 503);
  }
}
