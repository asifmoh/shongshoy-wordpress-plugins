<?php
defined('ABSPATH') || exit;

final class SHAI_Replies {
    const OPTION = 'shai_prepared_replies';
    const MAX_ROWS = 101;
    public static function defaults() {
        return array(
            'identity' => array('patterns'=>"তোমার নাম কি\nতোমার নাম কী\nআপনার নাম কি\nতুমি কে\nআপনি কে\nনিজের পরিচয় দাও\nwhat is your name\nwho are you", 'bn'=>'আমি সংশয় AI, একটি পরীক্ষামূলক কৃত্রিম বুদ্ধিমত্তা। সংশয় ডট কমের প্রকাশিত প্রবন্ধ ও গবেষণার বিষয়ে আপনাকে সাহায্য করতে পারি। আমার সক্ষমতা সীমিত এবং ভুল হতে পারে। আপনার প্রশ্নটি বলুন।', 'en'=>'I am Shongshoy AI, an experimental AI assistant for published Shongshoy articles and research. My capabilities are limited and I can make mistakes. What would you like to ask?'),
            'site_profile' => array(
                'patterns'=>"সংশয় ডট কম কি ধরণের ওয়েবসাইট\nসংশয় ডট কম কী ধরনের ওয়েবসাইট\nসংশয় কি ধরনের ওয়েবসাইট\nসংশয় কী ধরনের ওয়েবসাইট\nসংশয় ডটকম কী ধরনের সাইট\nসংশয় ডট কম সম্পর্কে বলো\nসংশয় ডট কম সম্পর্কে বলুন\nসংশয় ডট কম কী\nসংশয় কী নিয়ে কাজ করে\nwhat is shongshoy\nwhat is shongshoy.com\nwhat kind of website is shongshoy\nwhat kind of website is shongshoy.com\nwhat is shongshoy about\nwhat is shongshoy.com about\ntell me about shongshoy.com",
                'mode'=>'phrase',
                'bn'=>'সংশয় ডট কম যুক্তি, তথ্য ও প্রমাণভিত্তিক আলোচনা ও গবেষণার একটি ওয়েবসাইট, যেখানে ধর্ম, দর্শন, বিজ্ঞান, ইতিহাস, সমাজ ও মানবাধিকার বিষয়ে প্রবন্ধ ও সমালোচনামূলক বিশ্লেষণের পাশাপাশি জ্ঞানকোষ ও রেফারেন্স লাইব্রেরি রয়েছে।',
                'en'=>'Shongshoy.com is a site for reasoned, evidence-based inquiry, with articles on religion, philosophy, science, history, society and human rights, alongside a knowledge base and reference library.',
            ),
            'greeting' => array('patterns'=>"হ্যালো\nহাই\nনমস্কার\nসালাম\nআসসালামু আলাইকুম\nhello\nhi\nhey", 'bn'=>'স্বাগতম। সংশয়ের প্রবন্ধ বা কোনো গবেষণার বিষয় নিয়ে কী জানতে চান?', 'en'=>'Welcome. What would you like to explore in Shongshoy articles or research?'),
            'thanks' => array('patterns'=>"ধন্যবাদ\nঅনেক ধন্যবাদ\nthanks\nthank you", 'bn'=>'আপনাকে স্বাগতম। আরও কোনো প্রশ্ন থাকলে বলুন।', 'en'=>'You are welcome. Feel free to ask another question.'),
            'goodbye' => array('patterns'=>"বিদায়\nবিদায়\nbye\ngoodbye", 'bn'=>'ভালো থাকুন। আবার কোনো প্রশ্ন নিয়ে ফিরে আসবেন।', 'en'=>'Take care. Come back whenever you have another question.'),
            'wellbeing' => array('patterns'=>"কেমন আছো\nকেমন আছ\nকেমন আছেন\nhow are you", 'bn'=>'আমি সাহায্য করার জন্য প্রস্তুত। আমার মানুষের মতো অনুভূতি নেই, তবে আপনার প্রশ্ন বুঝে উত্তর দেওয়ার চেষ্টা করি।', 'en'=>'I am ready to help. I do not have human feelings, but I try to understand your questions and respond usefully.'),
            'help' => array('patterns'=>"তুমি কি করতে পারো\nআপনি কি করতে পারেন\nকিভাবে প্রশ্ন করব\nকীভাবে প্রশ্ন করব\nwhat can you do\nhelp", 'bn'=>'সংশয়ের প্রকাশিত প্রবন্ধ থেকে প্রাসঙ্গিক তথ্য খুঁজে ব্যাখ্যা, তুলনা ও সীমিত পর্যালোচনা করতে পারি। নির্দিষ্ট বিষয়, ব্যক্তি বা প্রবন্ধের লিংক দিয়ে প্রশ্ন করুন। তথ্য না পেলে অনুমান না করে জানানো উচিত।', 'en'=>'I can find and explain relevant passages in published Shongshoy articles, compare evidence and provide bounded reviews. Ask a specific question or provide a site article link. Missing evidence should be acknowledged, not guessed.'),
            'reading' => array('patterns'=>"তুমি কি অনলাইন থেকে প্রবন্ধ পড়তে পারো\nতুমি কি অনলাইন থেকে প্রবন্ধ পড়তে পারো\nতুমি কি লিংক পড়তে পারো\nতুমি কি ওয়েবসাইট পড়তে পারো\ncan you read online articles\ncan you browse the web\ncan you read links", 'bn'=>'আমি সংশয়ের সূচিবদ্ধ প্রকাশিত প্রবন্ধ থেকে তথ্য নিতে পারি। এই সাইটের নির্দিষ্ট প্রবন্ধের লিংক দিলে সেটি শনাক্ত করে পড়ার চেষ্টা করি; না পারলে জানাই। ইচ্ছেমতো অন্য ওয়েবসাইট ব্রাউজ করার ব্যবস্থা নেই। দীর্ঘ লেখার পূর্ণ পর্যালোচনার সীমা রয়েছে।', 'en'=>'I use indexed published Shongshoy articles. If you provide a site article URL, I try to resolve and read that article and say when I cannot. I do not freely browse other websites. Full reviews of long articles have limits.'),
            'learning' => array('patterns'=>"তুমি কি শিখতে পারো\nতুমি কি নিজে নিজে শেখো\ndo you learn from our conversation", 'bn'=>'প্রতিটি কথোপকথনে আমার মডেল নিজে থেকে নতুন করে প্রশিক্ষিত হয় না। আপনার অনুমতিতে জমা দেওয়া মতামত ও প্রশ্ন–উত্তর প্রশাসক পর্যালোচনা করে ভবিষ্যৎ উন্নয়নে ব্যবহার করতে পারেন।', 'en'=>'My model is not retrained automatically by each conversation. With your permission, submitted questions, answers and feedback can be reviewed by administrators for future improvements.'),
            'privacy' => array('patterns'=>"আমার প্রশ্ন কি সংরক্ষণ করা হয়\nআমার প্রশ্ন কি সংরক্ষণ করা হয়\nআমার তথ্য কি নিরাপদ\ndo you store my questions\nwhat about privacy", 'bn'=>'চ্যাট চালাতে সীমিত সময়ের কথোপকথন স্মৃতি ব্যবহার হয়। আলাদা review permission এবং প্রশ্ন পাঠানোর সময় আপনার নির্দিষ্ট সম্মতি থাকলেই প্রশ্ন–উত্তরের রিভিউ রেকর্ড রাখা হয়। প্রশ্ন ও প্রয়োজনীয় প্রবন্ধের অংশ নির্বাচিত AI পরিষেবায় পাঠানো হতে পারে। ব্যক্তিগত বা গোপন তথ্য না দেওয়াই ভালো।', 'en'=>'Chat uses temporary conversation memory. Review records require separate review permission and your explicit consent when sending that question. Questions and relevant article excerpts may be sent to the selected AI service. Avoid sharing confidential personal information.'),
            'accuracy' => array('patterns'=>"তোমার সব উত্তর কি সঠিক\nতুমি কি ভুল করতে পারো\nare your answers always correct\ncan you make mistakes", 'bn'=>'আমি ভুল করতে পারি। বিশেষ করে সংখ্যা, উদ্ধৃতি, অনুবাদ ও ইতিহাসের দাবি মূল উৎসের সঙ্গে মিলিয়ে দেখুন। কোনো ভুল দেখলে নির্দিষ্ট অংশটি জানালে সংশোধনের চেষ্টা করব।', 'en'=>'I can make mistakes. Check numbers, quotations, translations and historical claims against the original sources. Point out a specific error so I can try to correct it.'),
            'human' => array('patterns'=>"তুমি কি মানুষ\nare you human\nare you a bot", 'bn'=>'আমি মানুষ নই; আমি সংশয় AI নামের কৃত্রিম বুদ্ধিমত্তাভিত্তিক সহকারী।', 'en'=>'I am not human. I am an AI assistant called Shongshoy AI.'),
            'language' => array('patterns'=>"তুমি কোন ভাষায় কথা বলো\nতুমি কোন ভাষায় কথা বলো\nwhich languages do you speak", 'bn'=>'এই চ্যাটে বাংলা ও ইংরেজি উত্তর দেওয়ার ব্যবস্থা রয়েছে। আপনার প্রশ্নের ভাষা অনুসারে উত্তর দেওয়ার চেষ্টা করি।', 'en'=>'This chat supports Bengali and English responses. I try to answer in the language of your question.'),
        );
    }
    public static function normalize($text) { $text=str_replace(array('য়','ড়','ঢ়'),array('য়','ড়','ঢ়'),$text);$text=preg_replace('/[?!।.,:;“”"\x{2019}]+/u',' ',trim($text));$text=function_exists('mb_strtolower')?mb_strtolower($text,'UTF-8'):strtolower($text);return trim(preg_replace('/\s+/u',' ',$text)); }
    public static function all() {
        $rows = self::defaults(); $saved = get_option(self::OPTION,array());
        foreach(array_slice(is_array($saved)?$saved:array(),0,self::MAX_ROWS,true) as $id=>$row) { if((isset($rows[$id])||count($rows)<self::MAX_ROWS) && is_array($row) && is_string($row['patterns']??null) && is_string($row['bn']??null) && is_string($row['en']??null) && strlen($row['patterns'])<=12000 && strlen($row['bn'])<=12000 && strlen($row['en'])<=12000) $rows[$id]=$row; }
        return $rows;
    }
    public static function modes() {
        return array('exact'=>'Exact only', 'words'=>'Same words, any order', 'phrase'=>'Same words + polite wrappers');
    }
    public static function html($answer) {
        $tags=array_fill_keys(array('p','br','strong','b','em','i','del','h1','h2','h3','h4','h5','h6','ul','li','blockquote','pre','code','hr','table','thead','tbody','tr','th','td'),array());
        $tags['a']=array('href'=>true,'title'=>true);$tags['ol']=array('start'=>true);
        $answer=wp_kses($answer,$tags,array('http','https'));
        if(class_exists('WP_HTML_Tag_Processor')){
            $html=new WP_HTML_Tag_Processor($answer);
            while($html->next_tag('a')){if(!self::safe_link($html->get_attribute('href')))$html->remove_attribute('href');}
            return $html->get_updated_html();
        }
        if(class_exists('DOMDocument')){
            $old=libxml_use_internal_errors(true);$doc=new DOMDocument();
            try{$doc->loadHTML('<?xml encoding="UTF-8"><html><body>'.$answer.'</body></html>',LIBXML_NONET);foreach($doc->getElementsByTagName('a')as$link)if(!self::safe_link($link->getAttribute('href')))$link->removeAttribute('href');$result='';foreach($doc->getElementsByTagName('body')->item(0)->childNodes as$node)$result.=$doc->saveHTML($node);return $result;}
            finally{libxml_clear_errors();libxml_use_internal_errors($old);}
        }
        $tags['a']=array('title'=>true);return wp_kses($answer,$tags,array('http','https'));
    }
    private static function safe_link($url) {
        if(!is_string($url)||!preg_match('~^(?:https?://|/(?!/)|#)~i',$url))return false;
        $parts=wp_parse_url($url);return is_array($parts)&&!isset($parts['user'])&&!isset($parts['pass']);
    }
    private static function tokens($text) {
        if(!preg_match('/^[\p{L}\p{M}\p{N} ]+$/u',$text))return array();
        $words=explode(' ',$text);
        // Do not reorder negations, contrast or relational/comparison questions.
        if(count($words)>18||array_intersect($words,array('না','নয়','নয়','নেই','কিন্তু','বরং','ছাড়া','চেয়ে','বনাম','no','not','never','without','but','than','versus','vs')))return array();
        return $words;
    }
    private static function bag($words) { sort($words,SORT_STRING);return implode("\n",$words); }
    private static function core($text) {
        $prefixes=array('could you please','would you please','can you please','দয়া করে','দয়া করে','আমাকে বলুন','আমাকে বলো','please','হ্যালো','আচ্ছা','একটু');
        $suffixes=array('দয়া করে','দয়া করে','বলুন','বলো','please','thanks');
        $removed=0;
        for($pass=0;$pass<4;++$pass){$changed=false;
            foreach($prefixes as$p)if(strpos($text,$p.' ')===0){$removed+=count(explode(' ',$p));$text=substr($text,strlen($p)+1);$changed=true;break;}
            foreach($suffixes as$p)if(substr($text,-strlen($p)-1)===' '.$p){$removed+=count(explode(' ',$p));$text=substr($text,0,-strlen($p)-1);$changed=true;break;}
            if(!$changed)break;
        }
        return $removed<=4?$text:'';
    }
    public static function match($question,$lang) {
        $none=array('answer'=>null,'row_id'=>null,'method'=>'ai','format'=>'markdown','reason'=>'no_match');
        if(!is_string($question)||strlen($question)>600||preg_match('~https?://~i',$question))return $none;
        $q=self::normalize($question);if($q==='')return $none;$rows=self::all();$exact=array();
        // Exact matches across every entry take precedence over any flexible match.
        foreach($rows as$id=>$row)foreach(explode("\n",$row['patterns'])as$p)if(trim($p)!==''&&$q===self::normalize($p)){
            if($id==='site_profile'&&!empty($row['disabled']))continue;
            if(!empty($row['disabled']))return array_merge($none,array('reason'=>'disabled_exact'));
            $exact[$id]='exact';
        }
        $hits=$exact;
        if(!$hits){$words=self::tokens($q);$core=self::core($q);$core_words=self::tokens($core);
            foreach($rows as$id=>$row){$mode=$row['mode']??'exact';if(!empty($row['disabled'])||!in_array($mode,array('words','phrase'),true))continue;
                foreach(explode("\n",$row['patterns'])as$p){$p=self::normalize($p);$pattern=self::tokens($p);if(count($pattern)<2)continue;
                    if(count($words)===count($pattern)&&self::bag($words)===self::bag($pattern))$hits[$id]='word_order';
                    elseif($mode==='phrase'&&$core!==$q&&count($core_words)===count($pattern)&&self::bag($core_words)===self::bag($pattern))$hits[$id]='polite_phrase';
                }
            }
        }
        if(count($hits)>1)unset($hits['site_profile']);
        if(count($hits)!==1)return array_merge($none,array('reason'=>$hits?'ambiguous':'no_match'));
        $id=key($hits);$row=$rows[$id];$format=($row['format']??'markdown')==='html'?'html':'markdown';$answer=$row[$lang==='en'?'en':'bn'];
        if($format==='html')$answer=self::html($answer);
        if(trim($answer)==='')return array_merge($none,array('reason'=>'empty_answer'));
        return array('answer'=>$answer,'row_id'=>$id,'method'=>$hits[$id],'format'=>$format,'reason'=>'matched');
    }
    public static function answer($question,$lang) { return self::match($question,$lang)['answer']; }
    public static function revision() { return hash('sha256',serialize(get_option(self::OPTION,array()))); }
    public static function test() {
        SHAI_Service::guard('shai_replies_test',true);
        $q=isset($_POST['question'])&&is_string($_POST['question'])?sanitize_textarea_field(wp_unslash($_POST['question'])):'';
        if(!$q||strlen($q)>2000)wp_send_json_error(array('message'=>'Enter a question up to 2000 bytes.'),400);
        $language=SHAI_Search::language($q);$result=self::match($q,$language);$result['language']=$language;
        wp_send_json_success($result);
    }
    public static function page() {
        if(!current_user_can('manage_options')) return;
        echo '<div class="wrap shai-dashboard shai-replies"><h1>Prepared Replies</h1><form id="shai-replies-test" class="shai-control-form" action="'.esc_url(admin_url('admin-ajax.php')).'" method="post"><h2>Test Matching · Saved Replies</h2><input type="hidden" name="action" value="shai_replies_test">';wp_nonce_field('shai_replies_test','nonce');
        echo '<label for="shai-test-question">Question</label><textarea id="shai-test-question" name="question" class="large-text" rows="2" maxlength="600" required></textarea><p><button type="submit" class="button"><span class="dashicons dashicons-search" aria-hidden="true"></span> Test Matching</button></p><output id="shai-replies-result" role="status" aria-live="polite"></output></form>';
        echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="shai_replies_save"><input type="hidden" name="revision" value="'.esc_attr(self::revision()).'">';wp_nonce_field('shai_replies_save');
        $rows=self::all();$slot=count($rows);while(isset($rows['custom_'.$slot]))++$slot;if(count($rows)<self::MAX_ROWS)$rows['custom_'.$slot]=array('patterns'=>'','bn'=>'','en'=>'');
        foreach($rows as$id=>$row) { echo '<fieldset class="shai-reply-row"><legend>'.esc_html($id).'</legend><label><input type="checkbox" name="rows['.esc_attr($id).'][disabled]" value="1" '.checked(!empty($row['disabled']),true,false).'> Disabled</label>';
            foreach(array('mode'=>self::modes(),'format'=>array('markdown'=>'Text / Markdown','html'=>'Limited HTML'))as$key=>$choices){echo '<p><label>'.($key==='mode'?'Matching':'Answer format').' <select name="rows['.esc_attr($id).']['.$key.']">';foreach($choices as$value=>$label)echo '<option value="'.esc_attr($value).'" '.selected($row[$key]??($key==='mode'?'exact':'markdown'),$value,false).'>'.esc_html($label).'</option>';echo '</select></label></p>';}
            foreach(array('patterns'=>'Question variants, one per line','bn'=>'Bengali answer','en'=>'English answer')as$key=>$label) echo '<p><label>'.esc_html($label).'<textarea class="large-text" rows="3" maxlength="4000" name="rows['.esc_attr($id).']['.$key.']">'.esc_textarea($row[$key]).'</textarea></label></p>';echo '</fieldset>'; }
        echo '<input type="hidden" name="form_complete" value="1">';submit_button();echo '</form></div>';
    }
    public static function save() {
        if(!current_user_can('manage_options')) wp_die('Not authorized', '',array('response'=>403));check_admin_referer('shai_replies_save');
        if(($_POST['form_complete']??'')!=='1')wp_die('The form was incomplete. Nothing was saved. Check PHP input limits.');
        if(!is_string($_POST['revision']??null)||!hash_equals(self::revision(),$_POST['revision']))wp_die('Replies changed in another tab. Reload before saving. Nothing was overwritten.');
        $rows=isset($_POST['rows'])&&is_array($_POST['rows'])?wp_unslash($_POST['rows']):null;
        if(!$rows||count($rows)>self::MAX_ROWS) wp_die('Invalid replies: maximum '.self::MAX_ROWS.' entries.');$safe=array();
        foreach($rows as$id=>$row) { if(!is_string($id)||!is_array($row))wp_die('Invalid reply');foreach(array('patterns','bn','en')as$key)if(!isset($row[$key])||!is_string($row[$key])||strlen($row[$key])>12000)wp_die('Invalid reply text');if(!trim($row['patterns']))continue;
            if(empty($row['disabled'])&&(!trim($row['bn'])||!trim($row['en'])))wp_die('Both language answers are required for enabled replies.');
            $mode=$row['mode']??'exact';$format=$row['format']??'markdown';if(!is_string($mode)||!isset(self::modes()[$mode])||!in_array($format,array('markdown','html'),true))wp_die('Invalid matching or answer format.');
            $bn=$format==='html'?self::html($row['bn']):sanitize_textarea_field($row['bn']);$en=$format==='html'?self::html($row['en']):sanitize_textarea_field($row['en']);
            if(empty($row['disabled'])&&(!trim(wp_strip_all_tags($bn))||!trim(wp_strip_all_tags($en))))wp_die('Both answers need visible text.');
            $safe[sanitize_key($id)]=array('patterns'=>sanitize_textarea_field($row['patterns']),'bn'=>$bn,'en'=>$en,'mode'=>$mode,'format'=>$format,'disabled'=>empty($row['disabled'])?0:1);
        }
        if(!update_option(self::OPTION,$safe,false)&&get_option(self::OPTION)!==$safe)wp_die('Replies could not be saved');
        wp_safe_redirect(admin_url('admin.php?page=shongshoy-ai-replies'));exit;
    }
}
