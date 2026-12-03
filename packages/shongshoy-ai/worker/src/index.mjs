// @ts-check
import inference from './inference.mjs';
import { handleDispatch, prepareDispatch } from './dispatch.mjs';

/** @typedef {Env & {SYNC_SECRET: string, API_SECRET: string}} RuntimeEnv */
/** @typedef {{post_id: number, revision: number, hash: string, status: string, article: string | null, document_count: number, changed: number}} Manifest */
const VERSION = '1.0.0';
const MAX_BODY = 5 * 1024 * 1024;
const MAX_DOC = 48000;
const MAX_PARTS = 96;
const OBJECT_KEY = /^articles\/([1-9]\d*)\/([a-f0-9]{64})\/(0|[1-9]\d*)\.md$/;
const encoder = new TextEncoder();
const decoder = new TextDecoder('utf-8', { fatal: true, ignoreBOM: false });

class HttpError extends Error {
  constructor(status, code) {
    super(code);
    this.status = status;
  }
}

function json(data, status = 200) {
  return Response.json(data, { status, headers: { 'cache-control': 'no-store', 'x-content-type-options': 'nosniff' } });
}

async function authorized(request, secret) {
  const header = request.headers.get('authorization') || '';
  if (typeof secret !== 'string' || secret.length < 32 || header.length > 300) return false;
  const digest = async value => new Uint8Array(await crypto.subtle.digest('SHA-256', encoder.encode(value)));
  const [actual, expected] = await Promise.all([digest(header), digest('Bearer ' + secret)]);
  return actual.reduce((diff, byte, index) => diff | (byte ^ expected[index]), 0) === 0;
}

async function readJson(request, limit) {
  if (!request.body || Number(request.headers.get('content-length')) > limit) throw new HttpError(413, 'body_limit');
  if (!/^application\/json(?:\s*;|$)/i.test(request.headers.get('content-type') || '')) throw new HttpError(415, 'content_type');
  const reader = request.body.getReader();
  const parts = [];
  let length = 0;
  while (true) {
    const { value, done } = await reader.read();
    if (done) break;
    length += value.byteLength;
    if (length > limit) {
      await reader.cancel();
      throw new HttpError(413, 'body_limit');
    }
    parts.push(value);
  }
  const bytes = new Uint8Array(length);
  let offset = 0;
  for (const part of parts) {
    bytes.set(part, offset);
    offset += part.byteLength;
  }
  try {
    return JSON.parse(decoder.decode(bytes));
  } catch {
    throw new HttpError(400, 'invalid_json');
  }
}

function bounded(value, maximum) {
  return typeof value === 'string' && encoder.encode(value).length <= maximum;
}

function articleData(payload, env) {
  const { id, revision, hash, article, documents } = payload || {};
  if (!Number.isSafeInteger(id) || id < 1 || !Number.isSafeInteger(revision) || revision < 1 ||
      !/^[a-f0-9]{64}$/.test(hash || '') || !Array.isArray(documents) || documents.length > MAX_PARTS) {
    throw new HttpError(400, 'invalid_article');
  }
  if (article === null && documents.length === 0) return { id, revision, hash, article, documents };
  let url;
  try { url = new URL(article?.url); } catch { throw new HttpError(400, 'invalid_url'); }
  const site = new URL(env.WORDPRESS_ORIGIN);
  const canonicalHost = hostname => hostname.replace(/^www\./, '');
  if (canonicalHost(url.hostname) !== canonicalHost(site.hostname) || url.protocol !== 'https:' || url.username || url.password || url.port !== site.port ||
      !bounded(article.url, 2048) || !bounded(article.title, 900) || !bounded(article.author, 500) ||
      !/^[a-z0-9_-]{1,24}$/.test(article.language) || !/^[a-z0-9_-]{1,20}$/.test(article.type) ||
      !/^\d{4}-\d\d-\d\d \d\d:\d\d:\d\d$/.test(article.modified) ||
      !Array.isArray(article.categories) || article.categories.length > 40 || !article.categories.every(value => bounded(value, 240)) ||
      !documents.length || !documents.every(doc => typeof doc === 'string' && doc.trim() && bounded(doc, MAX_DOC))) {
    throw new HttpError(400, 'invalid_article');
  }
  const metadata = { title: article.title, url: article.url, language: article.language, type: article.type,
    modified: article.modified, categories: article.categories, author: article.author };
  return { id, revision, hash, article: metadata, documents };
}

