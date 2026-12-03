# Shongshoy AI storage, architecture and cost

## Before and after

| Operation | 0.6.3 | 1.0.0 Cloudflare mode |
| --- | --- | --- |
| Original posts | WordPress | WordPress |
| Derived article content | Local extraction, staging and passage tables | Bounded Markdown objects in a private R2 bucket, versioned by post and content hash |
| Retrieval | MySQL terms and chunks queried on each RAG turn | Managed semantic and BM25 search. Worker filters obsolete revisions by D1 manifest before giving bounded passages to WordPress |
| Updates and deletions | Local WordPress cron rebuilds changed terms and passages | WordPress event outbox, cursor migration, versioned writes through Cloudflare Queues. AI Search applies staged source changes on scheduled or explicit sync |
| Generation | Origin PHP waits on the AI Worker | The browser dispatch path sends a short-lived encrypted single-use ticket to the Worker. An event stream returns progress and a signed completed result. WordPress checks the signed result against current public source records and finalizes the conversation |
| WordPress-authenticated operations | Roles, optional guest access, conversation, consent, settings and accounting | Same WordPress controls, with a small local manifest. Admin and compatibility proxy mode retain the previous synchronous protocol |
| Browser assets | Chat scripts loaded with the page | Launcher and existing styles load with the page. The Markdown renderer, citation scripts and chat runtime load on first opening |
| Legacy index allocation | The supplied estimates describe approximately 1.4 GiB total. A later estimate puts `wp_shai_chunks` itself at 1.2 GB | The migration manager measures current table allocation before and after cleanup. Production reduction and the 20 MiB target need a production measurement |

The interface renders answer text after final citation validation. It does not display unchecked provider token deltas. The normal WordPress browser route still performs access checks, bounded context assembly, citation checks, existing daily accounting and expiring transcript updates. The controlled Cloudflare-mode chat recorded zero SQL queries against the old index tables. The effective PHP time saving depends on remote retrieval latency, whether the browser direct path is enabled, and the cost of generation on the old path.

AI Search and D1 records lag independently. A current public WordPress row and matching submitted revision are required before a source is accepted. While a revision is awaiting synchronization, that version can temporarily disappear from chat. A remote outage yields an error and a brief circuit breaker. The search engine does not fail over to the old inverted index in Cloudflare mode.

## Cost estimates as of 29 November 2026

Cloudflare website Business and the developer services are separate cost considerations. Confirm the specific account's plan, current usage and any shared allowances before adding resources.

| Item | Included use or price | What to monitor |
| --- | --- | --- |
| AI Search | Billing published to start 1 December 2026. Monthly included amounts are 5M ingestion tokens, 10 GB-month storage, 1,000 semantic queries and 1,000 full-text queries. Published incremental prices are $0.75 per 1M ingestion tokens, $2 per GB-month, $0.75 per 1,000 hybrid/semantic queries and $0.10 per 1,000 full-text queries | Initial import tokens, revised files, indexed extraction size, query attempts |
| Worker | Published Workers Paid base rate $5/month, with 10M standard requests/month included. Workers Free publishes 100,000 requests/day and tighter CPU budgets | Worker requests, CPU time, large-article import |
| R2 Standard | 10 GB-month storage, 1M Class A requests and 10M Class B requests included monthly. Published additional storage $0.015/GB-month | Separate from AI Search extracted storage. Track manifest-size growth and reconciliation |
| D1 | A single small database uses lightweight manifest, active usage buckets and expiring replay IDs. Free limits include 5M rows read and 100,000 rows written daily | Read/write counts and storage, including shared account usage |
| Queues | 10,000 operations/day on Free and 1M/month included on Paid. Published Paid excess is $0.40 per 1M operations | Send, delivery, deletion and retry are separate operations |
| Workers AI | Published free allocation of 10,000 Neurons/day. Paid excess $0.011 per 1,000 Neurons. Model-specific unit rates vary | Prompt and output tokens, selected models, retries, daily Neurons |
| AI Gateway/provider | Relevant only when explicitly configured. Use current provider or Unified Billing rates | Provider credits, disabled automatic fallback, request logs and caching settings |

Example based on published rates. At 1,000 answered requests per month using Gemma 4 26B, 4,000 input tokens and 600 output tokens per request, generation has a **$0.58 gross list-rate estimate** before allocation, taxes, retries and other charges. At 5,000 hybrid requests, assuming the account's 1,000 included semantic requests remain available, AI Search query overage is approximately **$3.00**. An initial 8M ingestion-token import with all 5M included tokens available has an estimated **$2.25** ingestion overage. These are independent examples rather than a measured site bill. A full-text search may use the separate full-text allowance. Confirm how hybrid usage is charged in the account.

The template defaults to 50 search attempts per UTC day and 1,000 per UTC month. WordPress continues to enforce existing per-account and site daily inference limits, plus a configurable monthly site inference ceiling for Cloudflare mode, in the site's timezone. Both search and inference limits are request counts. Set model and context ceilings and monitor Cloudflare billing separately to control dollar spend.

AI Search lists limits of 100,000 files per Workers Free instance and 500,000 for Workers Paid hybrid indexes. The published limit for formats such as Markdown is conservatively treated as 4 MiB here. The plugin splits files well below that limit. The existing URL-scoped full article review has its own context window.

[AI Search pricing and limits](https://developers.cloudflare.com/ai-search/platform/limits-pricing/) · [Workers pricing](https://developers.cloudflare.com/workers/platform/pricing/) · [R2 pricing](https://developers.cloudflare.com/r2/pricing/) · [D1 pricing](https://developers.cloudflare.com/d1/platform/pricing/) · [Queues pricing](https://developers.cloudflare.com/queues/platform/pricing/) · [Workers AI pricing](https://developers.cloudflare.com/workers-ai/platform/pricing/) · [Gemma model rates](https://developers.cloudflare.com/ai/models/%40cf/google/gemma-4-26b-a4b-it/).
