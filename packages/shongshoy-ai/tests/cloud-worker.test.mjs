import assert from 'node:assert/strict';
import { createHmac } from 'node:crypto';
import { readFileSync } from 'node:fs';
import { DatabaseSync } from 'node:sqlite';
import test from 'node:test';
import worker from '../worker/src/index.mjs';

const WP = 'https://wordpress.example';
const WORKER = 'https://cloud.example';
const SYNC = 'fixture-only-sync-secret-with-32-characters';
const API = 'fixture-only-inference-key-with-32-characters';
const POST = 7;
const hashA = 'a'.repeat(64);
const hashB = 'b'.repeat(64);
const title = 'বাংলা উৎস এবং العربية';
const text = '## একটি শিরোনাম\n\nবাংলা উৎস এবং ইংরেজি Bengali source, مع اقتباس عربي.';
const article = { title, author: 'Public author', language: 'bn', type: 'post', url: WP + '/source',
  modified: '2026-11-29 12:00:00', categories: ['বিভাগ'] };

function setup() {
  const sql = new DatabaseSync(':memory:');
  for (const name of ['0001_manifest', '0002_chat_dispatch', '0003_manifest_audit']) {
    sql.exec(readFileSync(new URL('../worker/migrations/' + name + '.sql', import.meta.url), 'utf8'));
  }
  const DB = {
    prepare(query) {
      const statement = sql.prepare(query);
      const bound = (...args) => ({
        async first(column) { const row = statement.get(...args); return (column ? row?.[column] : row) ?? null; },
        async all() { return { results: statement.all(...args) }; },
        async run() { return { meta: { changes: Number(statement.run(...args).changes) } }; },
      });
      return { ...bound(), bind: bound };
    },
    async batch(commands) {
      sql.exec('BEGIN');
      try {
        const output = [];
        for (const command of commands) output.push(await command.run());
        sql.exec('COMMIT');
        return output;
      } catch (error) {
        sql.exec('ROLLBACK');
        throw error;
      }
    },
  };
  const files = new Map();
  const queue = [];
  const searches = [];
  const env = {
    DB, SQL: sql, SEARCH_RESULTS: [], DAILY_SEARCH_LIMIT: '50', MONTHLY_SEARCH_LIMIT: '1000',
    SYNC_SECRET: SYNC, API_SECRET: API, SOURCE_HOSTS: 'wordpress.example', WORDPRESS_ORIGIN: WP, R2_BUCKET_NAME: 'fixture-bucket',
    SYNC: { async send(job) { queue.push(job); } },
    ARTICLES: {
      async put(key, value, metadata) { files.set(key, { key, value, metadata }); },
      async get(key) { const row = files.get(key); return row ? { size: Buffer.byteLength(row.value), async text() { return row.value; }, async json() { return JSON.parse(row.value); } } : null; },
      async head(key) { return files.get(key) ?? null; },
      async delete(keys) { for (const key of [].concat(keys)) files.delete(key); },
      async list({ prefix }) { return { objects: [...files.values()].filter(row => row.key.startsWith(prefix)), truncated: false }; },
    },
    SEARCH: {
      async search(input) { searches.push(input); return { chunks: env.SEARCH_RESULTS }; },
      async stats() { return { completed: 1, queued: 0, running: 0, error: 0, skipped: 0, outdated: 0 }; },
      async info() { return { type: 'r2', source: env.R2_BUCKET_NAME, embedding_model: '@cf/baai/bge-m3',
        index_method: { vector: true, keyword: true }, custom_metadata: ['language', 'content_type', 'post_id'].map(field_name => ({ field_name, data_type: 'text' })) }; },
      items: { async list() {
        const result = [...files.keys()].filter(key => key.startsWith('articles/')).map(key => ({ key }));
        return { result, result_info: { total_count: result.length } };
      } },
      jobs: { async create() { return { id: 'fixture-job' }; } },
    },
    AI: { async run() { return { response: 'A cited answer. [S1]', usage: { prompt_tokens: 42, completion_tokens: 8 }, finish_reason: 'stop' }; } },
  };
  const post = (path, payload = {}, header = SYNC, origin = '', accept = '') => worker.fetch(new Request(WORKER + path, {
    method: 'POST',
    headers: { 'content-type': 'application/json', ...(header ? { authorization: 'Bearer ' + header } : {}), ...(origin ? { origin } : {}), ...(accept ? { accept } : {}) },
    body: JSON.stringify(payload),
  }), env);
  const ingest = (revision, hash = hashA, payload = article, documents = payload ? [text] : []) =>
    post('/v1/ingest', { id: POST, revision, hash, article: payload, documents });
  const deliver = async (body = queue.shift(), attempts = 1) => {
    let decision;
    await worker.queue({ messages: [{ body, attempts, ack() { decision = 'ack'; }, retry(op) { decision = op.delaySeconds; } }] }, env);
    return decision;
  };
  return { post, deliver, ingest, files, queue, searches, env };
}