function now() { return Math.floor(Date.now() / 1000); }
/** @param {RuntimeEnv} env */
function manifest(env, id) {
  return /** @type {Promise<Manifest | null>} */ (env.DB.prepare('SELECT * FROM articles WHERE post_id=?').bind(id).first());
}
function inbox(id, revision) { return `inbox/${id}/${revision}.json`; }
function key(id, hash, index) { return `articles/${id}/${hash}/${index}.md`; }

/** @param {RuntimeEnv} env */
async function enqueue(payload, env) {
  const job = articleData(payload, env);
  const { id, revision, hash } = job;
  const current = await manifest(env, id);
  if (current?.revision > revision || (current?.revision === revision && current.hash !== hash)) return { accepted: false, stale: true };
  if (current?.hash === hash && ['ready', 'deleted'].includes(current.status)) {
    if (current.revision === revision) return { accepted: true, unchanged: true };
    const advance = await env.DB.prepare("UPDATE articles SET revision=? WHERE post_id=? AND revision<? AND hash=? AND status IN ('ready','deleted')")
      .bind(revision, id, revision, hash).run();
    if (advance.meta.changes) return { accepted: true, unchanged: true };
  }
  const staging = inbox(id, revision);
  await env.ARTICLES.put(staging, JSON.stringify(job), { httpMetadata: { contentType: 'application/json' } });
  const change = await env.DB.prepare(
    "INSERT INTO articles (post_id, revision, hash, status, changed) VALUES (?, ?, ?, 'queued', ?) " +
    "ON CONFLICT(post_id) DO UPDATE SET revision=excluded.revision,hash=excluded.hash,status='queued',changed=excluded.changed " +
    "WHERE excluded.revision>articles.revision OR (excluded.revision=articles.revision AND articles.hash=excluded.hash AND articles.status IN ('queued','failed'))"
  ).bind(id, revision, hash, now()).run();
  if (!change.meta.changes) {
    const latest = await manifest(env, id);
    if (latest?.revision !== revision || latest.hash !== hash) {
      await env.ARTICLES.delete(staging);
      return { accepted: false, stale: true };
    }
    if (['ready', 'deleted'].includes(latest.status)) {
      await env.ARTICLES.delete(staging);
      return { accepted: true, unchanged: true };
    }
  }
  await env.SYNC.send({ id, revision });
  return { accepted: true };
}

/** @param {RuntimeEnv} env */
async function pruneDocuments(env, id, keep) {
  let cursor;
  do {
    const page = await env.ARTICLES.list({ prefix: `articles/${id}/`, limit: 250, cursor });
    const obsolete = page.objects.map(object => object.key).filter(objectKey => !keep.has(objectKey));
    if (obsolete.length) await env.ARTICLES.delete(obsolete);
    cursor = page.truncated ? page.cursor : undefined;
  } while (cursor);
}

/** @param {RuntimeEnv} env */
async function synchronize(env, { id, revision }) {
  const path = inbox(id, revision);
  const current = await manifest(env, id);
  if (current?.revision !== revision || !['queued', 'failed'].includes(current.status)) {
    await env.ARTICLES.delete(path);
    return;
  }
  const object = await env.ARTICLES.get(path);
  if (!object) throw new Error('missing_job');
  const job = articleData(await object.json(), env);
  if (job.id !== id || job.revision !== revision || job.hash !== current.hash) throw new Error('job_mismatch');
  const keep = new Set();
  for (const [index, content] of job.documents.entries()) {
    const name = key(id, job.hash, index);
    const existing = await env.ARTICLES.head(name);
    if (!existing) {
      await env.ARTICLES.put(name, content, {
        httpMetadata: { contentType: 'text/markdown; charset=utf-8' },
        customMetadata: { language: job.article.language, content_type: job.article.type, post_id: String(id) },
      });
    }
    keep.add(name);
  }
  await pruneDocuments(env, id, keep);
  await env.DB.prepare('UPDATE articles SET status=?,article=?,document_count=?,changed=? WHERE post_id=? AND revision=?')
    .bind(job.article ? 'ready' : 'deleted', job.article ? JSON.stringify(job.article) : null, keep.size, now(), id, revision).run();
  await env.ARTICLES.delete(path);
}

