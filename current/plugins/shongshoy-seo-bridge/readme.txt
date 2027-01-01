=== Shongshoy SEO Bridge ===
Contributors: shongshoy
Requires at least: 6.6
Requires PHP: 8.1
Tested up to: 7.2
Stable tag: 1.0.5
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

সংশয়ের বাংলা, ইংরেজি ও হিন্দি সংস্করণের টাইটেল, হোমপেজের বিবরণ ও শেয়ার ছবি নির্ধারণ করুন। খালি Jetpack SEO ফিল্ড পূরণ করুন এবং ছবি, ভিডিও ও অডিওর তথ্য যাচাই করুন।

== 1.0.3 থেকে 1.0.4 আপডেট ==

* প্রথমে কোনো ব্যাচ চালু থাকলে শেষ হতে দিন। আপনার বর্তমান প্লাগইন ও ডেটাবেইজের ব্যাকআপ রাখুন। Plugins → Add Plugin → Upload Plugin থেকে ZIP দিন। আগের কপি থাকলে Replace current with uploaded বেছে নিন। Jetpack-এর SEO Tools চালু রাখুন।
* Tools → SEO Bridge → Languages খুলুন। বাংলা, English ও हिन्दी ট্যাবে নমুনা দেখুন। হোমপেজে [site] - [tagline] এবং অন্য ছয় ধরনের পেজে [title] | [site] - [tagline] ডিফল্ট। [page] দিয়ে পৃষ্ঠা নম্বরের জায়গা ঠিক করা যায়। প্রথম পৃষ্ঠায় তা ফাঁকা থাকবে। টোকেনটি বাদ দিলে দ্বিতীয় পৃষ্ঠা থেকে স্বয়ংক্রিয়ভাবে পৃষ্ঠা নম্বর যুক্ত হবে।
* ডিফল্ট নাম ও ট্যাগলাইন
  বাংলা — সংশয় - চিন্তার মুক্তির আন্দোলন
  English — Shongshoy - A Movement for Freedom of Thought
  हिन्दी — संशय - विचारों की आज़ादी का आंदोलन
