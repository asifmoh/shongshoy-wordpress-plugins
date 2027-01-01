<?php
defined('ABSPATH') || exit;
final class SHAI_Review_Log {
    private static $ticket = '';
    public static function begin(){
        self::$ticket = '';
        if(!is_user_logged_in()||($_POST['review_record']??'')!=='1')return;
        $ticket=SHAI_Consent::with_lock(static function(){return SHAI_Consent::allowed()?hash('sha256',serialize(get_user_meta(get_current_user_id(),SHAI_Consent::META,true))):'';});
        if(is_string($ticket))self::$ticket=$ticket;
    }
    public static function ticket() { return self::$ticket; }
    public static function resume($ticket) { self::$ticket = is_string($ticket) ? $ticket : ''; }
    public static function table(){global $wpdb;return $wpdb->prefix.'shai_review_log';}
    public static function setup(){
        if((int)get_option('shai_review_log_schema')===1&&get_option('shai_review_verified_062'))return;
        global $wpdb;require_once ABSPATH.'wp-admin/includes/upgrade.php';$t=self::table();$c=$wpdb->get_charset_collate();
        dbDelta("CREATE TABLE $t (\nid bigint unsigned NOT NULL AUTO_INCREMENT,\nowner varchar(64) NOT NULL,\ncreated bigint unsigned NOT NULL,\npayload longtext NOT NULL,\nPRIMARY KEY  (id),\nKEY created (created,id),\nKEY owner (owner)\n) $c;");
        if(SHAI_Schema::verify('review_log',$t)){update_option('shai_review_log_schema',1,false);update_option('shai_review_verified_062',1,false);return true;}
        delete_option('shai_review_log_schema');
        return new WP_Error('review_schema','Review record storage could not be verified. Existing records were retained.');
    }
    public static function capture($question,$data){
        if(!is_user_logged_in()||(int)get_option('shai_review_log_schema')!==1||($_POST['review_record']??'')!=='1')return false;
        $result = SHAI_Consent::with_lock(static function() use ($question, $data) {
        if(!self::$ticket||!SHAI_Consent::allowed()||!hash_equals(self::$ticket,hash('sha256',serialize(get_user_meta(get_current_user_id(),SHAI_Consent::META,true)))))return false;
        global $wpdb;
        $payload=array('question'=>$question,'answer'=>$data['answer'],'language'=>$data['language'],'sources'=>$data['sources']??array(),'related'=>$data['related']??array(),'kind'=>$data['answer_kind']??'rag','state'=>$data['sources_state'],'model'=>SHAI_Config::get('model'),'consent_policy'=>SHAI_Consent::policy());
        $payload['error_code']=$data['error_code']??null;$payload['diagnostic']=$data['diagnostic']??array();
        $model = $data['provider_model'] ?? '';
        if ( isset( SHAI_Providers::catalog()[ $model ] ) ) { $payload['model'] = $model; }
        if ( in_array( $data['answer_kind'] ?? '', array( 'service', 'repair', 'editorial' ), true ) ) { $payload['model'] = null; }
        $json=SHAI_Search::json($payload);if(strlen($json)>100000)return false;
        return false!==$wpdb->insert(self::table(),array('owner'=>SHAI_Quality::owner(get_current_user_id()),'created'=>time(),'payload'=>$json));
        });
        return !is_wp_error($result) && true === $result;
    }
    public static function purge($user){global $wpdb;if((int)get_option('shai_review_log_schema')!==1)return true;return false!==$wpdb->delete(self::table(),array('owner'=>SHAI_Quality::owner($user)));}
    public static function erase($email,$page=1){$user=get_user_by('email',$email);$ok=!$user||!is_wp_error(SHAI_Consent::erase_user($user->ID));return array('items_removed'=>(bool)$user&&$ok,'items_retained'=>!$ok,'messages'=>$ok?array():array('Review records could not be erased. Retry.'),'done'=>$ok);}
    public static function export_personal($email,$page=1){
        $user=get_user_by('email',$email);if(!$user||(int)get_option('shai_review_log_schema')!==1)return array('data'=>array(),'done'=>true);global $wpdb;
        $rows=$wpdb->get_results($wpdb->prepare('SELECT id,created,payload FROM '.self::table().' WHERE owner=%s ORDER BY id LIMIT 50 OFFSET %d',SHAI_Quality::owner($user->ID),max(0,(int)$page-1)*50),ARRAY_A);$data=array();
        foreach($rows as$row)$data[]=array('group_id'=>'shai-review-records','group_label'=>'Shongshoy AI review records','item_id'=>'shai-record-'.$row['id'],'data'=>array(array('name'=>'Created UTC','value'=>gmdate('c',(int)$row['created'])),array('name'=>'Question and answer record','value'=>$row['payload'])));
        return array('data'=>$data,'done'=>count($rows)<50);
    }
    public static function cleanup(){global $wpdb;if((int)get_option('shai_review_log_schema')===1)$wpdb->query($wpdb->prepare('DELETE FROM '.self::table().' WHERE created<%d LIMIT 500',time()-DAY_IN_SECONDS*min(365,max((int)SHAI_Config::get('pending_days'),(int)SHAI_Config::get('feedback_days')))));}
    public static function page(){
        if(!current_user_can('manage_options'))return;global $wpdb;
        echo '<div class="wrap"><h1>Three-day Review Records · UTC</h1><p>Only separately consented question/answer records are included. Export is private; deleting here does not delete articles, the index or existing feedback. Retention follows Privacy &amp; Retention settings. Downloaded copies must be managed separately.</p>';
        if((int)get_option('shai_review_log_schema')!==1){echo '<p>Storage unavailable; no index tables were modified.</p></div>';return;}
        $rows=$wpdb->get_results('SELECT FLOOR(created/259200) AS period,COUNT(*) AS total,MAX(id) AS last_id FROM '.self::table().' GROUP BY FLOOR(created/259200) ORDER BY period DESC LIMIT 150',ARRAY_A);
        foreach($rows as$row){$start=(int)$row['period']*259200;$end=$start+259200;echo '<section><h2>'.esc_html(gmdate('Y-m-d',$start).' to '.gmdate('Y-m-d',$end-1)).' · '.(int)$row['total'].'</h2><form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="shai_review_records"><input type="hidden" name="period" value="'.(int)$row['period'].'"><input type="hidden" name="last_id" value="'.(int)$row['last_id'].'">';wp_nonce_field('shai_review_records_'.(int)$row['period'].'_'.(int)$row['last_id']);echo '<button name="operation" value="export" class="button">Download JSON</button> <label><input type="checkbox" name="confirm" value="1"> I downloaded or no longer need this batch</label> <button name="operation" value="delete" class="button">Delete this batch</button></form></section>';}
        if(!$rows)echo '<p>No consented records yet.</p>';echo '</div>';
    }
    public static function action(){
        if(!current_user_can('manage_options')||($_SERVER['REQUEST_METHOD']??'')!=='POST')wp_die('Not authorized','',array('response'=>403));
        $period=isset($_POST['period'])&&is_scalar($_POST['period'])?filter_var($_POST['period'],FILTER_VALIDATE_INT):false;$last=isset($_POST['last_id'])&&is_scalar($_POST['last_id'])?filter_var($_POST['last_id'],FILTER_VALIDATE_INT):false;
        if($period===false||$period<0||!$last||$last<1)wp_die('Invalid batch');check_admin_referer('shai_review_records_'.$period.'_'.$last);
        if((int)get_option('shai_review_log_schema')!==1)wp_die('Storage unavailable');global $wpdb;$table=self::table();$start=$period*259200;$end=$start+259200;
        if(($_POST['operation']??'')==='delete'){
            if(($_POST['confirm']??'')!=='1')wp_die('Confirm deletion first');
            $result=$wpdb->query($wpdb->prepare("DELETE FROM $table WHERE created>=%d AND created<%d AND id<=%d",$start,$end,$last));if($result===false)wp_die('Deletion failed');wp_safe_redirect(admin_url('admin.php?page=shongshoy-ai-records'));exit;
        }
        if(($_POST['operation']??'')!=='export')wp_die('Invalid action');
        nocache_headers();header('Content-Type: application/json; charset=utf-8');header('X-Content-Type-Options: nosniff');header('Content-Disposition: attachment; filename="shongshoy-ai-review-'.gmdate('Y-m-d',$start).'.json"');
        echo '{"format":1,"timezone":"UTC","period_start":'.SHAI_Search::json(gmdate('c',$start)).',"period_end_exclusive":'.SHAI_Search::json(gmdate('c',$end)).',"records":[';$cursor=0;$comma='';$skipped=0;
        do{$rows=$wpdb->get_results($wpdb->prepare("SELECT id,created,payload FROM $table WHERE created>=%d AND created<%d AND id>%d AND id<=%d ORDER BY id LIMIT 100",$start,$end,$cursor,$last),ARRAY_A);if($wpdb->last_error){echo '],"complete":false}';exit;}
            foreach($rows as$row){$cursor=(int)$row['id'];$record=json_decode($row['payload'],true);if(!is_array($record)){++$skipped;continue;}echo $comma.SHAI_Search::json(array('id'=>$cursor,'created_utc'=>gmdate('c',(int)$row['created']),'record'=>$record));$comma=',';}
        }while(count($rows)===100);echo '],"skipped_records":'.$skipped.',"complete":'.($skipped?'false':'true').'}';exit;
    }
}
