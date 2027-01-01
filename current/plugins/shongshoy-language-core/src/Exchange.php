<?php
namespace Shongshoy\Languages;
defined('ABSPATH') || exit;

final class Exchange {
    public static function boot(): void {
        add_action('admin_menu',static function(){
            $page=add_submenu_page('slc-languages','Translation Import & Export','Import / Export','manage_options','slc-exchange',[self::class,'screen']);
            if ($page) add_action('load-'.$page,static function(){
                wp_enqueue_style('slc-desk',plugins_url('assets/admin.css',FILE),[],VERSION);
                wp_enqueue_style('slc-exchange',plugins_url('assets/exchange.css',FILE),['slc-desk'],VERSION);
                wp_enqueue_script('slc-files',plugins_url('assets/files.js',FILE),[],VERSION,true);
                wp_enqueue_script('slc-exchange',plugins_url('assets/exchange.js',FILE),['slc-files'],VERSION,true);
                wp_add_inline_script('slc-exchange','window.slcTransfer='.wp_json_encode([
                    'nonce'=>wp_create_nonce('slc_exchange'),'url'=>admin_url('admin-ajax.php'),
                    'bn'=>str_starts_with(get_user_locale(),'bn'),'site'=>home_url('/'),
                ],JSON_HEX_TAG).';','before');
            });
        },15);
        add_action('wp_ajax_slc_exchange',[self::class,'handle']);
    }