* হোমপেজ, প্রবন্ধ, পেজ, ট্যাগ ও বিভাগ, আর্কাইভ, জ্ঞানকোষের নিবন্ধ ও মতামতের জন্য আলাদা কাঠামো নির্বাচন করা যায়। টেমপ্লেটে একই টোকেন দুবার দেবেন না। হোমপেজে [site] এবং অন্যগুলোতে [title] আবশ্যক। প্রতিটি ভাষার ডিফল্ট আলাদা করে ফেরানো যায়। পরিবর্তনের পর সব ভাষার সেটিংস একসঙ্গে সংরক্ষণ করুন।
* আলাদা শেয়ার ছবি চাইলে প্রতিটি হোমপেজে সংশ্লিষ্ট ছবির পাবলিক HTTPS লিংক দিন। লিংক ফাঁকা থাকলে Jetpack-এর আগের ছবি থাকতে পারে। বিবরণ ফাঁকা রাখলেও আগের নিয়ম প্রযোজ্য। কোনো ছবি ডাউনলোড বা তৈরি করা হয় না। ট্যাগ ও বিভাগের নিজস্ব বিবরণ থাকলে সেটি রাখা হয়। লেখক, তারিখ, পোস্ট টাইপ ও বিবরণহীন ট্যাক্সোনমি আর্কাইভে ভাষাভিত্তিক বিবরণ তৈরি হয়।
* এই সুবিধা ডিফল্টভাবে চালু। শুধু ভাষাভিত্তিক টাইটেলের জন্য Scan, Fix বা Import চালাতে হবে না। এটি প্রকাশিত পেজে কাজ করে। Jetpack-এর নিজস্ব Title structure প্রিভিউ এক ভাষায় থাকতে পারে। জেটপ্যাকের সেটিংস, WordPress-এর মূল সাইটের নাম এবং পোস্টের সংরক্ষিত তথ্য বদলায় না। ব্যাচে খালি টাইটেল সংরক্ষণের জন্য আগের Settings-এ তিন ভাষার সংক্ষিপ্ত নাম আলাদাভাবে নির্ধারণ করা যায়।
* Jetpack-এ নিজে লেখা, পরে সম্পাদনা করা বা Rank Math থেকে আমদানি করা টাইটেল অগ্রাধিকার পায়। স্বয়ংক্রিয় টাইটেল ব্রিজের রেকর্ডের সঙ্গে মিললে তবেই নতুন ফরম্যাট প্রয়োগ হয়। একটি লেখার অনুবাদ অন্য ভাষার পোস্টে কপি করা হয় না। জ্ঞানকোষের নিজস্ব ভার্চুয়াল সূচিপাতার দায়িত্ব জ্ঞানকোষ প্লাগইনের।
* Language Core বা Polylang থেকে ভাষা নেওয়া হয়। ভাষা জানা না গেলে /en/ ও /hi/ প্রিফিক্স, লেখার ভাষা এবং মূল বাংলা সংস্করণ বিবেচনা করা হয়। তিন ভাষার বাইরের কোনো ভাষা প্লাগইন শনাক্ত করলে তার আগের আউটপুট রেখে দেওয়া হয়।
* সংশ্লিষ্ট WordPress ও Cloudflare পেজ ক্যাশ পরিষ্কার করুন। লগ আউট করা অবস্থায় /, /en/ ও /hi/ এবং নমুনা লেখা খুলে View Source-এ title, description, og:title, og:site_name, og:description ও canonical মিলিয়ে দেখুন। সার্চ ইঞ্জিন ও সোশ্যাল সেবার নিজস্ব ক্যাশ থাকতে পারে।
* আগের আউটপুট ফেরাতে Languages থেকে ভাষাভিত্তিক SEO বন্ধ করে সংরক্ষণ করুন এবং সংশ্লিষ্ট ক্যাশ পরিষ্কার করুন। পুরো সংস্করণ ফেরাতে ব্যাকআপ থেকে 1.0.3 পুনঃস্থাপন করুন। ব্যাচের Undo আলাদা সুবিধা।

== ঐচ্ছিক ব্যাচ ও মিডিয়া সুবিধা ==

১. ডেটাবেইজের সাম্প্রতিক ব্যাকআপ রাখুন। Jetpack 16.4 বা পরের সংস্করণে SEO Tools চালু রাখুন। অন্য SEO প্লাগিন চালু করে একই সঙ্গে আউটপুট দিলে কাজ বন্ধ থাকতে পারে।
২. Plugins → Add Plugin → Upload Plugin থেকে মূল ZIP আপলোড করে Activate করুন। সক্রিয় করার সঙ্গে সঙ্গে কোনো পোস্ট বদলাবে না।
৩. Tools → SEO Bridge → Overview থেকে All enabled types এবং Scan & preview বেছে Run চাপুন। এ ধাপে শুধু কাজের অবস্থা ও পর্যালোচনার জন্য আইডি রাখা হয়।
৪. Preview & review থেকে প্রস্তাব দেখুন। সংশয়, Shongshoy ও संशय নাম তিনটি Settings থেকে পরিবর্তন করা যায়। যে পোস্টে কোনো পরিবর্তন চান না, Media SEO খুলে সেটি বাদ দিন। হাতে নতুন কাস্টম টাইটেল বা বিবরণ দিতে Edit post থেকে Jetpack ব্যবহার করুন।
৫. Overview → Fix all missing SEO → Run। আলাদাভাবে Title, Description, Schema বা Import Rank Math text চালানো যায়। প্রথমবার চাইলে একটি পোস্টের ধরন বেছে পরীক্ষা করুন। স্ক্যানের পর কোনো পোস্ট বদলে গেলে লেখার সময় নতুন তথ্য আবার পড়া হবে।
৬. Settings থেকে প্রকাশ ও আপডেটের অটোমেশন এবং Image, video & audio SEO চালু করে Save settings চাপুন। এই দুই সুবিধা শুরুতে বন্ধ। তারপর Scan & preview চালিয়ে Alt text, Video ও Audio ফিল্টারে যেসব পোস্ট আছে সেগুলো যাচাই করুন।
৭. আগে থেকে ক্যাশ করা পৃষ্ঠায় পুরোনো তথ্য থাকলে সংশ্লিষ্ট WordPress ও Cloudflare পেজ ক্যাশ পরিষ্কার করুন। বাংলা, ইংরেজি ও হিন্দির প্রকৃত পাবলিক URL খুলে View Source-এ title, description, Article এবং ssb-media পরীক্ষা করুন। Google Rich Results Test-এ প্রাসঙ্গিক পেজগুলো পরীক্ষা করতে পারেন।

