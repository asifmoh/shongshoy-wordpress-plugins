<?php
namespace Shongshoy\Books;
defined('ABSPATH') || exit;

// Chunks never enter the public uploads directory or the Media Library.
function editions($book) {
    $out=[];
    foreach (get_post_meta($book,'_ssb_file',false) as $f) {
        if (is_array($f) && isset($f['id'],$f['ext'],$f['label'],$f['size'])) $out[$f['id']]=$f;
    }
    return $out;
}
function delete_parts($id) {
    global $wpdb;
    return $wpdb->delete(table('parts'),['file_id'=>$id]);
}
function remove_file($book,$f) {
    if (delete_post_meta($book,'_ssb_file',$f)) delete_parts($f['id']);
}
add_action('before_delete_post',static function($id,$post){
    if ($post->post_type===CPT) foreach (editions($id) as $f) remove_file($id,$f);
},10,2);
function store_file($book,$path,$ext,$label) {
    global $wpdb;
    $size=filesize($path);
    if (!$size || $size>104857600 || !in_array($ext,['pdf','epub'],true)) return false;
    if ($ext==='pdf') {
        if (file_get_contents($path,false,null,0,5)!=='%PDF-') return false;
    } else {
        if (!class_exists('ZipArchive')) return false;
        $z=new \ZipArchive();
        if ($z->open($path)!==true) return false;
        $ok=$z->numFiles<15000 && trim((string)$z->getFromName('mimetype',48))==='application/epub+zip'
            && $z->locateName('META-INF/container.xml')!==false;
        $z->close();
        if (!$ok) return false;
    }
    $stream=fopen($path,'rb');
    if (!$stream) return false;
    $id=wp_generate_uuid4();
    $written=0;
    $seq=0;
    while (!feof($stream)) {
        $raw=fread($stream,262144);
        if ($raw===false || $raw==='') break;
        if (!$wpdb->insert(table('parts'),['file_id'=>$id,'seq'=>$seq++,'payload'=>base64_encode($raw)])) break;
        $written+=strlen($raw);
    }
    fclose($stream);
    if ($written!==$size || !add_post_meta($book,'_ssb_file',compact('id','ext','size','label'))) {
        delete_parts($id);
        return false;
    }
    return $id;
}
function chunks($f) {
    global $wpdb;
    $remaining=(int)$f['size'];
    for ($i=0;$remaining>0;$i++) {
        $data=$wpdb->get_var($wpdb->prepare('SELECT payload FROM '.table('parts').' WHERE file_id=%s AND seq=%d',$f['id'],$i));
        $chunk=base64_decode((string)$data,true);
        if ($chunk===false || strlen($chunk)!==min(262144,$remaining)) throw new \RuntimeException('Missing file data');
        $remaining-=strlen($chunk);
        yield $chunk;
    }
}
function file_url($book,$f,$read=false,$chapter=0) {
    return add_query_arg(['action'=>'ssb_file','book'=>$book,'file'=>$f['id'],'read'=>(int)$read,'chapter'=>$chapter,
        'key'=>wp_create_nonce('ssb_file_'.$book.'_'.$f['id'])],admin_url('admin-post.php'));
}
add_action('admin_post_ssb_file',static function(){
    private_page();
    $book=absint(input('book',$_GET));
    $id=input('file',$_GET);
    if (!$book || !wp_verify_nonce(input('key',$_GET),'ssb_file_'.$book.'_'.$id) || get_post_type($book)!==CPT ||
        (!current_user_can('manage_options')&&!owns(get_current_user_id(),$book))) stop('এই বইটির জন্য অনুমতি নেই। আপনার পাঠাগার থেকে আবার খুলুন।',403);
    $f=editions($book)[$id]??null;
    if (!$f) stop('ফাইলটি পাওয়া যায়নি।',404);
    $read=input('read',$_GET)==='1';
    while (ob_get_level()>0) {if (!@ob_end_clean()) break;}
    header('X-Content-Type-Options: nosniff');
    header('X-Robots-Tag: noindex, nofollow, noarchive');
    header('Referrer-Policy: no-referrer');
    if ($read && $f['ext']==='epub') {
        try { epub_page($book,$f,absint(input('chapter',$_GET))); }
        catch (\Throwable $e) {stop('এ সংস্করণটি অনলাইনে দেখানো যাচ্ছে না। পাঠাগার থেকে EPUB ডাউনলোড করে পড়ুন।',422);}
        exit;
    }
    $name='book-'.$book.'-'.substr($id,0,8).'.'.$f['ext'];
    $label=sanitize_file_name(get_the_title($book).'-'.$f['label'].'.'.$f['ext']);
    header('Content-Type: '.($f['ext']==='pdf'?'application/pdf':'application/epub+zip'));
    header("Content-Disposition: ".($read?'inline':'attachment')."; filename=\"$name\"; filename*=UTF-8''".rawurlencode($label));
    header('Content-Length: '.(int)$f['size']);
    try { foreach (chunks($f) as $chunk) echo $chunk; } catch (\Throwable $e) {exit;}
    exit;
});
// Parse only bounded local XML entries. No active book markup, scripts, CSS or remote assets are served.
function zip_xml($zip,$path) {
    $stat=$zip->statName($path);
    if (!$stat || $stat['size']>4194304 || !$stat['size']) throw new \RuntimeException();
    $xml=$zip->getFromName($path,4194304);
    if (!$xml || stripos($xml,'<!ENTITY')!==false) throw new \RuntimeException();
    $doc=new \DOMDocument();
    if (!@$doc->loadXML($xml,LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING)) throw new \RuntimeException();
    return $doc;
}
function zip_path($base,$relative) {
    $path=rawurldecode(explode('#',$relative,2)[0]);
    if ($path==='') return $base;
    if (str_contains($path,':') || str_starts_with($path,'/') || str_contains($path,"\0")) return '';
    $a=[];
    foreach (explode('/',dirname($base).'/'.$path) as $part) {
        if ($part==='' || $part==='.') continue;
        if ($part==='..') {if (!$a) return '';array_pop($a);}
        else $a[]=$part;
    }
    return implode('/',$a);
}
function epub_page($book,$f,$index) {
    $tmp=tmpfile();
    if (!$tmp) throw new \RuntimeException();
    foreach (chunks($f) as $chunk) if (fwrite($tmp,$chunk)!==strlen($chunk)) throw new \RuntimeException();
    fflush($tmp);
    $z=new \ZipArchive();
    if ($z->open(stream_get_meta_data($tmp)['uri'])!==true) throw new \RuntimeException();
    $root=zip_xml($z,'META-INF/container.xml')->getElementsByTagName('rootfile')->item(0);
    $opf=$root->getAttribute('full-path');
    $meta=zip_xml($z,$opf);
    $manifest=$pages=[];
    foreach ($meta->getElementsByTagName('item') as $item) {
        if (in_array($item->getAttribute('media-type'),['application/xhtml+xml','text/html'],true))
            $manifest[$item->getAttribute('id')]=zip_path($opf,$item->getAttribute('href'));
    }
    foreach ($meta->getElementsByTagName('itemref') as $ref) {
        $p=$manifest[$ref->getAttribute('idref')]??'';
        if ($p) $pages[]=$p;
        if (count($pages)>3000) throw new \RuntimeException();
    }
    $path=$pages[$index]??'';
    $doc=zip_xml($z,$path);
    $body=$doc->getElementsByTagName('body')->item(0);
    if (!$body) throw new \RuntimeException();
    $count=count($pages);
    $links=array_flip($pages);
    $budget=5242880;
    $convert=static function($node,$depth=0) use (&$convert,$links,$path,$book,$f,$z,&$budget) {
        if ($depth>60) return '';
        if ($node->nodeType===XML_TEXT_NODE || $node->nodeType===XML_CDATA_SECTION_NODE) return esc_html($node->nodeValue);
        if ($node->nodeType!==XML_ELEMENT_NODE) return '';
        $tag=strtolower($node->localName);
        if (in_array($tag,['style','script','iframe','object','embed','form','audio','video'],true)) return '';
        if (in_array($tag,['img','image'],true)) {
            $src=$node->getAttribute('src')?:($node->getAttribute('xlink:href')?:$node->getAttribute('href'));
            $img=zip_path($path,$src);
            $stat=$img?$z->statName($img):false;
            if ($stat && $stat['size']>0 && $stat['size']<=$budget) {
                $budget-=$stat['size'];
                $data=$z->getFromName($img,$stat['size']);
                $mime=@getimagesizefromstring($data)['mime']??'';
                if (in_array($mime,['image/png','image/jpeg','image/webp','image/gif'],true)) return '<img src="data:'.$mime.';base64,'.base64_encode($data).'" alt="">';
            }
            return esc_html($node->getAttribute('alt'));
        }
        if (!in_array($tag,['article','section','div','aside','p','blockquote','h1','h2','h3','h4','h5','h6','em','i','sub','sup','small','strong','b','a','u','s','ol','ul','li','br','hr','pre','code','table','thead','tbody','th','tr','td','figure','figcaption','span','dl','dt','dd','cite'],true)) $tag='span';
        $attrs='';
        if ($node->hasAttribute('id')) $attrs.=' id="r-'.esc_attr($node->getAttribute('id')).'"';
        if (in_array($node->getAttribute('dir'),['ltr','rtl','auto'],true)) $attrs.=' dir="'.$node->getAttribute('dir').'"';
        if ($tag==='a') {
            $href=$node->getAttribute('href');
            $target=zip_path($path,$href);
            $anchor=explode('#',$href,2)[1]??'';
            if (isset($links[$target])) $attrs.=' href="'.esc_url(file_url($book,$f,true,$links[$target]).($anchor!==''?'#r-'.rawurlencode(rawurldecode($anchor)):'')).'"';
        }
        if ($tag==='br' || $tag==='hr') return '<'.$tag.'>';
        $html='<'.$tag.$attrs.'>';
        foreach ($node->childNodes as $child) $html.=$convert($child,$depth+1);
        return $html.'</'.$tag.'>';
    };
    $content=$convert($body);
    $z->close();fclose($tmp);
    header('Content-Type: text/html; charset=UTF-8');
    header("Content-Security-Policy: default-src 'none'; img-src data:; style-src 'unsafe-inline'; frame-ancestors 'self'; base-uri 'none'; form-action 'self'");
    $nav='<nav>'.($index?'<a href="'.esc_url(file_url($book,$f,true,$index-1)).'">← আগের অংশ</a>':'').'<a href="'.esc_url(add_query_arg('ssb_tab','library',home_page())).'">পাঠাগার</a>'.($index+1<$count?'<a href="'.esc_url(file_url($book,$f,true,$index+1)).'">পরের অংশ →</a>':'').'</nav>';
    echo '<!doctype html><html lang="bn"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>'.esc_html(get_the_title($book)).'</title><style>body{margin:auto;padding:20px;max-width:740px;font:1.23rem/1.88 Georgia,serif;background:#fcfaf3;color:#202b29;overflow-wrap:anywhere}nav{display:flex;justify-content:space-between;gap:12px;padding:12px 0;border-block:1px solid #bbb}a{color:#087262}img,table{max-width:100%;height:auto}figure{margin:0}pre{white-space:pre-wrap}h1,h2,h3{line-height:1.45}aside{font-size:.87em}form,nav{font:1rem/1.6 system-ui}input,button{padding:7px;font:inherit;width:5em} @media(prefers-color-scheme:dark){body{background:#182323;color:#e3e5de}a{color:#8adbc9}}</style><body>'.$nav.'<form action="'.esc_url(admin_url('admin-post.php')).'" method="get">';
    foreach (['action'=>'ssb_file','book'=>$book,'file'=>$f['id'],'key'=>wp_create_nonce('ssb_file_'.$book.'_'.$f['id']),'read'=>1] as $k=>$v) echo '<input type="hidden" name="'.$k.'" value="'.esc_attr($v).'">';
    echo '<p>অংশ <select name="chapter">';
    foreach ($pages as $i=>$p) echo '<option value="'.$i.'" '.selected($index,$i,false).'>'.bn($i+1).'</option>';
    echo '</select> / '.bn($count).' <button>যান</button></p></form><main dir="auto">'.$content.'</main>'.$nav.'</body></html>';
}