const documentKey = hash => `articles/${POST}/${hash}/0.md`;
const result = (hash, content = text) => ({ text: content, score: 0.8, item: { key: documentKey(hash) } });
const query = { query: 'বাংলা উৎস', language: 'bn', type: 'post', limit: 4, threshold: 0.35 };

test('authenticated ingestion, duplicate no-op, hybrid filters, version rollover and deletion', async () => {
  const { post, deliver, ingest, files, queue, env, searches } = setup();
  assert.equal((await post('/v1/ingest', {}, null)).status, 401);
  assert.equal((await post('/v1/search', query, API)).status, 401);
  assert.equal((await ingest(1)).status, 202);
  assert.equal(await deliver(), 'ack');
  assert.deepEqual([...files.keys()], [documentKey(hashA)]);
  const review = await (await post('/v1/article', { id: POST, hash: hashA })).json();
  assert.equal(review.chunks[0].heading, 'একটি শিরোনাম');
  assert.match(review.chunks[0].text, /اقتباس/);
  assert.equal((await post('/v1/article', { id: POST, hash: hashB })).status, 404);
  const status = await (await post('/v1/status')).json();
  const audit = await (await post('/v1/coverage', { page: 1, version: status.manifest_version })).json();
  assert.equal(audit.verified, 1);
  assert.equal((await post('/v1/coverage', { page: 1, version: status.manifest_version - 1 })).status, 409);
  assert.equal(files.get(documentKey(hashA)).metadata.customMetadata.language, 'bn');
  assert.deepEqual(await (await ingest(2)).json(), { accepted: true, unchanged: true });
  assert.equal(queue.length, 0);
  env.SEARCH_RESULTS = [result(hashA), { text: 'ignored', score: 1, item: { key: 'inbox/private.json' } }];
  const matches = (await (await post('/v1/search', query)).json()).matches;
  assert.equal(matches.length, 1);
  assert.equal(matches[0].heading, 'একটি শিরোনাম');
  assert.equal(matches[0].modified, article.modified);
  assert.equal(searches[0].ai_search_options.retrieval.retrieval_type, 'hybrid');
  assert.deepEqual(searches[0].ai_search_options.retrieval.filters, { folder: { $gte: 'articles/', $lt: 'articles0' }, language: 'bn', content_type: 'post' });
  assert.equal(searches[0].ai_search_options.cache.enabled, false);

  assert.equal((await ingest(3, hashB)).status, 202);
  assert.deepEqual((await (await post('/v1/search', query)).json()).matches, []);
  assert.equal(await deliver(), 'ack');
  assert.deepEqual([...files.keys()], [documentKey(hashB)]);
  env.SEARCH_RESULTS = [result(hashA), result(hashB)];
  assert.deepEqual((await (await post('/v1/search', query)).json()).matches.map(row => row.hash), [hashB]);

  assert.equal((await ingest(4, hashA, null)).status, 202);
  assert.equal(await deliver(), 'ack');
  assert.deepEqual([...files.keys()], []);
  assert.deepEqual((await (await post('/v1/search', query)).json()).matches, []);
  assert.deepEqual(await (await ingest(3, hashB)).json(), { accepted: false, stale: true });
});

test('reordered deliveries, R2 error, dead queue retry and recovery stay consistent', async () => {
  const { post, deliver, ingest, files, queue, env } = setup();
  await ingest(1);
  await ingest(2, hashB);
  const [old, latest] = queue.splice(0);
  assert.equal(await deliver(latest), 'ack');
  assert.equal(await deliver(old), 'ack');
  assert.deepEqual([...files.keys()], [documentKey(hashB)]);

  await ingest(3);
  const job = queue.shift();
  const put = env.ARTICLES.put;
  env.ARTICLES.put = async () => { throw new Error('R2 unavailable'); };
  assert.equal(await deliver(job, 1), 60);
  assert.equal(await deliver(job, 5), 900);
  assert.deepEqual(await (await post('/v1/failed')).json(), { ids: [POST] });
  env.ARTICLES.put = put;
  assert.equal(await deliver(job, 6), 'ack');
  assert.deepEqual([...files.keys()], [documentKey(hashA)]);
  assert.deepEqual(await (await post('/v1/failed')).json(), { ids: [] });
});