    private static function queue(string $type,int $before): array {
        global $wpdb;
        Translation::check(isset(Translation::types()[$type]),'Select an enabled post type.');
        Translation::check(isset(Store::languages(true)['bn'],Store::languages(true)['en']),'Enable Bengali and English first.');
        $table=Store::table();
        $fallback=Store::main()==='bn'?' OR a.object_id IS NULL':'';
        $where=$before>0?$wpdb->prepare(' AND p.ID<%d',$before):'';
        $rows=$wpdb->get_results($wpdb->prepare("SELECT p.ID,p.post_title,p.post_date,p.post_modified FROM $wpdb->posts p
            LEFT JOIN $table a ON a.kind='p' AND a.object_id=p.ID
            LEFT JOIN $table b ON b.kind='p' AND b.family=a.family AND b.lang='en'
            WHERE p.post_type=%s AND p.post_status='publish' AND p.post_password=''
            AND (a.lang='bn'$fallback) AND b.object_id IS NULL $where ORDER BY p.ID DESC LIMIT 200",$type));
        Translation::check(!$wpdb->last_error,'Cannot read the language index.');
        $out=[];
        $caps=get_post_type_object($type)->cap;
        $canAll=current_user_can($caps->edit_others_posts) && current_user_can($caps->edit_published_posts);
        foreach ($rows as $item) {
            if (!$canAll && !current_user_can('edit_post',$item->ID)) continue;
            $out[]=['id'=>(string)$item->ID,'title'=>$item->post_title,'date'=>$item->post_date,'modified'=>$item->post_modified];
        }
        return ['rows'=>$out,'next'=>count($rows)===200?(int)end($rows)->ID:0];
    }

    private static function history(string $batch): array {
        global $wpdb;
        if ($batch==='') {
            $items=$wpdb->get_results($wpdb->prepare("SELECT m.meta_value AS batch, COUNT(*) AS n,
                MAX(p.post_date) AS last_date, SUM(CASE WHEN p.post_status='draft' THEN 1 ELSE 0 END) AS drafts
                FROM $wpdb->postmeta m JOIN $wpdb->posts p ON p.ID=m.post_id
                WHERE m.meta_key=%s GROUP BY m.meta_value ORDER BY MAX(p.ID) DESC LIMIT 50",Translation::BATCH),ARRAY_A);
            Translation::check(!$wpdb->last_error,'Cannot read history.');
            return array_values(array_filter($items,static fn($a)=>wp_is_uuid($a['batch'],4)));
        }
        Translation::check(wp_is_uuid($batch,4),'Invalid batch.');
        $items=$wpdb->get_results($wpdb->prepare("SELECT p.ID,p.post_title,p.post_status FROM $wpdb->postmeta m
            JOIN $wpdb->posts p ON p.ID=m.post_id WHERE m.meta_key=%s AND m.meta_value=%s ORDER BY p.ID ASC",
            Translation::BATCH,$batch));
        Translation::check(!$wpdb->last_error,'Cannot read batch.');
        $out=[];
        foreach ($items as $item) {
            if (!current_user_can('edit_post',$item->ID)) continue;
            $receipt=get_post_meta($item->ID,Translation::STAMP,true);
            $out[]=['id'=>(int)$item->ID,'title'=>$item->post_title,'status'=>$item->post_status,
                'source'=>$receipt['source']??0,'by'=>$receipt['by']??0,'created'=>$receipt['created']??0,
                'edit'=>$item->post_status==='trash'?'':(string)get_edit_post_link($item->ID,'raw')];
        }
        return $out;
    }

    public static function run(array $input): array {
        Translation::check(current_user_can('manage_options'),'Administrator access required.');
        $op=$input['op']??'';
        $batch=$input['batch']??'';
        Translation::check(is_string($batch),'Invalid batch.');
        if ($op==='queue') return self::queue((string)($input['type']??''),(int)($input['before']??0));
        if ($op==='history') return self::history($batch);
        $rows=$input['rows']??null;
        Translation::check(is_array($rows) && array_is_list($rows) && count($rows)>0 && count($rows)<=10,'Expected 1–10 rows per request.');
        if ($op==='export') {
            $out=[];$size=0;
            foreach ($rows as $id) {
                $obj=Translation::export($id);
                $out[]=$obj;
                $size+=strlen($obj['source']['post_content']);
                if ($size>=2097152) break;
            }
            return $out;
        }
        Translation::check(in_array($op,['preview','import','undo'],true),'Unknown operation.');
        $job=static function()use($rows,$op,$batch){
            $out=[];
            foreach ($rows as $item) {
                try {
                    Translation::check(is_array($item),'Invalid item.');
                    if ($op==='undo') {
                        Translation::check(is_int($item['id']??null),'Invalid draft ID.');
                        $out[]=Translation::undo($item['id'],$batch);
                        continue;
                    }
                    $r=$item['record']??null;
                    Translation::check(is_array($r),'Invalid record.');
                    $out[]=$op==='preview'?Translation::preview($r):Translation::create($r,(string)($item['token']??''),$batch);
                } catch (\Throwable $e) {
                    $out[]=['state'=>'error','message'=>$e instanceof \RuntimeException?$e->getMessage():'Processing failed. Recheck the file and batch history.'];
                }
            }
            return $out;
        };
        return $op==='preview'?$job():Translation::locked($job);
    }

    public static function handle(): void {
        if (!current_user_can('manage_options') || !check_ajax_referer('slc_exchange','nonce',false))
            wp_send_json_error('Permission denied or session expired. Reload this page.',403);
        try {
            Translation::check(($_SERVER['REQUEST_METHOD']??'')==='POST','Use POST.');
            $raw=isset($_POST['payload'])&&is_string($_POST['payload'])?wp_unslash($_POST['payload']):'';
            Translation::check(strlen($raw)<=12*1024*1024,'Request too large.');
            $data=json_decode($raw,true,128,JSON_THROW_ON_ERROR);
            Translation::check(is_array($data),'Invalid request.');
            $result=self::run($data);
        } catch (\Throwable $e) {
            wp_send_json_error($e instanceof \RuntimeException?$e->getMessage():'Invalid request or server error.',400);
        }
        wp_send_json_success($result);
    }

    public static function screen(): void {
        if (!current_user_can('manage_options')) return;
        $bn=str_starts_with(get_user_locale(),'bn');
        $t=static fn($en,$local)=>esc_html($bn?$local:$en);
        $types=Translation::types();
        $default=isset($types['knowledgebase'])?'knowledgebase':'post';
        ?>
        <div class="wrap slc-desk" id="slcx">
         <div class="slc-banner"><div><span>SHONGSHOY &nbsp; / &nbsp; <?= esc_html(VERSION) ?></span>
         <h1><?= $t('Translation Import & Export','অনুবাদ Import ও Export') ?></h1></div>
         <a href="<?= esc_url(admin_url('admin.php?page=slc-languages')) ?>">বাংলা &nbsp; → &nbsp; English</a></div>
         <?php if (!isset(Store::languages(true)['bn'],Store::languages(true)['en'])): ?>
         <p class="notice notice-warning inline"><?= $t('Enable Bengali and set English to Preparing or Live in Languages.','Languages থেকে বাংলা চালু করুন। English-কে Preparing বা Live করুন।') ?></p>
         <?php endif; ?>
         <nav class="tabs">
          <button type="button" data-tab="import">Import</button>
          <button type="button" data-tab="export">Export</button>
          <button type="button" data-tab="history"><?= $t('History','ইতিহাস') ?></button>
         </nav>
         <div class="feedback" aria-live="polite"><strong id="sx-status"></strong><progress hidden id="sx-progress"></progress>
         <button hidden class="button" id="sx-pause"><?= $t('Pause','বিরতি') ?></button></div>
         <section class="slc-panel" id="sx-import">
          <h2><?= $t('Create linked English drafts','সংযুক্ত ইংরেজি খসড়া তৈরি করুন') ?></h2>
          <p><?= $t('Choose one batch JSON, multiple files or a ZIP. Preview checks each source before any draft is created. Existing translations are skipped.','অনেক পোস্টের একটি JSON, একাধিক ফাইল বা ZIP বাছুন। Preview-তে মূল পোস্ট মিলিয়ে দেখুন। আগে থেকেই সংযুক্ত অনুবাদ বাদ যাবে।') ?></p>
          <div class="picker"><input type="file" id="sx-files" multiple accept=".json,.txt,.zip,.tsv">
          <button class="button" id="sx-preview"><?= $t('Check & preview','যাচাই ও প্রিভিউ') ?></button></div>
          <p id="sx-summary"></p>
          <div id="sx-previewbox" hidden>
           <div class="tools"><button class="button button-primary" id="sx-create"><?= $t('Create selected drafts','নির্বাচিত খসড়া তৈরি করুন') ?></button>
           <button class="button" id="sx-report"><?= $t('Download report','রিপোর্ট ডাউনলোড') ?></button></div>
           <div id="sx-review"></div>
          </div>
          <details><summary><?= $t('Formats, limits and resuming a batch','ফাইলের ধরন, সীমা ও পুনরায় শুরু') ?></summary>
          <p><?= $t('Use the Export template. Keep the source ID and hash. Fill translation fields only. An empty post_slug is generated from the English title. Standalone TXT needs a source ID, title and optional excerpt. Select the matching TSV alongside older TXT files.','Export-এর JSON-এ source_id ও hash রেখে translation পূরণ করুন। post_slug খালি রাখলে ইংরেজি শিরোনাম থেকে তৈরি হবে। শুধু কোডের TXT হলে ID, শিরোনাম ও প্রযোজ্য ক্ষেত্রে excerpt দিন বা সঙ্গে পুরোনো TSV বাছুন।') ?></p>
          <p><?= $t('Use trusted files. Limit 128 MiB of input per selection and 8 MiB per body. Server limits may be lower. After a reload, select the same file and preview again. Completed links will be skipped.','বিশ্বস্ত ফাইল ব্যবহার করুন। একবারে ১২৮ MiB, প্রতি পোস্টের মূল লেখা ৮ MiB পর্যন্ত। সার্ভারের সীমা কম হতে পারে। রিলোড হলে একই ফাইল আবার যাচাই করুন। তৈরি হয়ে যাওয়া জোড়াগুলো বাদ যাবে।') ?></p>
          </details>
         </section>
         <section class="slc-panel" hidden id="sx-export">
          <h2><?= $t('Bengali posts awaiting English translation','ইংরেজি অনুবাদ বাকি থাকা বাংলা পোস্ট') ?></h2>
          <p><?= $t('Published posts without a password or an English link. Choose articles for one editable JSON. Select the newest matches or tick individual rows.','পাসওয়ার্ড ও ইংরেজি সংযোগবিহীন প্রকাশিত পোস্ট। একটি JSON-এ নিতে পছন্দের লেখাগুলো নির্বাচন করুন।') ?></p>
          <div class="tools"><select id="sx-type" aria-label="Post type">
          <?php foreach ($types as $key=>$name): ?><option value="<?= esc_attr($key) ?>" <?= selected($default,$key,false) ?>><?= esc_html($name) ?></option><?php endforeach; ?>
          </select><button class="button" id="sx-load"><?= $t('Refresh list','তালিকা আনুন') ?></button>
          <input type="search" id="sx-search" placeholder="<?= esc_attr($bn?'শিরোনাম বা ID':'Title or ID') ?>">
          <button class="button button-primary" id="sx-download" disabled><?= $t('Export selected JSON','নির্বাচিত পোস্ট Export') ?></button></div>
          <div class="tools">
          <label for="sx-first"><?= $t('Select first','প্রথম') ?></label>
          <input type="number" min="1" max="5000" value="30" id="sx-first">
          <button class="button" id="sx-pick"><?= $t('Select newest matches','টি সাম্প্রতিক লেখা বাছুন') ?></button>
          <button class="button" id="sx-clear"><?= $t('Clear selection','নির্বাচন বাতিল') ?></button>
          <div id="sx-total"></div></div><div id="sx-queue"></div>
         </section>
         <section class="slc-panel" hidden id="sx-history">
          <h2><?= $t('Recent import batches','সাম্প্রতিক Import') ?></h2>
          <p><?= $t('Last 50 batches with retained posts. Undo moves only unmodified, linked drafts to Trash and disconnects them. Edited and published posts are kept.','পোস্ট আছে এমন সর্বশেষ ৫০টি ব্যাচ। Undo শুধু অপরিবর্তিত সংযুক্ত খসড়াকে ট্র্যাশে পাঠিয়ে সংযোগ সরাবে। সম্পাদিত বা প্রকাশিত পোস্ট থাকবে।') ?></p>
          <div id="sx-batches"></div><div id="sx-detail"></div>
         </section>
        </div>
        <?php
    }
}