== কোন তথ্যের কী হবে ==

* সাধারণ পোস্ট, knowledgebase এবং opinion-এ খালি স্কিমায় article লেখা হয়। Pages-এর স্কিমা Jetpack-এর ডিফল্টে থাকে। FAQ নিজে থেকে বানানো হয় না। আগে থেকে বাছা FAQ অক্ষত থাকবে।
* শিরোনামে ভাষাভিত্তিক সাইটের নাম যুক্ত হয়। পুরোনো Rank Math-এর প্রতি-পোস্টের নিজস্ব লেখা থাকলে সেটি অগ্রাধিকার পায়। %title% বা %excerpt%–এর মতো অমীমাংসিত টেমপ্লেট সরাসরি কপি হয় না। সেটিংসের JSON প্রয়োজন নেই। পুরোনো তথ্য মুছে গেলে এই টুল তা উদ্ধার করতে পারবে না।
* বাংলা, ইংরেজি ও হিন্দির পরিচয় পোস্ট আইডি থেকে নেওয়া হয়। অনুবাদের URL ধরে অন্য পোস্টে কিছু লেখা হয় না। আলাদা Language Core না থাকলে সাইটের ভাষা ও লেখার অক্ষর থেকে অনুমান করা হয়।
* কাস্টম ডেসক্রিপশনের পরে অগ্রাধিকার পায় excerpt, সারসংক্ষেপ ও মূল লেখা। নতুন সারাংশে আনুমানিক ১৬৫ অক্ষরের মধ্যে বাক্য বা শব্দের শেষে থামার চেষ্টা হয়। অপর্যাপ্ত তথ্য, ভাষার অমিল বা ছোট বিদ্যমান বিবরণ পর্যালোচনার জন্য থাকতে পারে। লেখার অর্থ ও তথ্যগত নির্ভুলতা সম্পাদক যাচাই করবেন।
* নতুন অটোমেশন চালু থাকলে পোস্ট প্রকাশ বা আপডেটে ব্রিজের তৈরি সাধারণ ফিল্ড আবার তৈরি হতে পারে। আগে থেকে দেওয়া তথ্য, ব্রিজের লেখা পরে হাতে বদলানো বা মুছে ফেলা ফিল্ড এবং উদ্ধার করা Rank Math টেক্সট স্বয়ংক্রিয়ভাবে পুনর্লিখন করা হয় না। একই মান আবার হাতে সংরক্ষণ করলে আলাদা করে শনাক্ত করা সম্ভব নয়।
* প্রাইভেট, ড্রাফট, পাসওয়ার্ড, noindex, নির্দিষ্ট হোম/পোস্টস পেজ এবং শনাক্ত হওয়া Jetpack paywall বাদ যায়। আলাদা সদস্যপদ বা গোপন কনটেন্টের প্লাগিন থাকলে ওই পোস্টগুলো বাদ দিন অথবা shongshoy_seo_bridge_eligible ফিল্টার ব্যবহার করুন। Jetpack-এর indexing, llms.txt, sitemap, canonical বা পোস্টের মূল HTML বদলানো হয় না।

== ছবি, ভিডিও ও অডিও ==

