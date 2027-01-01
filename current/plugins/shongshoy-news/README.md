# Shongshoy Newsroom 2.1.1

Shongshoy-এর জন্য পৃথক `shongshoy_news` post type, News archive, topic/region taxonomies, editorial metadata, isolated search এবং dedicated News sidebar।

## Single News behaviour

Single News post-এর article design plugin তৈরি করে না। এটি ColorMag-এর normal `single.php` flow অনুসরণ করে এবং active child theme-এর `template-parts/content-single.php` লোড করে। ফলে normal post-এর একই:

- title এবং meta markup
- featured image
- External Featured Image integration
- article typography ও block styles (normal post-এর `post`/`cm-post` CSS scope-সহ)
- share/print plugin hooks
- post navigation
- author box ও related-post hooks
- comments

ব্যবহৃত হয়।

Single News-এ শুধু দুটি পার্থক্য থাকে:

1. ডান sidebar-এ কেবল **সর্বশেষ সংবাদ** ও **সর্বাধিক পঠিত সংবাদ** থাকে। এই sidebar Single News-এ সবসময় সক্রিয়।
2. `About This Article` দেখানো হয় না; article content-এর শেষে **সংবাদ তথ্য** box দেখানো হয়।

## সংবাদ তথ্য

Editor-এর **সংবাদ তথ্য** metabox থেকে যোগ করা যায়:

- মূল উৎসের নাম ও URL
- ঘটনাস্থল
- ঘটনার তারিখ
- যাচাই/মামলার অবস্থা
- Breaking/Featured status

Frontend box-এ publication/updated date-সহ প্রযোজ্য তথ্য দেখানো হয়।

## External Featured Image

Plugin `ss_ext_fi_post_types` filter-এর মাধ্যমে child theme-এর existing External Featured Image module-এ `shongshoy_news` যোগ করে। আলাদা image system তৈরি করে না।

## View count

Public visitor-এর একটি News post view ১২ ঘণ্টার browser window-তে একবার গণনা হয়। Logged-in editor preview/view গণনা হয় না। এই count থেকে **সর্বাধিক পঠিত সংবাদ** তৈরি হয়। পর্যাপ্ত count না থাকলে latest News দিয়ে list পূরণ করা হয়।

## Theme overrides

Archive/search/taxonomy template override করতে active theme-এ ফাইল রাখুন:

```text
shongshoy-news/archive-news.php
shongshoy-news/search-news.php
shongshoy-news/taxonomy-news.php
```

Single template override সাধারণত প্রয়োজন নেই, কারণ plugin নিজেই theme-এর content-single template ব্যবহার করে।

## Archive sidebar setting

Settings-এর sidebar toggle শুধু News archive/search/taxonomy page-এ প্রযোজ্য। Single News-এর dedicated দুই-widget sidebar এটি বন্ধ করে না।
