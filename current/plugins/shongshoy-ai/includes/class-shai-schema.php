<?php
defined('ABSPATH') || exit;

final class SHAI_Schema {
    // These contracts describe required columns and ordered indexes, not table existence.
    public static function contract($name){
        $big='bigint unsigned';$int='int unsigned';$tiny='tinyint unsigned';
        $contracts=array(
            'articles'=>array(array('post_id'=>$big,'title'=>'text','permalink'=>'text','language'=>'varchar(24)','post_type'=>'varchar(20)','categories'=>'text','modified'=>'varchar(19)','fingerprint'=>'char(64)','indexed_at'=>$big),array('PRIMARY'=>array('post_id'))),
            'chunks'=>array(array('id'=>$big,'post_id'=>$big,'ordinal'=>$int,'heading'=>'text','body'=>'mediumtext'),array('PRIMARY'=>array('id'),'post_ordinal'=>array('post_id','ordinal'))),
            'terms'=>array(array('term_hash'=>'binary(16)','chunk_id'=>$big,'weight'=>$tiny),array('PRIMARY'=>array('term_hash','chunk_id'),'term_rank'=>array('term_hash','weight','chunk_id'),'chunk_id'=>array('chunk_id'))),
            'queue'=>array(array('post_id'=>$big,'revision'=>$big,'ready_at'=>$big,'attempts'=>$tiny),array('PRIMARY'=>array('post_id'),'due'=>array('ready_at','post_id'))),
            'counters'=>array(array('bucket'=>'varchar(191)','used'=>$big,'expires'=>$big),array('PRIMARY'=>array('bucket'),'expires'=>array('expires'))),
            'leases'=>array(array('token'=>'char(32)','owner'=>'char(64)','expires'=>$big),array('PRIMARY'=>array('token'),'expires'=>array('expires'))),
            'events'=>array(array('id'=>'char(24)','stamp'=>$big,'stage'=>'varchar(32)','worker_stage'=>'varchar(32)','code'=>'varchar(48)','provider_code'=>$int,'status'=>'smallint unsigned','duration'=>$int,'finish'=>'varchar(24)','input_tokens'=>$big,'output_tokens'=>$big),array('PRIMARY'=>array('id'),'stamp'=>array('stamp'))),
            'daily'=>array(array('day'=>'char(8)','questions'=>$int,'requests'=>$int,'success'=>$int,'failed'=>$int,'related'=>$int,'duration'=>$big),array('PRIMARY'=>array('day'))),
            'builds'=>array(array('post_id'=>$big,'state'=>'longtext','updated'=>$big),array('PRIMARY'=>array('post_id'))),
            'stage'=>array(array('post_id'=>$big,'ordinal'=>$int,'heading'=>'text','body'=>'mediumtext'),array('PRIMARY'=>array('post_id','ordinal'))),
            'stage_terms'=>array(array('post_id'=>$big,'ordinal'=>$int,'term_hash'=>'binary(16)','weight'=>$tiny),array('PRIMARY'=>array('post_id','ordinal','term_hash'))),
            'index_errors'=>array(array('post_id'=>$big,'message'=>'varchar(500)','stamp'=>$big),array('PRIMARY'=>array('post_id'))),
            'feedback'=>array(array('id'=>$big,'answer_id'=>'char(24)','owner'=>'char(64)','vote'=>'varchar(8)','reason'=>'varchar(24)','status'=>'varchar(16)','priority'=>'varchar(8)','consent'=>$tiny,'note'=>'text','payload'=>'longtext','sources'=>'text','created'=>$big,'updated'=>$big,'expires'=>$big),array('PRIMARY'=>array('id'),'answer_owner'=>array('answer_id','owner'),'status_updated'=>array('status','updated'),'expires'=>array('expires'),'owner'=>array('owner'))),
            'review_log'=>array(array('id'=>$big,'owner'=>'varchar(64)','created'=>$big,'payload'=>'longtext'),array('PRIMARY'=>array('id'),'created'=>array('created','id'),'owner'=>array('owner'))),
        );
        return $contracts[$name]??null;
    }
    public static function verify($name,$table){
        global $wpdb;
        $contract=self::contract($name);
        if(!$contract||!preg_match('/^[a-zA-Z0-9_]+$/D',$table))return false;
        $columns=$wpdb->get_results("SHOW FULL COLUMNS FROM `$table`",ARRAY_A);
        if($wpdb->last_error||!is_array($columns))return false;
        $columns=array_column($columns,null,'Field');
        foreach($contract[0] as$field=>$type){
            if(!isset($columns[$field]))return false;
            $actual=preg_replace('/\b(tinyint|smallint|mediumint|int|bigint)\(\d+\)/','$1',strtolower($columns[$field]['Type']));
            if($actual!==$type)return false;
            $nullable=($name==='feedback'&&$field==='payload')||($name==='events'&&in_array($field,array('provider_code','input_tokens','output_tokens'),true));
            if(($columns[$field]['Null']==='YES')!==$nullable)return false;
        }
        if(in_array($name,array('chunks','feedback','review_log'),true)&&strpos($columns['id']['Extra'],'auto_increment')===false)return false;
        $rows=$wpdb->get_results("SHOW INDEX FROM `$table`",ARRAY_A);if($wpdb->last_error||!is_array($rows))return false;
        $indexes=array();
        foreach($rows as$row)$indexes[$row['Key_name']][(int)$row['Seq_in_index']]=$row;
        foreach($contract[1] as$key=>$fields){
            if(!isset($indexes[$key]))return false;
            ksort($indexes[$key]);$index=array_values($indexes[$key]);
            if(array_column($index,'Column_name')!==$fields)return false;
            $unique=in_array($key,array('PRIMARY','answer_owner','post_ordinal'),true);
            foreach($index as$row)if((int)$row['Non_unique']!==($unique?0:1)||!empty($row['Sub_part']))return false;
        }
        if($name!=='review_log'){
            $status=$wpdb->get_row($wpdb->prepare('SHOW TABLE STATUS WHERE Name=%s',$table),ARRAY_A);
            if($wpdb->last_error||strtolower($status['Engine']??'')!=='innodb')return false;
        }
        return true;
    }
}