* Media SEO সক্রিয় হলে নির্বাচিত ধরনের প্রকাশিত singular পাতায় চালু হবে। ছবির alt অনুপস্থিত হলে উপযুক্ত WP Media Library alt নেওয়া যায়। আগের alt এবং ইচ্ছাকৃত alt="" আলাদা রাখা হয়। কোনো ছবি নিজে দেখে AI বর্ণনা তৈরি করে না। ছবি অলংকার হলে Skip this item বেছে নিন।
* Preview & review → Media SEO থেকে ঐ লেখায় ব্যবহৃত ছবি বা ভিডিওর তথ্য দিন। একই ছবি অন্য লেখায় অন্য ভাষায় রাখা যায়। সেখানে নিজের লেখা দিলে সেটি শুধু ঐ পাতার আউটপুটে অগ্রাধিকার পাবে। মূল মিডিয়া ফাইল ও লাইব্রেরির ডেটা অক্ষত থাকবে। প্রাসঙ্গিক তথ্য থাকলে Jetpack-এর social image ট্যাগ সংশোধন হয়।
* YouTube, Vimeo, Nastikya iframe, HTML5 video/source, WordPress video/audio, MP4, WebM ও স্থানীয় অডিও শনাক্ত করা হয়। সাধারণ লিংক পর্যালোচনায় দেখা গেলেও প্লেয়ার হিসেবে রেন্ডার না হলে VideoObject হয় না। কিছু কাস্টম প্লেয়ার, JavaScript-এ পরে লোড হওয়া মিডিয়া, গ্যালারি ও শর্টকোডের ক্ষেত্রে স্ক্যান আর লাইভ আউটপুট ভিন্ন হতে পারে।
* ভিডিওর নাম, থাম্বনেইল ও প্রকাশের তারিখ লাগবে। Description ও duration দিলে আরও তথ্য পাওয়া যাবে। WordPress-এ রাখা ভিডিওর স্থানীয় upload date ব্যবহৃত হতে পারে। আগে প্রকাশিত হলে আসল প্রকাশের দিন দিন। YYYY-MM-DD অথবা সময় অঞ্চলসহ ISO 8601 ব্যবহার করুন। নামসহ অডিওতে AudioObject এবং বর্ণনাযুক্ত ছবিতে ImageObject তৈরি হতে পারে। অজানা তথ্য অনুমান করা হয় না।
* মিডিয়ার JSON-LD পৃষ্ঠার নিচে wp_footer-এ আসে। Jetpack Article ও অন্যান্য মূল SEO ট্যাগের দায়িত্বে থাকে। একই মিডিয়া পুনরাবৃত্তি হলে একবার রাখা হয়। মূল লেখায় সেই ধরনের স্কিমার উল্লেখ থাকলে নতুন করে দেওয়া হয় না। অন্য প্লাগিন বাইরে থেকে স্কিমা লিখলে shongshoy_seo_bridge_emit_media দিয়ে নির্দিষ্ট ধরন বাদ দিতে পারবেন।
* সার্ভারের কাজ সীমিত রাখতে প্রতি লেখায় মূল কনটেন্টের প্রথম ৬০টি আলাদা মিডিয়া, প্রথম ২০টি অনুপস্থিত inline alt-এর লাইব্রেরি অনুসন্ধান ও সর্বোচ্চ ২৪টি মিডিয়া নোডের সীমা আছে। Google ভিডিও ফলাফলের জন্য আলাদা ভিডিও দেখার পৃষ্ঠা সহায়ক। স্কিমা থাকলেই সার্চে বিশেষ ফলাফল নিশ্চিত হয় না।

== ঐচ্ছিক YouTube sync ==

অন্য সব কাজের জন্য কোনো API key লাগে না। YouTube Data API v3 চালু করা থাকলে সার্ভারের wp-config.php ফাইলে WordPress লোডের আগে নিজের সীমিত ব্যবহারের key সেট করতে পারেন।

define( 'SSB_YOUTUBE_API_KEY', 'YOUR_SERVER_API_KEY' );