/** @param {RuntimeEnv} env */
async function reserveSearch(env) {
  const instant = new Date();
  const day = instant.toISOString().slice(0, 10);
  const month = day.slice(0, 7);
  const daily = parseLimit(env.DAILY_SEARCH_LIMIT, 50, 10000);
  const monthly = parseLimit(env.MONTHLY_SEARCH_LIMIT, 1000, 300000);
  const result = await env.DB.prepare(
    'INSERT INTO search_quotas (id,day,day_used,month,month_used) VALUES (1,?,1,?,1) ' +
    'ON CONFLICT(id) DO UPDATE SET day=excluded.day,month=excluded.month,' +
    'day_used=CASE WHEN day=excluded.day THEN day_used+1 ELSE 1 END,' +
    'month_used=CASE WHEN month=excluded.month THEN month_used+1 ELSE 1 END ' +
    'WHERE (day<>excluded.day OR day_used<?) AND (month<>excluded.month OR month_used<?)'
  ).bind(day, month, daily, monthly).run();
  if (!result.meta.changes) throw new HttpError(429, 'search_limit');
}

function parseLimit(value, fallback, max) {
  const parsed = Number(value ?? fallback);
  return Number.isSafeInteger(parsed) && parsed >= 1 && parsed <= max ? parsed : fallback;
}

function truncate(value, limit) {
  if (encoder.encode(value).length <= limit) return value;
  let result = '';
  let size = 0;
  for (const character of value) {
    size += encoder.encode(character).length;
    if (size > limit) break;
    result += character;
  }
  return result;
}

/** @param {RuntimeEnv} env */
async function search(input, env) {
  const { query, language, type, threshold, limit, rerank } = input || {};
  if (!bounded(query, 8000) || !query.trim()) throw new HttpError(400, 'invalid_query');
  /** @type {VectorizeVectorMetadataFilter} */
  const filters = { folder: { $gte: 'articles/', $lt: 'articles0' } };
  if (typeof language === 'string' && /^[a-z0-9_-]{1,24}$/.test(language)) filters.language = language;
  if (typeof type === 'string' && /^[a-z0-9_-]{1,20}$/.test(type)) filters.content_type = type;
  /** @type {AiSearchOptions['retrieval']} */
  const retrieval = {
    retrieval_type: 'hybrid', keyword_match_mode: 'or', return_on_failure: false,
    max_num_results: parseLimit(limit, 8, 20),
    match_threshold: typeof threshold === 'number' && threshold >= 0 && threshold <= 1 ? threshold : 0.4,
  };
  retrieval.filters = filters;
  await reserveSearch(env);
  /** @type {AiSearchOptions} */
  const options = { retrieval, cache: { enabled: false }, query_rewrite: { enabled: false } };
  if (rerank === true) options.reranking = { enabled: true, model: '@cf/baai/bge-reranker-base' };
  const result = await env.SEARCH.search({ query: query.normalize('NFC'), ai_search_options: options });
  if (!Array.isArray(result.chunks)) throw new Error('search_schema');
  const candidates = result.chunks.slice(0, 20).map(chunk => ({ chunk, parts: OBJECT_KEY.exec(chunk.item?.key || '') })).filter(row => row.parts);
  const ids = [...new Set(candidates.map(row => Number(row.parts[1])))];
  if (!ids.length) return [];
  const rows = /** @type {D1Result<Manifest>} */ (await env.DB.prepare(`SELECT * FROM articles WHERE status='ready' AND post_id IN (${ids.map(() => '?').join(',')})`).bind(...ids).all());
  const active = new Map(rows.results.map(row => [row.post_id, row]));
  return candidates.flatMap(({ chunk, parts }) => {
    const [, id, hash, ordinal] = parts;
    const row = active.get(Number(id));
    if (!row || row.hash !== hash || Number(ordinal) >= row.document_count || typeof chunk.text !== 'string' || !chunk.text.trim()) return [];
    const article = JSON.parse(row.article);
    const heading = /^#{2,6}[^\S\n]+([^\n]+)/m.exec(chunk.text)?.[1] || '';
    return [{ post_id: Number(id), hash, ordinal: Number(ordinal), score: Number(chunk.score) || 0,
      text: truncate(chunk.text, 6000), heading: truncate(heading, 500), modified: article.modified, language: article.language, type: article.type }];
  });
}

