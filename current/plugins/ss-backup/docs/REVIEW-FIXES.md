# নোট করা সমস্যার নিষ্পত্তি — SS Vault 1.1.0

২০২৬-১১-১৬। পূর্বের D01–D16 রিভিউয়ের ভিত্তিতে বাস্তব source পরিবর্তন ও disposable QA হয়েছে। নিচের “সীমা” কোনো বাস্তব account/host পরীক্ষা হয়ে গেছে এমন দাবি নয়।

| ID | পরিবর্তন ও যাচাই |
| --- | --- |
| D01 | Nested callback RFC3986 encoding; Google/Microsoft real WordPress start-handler round-trip tests। Console-এ একই client-এর exact callback operator-কেই register করতে হবে। |
| D02 | Request-ভিত্তিক ছোট batch, mandatory second source verification, 4 MiB segmented data। 256 MiB database / 48 MiB PHP export পাস। Writes pause করতে হবে; cross-request atomic transaction দাবি নেই। |
| D03 | Trigger preflight এবং TRIGGER visibility privilege check; trigger/unsupported schema থাকলে fail। Trigger/routine/event automatic recovery সমর্থিত নয়। |
| D04 | Undo SHA-256 স্থায়ীভাবে সংরক্ষণ; rollback copy নষ্ট হলে আটকায়। Protected temporary replacement-এ commit-এর আগে bytes যাচাই। পুরোনো hash-বিহীন journal upgrade-এর আগে resolve করতে হবে। |
| D05 | Manual Resume-এ provider exclusion reset; repaired sole-provider বাস্তবে পুনরায় চেষ্টা হয়। |
| D06 | Payload fetch-এর আগে byte-length probe, memory-aware batches, heartbeat/stale recovery, fatal shutdown ও independent diagnostic। 48 MiB-তে intentional fatal ও successful resume পরীক্ষা। |
| D07 | Early-load drop-in automatic restore-এর আগে reject। Other deselect করে host-specific manual recovery দরকার; MU guard দিয়ে এর মিথ্যা সুরক্ষা দাবি নেই। |
| D08 | Durable MU activation plan; সব final entrypoint আগে guarded অবস্থায় বসে, তারপর marker clear; strict-types/namespaced ও interrupted recovery tests। |
| D09 | Browser part/file/verification/download capacity limit ও CLI পথ। বৃহৎ single-file/native ZIP operation মাঝপথে chunked হয়েছে এমন দাবি নেই। |
| D10 | Private/download/target volume space checks, rollback estimate, visible database datadir estimate ও remote-volume warning। Host quota/remote volume guarantee নয়; full physical disk-fault matrix বাকি। |
| D11 | Journal failure-এ independent DB diagnostic, fixed last-resort log, stale/fatal recovery এবং caught failure-এ durable checkpoint reload। |
| D12 | Private stable directory listing এবং byte cursor; mutation detection। Unreadable file ঠিক করে Resume-এ সেটি বাদ যায় না—regression পাস। Writes pause প্রয়োজন। |
| D13 | manifest নয়, সব job/recovery record storage-path guard-এ গণনা; inactive journal orphan হতে বাধা। |
| D14 | Settings/OAuth config/final callback একই worker lock; app fingerprint থেকে volatile token বাদ। Concurrent lock ও consent fingerprint tests। |
| D15 | Quoted DDL literal আলাদা করে actual engine/feature validation; valid default/comment ও disguised unsupported engine tests। UTC TIMESTAMP round-trip ও caller session setting পুনরুদ্ধার। |
| D16 | Provider config decrypt failure provider-এ সীমাবদ্ধ; healthy second copy দিয়ে recovery পাস। |

অতিরিক্ত: default English/Bengali dashboard locale, top-level menu, ছয় ধাপের নির্দেশনা, glossy responsive design, warnings/next retry/last success/emergency দৃশ্যমান; বর্তমান cron/runtime options restore-এ সংরক্ষিত; size-only cloud confirmation-এ local ZIP রাখা হয়। Standalone runtime-এ পুরোনো Shongshoy plugin বা অন্য plugin-এর include/adapter/credentials নেই।

[পরীক্ষার ফল ও সীমা](VALIDATION.md) এবং [Recovery runbook](RECOVERY.md) পড়ুন। Live Google/Microsoft authorization/transfers, host/version matrix ও public directory approval এখনও করা হয়নি।

## 1.1.1 — একক বড় row এবং Health Check

1.1.0-এর 2 MiB hard cap ব্যবহারকারীর নতুন failure-এর কারণ; আগের 256 MiB পরীক্ষার প্রতিটি row 512 KiB হওয়ায় এটি ধরা পড়েনি। বাস্তব পুরোনো ZIP-এ পুনরুৎপাদিত failure-এর পর নতুন version একই job ID-তে Resume করে। নির্দিষ্ট 128 KiB threshold-এর ওপরে 64 KiB binary chunks ব্যবহার হয়; threshold memory-ভেদে বদলায় না, যাতে verification-এর representation স্থির থাকে।

Restore-এ chunk rows এবং cursor এক transaction-এ commit হয়; database-এর ভেতর checked reconstruction, NULL/empty/zero key, no-PK secondary index pairing এবং interrupted SQL recovery পরীক্ষা হয়েছে। 3/8/32/64 MiB values, বড় serialized option ও duplicate rows-এর SHA-256 মিলে restore/rollback হয়েছে। সর্বশেষ PHP peak export 36 MiB, restore 42 MiB; প্রতিটি worker 48 MiB/5 সেকেন্ডে চালানো। Database server-এর নিজস্ব max_allowed_packet/space/time সীমা এখনও প্রযোজ্য।

Health Check-এ quick পরিবেশ, private write, memory/space, password/AES, packet, cron ও saved-provider checks; optional per-table schema/largest-row scan, durable resume ও বাংলা/ইংরেজি করণীয়। Site data বা hosting setting নিজে বদলায় না। Live cloud access/সব ভবিষ্যৎ host failure নিশ্চিত করে না।


## V2 / D19 online-engine update

- Replaced the old 100-row/OFFSET/two-source-pass engine with native/PHP retained online snapshots. Removed the dead old exporter while retaining archive formats 1/2/3 readers.
- Added typed composite keyset paging, actual primary-index order, raw byte preservation, generated-column projection, signed asynchronous dispatch and administrator manual fallback. Dashboard Auto/PHP selection supports recovery without code edits.
- Added close-on-exec ownership, out-of-band cancellation, private native spooling and bounded restart attempts. Native read draining prevents abrupt client-output breakage observed in actual local server fault tests.
- Protected restore-index and row/checkpoint transactions from wpdb auto reconnect. Added packet-aware inserts and conversion of oversized normal rows to bounded recovery frames.
- Preserved current large runtime values, cron and authentication keys within the database. Strengthened the restore guard for frontend/admin/REST writes while keeping recovery controls available.
- Acceptance: 1.5 million representative rows with concurrent real post edits; exact restored SHA-256 and cross-table epoch agreement; 64 MiB values under 48 MiB PHP; SQL connection loss, native failure/SIGKILL/cancel, packet boundary, actual legacy releases, browser closure, fresh standalone lifecycle and official static checks. See VALIDATION.md for numbers and boundaries.

Cloudflare and file deduplication remain future optional adapters. The new core does not require a cloud account. No claim is made about real provider-account recovery or every hosting/version combination.
