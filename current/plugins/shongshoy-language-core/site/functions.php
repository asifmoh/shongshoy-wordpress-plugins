<?php
/** Read-only adapters for existing theme and extensions. No previous runtime required. */
use Shongshoy\Languages\{Store,Routes,Reader};
defined('ABSPATH') || exit;
function pll_get_language($code,$field='slug'){
    $row=Store::languages(true)[$code]??null;
    if(!$row)return false;
    return $field==='slug'?$code:($row[$field]??false);
}
function pll_current_language($field='slug'){return pll_get_language(Routes::current(),$field);}
function pll_default_language($field='slug'){return pll_get_language(Store::main(),$field);}
function pll_languages_list($args=[]){
    $field=$args['fields']??'slug';
    return array_map(static fn($code)=>pll_get_language($code,$field),array_keys(Store::languages()));
}
function pll_get_post_language($id,$field='slug'){return pll_get_language(Store::lang('p',(int)$id),$field);}
function pll_get_term_language($id,$field='slug'){return pll_get_language(Store::lang('t',(int)$id),$field);}
function pll_get_post($id,$code=''){return Store::target('p',(int)$id,$code?:Routes::current())?:false;}
function pll_get_term($id,$code=''){return Store::target('t',(int)$id,$code?:Routes::current())?:false;}
function pll_get_post_translations($id){return array_intersect_key(Store::group('p',(int)$id),Store::languages());}
function pll_get_term_translations($id){return array_intersect_key(Store::group('t',(int)$id),Store::languages());}
function pll_home_url($code=''){return Routes::home(isset(Store::languages()[$code])?$code:Routes::current());}
function pll_the_languages($args=[]){
    if(!empty($args['raw']))return Reader::choices();
    $html=Reader::switcher();
    if($args['echo']??true)echo $html;
    return $html;
}
function pll__($source){return get_option('slc_labels_'.Routes::current(),[])[$source]??$source;}
function pll_register_string($name,$source,$group='',$multiline=false){
    do_action('slc_register_label',$name,$source,$group);
}
