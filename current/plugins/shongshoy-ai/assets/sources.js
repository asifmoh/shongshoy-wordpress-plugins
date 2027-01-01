/* Presentation-only grouping. The original citation records remain unchanged. */
(function (root) {
  'use strict';
  function group(entries, options) {
    const site = new URL(options.siteUrl);
    const hostname = host => host.toLowerCase().replace(/^www\./, '');
    const candidates = [];
    for (const source of (Array.isArray(entries) ? entries : []).slice(0, 8)) {
      if (!source || typeof source.title !== 'string' || (!options.related && !/^S[1-8]$/.test(source.id))) continue;
      let url;
      try { url = new URL(source.url); } catch (_) { continue; }
      if (!['http:', 'https:'].includes(url.protocol) || url.username || url.password || hostname(url.hostname) !== hostname(site.hostname) || url.port !== site.port) continue;
      let segments;
      try {
        segments = url.pathname.split('/').map(part => encodeURIComponent(decodeURIComponent(part).normalize('NFC')));
      } catch (_) { continue; }
      const query = new URLSearchParams(url.search);
      for (const key of Array.from(query.keys())) {
        if (/^(?:utm_.*|fbclid|gclid|msclkid)$/i.test(key)) query.delete(key);
      }
      query.sort();
      const path = segments.join('/').replace(/\/+$/, '') || '/';
      const canonical = hostname(url.hostname) + (url.port ? ':' + url.port : '') + path + (query.size ? '?' + query.toString() : '');
      const rawId = source.post_id;
      const postId = typeof rawId === 'number' || (typeof rawId === 'string' && /^\d+$/.test(rawId)) ? Number(rawId) : 0;
      candidates.push({ source, url: url.href, canonical, postId: Number.isSafeInteger(postId) && postId > 0 ? postId : 0 });
    }
    // An older response may omit post_id. Join it only when its URL identifies one known post.
    const idsByUrl = new Map();
    for (const entry of candidates) {
      if (!idsByUrl.has(entry.canonical)) idsByUrl.set(entry.canonical, new Set());
      if (entry.postId) idsByUrl.get(entry.canonical).add(entry.postId);
    }
    const articles = new Map();
    for (const { source, url, canonical, postId } of candidates) {
      const known = idsByUrl.get(canonical);
      const id = postId || (known.size === 1 ? Array.from(known)[0] : 0);
      const key = id ? 'post:' + id : 'url:' + canonical;
      if (!articles.has(key)) articles.set(key, { key, postId: id, title: source.title, url, citations: [], sections: [] });
      const article = articles.get(key);
      const citation = /^S[1-8]$/.test(source.id) ? source.id : '';
      if (citation && !article.citations.includes(citation)) article.citations.push(citation);
      const heading = typeof source.heading === 'string' ? source.heading.trim() : '';
      const normalized = heading.normalize('NFC').replace(/\s+/g, ' ').toLowerCase();
      let section = article.sections.find(section => section.key === normalized);
      if (!section) { section = { key: normalized, heading, citations: [], passages: [] }; article.sections.push(section); }
      if (citation && !section.citations.includes(citation)) section.citations.push(citation);
      const excerpt = typeof source.excerpt === 'string' ? source.excerpt : '';
      const chunkId = Number.isSafeInteger(Number(source.chunk_id)) ? Number(source.chunk_id) : 0;
      if (!section.passages.some(p => p.id === citation && p.chunkId === chunkId && p.excerpt === excerpt)) section.passages.push({ id: citation, chunkId, excerpt });
    }
    return Array.from(articles.values());
  }
  const api = { group };
  if (typeof module === 'object' && module.exports) module.exports = api;
  else root.ShongshoyAISources = api;
}(typeof window === 'object' ? window : globalThis));
