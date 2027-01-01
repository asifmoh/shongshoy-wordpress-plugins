/* File contents remain local until individual preview requests. No archives are extracted to disk. */
window.SLCFiles = (() => {
    'use strict';
    const cap = 128 * 1024 * 1024;
    const utf = bytes => new TextDecoder('utf-8',{fatal:true}).decode(bytes);
    function expect(ok, reason) { if (!ok) throw Error(reason); }
    const crcTable = Array.from({length:256},(_,c)=>{
        for(let i=0;i<8;i++) c=(c>>>1)^((c&1)?0xedb88320:0);
        return c;
    });
    function crc(data) {
        let c=-1;
        for (const n of data) c=(c>>>8)^crcTable[(c^n)&255];
        return (c^-1)>>>0;
    }
    function relevant(name) {
        return !/(^|\/)(?:__MACOSX|qa|BN|src|\.([^/]*))($|\/)/i.test(name)
            && !/(^|\/)(readme|license|instructions)\.txt$/i.test(name)
            && /\.(?:json|txt|tsv)$/i.test(name);
    }
    async function unzip(buf, add) {
        const d=new DataView(buf), n=buf.byteLength;
        const u16=i=>d.getUint16(i,true), u32=i=>d.getUint32(i,true);
        let e=n-22;
        while(e>=0 && e>=n-65557 && u32(e)!==0x06054b50) e--;
        expect(e>=0 && u32(e)===0x06054b50 && u16(e+4)===0 && u16(e+6)===0 && u16(e+10)<=5000,'Use a standard ZIP with up to 5,000 entries.');
        let at=u32(e+16);
        for(let i=0;i<u16(e+10);i++){
            expect(at<e && u32(at)===0x02014b50,'Invalid ZIP directory.');
            const flags=u16(at+8),method=u16(at+10),sum=u32(at+16),size=u32(at+20),length=u32(at+24),where=u32(at+42);
            const name=utf(new Uint8Array(buf,at+46,u16(at+28))).replaceAll('\\','/');
            at+=46+u16(at+28)+u16(at+30)+u16(at+32);
            if(!relevant(name))continue;
            expect(!(flags&1) && (method===0||method===8) && length<=cap && u32(where)===0x04034b50,'Use an unencrypted, standard ZIP.');
            const start=where+30+u16(where+26)+u16(where+28);
            expect(start+size<=e,'Incomplete ZIP.');
            const bytes=new Uint8Array(buf,start,size);
            let out=bytes;
            if(method===8) {
                expect(typeof DecompressionStream==='function','Use a recent browser or select the extracted JSON files.');
                const reader=new Blob([bytes]).stream().pipeThrough(new DecompressionStream('deflate-raw')).getReader();
                out=new Uint8Array(length);
                let used=0;
                for(;;){
                    const {value,done}=await reader.read();
                    if(done)break;
                    if(used+value.length>length){await reader.cancel();throw Error('ZIP size mismatch.');}
                    out.set(value,used);used+=value.length;
                }
                expect(used===length,'Incomplete ZIP data.');
            }
            expect(out.length===length && crc(out)===sum,'ZIP integrity check failed for '+name);
            add(name,out);
        }
    }

    function posts(doc) {
        let list;
        if(Array.isArray(doc))list=doc;
        else if(doc && ('format' in Object(doc)||'version' in Object(doc)||'posts' in Object(doc))) {
            expect(doc.format==='shongshoy.translation' && doc.version===1 &&
                doc.source_language==='bn' && doc.target_language==='en' && Array.isArray(doc.posts),
                'Expected shongshoy.translation v1, bn → en, with a posts array.');
            list=doc.posts;
        } else list=[doc];
        return list.map(row=>{
            if(!row || typeof row!=='object' || Array.isArray(row))return {};
            // Omit source HTML and all unrelated fields from network requests.
            const copy={};
            for(const k of ['source_id','source_slug','source_sha256','post_type','target_language','source_language',
                'translation','post_title','post_content','post_excerpt','post_slug'])
                if(Object.hasOwn(row,k))copy[k]=row[k];
            if(doc?.format && !Object.hasOwn(copy,'translation'))copy.translation=null;
            return copy;
        });
    }
    function tsv(s) {
        const rows=[];let row=[],cell='',quote=false;
        for(let i=0;i<=s.length;i++){
            const c=s[i]??'\n';
            if(c==='"' && quote && s[i+1]==='"'){cell+='"';i++;}
            else if(c==='"' && (quote||!cell))quote=!quote;
            else if(!quote && (c==='\t'||c==='\n')){
                row.push(cell.replace(/\r$/,''));cell='';
                if(c==='\n'){rows.push(row);row=[];}
            } else cell+=c;
        }
        expect(!quote,'Unclosed TSV quotes.');
        return rows.slice(1);
    }
    function txt(name,body,meta,ask) {
        const head=body.match(/^Source-ID:[ \t]*(\d+)[ \t]*\r?\nTitle:[ \t]*([^\r\n]+)\r?\n(?:Excerpt:[ \t]*([^\r\n]*)\r?\n)?(?:Slug:[ \t]*([^\r\n]*)\r?\n)?---\r?\n/i);
        if(head)return {source_id:head[1],post_title:head[2],post_excerpt:head[3]||'',post_slug:head[4]||'',post_content:body.slice(head[0].length)};
        const base=name.split('/').pop();
        const match=base.match(/^(?:\d{2,3}-)?([1-9]\d*)(?:[-.]|$)/);
        let fields=meta.get(base);
        if(!fields){
            const id=ask('Source ID · '+base,match?.[1]||'');
            expect(id,'TXT requires a source ID.');
            const title=ask('English title · '+base,'');
            expect(title,'TXT requires a title.');
            const excerpt=ask('English excerpt (leave empty if the source has none) · '+base,'');
            expect(excerpt!==null,'Cancelled.');
            fields={source_id:id,post_title:title,post_excerpt:excerpt};
        }
        return {...fields,post_content:body};
    }
    async function read(files, ask=window.prompt.bind(window)) {
        const inputs=[],meta=new Map(),rows=[];
        let size=0;
        expect(files.length>0,'Choose a file first.');
        expect(files.reduce((n,f)=>n+f.size,0)<=cap,'Select up to 128 MiB at a time.');
        function add(name,bytes){
            size+=bytes.length;
            expect(size<=cap && inputs.length<5000,'Split this selection into smaller batches.');
            const text=utf(bytes);
            if(/\.tsv$/i.test(name)){
                for (const [,id,title,excerpt,path] of tsv(text)){
                    if(!path || !id)continue;
                    meta.set(path.split('/').pop(),{source_id:id,post_title:title,post_excerpt:excerpt||''});
                }
            }else inputs.push({name,text});
        }
        for(const f of files){
            if(/\.zip$/i.test(f.name))await unzip(await f.arrayBuffer(),add);
            else {expect(/\.(json|txt|tsv)$/i.test(f.name),'Unsupported file type.');add(f.name,new Uint8Array(await f.arrayBuffer()));}
        }
        for(const {name,text} of inputs){
            if(/\.json$/i.test(name)){
                let parsed;
                try{parsed=JSON.parse(text);}catch{throw Error('Invalid JSON · '+name);}
                for(const record of posts(parsed))rows.push({record,name});
            } else rows.push({record:txt(name,text,meta,ask),name});
            expect(rows.length<=5000,'Limit one selection to 5,000 posts.');
        }
        expect(rows.length,'No translations found.');
        const group=new Map();
        for(const item of rows){
            const k=String(item.record.source_id??'');
            if(!k)continue;
            if(group.has(k)){
                item.conflict=true;
                group.get(k).conflict=true;
            }else group.set(k,item);
        }
        return rows;
    }
    return {read};
})();
