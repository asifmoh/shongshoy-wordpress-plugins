<?php
namespace Shongshoy\Languages;
defined('ABSPATH') || exit;

final class Routes {
    private static ?string $original=null;
    private static ?string $current=null;
    public static function reset():void {self::$current=null;}

    public static function boot():void {
        add_action('switch_blog',[self::class,'reset'],2,0);
        add_filter('do_parse_request',[self::class,'strip'],PHP_INT_MAX);
        add_filter('request',[self::class,'restore'],PHP_INT_MIN);
        add_filter('query_vars',static function($vars){$vars[]='lang';return $vars;});
        add_filter('post_link',[self::class,'post'],99,2);
        add_filter('page_link',[self::class,'post'],99,2);
        add_filter('post_type_link',[self::class,'post'],99,2);
        add_filter('term_link',[self::class,'term'],99,2);
        add_filter('posts_where',[self::class,'where'],30,2);
        add_filter('posts_results',static function($posts){
            if (!empty($posts[0]->ID)) {
                $ids=[];
                foreach($posts as $post)if(isset($post->post_type)&&Store::supports('p',$post->post_type))$ids[]=$post->ID;
                if($ids)Store::prime('p',$ids);
            }
            return $posts;
        });
        add_filter('terms_clauses',[self::class,'clauses'],30,3);
        add_filter('get_terms',static function($terms){
            if(is_array($terms)&&reset($terms) instanceof \WP_Term){
                $ids=[];
                foreach($terms as $term)if(isset($term->taxonomy)&&Store::supports('t',$term->taxonomy))$ids[]=$term->term_id;
                if($ids)Store::prime('t',$ids);
            }
            return $terms;
        });
        foreach(['types'=>'p','tax'=>'t'] as $key=>$kind){
            foreach(Store::config()[$key] as $type){
                add_filter("rest_{$type}_collection_params",static function($params){
                    $params['lang']=['type'=>'string','enum'=>array_keys(Store::languages()),'description'=>'Filter by edition.'];
                    return $params;
                });
                add_filter("rest_{$type}_query",static function($args,$request){
                    $lang=$request->get_param('lang');
                    if(is_string($lang)&&isset(Store::languages()[$lang]))$args['lang']=$lang;
                    return $args;
                },15,2);
            }
        }
        foreach(['wp_sitemaps_posts_query_args','wp_sitemaps_taxonomies_query_args'] as $tag)
            add_filter($tag,static function($args){$args['lang']='';return $args;});
        if(!self::frontend()) return;
        foreach(['previous','next'] as $side){
            add_filter("get_{$side}_post_where",static function($where,$same,$excluded,$tax,$post){
                if(!Store::supports('p',$post->post_type))return $where;
                return $where.' AND '.self::condition('p','p.ID',self::current());
            },30,5);
        }
        add_action('parse_query',static function($query){
            if($query->is_main_query()&&self::frontend())$query->set('lang',self::current());
        },2);
        add_filter('locale',static fn($locale)=>Store::languages()[self::current()]['locale']??$locale,15);
        add_filter('option_show_on_front',static function($mode){
            if($mode==='page' && self::current()!==Store::main() && !get_option('page_on_front'))return 'posts';
            return $mode;
        });
        foreach(['page_on_front','page_for_posts'] as $name){
            add_filter('option_'.$name,static function($id){
                if(!$id||self::current()===Store::main())return $id;
                $target=Store::target('p',(int)$id,self::current());
                return self::visible($target)?$target:0;
            });
        }
        foreach(['author_link','year_link','month_link','day_link','search_link','post_type_archive_link','get_pagenum_link','feed_link'] as $filter)
            add_filter($filter,static fn($url)=>self::url($url,self::current()),90);
        add_action('template_redirect',[self::class,'canonical'],2);
        add_filter('redirect_canonical',static function($to,$from){
            if(!$to || self::current()===Store::main() || is_singular() || is_404())return $to;
            $new=self::url($to,self::current());
            return $new===$from?false:$new;
        },99,2);
    }
    public static function frontend():bool {
        if(is_admin()||wp_doing_ajax()||wp_doing_cron()||defined('WP_CLI')||defined('XMLRPC_REQUEST')||
           (defined('REST_REQUEST')&&REST_REQUEST)||isset($_GET['rest_route']))return false;
        return !preg_match('~/(?:wp-json|wp-admin|wp-login\.php|wp-cron\.php)(?:[/?]|$)~',$_SERVER['REQUEST_URI']??'');
    }
    public static function relative(string $path):?string {
        $base=rtrim((string)wp_parse_url(get_option('home'),PHP_URL_PATH),'/');
        if($path===$base)return '';
        if(!str_starts_with($path,$base.'/'))return null;
        return substr($path,strlen($base)+1);
    }
    public static function current():string {
        if(self::$current!==null)return self::$current;
        $rel=self::relative(explode('?',$_SERVER['REQUEST_URI']??'/')[0])??'';
        $code=explode('/',$rel)[0];
        $langs=Store::languages();
        if(!isset($langs[$code]))$code=isset($_GET['lang'])&&is_string($_GET['lang'])?sanitize_key($_GET['lang']):'';
        return self::$current=isset($langs[$code])?$code:Store::main();
    }
    public static function home(string $code):string {
        return home_url($code===Store::main()?'/':'/'.$code.'/');
    }
    public static function url(string $url,string $code):string {
        if(!$url || !isset(Store::languages()[$code]))return $url;
        $parts=wp_parse_url($url);
        if(!$parts||($parts['host']??'')!==wp_parse_url(home_url(),PHP_URL_HOST))return $url;
        $path=self::relative($parts['path']??'/');
        if($path===null)return $url;
        $first=explode('/',$path)[0];
        if(isset(Store::languages()[$first])) $path=ltrim(substr($path,strlen($first)),'/');
        if(preg_match('~^(?:wp-|xmlrpc\.php|index\.php\?rest_route)~i',$path))return $url;
        return self::home($code).$path.(isset($parts['query'])?'?'.$parts['query']:'').(isset($parts['fragment'])?'#'.$parts['fragment']:'');
    }
    // Let core match the same rewrite rules for every edition, including subdirectory installs.
    public static function strip($parse) {
        if(!$parse||!self::frontend())return $parse;
        $uri=$_SERVER['REQUEST_URI']??'/';
        [$path]=explode('?',$uri);
        $rel=self::relative($path);
        if(!$rel)return $parse;
        $prefix=explode('/',$rel)[0];
        if(!isset(Store::languages()[$prefix]))return $parse;
        self::current();
        $tail=ltrim(substr($rel,strlen($prefix)),'/');
        if(apply_filters('slc_native_route',false,$tail,$prefix))return $parse;
        self::$original=$uri;
        $_SERVER['REQUEST_URI']=substr($path,0,strlen($path)-strlen($rel)).$tail.substr($uri,strlen($path));
        return $parse;
    }
    public static function restore($vars) {
        if(self::$original!==null){
            $_SERVER['REQUEST_URI']=self::$original;
            self::$original=null;
        }
        if(self::frontend())unset($vars['lang']);
        return $vars;
    }
    public static function post($url,$item) {
        $post=get_post($item);
        if(!$post || !Store::supports('p',$post->post_type))return $url;
        $code=Store::lang('p',$post->ID);
        if(!isset(Store::languages()[$code]))return $url;
        if($post->post_type==='page' && get_option('show_on_front')==='page'){
            global $wpdb;
            static $fronts=[];
            $front=$fronts[$wpdb->options]??=(int)$wpdb->get_var("SELECT option_value FROM $wpdb->options WHERE option_name='page_on_front'");
            if($front&&Store::target('p',$front,$code)===$post->ID)return self::home($code);
        }
        return self::url($url,$code);
    }
    public static function term($url,$term){
        if(!Store::supports('t',$term->taxonomy))return $url;
        return self::url($url,Store::lang('t',$term->term_id));
    }
    public static function visible(int $id):bool {
        if(!$id)return false;
        $post=get_post($id);
        return $post && $post->post_status==='publish' && $post->post_password==='' && is_post_publicly_viewable($post);
    }
    public static function destination(string $kind,int $id,string $code):string {
        if(!isset(Store::languages()[$code]))return '';
        $target=Store::target($kind,$id,$code);
        if(!$target)return '';
        if($kind==='p')return self::visible($target)?(string)get_permalink($target):'';
        $term=get_term($target);
        if(!$term||is_wp_error($term)||!is_taxonomy_viewable($term->taxonomy))return '';
        $url=get_term_link($term);
        return is_wp_error($url)?'':$url;
    }
    private static function condition(string $kind,string $id,string $code):string {
        global $wpdb;
        $table=Store::table();
        $base="SELECT 1 FROM $table slc WHERE slc.kind=%s AND slc.object_id=$id";
        if($code===Store::main())return $wpdb->prepare("NOT EXISTS ($base AND slc.lang<>%s)",$kind,$code);
        return $wpdb->prepare("EXISTS ($base AND slc.lang=%s)",$kind,$code);
    }
    public static function where($where,\WP_Query $query){
        global $wpdb;
        if($query->is_singular()||$query->is_preview()||$query->get('sitemap')||$query->get('ss_kb_view'))return $where;
        $code=$query->get('lang',null);
        if($code===null && self::frontend())$code=self::current();
        if(!is_string($code)||!isset(Store::languages(is_admin())[$code]))return $where;
        $types=Store::config()['types'];
        $requested=$query->get('post_type');
        if($requested && $requested!=='any' && !array_intersect((array)$requested,$types))return $where;
        $condition=self::condition('p',"$wpdb->posts.ID",$code);
        $list=implode("','",array_map('sanitize_key',$types));
        return $where." AND ($wpdb->posts.post_type NOT IN ('$list') OR $condition)";
    }
    public static function clauses($clauses,$taxonomies,$args){
        if(!$taxonomies||array_diff($taxonomies,Store::config()['tax']))return $clauses;
        $code=$args['lang']??null;
        if($code===null && self::frontend() && empty($args['slug'])&&empty($args['name'])&&empty($args['object_ids'])&&empty($args['include'])&&empty($args['suppress_filter'])
            && isset($GLOBALS['wp_query']) && !get_query_var('ss_kb_view') && !get_query_var('sitemap')) $code=self::current();
        if(is_string($code)&&isset(Store::languages(is_admin())[$code]))$clauses['where'].=' AND '.self::condition('t','t.term_id',$code);
        return $clauses;
    }
    public static function canonical():void {
        if(!in_array($_SERVER['REQUEST_METHOD']??'GET',['GET','HEAD'],true)||is_preview()||is_404()||get_query_var('ss_kb_view'))return;
        $obj=get_queried_object();
        $kind=$obj instanceof \WP_Post?'p':($obj instanceof \WP_Term?'t':'');
        if(!$kind)return;
        $id=(int)get_queried_object_id();
        if(!Store::supports($kind,$kind==='p'?$obj->post_type:$obj->taxonomy))return;
        $own=Store::lang($kind,$id);
        if(!isset(Store::languages()[$own])){
            global $wp_query;
            $wp_query->set_404();$wp_query->posts=[];$wp_query->post_count=0;
            status_header(404);nocache_headers();
            remove_action('template_redirect','redirect_canonical');
            return;
        }
        if($own===self::current())return;
        $path=explode('?',$_SERVER['REQUEST_URI']??'')[0];
        $relative=self::relative($path);
        $prefix=explode('/',$relative??'')[0];
        $requested=isset($_GET['lang']) && is_string($_GET['lang']) ? sanitize_key($_GET['lang']) : '';
        $explicit=isset(Store::languages()[$prefix]) || isset(Store::languages()[$requested]);
        $language=self::current();
        // A shared WordPress shortlink is an object reference, not a request for
        // the primary language. An explicit edition still takes precedence.
        if(!$explicit && $kind==='p' && ($relative==='' || $relative==='index.php')){
            foreach(['p','page_id'] as $key){
                if(is_string($_GET[$key]??null) && preg_match('/^[0-9]+$/D',$_GET[$key]) && (int)$_GET[$key]===$id)$language=$own;
            }
        }
        $to=self::destination($kind,$id,$language)?:self::destination($kind,$id,$own);
        if($to && wp_parse_url($to,PHP_URL_PATH)!==$path){
            $tracking=[];
            foreach($_GET as $key=>$value){
                if(!is_string($value)||strlen($value)>256||!preg_match('/^(utm_[a-z0-9_]{1,32}|gclid|fbclid|ref)$/D',$key))continue;
                $tracking[$key]=rawurlencode(sanitize_text_field(wp_unslash($value)));
            }
            if($tracking)$to=add_query_arg($tracking,$to);
            if(wp_safe_redirect($to,302,'Shongshoy Language Core')) exit;
        }
    }
}