Settings-এ YouTube sync চালু করে Overview → Sync YouTube metadata → Run চাপুন। এ কাজেই কেবল শনাক্ত করা YouTube আইডি Google-এর কাছে যায়, প্রতি অনুরোধে সর্বোচ্চ ৫০টি। পোস্টের মূল লেখা বা পাঠকের ব্রাউজার থেকে API key পাঠানো হয় না। Google-এর API quota প্রযোজ্য। ভিডিও প্রকাশ্য ও এমবেডের উপযোগী হলে তথ্য ২৫ দিন পর্যন্ত transient cache-এ থাকে। প্রয়োজন হলে আবার চালান। ক্যাশ মুছে গেলে হাতে দেওয়া তথ্য থাকবে। এই সুবিধা বন্ধ করলে ব্লগে ক্যাশের তথ্য ব্যবহার বন্ধ হয়। API key বা সার্ভারের লগ প্রকাশ্যে শেয়ার করবেন না।

ডকুমেন্টেশন
https://developers.google.com/youtube/v3/docs/videos/list
https://developers.google.com/youtube/v3/docs/videos
https://developers.google.com/search/docs/appearance/structured-data/video
https://developers.google.com/search/docs/appearance/video
https://developers.google.com/search/docs/appearance/google-images
https://jetpack.com/support/seo/

== কাজের অগ্রগতি ও রোলব্যাক ==

ট্যাব খোলা থাকলে স্বয়ংক্রিয় AJAX ব্যাচ চলে। ট্যাব বন্ধ করলে WP-Cron কাজ করবে যদি সাইটে Cron ঠিকমতো চলতে থাকে। একটি ব্যাচ সর্বোচ্চ ১২টি পোস্ট দেখে। WP-Cron বন্ধ ও বিকল্প scheduler অনুপস্থিত থাকলে Overview ট্যাব খোলা রাখুন। Pause, Resume, Stop ব্যবহার করা যায়। Stop আগের পরিবর্তন নিজে থেকে মুছে দেয় না।

Undo last bulk change সর্বশেষ পরিবর্তনকারী ব্যাচের এখনো অপরিবর্তিত ফিল্ড ফেরায়। Scan বা কোনো পরিবর্তন না করা রান সেই সুযোগ বাতিল করে না। অটোমেশন কোনো ফিল্ড পরে আপডেট করে থাকলে সেই ফিল্ডের জন্য Undo all generated fields ব্যবহার করতে হয়। দুটি রোলব্যাকেই অটোমেশন বন্ধ হয়। বর্তমান ফিল্ড আলাদা হলে সেটি রেখে দেওয়া হয়। পোস্টপ্রতি মিডিয়ার ম্যানুয়াল সেটিংস আলাদা। মিডিয়া বন্ধ করতে Settings ব্যবহার করুন।

নতুন ডেটাবেইজ টেবিল তৈরি হয় না। সর্বশেষ কাজের সীমিত রিপোর্ট, অপশন, নির্বাচিত মিডিয়ার নির্দেশনা এবং পরিবর্তিত পোস্টের রোলব্যাক ডেটা রাখা হয়। প্লাগিন নিষ্ক্রিয় করলে প্রকাশিত Jetpack ফিল্ড থাকে, মিডিয়ার অতিরিক্ত আউটপুট বন্ধ হয়। মুছে ফেলার আগে প্রয়োজনে রোলব্যাক চালান। PHP 8.1+, WordPress 6.6+ ও Jetpack 16.4+ প্রয়োজন।

== Changelog ==

= 1.0.5 =
* Align Jetpack article dates and sitemap dates with Core, including articles without images. Leave localized home URLs to Language Core when active.


= 1.0.4 =
* Add a Languages editor with 21 live title previews, three home descriptions, optional share images and per-language reset.
* Render localized titles and archive fallbacks through WordPress and Jetpack. Keep manual and imported titles, skip protected posts, and retain existing sitemap and media integrations.
* Align paginated home canonical and Open Graph URLs with the language route. Add Hindi to batch brand settings and use the plugin version in the admin header.

= 1.0.3 =
* Prefer a selected in-article photograph or matching title card over the default social header. Retain the featured image and preserve custom Jetpack tags. Title changes invalidate stored cards.

= 1.0.2 =
* Serve a flat index of active sitemap files at the legacy Search Console address. Prefer an article image over the site header for social previews.

= 1.0.1 =
* Support Hindi metadata and multilingual homepage URLs. Supply available article images within the existing Jetpack graph and normalize social image URLs.

= 1.0.0 =
প্রথম সংস্করণ।
