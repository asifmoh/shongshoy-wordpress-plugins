# Official references

Checked during implementation on 2026-11-04/05. Dashboard labels, permissions, API quotas and terms can change; consult the provider before launch.

- [WordPress REST authentication](https://developer.wordpress.org/rest-api/using-the-rest-api/authentication/)
- [WordPress cron scheduling](https://developer.wordpress.org/plugins/cron/understanding-wp-cron-scheduling/)
- [Meta Pages API posts](https://developers.facebook.com/docs/pages-api/posts/)
- [Meta Pages API getting started](https://developers.facebook.com/docs/pages-api/getting-started/)
- [Meta long-lived user tokens](https://developers.facebook.com/docs/facebook-login/guides/access-tokens/get-long-lived/)
- [Google web-server OAuth](https://developers.google.com/identity/protocols/oauth2/web-server)
- [YouTube resumable upload protocol](https://developers.google.com/youtube/v3/guides/using_resumable_upload_protocol)
- [YouTube videos.insert](https://developers.google.com/youtube/v3/docs/videos/insert)
- [YouTube videos.update](https://developers.google.com/youtube/v3/docs/videos/update)
- [YouTube commentThreads.list](https://developers.google.com/youtube/v3/docs/commentThreads/list)
- [YouTube comments.insert](https://developers.google.com/youtube/v3/docs/comments/insert)
- [YouTube comment moderation](https://developers.google.com/youtube/v3/docs/comments/setModerationStatus)
- [OpenAI text generation](https://developers.openai.com/api/docs/guides/text)
- [Claude Messages](https://platform.claude.com/docs/en/api/messages/create)
- [Ollama chat](https://docs.ollama.com/api/chat)

Some official Meta documentation requests returned HTTP 429 or were inaccessible. No unsupported browser/private endpoint fallback was used. The Page publishing flows therefore require particular attention in real authorized staging validation.