test('quota reservations are atomic and prevent upstream calls after exhaustion', async () => {
  const { post, env, searches } = setup();
  env.DAILY_SEARCH_LIMIT = '2';
  env.MONTHLY_SEARCH_LIMIT = '2';
  const responses = await Promise.all(Array.from({ length: 8 }, () => post('/v1/search', query)));
  assert.equal(responses.filter(response => response.status === 200).length, 2);
  assert.equal(responses.filter(response => response.status === 429).length, 6);
  assert.equal(searches.length, 2);
  env.SQL.exec("UPDATE search_quotas SET day='2000-01-01'");
  assert.equal((await post('/v1/search', query)).status, 429);
  env.SQL.exec("UPDATE search_quotas SET month='2000-01'");
  assert.equal((await post('/v1/search', query)).status, 200);
  const status = await (await post('/v1/status')).json();
  assert.equal(status.configured, true);
  assert.equal(status.usage[1].used, 1);
  assert.deepEqual(await (await post('/v1/reindex')).json(), { started: true, job_id: 'fixture-job' });
});

test('controlled upstream error, invalid corpus documents, and bounded Unicode input', async () => {
  const { post, ingest, env } = setup();
  assert.equal((await ingest(1, hashA, { ...article, url: 'https://evil.example/x' })).status, 400);
  assert.equal((await ingest(1, hashA, article, ['জন'.repeat(9000)])).status, 400);
  assert.equal((await ingressMultiple()).status, 202);
  env.SEARCH.search = async () => { throw new Error('Private upstream diagnostic'); };
  const response = await post('/v1/search', query);
  assert.equal(response.status, 503);
  assert.deepEqual(await response.json(), { code: 'cloud_unavailable' });
  async function ingressMultiple() {
    return ingest(2, hashB, article, Array.from({ length: 48 }, () => text.repeat(100)));
  }
});

test('browser dispatch enforces origin, confidentiality, expiry, payload integrity and single use', async () => {
  const { post, env } = setup();
  const id = '1'.repeat(32);
  const payload = { question: 'private fixture question', language: 'en', context: [
    { id: 'S1', title: 'Public article', url: WP + '/public', heading: '', text: 'Public article paragraph relevant to test.' },
  ] };
  const prepare = await post('/v1/prepare', { id, payload });
  assert.equal(prepare.status, 201);
  const ticket = await prepare.json();
  assert.equal(ticket.sealed.includes(payload.question), false);
  assert.equal(env.SQL.prepare('SELECT COUNT(*) AS count FROM chat_dispatch').get().count, 0);
  assert.equal((await post('/v1/dispatch', ticket, null, 'https://other.example')).status, 403);
  const now = Math.floor(Date.now() / 1000);
  const expired = now - 1;
  const mac = input => createHmac('sha256', SYNC).update(input).digest('hex');
  assert.equal((await post('/v1/dispatch', { ...ticket, expires: expired, signature: mac(`dispatch\n${WP}\n${id}\n${expired}`) }, null, WP)).status, 403);
  assert.equal((await post('/v1/dispatch', { ...ticket, sealed: ticket.sealed.replace(/^(.)/, char => char === 'a' ? 'b' : 'a') }, null, WP)).status, 403);
  const concurrent = await Promise.all([post('/v1/dispatch', ticket, null, WP), post('/v1/dispatch', ticket, null, WP)]);
  assert.deepEqual(concurrent.map(response => response.status).sort(), [200, 409]);
  const good = concurrent.find(response => response.status === 200);
  assert.equal(good.headers.get('access-control-allow-origin'), WP);
  assert.equal(good.headers.get('cache-control'), 'no-store');
  const receipt = await good.json();
  assert.equal(receipt.status, 200, receipt.result);
  assert.equal(receipt.proof, mac(`result\n${id}\n${receipt.status}\n${receipt.result}`));
  assert.match(JSON.parse(receipt.result).answer, /\[S1\]/);
  assert.deepEqual(Object.keys(env.SQL.prepare('SELECT * FROM chat_dispatch').get()), ['id', 'expires']);
});

test('direct dispatch streams progress and a complete signed receipt', async () => {
  const { post } = setup();
  const response = await post('/v1/prepare', { id: '3'.repeat(32), payload: { question: 'fixture question', language: 'en' } });
  const stream = await post('/v1/dispatch', await response.json(), null, WP, 'text/event-stream');
  assert.match(stream.headers.get('content-type'), /^text\/event-stream/);
  const frames = (await stream.text()).trim().split('\n\n');
  assert.equal(frames.length, 2);
  assert.equal(frames[0], 'event: progress\ndata: {"state":"generating"}');
  const receipt = JSON.parse(frames[1].split('\ndata: ')[1]);
  assert.equal(receipt.status, 200);
  assert.match(receipt.proof, /^[a-f0-9]{64}$/);
});
