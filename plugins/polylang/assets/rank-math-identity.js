/* Preview UI only: never dispatch title/description or post-meta writes. */
(() => {
  'use strict';
  const config = window.ShongshoyRankMathIdentity;
  if (!config || !window.wp?.data || !window.wp?.domReady) return;
  let language = config.language;
  let last = '';
  let frame = 0;
  function refresh() {
    frame = 0;
    const identity = config.identities?.[language];
    if (!identity || !window.rankMath?.variables) return;
    try {
      const select = wp.data.select('rank-math');
      const dispatch = wp.data.dispatch('rank-math');
      if (!select?.getTitle || !select?.getDescription || !dispatch?.updateSerpTitle || !dispatch?.updateSerpDescription) return;
      const title = select.getTitle() || rankMath.assessor?.serpData?.titleTemplate || '';
      const description = select.getDescription() || rankMath.assessor?.serpData?.descriptionTemplate || '';
      const key = JSON.stringify([language, title, description]);
      if (key === last) return;
      last = key;
      for (const [variable, field] of [['sitename', 'title'], ['sitedesc', 'tagline']]) {
        if (rankMath.variables[variable]) rankMath.variables[variable].example = identity[field];
      }
      const expand = value => value.replace(/%sitename%/gi, () => identity.title).replace(/%sitedesc%/gi, () => identity.tagline);
      if (/%(?:sitename|sitedesc)%/i.test(title)) dispatch.updateSerpTitle(expand(title));
      if (/%(?:sitename|sitedesc)%/i.test(description)) dispatch.updateSerpDescription(expand(description));
    } catch (_) { /* Unsupported editors keep their server-provided preview. */ }
  }
  function schedule() { if (!frame) frame = requestAnimationFrame(refresh); }
  wp.domReady(() => {
    schedule();
    wp.data.subscribe(schedule);
    document.addEventListener('onPostLangChoice', event => {
      const next = event.detail?.lang?.slug;
      if (typeof next === 'string' && Object.hasOwn(config.identities, next)) { language = next; schedule(); }
    });
  });
})();
