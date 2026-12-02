# Shongshoy Polylang Core .17

১৪ নভেম্বর ২০২৬। ভিত্তি 3.8.7-shongshoy.16। Plugin basename ও option keys অপরিবর্তিত।

## রিভিউ ও পরিবর্তন

আগের Site Identity adapter ইচ্ছাকৃতভাবে admin/AJAX/REST-এ global WordPress নাম রাখত; Rank Math editor-এর variable map-এর জন্য আলাদা সংযোগ ছিল না। এছাড়া broad OpenGraph action-কে array filter হিসেবে ব্যবহার করায় site-name override কার্যকর হতো না। Final title-এর suffix ধরে বদলানো ম্যানুয়াল title-এর জন্যও ঝুঁকিপূর্ণ ছিল।

নতুন `shongshoy-site-identity-context.php` WordPress post/term language relationship থেকে ভাষা নেয়। `pll_current_language()` কেবল compatibility fallback। `shongshoy/site_identity/language` filter দিয়ে অন্য engine-ও context দিতে পারে। নতুন `shongshoy-rank-math-identity.php` আলাদা optional adapter: `%sitename%`/`%sitedesc%`, editor variable examples এবং আসল `og:site_name` value hook। Rank Math না থাকলেও core/identity কাজ করে।

Preview refresh শুধু Rank Math-এর preview UI actions ব্যবহার করে; saved title/description পরিবর্তন করে না। Confirmed language-choice event হলে preview বদলায়। Literal/manual title-এর suffix এবং WebPage schema headline আর অনুমান করে rewrite হয় না। Explicit description অক্ষত। প্রারম্ভিক boot-এ main query অনুপস্থিত থাকলে resolver নিরাপদ থাকে।

## পরীক্ষা

- পুরনো translation/browser/cloud/language switcher/logo/save/schema regression এবং নতুন independent-context suite; পৃথক result directory-তে ফল রাখা হয়েছে। সব PHP file lint করা হয়েছে।
- Polylang function/class ছাড়া native WordPress taxonomy adapter-এর 10টি assertion।
- স্থানীয় WordPress 7.1.2, PHP 8.5.10, MariaDB 12 এবং official WordPress.org package-এর Rank Math Free 1.0.282 দিয়ে 102টি integration assertion। বাংলা/ইংরেজি পোস্ট, পেইজ, KB, opposite current language, cached variable replacement, preview map, OG, schema ও manual metadata preservation।
- বাস্তব browser/frontend-এ 12টি bilingual template/literal page এবং তাদের 12টি editor preview; confirmed-language preview event-সহ মোট 25টি workflow check। Administrator language filter উল্টো দিয়েও post language অনুসৃত হয়েছে। Raw title/description metadata snapshot অপরিবর্তিত। Desktop-এ visible snippet dialog এবং mobile-এ responsive editor পরীক্ষা হয়েছে; Rank Math mobile layout-এ sidebar/modal viewport পরিবর্তনে বন্ধ হতে পারে।
- KB schema পরীক্ষার জন্য শুধু QA-তে Rank Math-এর KB article schema চালু করা হয়েছে। Plugin production settings-এ সেটি নিজে থেকে চালু করে না।
- ZIP replacement test ও settings/content/translation/permalink snapshot preservation আলাদা release verification-এ করা হয়। Production-এ কোনো deploy বা data migration করা হয়নি।

## স্বতন্ত্রতা ও সীমা

এটি আপনার Shongshoy-maintained GPL fork; বাইরে থেকে দ্বিতীয় Polylang plugin প্রয়োজন নেই। নতুন context/SEO অংশ নিজস্ব আলাদা module, কিন্তু এই release-এ পুরো multilingual engine নতুন করে লেখা হয়নি। বিদ্যমান Polylang-compatible APIs, taxonomy storage ও translation relationships ইচ্ছাকৃতভাবে রাখা হয়েছে, যাতে থিম, KB ও অন্য integrations না ভাঙে। Upstream src/vendor code অপরিবর্তিত।

বাস্তব user site, তার exact Rank Math/Pro version, অন্য page builder এবং PHP/WordPress-এর পুরো version matrix পরীক্ষা হয়নি। Google নিজের SERP site-name/title বেছে নিতে পারে; সঠিক HTML metadata মানেই সঙ্গে সঙ্গে search ফল বদলানোর নিশ্চয়তা নয়। Archive/term explicit-context replacement সমর্থিত, কিন্তু এই release-এর বাস্তব editor/browser coverage post/page/KB কেন্দ্রিক। Translation Worker ও Chat Worker পরিবর্তন করার প্রয়োজন নেই।