/** @param {RuntimeEnv} env */
async function fullArticle(input, env) {
  const { id, hash } = input || {};
  if (!Number.isSafeInteger(id) || id < 1 || !/^[a-f0-9]{64}$/.test(hash || '')) throw new HttpError(400, 'invalid_article');
  const row = await manifest(env, id);
  if (row?.status !== 'ready' || row.hash !== hash) throw new HttpError(404, 'article_index');
  if (row.document_count !== 1) throw new HttpError(422, 'article_limit');
  const object = await env.ARTICLES.get(key(id, hash, 0));
  if (!object) throw new HttpError(404, 'article_index');
  if (object.size > 24000) throw new HttpError(422, 'article_limit');
  const markdown = await object.text();
  const chunks = [];
  let heading = '';
  let text = '';
  function flush() {
    if (text) chunks.push({ heading, text });
    text = '';
  }
  for (const paragraph of markdown.replace(/^# [^\n]*\n\n/, '').split(/\n{2,}/)) {
    if (!paragraph.trim()) continue;
    const marker = /^## ([^\n]+)$/.exec(paragraph);
    if (marker) {
      flush();
      heading = marker[1];
    } else {
      if (encoder.encode(paragraph).length > 3400) throw new HttpError(422, 'article_limit');
      const joined = text ? text + '\n\n' + paragraph : paragraph;
      if (encoder.encode(joined).length > 3400) {
        flush();
        text = paragraph;
      } else {
        text = joined;
      }
    }
  }
  flush();
  if (!chunks.length || chunks.length > 8) throw new HttpError(422, 'article_limit');
  return { chunks };
}

/** @param {RuntimeEnv} env */
async function manifestVersion(env) {
  return Number(await env.DB.prepare('SELECT version FROM manifest_clock WHERE id=1').first('version'));
}

/** @param {RuntimeEnv} env */
async function verifyCoverage(input, env) {
  const { page, version } = input || {};
  if (!Number.isSafeInteger(page) || page < 1 || page > 20000 || !Number.isSafeInteger(version)) throw new HttpError(400, 'invalid_coverage');
  if (version !== await manifestVersion(env)) throw new HttpError(409, 'coverage_changed');
  const items = await env.SEARCH.items.list({ page, per_page: 50, sort_by: 'modified_at', status: 'completed' });
  const keys = items.result.map(item => item.key);
  if (keys.length !== new Set(keys).size) throw new HttpError(409, 'duplicate_item');
  const objects = keys.map(key => OBJECT_KEY.exec(key));
  if (objects.some(parts => !parts)) throw new HttpError(409, 'coverage_mismatch');
  const ids = [...new Set(objects.map(parts => Number(parts[1])))];
  if (ids.length) {
    const manifest = /** @type {D1Result<Manifest>} */ (await env.DB.prepare(
      `SELECT post_id,hash,document_count FROM articles WHERE status='ready' AND post_id IN (${ids.map(() => '?').join(',')})`
    ).bind(...ids).all());
    const ready = new Map(manifest.results.map(row => [row.post_id, row]));
    for (const [, id, hash, ordinal] of objects) {
      const row = ready.get(Number(id));
      if (!row || row.hash !== hash || Number(ordinal) >= row.document_count) throw new HttpError(409, 'coverage_mismatch');
    }
  }
  if (version !== await manifestVersion(env)) throw new HttpError(409, 'coverage_changed');
  const total = items.result_info.total_count;
  if (!Number.isSafeInteger(total) || total < 1 || !keys.length) throw new HttpError(409, 'coverage_mismatch');
  return { page, version, total, verified: keys.length, next_page: page * 50 < total ? page + 1 : 0 };
}

/** @param {RuntimeEnv} env */
async function stats(env) {
  const day = new Date().toISOString().slice(0, 10);
  const [rows, indexed, info, usage, version] = await Promise.all([
    env.DB.prepare("SELECT status,COUNT(*) AS articles,SUM(document_count) AS documents,MAX(changed) AS latest FROM articles GROUP BY status").all(),
    env.SEARCH.stats(),
    env.SEARCH.info(),
    env.DB.prepare('SELECT day,day_used,month,month_used FROM search_quotas WHERE id=1').first(),
    manifestVersion(env),
    env.ARTICLES.head('inbox/.binding-check'),
  ]);
  const configured = info.type === 'r2' && info.source === env.R2_BUCKET_NAME && !info.paused &&
    info.index_method?.vector === true && info.index_method?.keyword === true && (typeof env.AI?.run === 'function' && Boolean(env.API_SECRET)) &&
    ['language', 'content_type', 'post_id'].every(name => info.custom_metadata?.some(field => field.field_name === name && field.data_type === 'text'));
  return { manifest: rows.results, index: indexed, version: VERSION, configured, manifest_version: version,
    usage: [{ bucket: day, used: usage?.day === day ? usage.day_used : 0 },
      { bucket: day.slice(0, 7), used: usage?.month === day.slice(0, 7) ? usage.month_used : 0 }],
    binding: { embedding: info.embedding_model, sync_interval: info.sync_interval } };
}

/** @param {RuntimeEnv} env */
async function triggerIndex(env) {
  const job = await env.SEARCH.jobs.create({ description: 'Shongshoy AI synchronization refresh' });
  return { started: true, job_id: job.id || '' };
}

/** @satisfies {ExportedHandler<RuntimeEnv, {id: number, revision: number}>} */
export default {
  async fetch(request, env) {
    const path = new URL(request.url).pathname;
    if (path === '/v1/dispatch') return handleDispatch(request, env, readJson);
    if (path === '/chat' || path === '/health') return inference.fetch(request, env);
    if (!['/v1/ingest', '/v1/search', '/v1/status', '/v1/reindex', '/v1/failed', '/v1/prepare', '/v1/article', '/v1/coverage'].includes(path)) return json({ code: 'not_found' }, 404);
    if (request.method !== 'POST') return json({ code: 'method' }, 405);
    if (!await authorized(request, env.SYNC_SECRET)) return json({ code: 'unauthorized' }, 401);
    try {
      if (path === '/v1/ingest') return json(await enqueue(await readJson(request, MAX_BODY), env), 202);
      if (path === '/v1/search') return json({ matches: await search(await readJson(request, 12000), env) });
      if (path === '/v1/prepare') {
        const dispatch = await prepareDispatch(await readJson(request, 65536), env);
        if (!dispatch) return json({ code: 'invalid_dispatch' }, 400);
        return json(dispatch, 201);
      }
      if (path === '/v1/article') return json(await fullArticle(await readJson(request, 512), env));
      if (path === '/v1/coverage') return json(await verifyCoverage(await readJson(request, 512), env));
      if (path === '/v1/status') return json(await stats(env));
      if (path === '/v1/failed') {
        const rows = await env.DB.prepare("SELECT post_id FROM articles WHERE status='failed' OR (status='queued' AND changed<?) ORDER BY changed LIMIT 100").bind(now() - 3600).all();
        return json({ ids: rows.results.map(row => row.post_id) });
      }
      return json(await triggerIndex(env));
    } catch (error) {
      return error instanceof HttpError ? json({ code: error.message }, error.status) : json({ code: 'cloud_unavailable' }, 503);
    }
  },

  async queue(batch, env) {
    for (const message of batch.messages) {
      const { id, revision } = message.body || {};
      if (!Number.isSafeInteger(id) || !Number.isSafeInteger(revision) || id < 1 || revision < 1) {
        message.ack();
        continue;
      }
      try {
        await synchronize(env, { id, revision });
        message.ack();
      } catch {
        if (message.attempts >= 5) {
          await env.DB.prepare("UPDATE articles SET status='failed',changed=? WHERE post_id=? AND revision=? AND status='queued'")
            .bind(now(), id, revision).run();
        }
        message.retry({ delaySeconds: Math.min(900, 30 * 2 ** message.attempts) });
      }
    }
  },

  async scheduled(_event, env, context) {
    context.waitUntil(env.DB.batch([
      env.DB.prepare('DELETE FROM chat_dispatch WHERE expires<?').bind(now()),
      env.DB.prepare("DELETE FROM articles WHERE post_id IN (SELECT post_id FROM articles WHERE status='deleted' AND changed<? LIMIT 500)").bind(now() - 45 * 86400),
    ]));
  },
};
