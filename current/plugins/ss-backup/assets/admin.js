(() => {
  "use strict";
  const cfg = window.SSBackupAdmin,
    root = document.getElementById("ss-backup-root"),
    notice = document.getElementById("ss-backup-notice");
  if (!cfg || !root) return;
  const bn = /^bn(?:_|-|$)/i.test(cfg.locale || "en_US"),
    t = (en, bd) => (bn && bd ? bd : en);
  const esc = (v) =>
    String(v ?? "").replace(
      /[&<>"']/g,
      (c) =>
        ({
          "&": "&amp;",
          "<": "&lt;",
          ">": "&gt;",
          '"': "&quot;",
          "'": "&#39;",
        })[c],
    );
  const bytes = (n) => {
    n = Number(n) || 0;
    const u = ["B", "KiB", "MiB", "GiB", "TiB"];
    let i = 0;
    while (n >= 1024 && i < 4) {
      n /= 1024;
      i++;
    }
    return n.toFixed(i ? 1 : 0) + " " + u[i];
  };
  const date = (v) =>
    v ? new Date(v).toLocaleString(bn ? "bn-BD" : "en-US") : "—";
  const input = (name, value = "", type = "text") =>
    `<input name="${esc(name)}" type="${type}" value="${esc(value)}" autocomplete="${type === "password" ? "new-password" : "off"}">`;
  const check = (name, value, label, on) =>
    `<label class="ssb-choice"><input type="checkbox" name="${name}" value="${value}" ${on ? "checked" : ""}><span>${esc(label)}</span></label>`;
  const button = (label, action, id = "") =>
    `<button type="button" class="button" data-action="${action}" data-id="${esc(id)}">${esc(label)}</button>`;
  const warning = (j) =>
    Object.values(j.warnings || {})
      .filter((x) => typeof x === "string")
      .map((x) => `<p class="ssb-muted">${esc(x)}</p>`)
      .join("");
  let state = null,
    tab = "overview",
    busy = false,
    timer = null;
  const labels = {
    overview: t("Overview", "সারসংক্ষেপ"),
    guide: t("Setup guide", "সহায়িকা"),
    backups: t("Backup library", "ব্যাকআপ"),
    storage: t("Cloud storage", "ক্লাউড"),
    settings: t("Settings", "সেটিংস"),
    recovery: t("Recovery", "পুনরুদ্ধার"),
    health: t("Health Check", "হেলথ চেক"),
  };
  const components = {
    database: t("Database", "ডেটাবেইজ"),
    uploads: t("Uploads", "ছবি ও আপলোড"),
    plugins: t("Plugins", "প্লাগিন"),
    themes: t("Themes", "থিম"),
    "mu-plugins": t("Must-use plugins", "বিশেষ প্লাগিন"),
    other: t("Other wp-content files", "অন্যান্য কনটেন্ট ফাইল"),
  };
  const tips = {
    overview: t(
      "Choose your components and start a background backup. Normal post edits can continue during an online database snapshot. Download every numbered ZIP after completion.",
      "অংশ বেছে background backup চালু করুন। Online database snapshot চলাকালে সাধারণ পোস্ট এডিট করতে পারেন। শেষে সব নম্বরযুক্ত ZIP নামান।",
    ),
    backups: t(
      "Keep all parts together. Restore replaces selected data; first make a current backup and test on staging. Import only archives you trust.",
      "সব ZIP একসঙ্গে রাখুন। Restore নির্বাচিত তথ্য বদলাবে; আগে বর্তমান ব্যাকআপ নিন ও staging-এ পরীক্ষা করুন।",
    ),
    storage: t(
      "Optional: create your own provider application, copy the exact callback URL, save credentials and authorize. Then enable the destination in Settings.",
      "ঐচ্ছিক: নিজের app বানান, নিচের callback URL হুবহু বসান, credentials সেভ করে অনুমতি দিন। তারপর Settings-এ destination বেছে নিন।",
    ),
    settings: t(
      "Start with manual backups, five local sets and the default part size. Browser jobs cap ZIP parts for hosting safety. Keep archive passwords separately.",
      "শুরুতে manual, পাঁচটি local set ও default ZIP size রাখুন। নিরাপত্তার জন্য browser-এ ZIP size সীমিত। Password আলাদা রাখুন।",
    ),
    recovery: t(
      "Correct the reported problem, then resume. Rollback checks the original copies before replacing anything. Do not discard a journal until the site is verified.",
      "সমস্যা ঠিক করে Resume দিন। Rollback আগে পুরোনো কপি যাচাই করবে। সাইট পরীক্ষা না করে journal মুছবেন না।",
    ),
  };
  async function api(action, data = {}) {
    const r = await fetch(cfg.api + (action ? "action" : "state"), {
      method: action ? "POST" : "GET",
      credentials: "same-origin",
      headers: { "X-WP-Nonce": cfg.nonce, "Content-Type": "application/json" },
      body: action ? JSON.stringify({ action, ...data }) : undefined,
    });
    const j = await r.json();
    if (!r.ok) throw Error(j.message || t("Request failed.", "অনুরোধ ব্যর্থ।"));
    return action ? j.result : j;
  }
  function message(value, error = false) {
    notice.className = "ssb-notice " + (error ? "is-error" : "");
    notice.textContent = value;
  }
  const choices = (
    selected,
    name = "component",
    available = Object.keys(components),
  ) =>
    available
      .map((key) =>
        check(name, key, components[key] || key, selected.includes(key)),
      )
      .join("");
  function guide() {
    const steps = [
      [
        t("1. Check private storage", "১. ব্যক্তিগত storage"),
        t(
          "Open Health Check and run quick checks, then optionally scan the database. Resolve reported failures. Storage must be writable and outside every public web directory. Ask your host for a private absolute directory if automatic setup fails, then enter it in Settings.",
          "আগে Health Check-এর quick check ও প্রয়োজনে database scan চালান। দেখানো সমস্যা ঠিক করুন। Public folder-এর বাইরে writable directory লাগবে। Error হলে hosting support দিয়ে private folder বানিয়ে Settings-এ path দিন।",
        ),
        "overview",
      ],
      [
        t("2. Select what to protect", "২. অংশ বেছে নিন"),
        t(
          "Database contains posts, comments, users and settings. Uploads contains media. Plugins and Themes contain code. MU plugins and Other cover additional wp-content files. WordPress core and wp-config.php must be kept separately.",
          "Database-এ লেখা, মন্তব্য, users ও settings; Uploads-এ ছবি/ভিডিও; Plugins/Themes-এ code। Core ও wp-config.php আলাদা রাখতে হবে।",
        ),
        "overview",
      ],
      [
        t("3. Back up and download", "৩. ব্যাকআপ ও ডাউনলোড"),
        t(
          "Start your selected backup. Shared mode uses resumable compressed batches across a time window; Online mode uses one database snapshot. Normal post edits may continue. Avoid plugin/schema updates while it runs. The background worker continues after you close this page. Files have a separate capture window; download every part after completion.",
          "Shared mode ধাপে ধাপে compressed export নেয়; Online mode একক database snapshot নেয়। সাধারণ পোস্ট এডিট চালিয়ে যেতে পারেন। Plugin/schema update করবেন না। পেজ বন্ধ করলেও background worker কাজ করবে। Files-এর capture window আলাদা। শেষে সব ZIP নামান।",
        ),
        "backups",
      ],
      [
        t("4. Connect a cloud account (optional)", "৪. ক্লাউড যুক্ত করুন"),
        t(
          "Follow the provider steps in Cloud storage. The callback must match exactly, including HTTPS, hostname and query parameters. Use your own client ID and secret. Authorize, then select the provider in Settings and test a small backup.",
          "Cloud storage-এর নির্দেশনা মানুন। HTTPS, hostname ও query-সহ callback হুবহু মেলান। নিজের client ID/secret দিন, অনুমতি দিন এবং Settings-এ provider বেছে ছোট ব্যাকআপ পরীক্ষা করুন।",
        ),
        "storage",
      ],
      [
        t("5. Set a schedule", "৫. সময়সূচি"),
        t(
          "Choose daily or another frequency. Retention controls local backup sets; cloud deletions are manual. WordPress cron depends on hosting/traffic. Ask your host for a server cron if scheduled jobs are delayed. Check the last successful backup.",
          "Daily বা পছন্দের সময় বেছে নিন। Retention local set-এর সংখ্যা; cloud নিজে মুছতে হবে। Cron না চললে hosting support-কে server cron চালু করতে বলুন।",
        ),
        "settings",
      ],
      [
        t("6. Test recovery", "৬. Restore পরীক্ষা"),
        t(
          "On staging, select a completed backup, choose components and type its full ID. Restore may change administrator credentials. Early-load drop-ins need a separate manual recovery plan and are rejected before automatic changes. If recovery stops, fix the cause and resume or roll back. For disaster recovery install fresh WordPress with the same database prefix and import all parts.",
          "Staging-এ backup বেছে পুরো ID লিখে restore করুন। পুরোনো administrator password লাগতে পারে। Early-load drop-in স্বয়ংক্রিয় restore-এ নিরাপত্তার জন্য আটকানো হয়; আলাদা পরিকল্পনা রাখুন। সমস্যা হলে Resume বা Roll back। সাইট হারালে একই table prefix দিয়ে WordPress ও plugin বসিয়ে সব ZIP import করুন।",
        ),
        "recovery",
      ],
    ];
    return `<section class="ssb-card"><h2>${t("Your recovery plan, step by step", "ধাপে ধাপে নিরাপদ ব্যাকআপ")}</h2><p>${t("Start locally. Connect cloud storage when you are ready. Always test a restore before relying on a backup.", "প্রথমে local backup নিন। পরে cloud যুক্ত করুন। নির্ভর করার আগে restore পরীক্ষা করুন।")}</p></section><div class="ssb-grid">${steps.map(([title, body, target]) => `<section class="ssb-card"><h2>${title}</h2><p>${body}</p><button type="button" class="button" data-tab="${target}">${t("Open this step", "এই ধাপে যান")}</button></section>`).join("")}</div>`;
  }
  function activity() {
    const j = state.active;
    if (!j)
      return `<div class="ssb-idle"><span>✓</span><strong>${t("No active operation", "কোনো কাজ চলছে না")}</strong><p>${t("Ready when you are.", "প্রস্তুত আছে।")}</p></div>`;
    return `<span class="ssb-status ${esc(j.status)}">${esc(j.status)}</span><p>${esc(j.message)}</p><progress value="${j.progress || 0}" max="100"></progress><p class="ssb-muted">${esc(j.phase)} · ${esc(j.id)}</p>${j.error ? `<div class="ssb-warning">${esc(j.error)}</div>` : ""}${j.next_attempt ? `<p>${t("Next retry", "পরের চেষ্টা")}: ${date(j.next_attempt * 1000)}</p>` : ""}${warning(j)}<div class="ssb-toolbar">${j.status === "failed" ? button(t("Resume safely", "আবার চালান"), "resume", j.id) : button(t("Run manually if stalled", "আটকে থাকলে ম্যানুয়ালি চালান"), "tick")}${button(t("Recover interrupted worker", "থেমে যাওয়া কাজ উদ্ধার"), "resume", j.id)}${button(t("Cancel", "বাতিল"), "cancel", j.id)}</div>`;
  }
  function healthPanel() {
    const h = state.health;
    const names = {
      "PHP and extensions": "PHP ও এক্সটেনশন",
      "PHP memory headroom": "অবশিষ্ট PHP memory",
      "Private storage": "Private storage",
      "Private storage and atomic writes": "Storage ও নিরাপদ লেখা",
      "Available backup space": "Host filesystem-এর জায়গা — account quota অজানা",
      "Database transfer limit": "Database transfer limit",
      "Archive encryption": "ব্যাকআপের এনক্রিপশন",
      "Online database engine": "Online database engine",
      "Worker dispatch": "Worker চালুর পরীক্ষা",
      "Background scheduling": "পেছনে কাজের সময়সূচি",
      "Unresolved operation": "অসমাপ্ত কাজ",
      "Detailed database scan not run": "বিস্তারিত database scan হয়নি",
      "Database enumeration": "Database table তালিকা",
      "Google connection": "Google সংযোগ",
      "Microsoft connection": "Microsoft সংযোগ",
    };
    const statuses = {
      pass: t("Passed", "পাস"),
      fail: t("Needs repair", "ঠিক করতে হবে"),
      warning: t("Review", "দেখুন"),
      info: t("Information", "তথ্য"),
    };
    return `<section class="ssb-card"><h2>${labels.health}</h2><p>${t("Check before backing up. Quick checks inspect this environment; the optional database scan examines one table per request, with a two-second size-query limit. A timed-out table stays unverified. No site data is deleted or repaired automatically.", "ব্যাকআপের আগে পরীক্ষা করুন। Quick check পরিবেশ দেখবে; বিস্তারিত scan প্রতি request-এ একটি table পরীক্ষা করবে, size query-তে দুই সেকেন্ড সীমা থাকবে। সময় পেরোলে সেটি যাচাইহীন দেখাবে। নিজে site data মুছবে বা বদলাবে না।")}</p><div class="ssb-toolbar">${button(t("Run quick check", "Quick check চালান"), "health_quick")}${button(t("Scan database too", "Database-ও scan করুন"), "health_deep")}${h?.status === "running" ? button(t("Continue database scan", "Database scan চালিয়ে যান"), "health_resume") : ""}</div><p class="ssb-muted">${t("Passing checks does not replace a staging restore, prove live cloud access or predict every hosting failure.", "Check পাস মানেই staging restore, live cloud access বা সব hosting সমস্যা যাচাই হয়েছে নয়।")}</p>${
      h
        ? `<p>${t("Last checked", "সর্বশেষ পরীক্ষা")}: ${date(h.updated_at)} · ${h.index}/${h.total} ${t("tables scanned", "table পরীক্ষা")} · ${h.status === "running" ? t("In progress; safe to continue after reload", "চলছে; reload-এর পর চালানো যাবে") : t("Check complete", "পরীক্ষা শেষ")}</p><div class="ssb-toolbar">${Object.entries(
            h.summary || {},
          )
            .map(
              ([k, n]) => `<span class="ssb-tag">${statuses[k]}: ${n}</span>`,
            )
            .join("")}</div>`
        : ""
    }</section>${(h?.checks || []).map((c) => `<section class="ssb-card"><span class="ssb-status ${c.status === "fail" ? "failed" : c.status === "pass" ? "complete" : ""}">${statuses[c.status]}</span><h3>${esc(bn ? names[c.title] || c.title : c.title)}</h3><p>${esc(c.detail)}</p><p><strong>${t("What to do", "করণীয়")}:</strong> ${esc(bn ? c.action_bn || c.action : c.action)}</p>${/storage|space/i.test(c.title) ? `<button type="button" class="button" data-tab="settings">${labels.settings}</button>` : /connection/i.test(c.title) ? `<button type="button" class="button" data-tab="storage">${labels.storage}</button>` : ""}</section>`).join("")}`;
  }
  function render() {
    root.removeAttribute("aria-busy");
    root.innerHTML = `<nav class="ssb-tabs" aria-label="${t("Backup workspace", "ব্যাকআপ মেনু")}">${Object.entries(
      labels,
    )
      .map(
        ([id, label]) =>
          `<button type="button" data-tab="${id}" class="${tab === id ? "is-active" : ""}" aria-current="${tab === id ? "page" : "false"}">${label}</button>`,
      )
      .join("")}</nav><div id="ssb-panel"></div>`;
    const panel = document.getElementById("ssb-panel");
    if (tab === "guide") {
      panel.innerHTML = guide();
      return;
    }
    if (tab === "health") {
      panel.innerHTML = healthPanel();
      return;
    }
    const help = `<section class="ssb-help"><p>${tips[tab]}</p><button type="button" class="button" data-tab="guide">${t("Step-by-step guide", "ধাপে ধাপে সহায়িকা")}</button></section>`;
    let html = "";
    if (tab === "overview") {
      const completed = state.jobs.filter(
        (j) => j.kind === "backup" && j.status === "complete",
      );
      html = `<div class="ssb-metrics"><div><span>${t("Verified backups", "যাচাইকৃত ব্যাকআপ")}</span><strong>${completed.length}</strong></div><div><span>${t("Host filesystem free (account quota unknown)", "Host filesystem ফাঁকা; account quota অজানা")}</span><strong>${bytes(state.storage.free_bytes)}</strong></div><div><span>${t("Last successful backup", "শেষ সফল ব্যাকআপ")}</span><strong class="ssb-small">${date(completed[0]?.created_at)}</strong></div></div>${state.storage.error ? `<div class="ssb-warning">${esc(state.storage.error)}</div>` : ""}${state.emergency ? `<div class="ssb-warning">${esc(state.emergency.error)}<p>${button(t("Dismiss notice", "বার্তাটি সরান"), "dismiss_notice")}</p></div>` : ""}${state.schedule_error ? `<div class="ssb-warning">${esc(state.schedule_error)}<p>${button(t("Dismiss notice", "বার্তাটি সরান"), "dismiss_notice", "schedule")}</p></div>` : ""}<div class="ssb-grid"><section class="ssb-card"><h2>${t("Create a backup", "ব্যাকআপ তৈরি করুন")}</h2><p><button type="button" class="button" data-tab="health">${t("Check health first", "আগে Health Check করুন")}</button></p><form id="ssb-create"><div class="ssb-choices">${choices(state.settings.components)}</div><p class="ssb-muted">${t("Shared hosting mode uses resumable compressed batches. Post edits may continue; data is captured over a time window. Choose Online mode when one transactional snapshot is required. Avoid plugin/schema updates.", "Shared hosting mode ছোট compressed ধাপে কাজ করে। পোস্ট এডিট চালু রাখা যাবে; এটি এক মুহূর্তের snapshot নয়। একক snapshot দরকার হলে Online mode নিন। Plugin/schema update করবেন না।")}</p><button type="submit" class="button button-primary" ${state.active ? "disabled" : ""}>${t("Back up selected components", "নির্বাচিত অংশের ব্যাকআপ নিন")}</button></form></section><section class="ssb-card"><h2>${t("Current operation", "বর্তমান কাজ")}</h2>${activity()}</section></div><section class="ssb-card"><h2>${t("Environment", "পরিবেশ")}</h2><p><code>${esc(state.storage.path)}</code></p><p>PHP ${esc(state.environment.php)} · WordPress ${esc(state.environment.wordpress)}</p><p>${t("Next scheduled run", "পরের নির্ধারিত কাজ")}: ${state.environment.next_scheduled ? date(state.environment.next_scheduled * 1000) : t("Manual only", "শুধু ম্যানুয়াল")}</p></section>`;
    } else if (tab === "backups") {
      html = `<section class="ssb-card"><h2>${labels.backups}</h2>${
        state.jobs
          .filter((j) => j.kind === "backup")
          .map(
            (j) =>
              `<article class="ssb-backup"><div><span class="ssb-status ${esc(j.status)}">${esc(j.status)}</span><h3>${date(j.created_at)}</h3><code>${esc(j.id)}</code><p>${(j.components || []).map((x) => components[x]).join(" · ")}</p><p>${j.files || 0} ${t("files", "ফাইল")} · ${bytes(j.bytes)} ${t("source files (before ZIP)", "ZIP-এর আগে নির্বাচিত ফাইল")} · ${bytes(Object.values(j.parts || {}).reduce((sum, part) => sum + (part.size || 0), 0))} ${t("recorded ZIP size", "তৈরির সময় ZIP size")} · ${j.local_parts_present || 0}/${Object.keys(j.parts || {}).length} ${t("local ZIPs present", "local ZIP আছে")}</p>${j.database_compressed_bytes != null ? `<p>${t("Database records", "Database records")}: ${bytes(j.database_export_bytes)} · gzip: ${bytes(j.database_compressed_bytes)}</p>` : ""}${j.error ? `<p class="ssb-warning">${esc(j.error)}</p>` : ""}${warning(j)}<div class="ssb-remote">${Object.entries(
                j.remote || {},
              )
                .map(
                  ([p, files]) =>
                    `<span class="ssb-tag">${esc(p)} · ${Object.values(files).every((x) => x.verification !== "size") ? t("Checksum confirmed", "checksum যাচাইকৃত") : t("Size only — local ZIP retained", "শুধু size — local ZIP রাখা হয়েছে")}</span>`,
                )
                .join(
                  "",
                )}</div></div><div class="ssb-backup-actions">${(j.downloads || []).map((d) => `<a class="button" href="${esc(d.url)}">${t("Download", "ডাউনলোড")} ${esc(d.name.match(/part-(\d+)/)?.[1] || "ZIP")}</a>`).join("")}${j.cloud_status ? `<p>${t("Cloud","ক্লাউড")}: ${esc(j.cloud_status.status)} ${esc(j.cloud_status.error || j.cloud_status.message || "")}</p>` : ""}${j.status === "complete" ? button(t("Upload / retry cloud","ক্লাউডে পাঠান / আবার চেষ্টা"), "retry_upload", j.id) + button(t("Restore selected components", "নির্বাচিত অংশ ফেরান"), "restore", j.id) + button(t("Verify archives", "ZIP যাচাই"), "verify", j.id) : ""}${j.status === "failed" ? button(t("Resume", "চালু করুন"), "resume", j.id) : ""}${button(t("Delete local copy", "local কপি মুছুন"), "delete", j.id)}</div></article>`,
          )
          .join("") || `<p>${t("No backups yet.", "এখনো ব্যাকআপ নেই।")}</p>`
      }</section><section class="ssb-card"><h2>${t("Import a backup", "ব্যাকআপ import")}</h2><form id="ssb-import"><label>${t("New or unfinished import", "নতুন বা অসমাপ্ত import")}<select name="resume_id"><option value="">${t("New import", "নতুন import")}</option>${state.jobs
        .filter((j) => j.status === "uploading")
        .map((j) => `<option value="${esc(j.id)}">${esc(j.id)}</option>`)
        .join(
          "",
        )}</select></label><p>${t("Select all original parts. To resume, choose the unfinished import and select the same files again.", "সব মূল ZIP বাছুন। Resume করতে অসমাপ্ত import এবং আগের ফাইলগুলো আবার বেছে নিন।")}</p><input type="file" name="archives" accept=".zip,application/zip" multiple required><label>${t("Archive password, if encrypted", "Encrypted হলে password")}${input("password", "", "password")}</label><button class="button" type="submit">${t("Upload & verify ZIP parts", "ZIP আপলোড ও যাচাই")}</button><p id="ssb-upload-progress" aria-live="polite"></p></form><div id="ssb-restore-panel"></div></section>`;
    } else if (tab === "storage") {
      html = `<div class="ssb-grid">${["google", "microsoft"]
        .map((p) => {
          const c = state.connections[p];
          return `<section class="ssb-card"><div class="ssb-card-heading"><h2>${p === "google" ? "Google Drive" : "Microsoft OneDrive"}</h2><span class="ssb-tag">${c.connected ? t("Connected", "সংযুক্ত") : t("Not connected", "সংযুক্ত নয়")}</span></div>${c.error ? `<p class="ssb-warning">${esc(c.error)}</p>` : ""}<details><summary>${t("Application setup instructions", "App তৈরির নির্দেশনা")}</summary>${p === "google" ? `<ol><li>${t("In Google Cloud, enable Google Drive API.", "Google Cloud-এ Drive API চালু করুন।")}</li><li>${t("Google Auth Platform → Clients → create Web application. Add the exact callback below to Authorized redirect URIs, not JavaScript origins.", "Google Auth Platform → Clients-এ Web application বানান। নিচের callback Authorized redirect URIs-এ দিন।")}</li><li>${t("Configure Audience and consent. Testing apps may have 7-day refresh tokens; follow Google publishing requirements for regular use.", "Audience ও consent দিন। Testing-এ token ৭ দিনে শেষ হতে পারে; নিয়মিত ব্যবহারে Google-এর publishing শর্ত মানুন।")}</li><li>${t("Save client ID/secret below, then authorize. Keep parent as root for automatic folder creation.", "Client ID/secret সেভ করে অনুমতি দিন। Parent root রাখলে নিজে folder বানাবে।")}</li></ol><a href="https://developers.google.com/identity/protocols/oauth2/web-server" target="_blank" rel="noopener noreferrer">Google OAuth documentation</a>` : `<ol><li>${t("Register your own application in a Microsoft Entra directory you can administer. A personal Microsoft account alone may not have portal access.", "নিজের পরিচালনাযোগ্য Entra directory-তে app বানান। শুধু personal account দিয়ে portal access নাও থাকতে পারে।")}</li><li>${t("Choose account types that include your personal/work OneDrive. Add the callback below as a Web redirect.", "Personal/work account অনুযায়ী type বেছে callback Web redirect হিসেবে দিন।")}</li><li>${t("Create a client secret and copy its Value, not its ID. Request delegated Files.ReadWrite and offline_access.", "Client secret-এর Value কপি করুন, ID নয়। Delegated Files.ReadWrite ও offline_access দিন।")}</li><li>${t("Save credentials, authorize and renew secrets before they expire.", "Credentials সেভ করে অনুমতি দিন, মেয়াদ শেষের আগে secret নবায়ন করুন।")}</li></ol><a href="https://learn.microsoft.com/en-us/entra/identity-platform/quickstart-register-app" target="_blank" rel="noopener noreferrer">Microsoft application registration</a>`}</details><form class="ssb-cloud" data-provider="${p}"><label>${t("OAuth client ID", "OAuth client ID")}${input("client_id", c.client_id)}</label><label>${t("Client secret — blank keeps the saved secret", "Client secret — ফাঁকা রাখলে আগেরটি থাকবে")}${input("client_secret", "", "password")}</label>${p === "google" ? `<label>${t("Parent folder ID (root is default)", "Parent folder ID (default root)")}${input("parent", c.parent || "root")}</label>` : `<label>${t("Tenant: common, consumers, organizations or tenant ID", "Tenant: common, consumers, organizations বা ID")}${input("tenant", c.tenant || "common")}</label>`}<label>${t("Redirect/callback URI — copy exactly", "Redirect/callback URI — হুবহু কপি করুন")}<input readonly value="${esc(c.callback)}"></label><button type="submit" class="button">${t("Save application", "App সেভ করুন")}</button></form><div class="ssb-toolbar"><a class="button button-primary" href="${esc(c.connect_url)}">${t("Authorize", "অনুমতি দিন")} ${p === "google" ? "Google Drive" : "OneDrive"}</a>${c.connected ? button(t("Disconnect", "সংযোগ বিচ্ছিন্ন"), "disconnect", p) : ""}</div></section>`;
        })
        .join("")}</div>`;
    } else if (tab === "settings") {
      const s = state.settings;
      html = `<section class="ssb-card"><h2>${t("Backup preferences", "ব্যাকআপ পছন্দ")}</h2><form id="ssb-settings"><h3>${t("Scheduled components", "নিয়মিত ব্যাকআপের অংশ")}</h3><div class="ssb-choices">${choices(s.components)}</div><div class="ssb-fields"><label>${t("Capture mode", "ব্যাকআপ পদ্ধতি")}<select name="backup_mode">${Object.entries({shared:t("Shared hosting — resumable (recommended)","Shared hosting — ধাপে ধাপে (প্রস্তাবিত)"),online:t("Online — one database snapshot","Online — একক database snapshot")}).map(([v,l])=>`<option value="${v}" ${s.backup_mode===v?"selected":""}>${l}</option>`).join("")}</select></label><label>${t("Online mode engine", "Online mode engine")}<select name="database_engine">${Object.entries({auto:t("Auto (recommended)","Auto (প্রস্তাবিত)"),native:t("Native client required","Native client আবশ্যক"),php:t("PHP fallback","PHP fallback")}).map(([v,l])=>`<option value="${v}" ${s.database_engine===v?"selected":""}>${l}</option>`).join("")}</select></label><p class="ssb-muted">${t("Shared mode resumes completed compressed batches and uses short transactions; concurrent changes may produce a rolling view. Online mode captures one InnoDB snapshot and needs a persistent worker. Auto/Native/PHP applies only to Online mode.","Shared mode সম্পন্ন compressed ধাপ থেকে আবার চলে; পরিবর্তিত ডেটা সময়জুড়ে নেওয়া হয়। Online mode একক snapshot নেয় এবং দীর্ঘ সময় worker চালু থাকতে হয়। Auto/Native/PHP শুধু Online mode-এর জন্য।")}</p><label>${t("Frequency", "সময়সূচি")}<select name="schedule">${Object.entries(
        {
          manual: t("Manual only", "ম্যানুয়াল"),
          hourly: t("Hourly", "প্রতি ঘণ্টা"),
          twicedaily: t("Twice daily", "দিনে দুবার"),
          daily: t("Daily", "প্রতিদিন"),
          ss_backup_weekly: t("Weekly", "সাপ্তাহিক"),
        },
      )
        .map(
          ([v, l]) =>
            `<option value="${v}" ${s.schedule === v ? "selected" : ""}>${l}</option>`,
        )
        .join(
          "",
        )}</select></label><label>${t("Local retention (sets)", "Local retention (set)")}${input("retention", s.retention, "number")}</label><label>${t("ZIP part target (MiB; a large file gets its own part)", "ZIP size (MiB; বড় ফাইল আলাদা part-এ থাকবে)")}${input("part_mb", s.part_mb, "number")}</label><label>${t("Notification email", "নোটিফিকেশনের email")}${input("notify_email", s.notify_email, "email")}</label><label class="ssb-wide">${t("Private storage directory", "Private storage path")}${input("storage_path", s.storage_path)}</label><label class="ssb-wide">${t("Exclude paths relative to wp-content (one per line)", "wp-content থেকে বাদ দেওয়া path (প্রতি লাইনে একটি)")}<textarea name="exclude" rows="4">${esc(s.exclude.join("\n"))}</textarea></label></div><label>${t("AES-256 archive password — blank keeps current", "AES-256 password — ফাঁকা রাখলে আগেরটি")}${input("backup_password", "", "password")}</label>${check("clear_archive_password", "1", t("Disable encryption for future backups", "ভবিষ্যতের encryption বন্ধ করুন"), false)}<h3>${t("Cloud destinations", "ক্লাউড গন্তব্য")}</h3>${check("destination", "google", "Google Drive", s.destinations.includes("google"))}${check("destination", "microsoft", "OneDrive", s.destinations.includes("microsoft"))}<p>${t("Size-only cloud copies keep their local ZIP. Retention warnings appear in the library.", "শুধু size যাচাইকৃত cloud copy হলে local ZIP থাকবে। Retention warning ব্যাকআপে দেখা যাবে।")}</p><button class="button button-primary" type="submit">${t("Save preferences", "পছন্দ সেভ করুন")}</button></form></section>`;
    } else {
      html = `<section class="ssb-card"><h2>${t("Recovery journals", "Recovery journal")}</h2>${
        state.jobs
          .filter((j) => j.kind === "restore")
          .map(
            (j) =>
              `<article class="ssb-backup"><div><span class="ssb-status ${esc(j.status)}">${esc(j.status)}</span><h3>${esc(j.phase)}</h3><code>${esc(j.id)}</code><p>${esc(j.message)}</p>${j.error ? `<p class="ssb-warning">${esc(j.error)}</p>` : ""}${warning(j)}</div><div class="ssb-backup-actions">${j.rollback_available ? button(t("Roll back to pre-restore data", "আগের তথ্য ফিরিয়ে আনুন"), "rollback", j.id) : ""}${j.status === "failed" ? button(t("Resume", "আবার চালান"), "resume", j.id) : ""}${button(t("Discard recovery journal", "Journal মুছুন"), "discard", j.id)}</div></article>`,
          )
          .join("") ||
        `<p>${t("No recovery journals.", "কোনো journal নেই।")}</p>`
      }<p>${t("Uninstall preserves archives and recovery journals. Keep passwords, database credentials and WordPress core separately.", "Uninstall-এ backup ও journal রাখা থাকে। Password, database credentials ও WordPress core আলাদা রাখুন।")}</p></section>`;
    }
    panel.innerHTML = help + html;
  }
  async function refresh() {
    state = await api();
    render();
    schedule();
  }
  function schedule() {
    clearTimeout(timer);
    if (state.active?.status === "running")
      timer = setTimeout(async () => {
        if (busy) {
          schedule();
          return;
        }
        busy = true;
        try {
          await refresh();
        } catch (e) {
          message(e.message, true);
          schedule();
        } finally {
          busy = false;
        }
      }, 1800);
  }
  root.addEventListener("click", async (e) => {
    const nav = e.target.closest("[data-tab]");
    if (nav) {
      tab = nav.dataset.tab;
      render();
      return;
    }
    const el = e.target.closest("[data-action]");
    if (!el || busy) return;
    const action = el.dataset.action,
      id = el.dataset.id;
    if (action === "restore") {
      const j = state.jobs.find((j) => j.id === id);
      document.getElementById("ssb-restore-panel").innerHTML =
        `<form id="ssb-restore" data-id="${id}" class="ssb-restore"><h3>${t("Restore selected data", "নির্বাচিত তথ্য ফেরান")}</h3><div class="ssb-choices">${choices(j.components, "restore_component", j.components)}</div><p class="ssb-warning">${t("This replaces site data and may change logins. Test on staging and keep a current backup.", "বর্তমান তথ্য ও login বদলাতে পারে। Staging-এ পরীক্ষা ও বর্তমান backup রাখুন।")}</p><label>${t("Type the complete backup ID", "পুরো backup ID লিখুন")}${input("confirmation")}</label><button class="button button-primary" type="submit">${t("Validate & start restore", "যাচাই ও restore শুরু")}</button></form>`;
      document
        .getElementById("ssb-restore-panel")
        .scrollIntoView({ block: "center" });
      return;
    }
    if (
      ["delete", "discard", "rollback", "cancel", "disconnect"].includes(
        action,
      ) &&
      !confirm(
        t(
          "Proceed with this operation? Deletion/discard is permanent. Rollback replaces current data with the pre-restore snapshot.",
          "এই কাজ করবেন? Delete/discard স্থায়ী। Rollback বর্তমান তথ্যের বদলে restore-এর আগের তথ্য বসাবে।",
        ),
      )
    )
      return;
    busy = true;
    try {
      if (["health_quick", "health_deep", "health_resume"].includes(action)) {
        tab = "health";
        state.health =
          action === "health_resume"
            ? state.health
            : await api("health_start", { deep: action === "health_deep" });
        render();
        while (state.health?.status === "running" && tab === "health") {
          state.health = await api("health_step", { id: state.health.id });
          if (tab === "health") render();
          await new Promise((resolve) => setTimeout(resolve, 20));
        }
        message(
          state.health?.status === "complete"
            ? t(
                "Health check complete. Review the findings and suggested actions.",
                "Health Check শেষ। ফল ও করণীয় দেখুন।",
              )
            : t(
                "Database scan paused. Use Continue to resume.",
                "Scan থামানো আছে। Continue দিয়ে চালান।",
              ),
        );
      } else if (action === "verify") {
        const j = state.jobs.find((j) => j.id === id);
        for (const part of Object.keys(j.parts))
          await api("verify", { id, part });
        message(t("Archive checks passed.", "ZIP যাচাই সফল।"));
      } else {
        await api(action, { id, provider: id });
        await refresh();
      }
    } catch (e) {
      message(e.message, true);
    } finally {
      busy = false;
    }
  });
  root.addEventListener("submit", async (e) => {
    e.preventDefault();
    if (busy) return;
    busy = true;
    const form = e.target,
      fd = new FormData(form),
      submit = form.querySelector("[type=submit]");
    if (submit) submit.disabled = true;
    try {
      if (form.id === "ssb-create") {
        await api("backup", { components: fd.getAll("component") });
        await refresh();
        message(t("Backup started.", "ব্যাকআপ শুরু হয়েছে।"));
      } else if (form.id === "ssb-settings") {
        const settings = Object.fromEntries(fd);
        settings.components = fd.getAll("component");
        settings.destinations = fd.getAll("destination");
        await api("settings", { settings });
        await refresh();
        message(t("Preferences saved.", "পছন্দ সেভ হয়েছে।"));
      } else if (form.classList.contains("ssb-cloud")) {
        await api("cloud_config", {
          provider: form.dataset.provider,
          config: Object.fromEntries(fd),
        });
        await refresh();
        message(
          t(
            "Application saved. Authorize the provider next.",
            "App সেভ হয়েছে। এবার অনুমতি দিন।",
          ),
        );
      } else if (form.id === "ssb-restore") {
        await api("restore", {
          id: form.dataset.id,
          components: fd.getAll("restore_component"),
          confirmation: fd.get("confirmation"),
        });
        tab = "overview";
        await refresh();
        message(t("Restore preflight started.", "Restore যাচাই শুরু হয়েছে।"));
      } else if (form.id === "ssb-import") {
        const files = [...form.querySelector("[type=file]").files];
        const { id } = fd.get("resume_id")
          ? { id: fd.get("resume_id") }
          : await api("import_start", {
              count: files.length,
              password: fd.get("password"),
            });
        const chunkSize = Math.max(16384, Number(cfg.chunkSize) || 1048576);
        for (const file of files) {
          const old = await api("import_status", { id, name: file.name });
          if (old.received > file.size)
            throw Error(
              t(
                "This file differs from the original import.",
                "আগের import-এর সঙ্গে file মিলছে না।",
              ),
            );
          for (
            let offset = old.received;
            offset < file.size;
            offset += chunkSize
          ) {
            let failure;
            for (let attempt = 0; attempt < 3; attempt++) {
              try {
                const body = new FormData();
                Object.entries({
                  _wpnonce: cfg.importNonce,
                  id,
                  name: file.name,
                  offset,
                  total: file.size,
                }).forEach(([k, v]) => body.set(k, v));
                body.set(
                  "chunk",
                  file.slice(offset, offset + chunkSize),
                  "chunk.bin",
                );
                const r = await fetch(cfg.importUrl, {
                  method: "POST",
                  credentials: "same-origin",
                  body,
                });
                const j = await r.json();
                if (!r.ok || !j.success)
                  throw Error(j.data?.message || "Import failed");
                failure = null;
                break;
              } catch (e) {
                failure = e;
                if (attempt < 2)
                  await new Promise((r) => setTimeout(r, 1000 * (attempt + 1)));
              }
            }
            if (failure) throw failure;
            document.getElementById("ssb-upload-progress").textContent =
              file.name +
              " — " +
              Math.min(
                100,
                Math.round((100 * (offset + chunkSize)) / file.size),
              ) +
              "%";
          }
        }
        await api("import_finish", { id });
        tab = "overview";
        await refresh();
        message(
          t(
            "ZIP parts uploaded. Integrity verification is running.",
            "ZIP আপলোড হয়েছে। যাচাই চলছে।",
          ),
        );
      }
    } catch (e) {
      message(e.message, true);
    } finally {
      busy = false;
      if (submit?.isConnected) submit.disabled = false;
    }
  });
  refresh().catch((e) => message(e.message, true));
})();
