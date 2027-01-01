(() => {
    'use strict';
    const cfg=window.slcTransfer, root=document.querySelector('#slcx');
    if(!root)return;
    const t=(en,bn)=>cfg.bn?bn:en, $=id=>root.querySelector('#sx-'+id);
    const el=(tag,txt='',cls='')=>{
        const node=document.createElement(tag);node.textContent=txt;
        if(cls)node.className=cls;
        return node;
    };
    const btn=(title,fn)=>{const a=el('button',title,'button');a.type='button';a.onclick=fn;return a;};
    const link=(text,url)=>{
        const a=el('a',text);a.href=url;a.target='_blank';a.rel='noopener noreferrer';return a;
    };
    const checkbox=(selected,onchange,label)=>{
        const b=el('input');b.type='checkbox';b.checked=selected;b.setAttribute('aria-label',label);
        b.onchange=()=>onchange(b.checked);return b;
    };
    let busy=false,paused=false,visible=[],queue=[],selected=new Set(),review=[],batch='';
    const status=(text,error=false)=>{
        $('status').textContent=text;$('status').classList.toggle('err',error);
    };
    function meter(done,total,txt){
        $('progress').hidden=false;$('progress').max=total||1;$('progress').value=done;
        status(txt+' · '+done+' / '+total);
    }
    $('pause').onclick=()=>{paused=true;$('pause').hidden=true;};
    async function task(fn,pause=false) {
        if(busy)return;
        busy=true;paused=false;
        root.classList.add('working');
        root.querySelectorAll('section,nav').forEach(n=>n.inert=true);
        $('pause').hidden=!pause;
        status(t('Working…','কাজ চলছে…'));
        try{await fn();}
        catch(e){status(e.message||'Unexpected error',true);}
        finally{
            busy=false;$('pause').hidden=true;$('progress').hidden=true;
            root.querySelectorAll('section,nav').forEach(n=>n.inert=false);root.classList.remove('working');
        }
    }
    async function request(op,body={}) {
        const f=new FormData();f.set('action','slc_exchange');f.set('nonce',cfg.nonce);
        f.set('payload',JSON.stringify({op,...body}));
        const res=await fetch(cfg.url,{method:'POST',credentials:'same-origin',body:f});
        let data;
        try{data=await res.json();}catch{throw Error('HTTP '+res.status+' · Check server limits, then preview again.');}
        if(!res.ok||!data?.success)throw Error(typeof data?.data==='string'?data.data:'Session expired or server limit reached. Reload and retry.');
        return data.data;
    }
    function download(obj,name){
        const blob=new Blob([JSON.stringify(obj,null,2)+'\n'],{type:'application/json;charset=utf-8'});
        const a=el('a');a.href=URL.createObjectURL(blob);a.download=name;
        document.body.append(a);a.click();a.remove();setTimeout(()=>URL.revokeObjectURL(a.href),30000);
    }
    function chunks(items){
        const result=[];let chunk=[],bytes=0;
        for(const row of items){
            const len=new Blob([JSON.stringify(row.record??row)]).size;
            if(chunk.length && (chunk.length>=8 || bytes+len>500000)){
                result.push(chunk);chunk=[];bytes=0;
            }
            chunk.push(row);bytes+=len;
        }
        if(chunk.length)result.push(chunk);
        return result;
    }
    function table(box,headers,rows,render){
        const wrap=el('div','','tablewrap'), tbl=el('table','','widefat striped'),head=tbl.createTHead().insertRow();
        for(const title of headers){const th=el('th');th.append(title);head.append(th);}
        const body=tbl.createTBody();
        for(const entry of rows){
            const row=body.insertRow();
            for(const val of render(entry,row))row.insertCell().append(val??'');
        }
        wrap.append(tbl);box.replaceChildren(wrap);
    }
    const pickAll=(items,has,change)=>{
        const count=items.filter(has).length;
        const box=checkbox(!!count && count===items.length,change,'Select all visible rows');
        box.indeterminate=count>0 && count<items.length;box.disabled=!items.length;
        return box;
    };
    function syncAll(container,items,has) {
        const node=container.querySelector('thead input');
        if(!node)return;
        const n=items.filter(has).length;
        node.checked=n>0&&n===items.length;node.indeterminate=n>0&&n<items.length;
    }
    function renderQueue(){
        const q=$('search').value.toLowerCase().trim().normalize('NFC');
        const items=queue.filter(p=>(p.id+' '+p.title).normalize('NFC').toLowerCase().includes(q));
        visible=items;
        const has=p=>selected.has(p.id);
        const choose=(p,v)=>v?selected.add(p.id):selected.delete(p.id);
        function update(){
            $('total').textContent=items.length+' / '+queue.length+' · '+selected.size+t(' selected','টি নির্বাচিত');
            $('download').disabled=!selected.size;syncAll($('queue'),items,has);
        }
        const all=pickAll(items,has,v=>{items.forEach(p=>choose(p,v));renderQueue();});
        table($('queue'),[all,'ID',t('Source title','বাংলা শিরোনাম'),t('Published','প্রকাশ')],items,p=>
            [checkbox(has(p),v=>{choose(p,v);update();},p.title),p.id,p.title,p.date]);
        update();
    }
    const load=()=>task(async()=>{
        queue=[];selected.clear();$('search').value='';renderQueue();
        let before=0;
        do{
            const res=await request('queue',{type:$('type').value,before});
            queue.push(...res.rows);before=res.next;
        }while(before);
        queue.sort((a,b)=>b.date.localeCompare(a.date)||Number(b.id)-Number(a.id));
        renderQueue();status(queue.length+t(' available for export','টি পোস্ট Export করা যাবে'));
    });
    $('pick').onclick=()=>{
        if(!$('first').reportValidity())return;
        selected=new Set(visible.slice(0,Number($('first').value)||30).map(p=>p.id));renderQueue();
    };
    $('clear').onclick=()=>{selected.clear();renderQueue();};
    $('search').oninput=renderQueue;$('type').onchange=load;$('load').onclick=load;
    $('download').onclick=()=>task(async()=>{
        const ids=queue.filter(p=>selected.has(p.id)).map(p=>p.id), posts=[];
        let size=0;
        while(posts.length<ids.length){
            meter(posts.length,ids.length,'Export');
            const part=await request('export',{rows:ids.slice(posts.length,posts.length+10)});
            if(!part.length)throw Error('Empty export response.');
            size+=new Blob([JSON.stringify(part)]).size;
            if(size>120*1024*1024)throw Error('Select fewer posts per export (120 MiB).');
            posts.push(...part);
        }
        const now=new Date().toISOString();
        download({format:'shongshoy.translation',version:1,source_language:'bn',target_language:'en',
            site:cfg.site,exported_at:now,posts},'Shongshoy-BN-EN-'+$('type').value+'-'+posts.length+'-'+now.slice(0,10)+'.json');
        status(posts.length+t(' posts in one JSON file','টি পোস্ট একটি JSON ফাইলে দেওয়া হয়েছে'));
    });
    const ready=r=>r.state==='ready';
    const counts=()=>['ready','created','skip','error'].map(k=>k+' '+review.filter(r=>r.state===k).length).join('   ·   ');
    function summary(){
        const todo=review.filter(r=>ready(r)&&r.selected).length;
        $('summary').textContent=counts();
        $('create').textContent=t('Create selected drafts','নির্বাচিত খসড়া তৈরি করুন')+' ('+todo+')';
        $('create').disabled=!todo;
    }
    function display(r,tr){
        r.tr=tr;tr.replaceChildren();
        const rec=r.record, translation=rec.translation||rec, id=String(rec.source_id??'—');
        const state=el('div');state.append(el('span',r.state,'flag '+r.state));
        if(r.edit)state.append(' ',link('#'+(r.id||'Edit'),r.edit));
        if(r.message)state.append(el('p',r.message));
        const info=el('div');info.append(el('b',String(translation.post_title||'—')),el('p',r.source||r.name));
        if(r.slug)info.append(el('code',r.slug));
        if(r.type)info.append(el('small',r.type+' · '+r.blocks+' blocks · '+Object.values(r.terms||{}).flat().length+' terms'+(r.image?' · image #'+r.image:'')));
        if(typeof translation.post_content==='string'){
            const details=el('details');
            details.append(el('summary',t('View code','কোড দেখুন')));
            details.ontoggle=()=>{
                if(details.open && !details.querySelector('pre')){
                    if(translation.post_excerpt)details.append(el('p',translation.post_excerpt));
                    details.append(el('pre',translation.post_content));
                }
            };
            info.append(details);
        }
        const pick=ready(r)?checkbox(r.selected,v=>{r.selected=v;summary();syncAll($('review'),review.filter(ready),i=>i.selected);},id):'';
        return [pick,id,info,state];
    }
    function renderReview(){
        const items=review.filter(ready);
        const all=pickAll(items,r=>r.selected,v=>{items.forEach(r=>r.selected=v);renderReview();});
        table($('review'),[all,'ID',t('Translation / source','অনুবাদ / মূল পোস্ট'),t('Result','ফলাফল')],review,display);
        $('previewbox').hidden=false;summary();
    }
    function reset(){
        review=[];batch='';$('previewbox').hidden=true;$('summary').textContent='';$('review').replaceChildren();status('');
    }
    $('files').onchange=reset;
    $('preview').onclick=()=>task(async()=>{
        reset();
        status(t('Reading files…','ফাইল পড়ছি…'));
        review=await window.SLCFiles.read(Array.from($('files').files));
        const candidates=review.filter(x=>!x.conflict);
        for(const r of review)if(r.conflict)Object.assign(r,{state:'error',message:'Duplicate source_id in this selection. Keep one copy.'});
        let done=0;
        for(const group of chunks(candidates)){
            meter(done,candidates.length,'Preview');
            const out=await request('preview',{rows:group.map(({record})=>({record}))});
            if(out.length!==group.length)throw Error('Incomplete preview.');
            group.forEach((r,i)=>Object.assign(r,out[i],{selected:ready(out[i])}));
            done+=group.length;
        }
        renderReview();status(t('Preview only. No posts changed.','শুধু প্রিভিউ। কোনো পোস্ট বদলায়নি।'));
    });
    function uuid(){
        const a=crypto.getRandomValues(new Uint8Array(16));a[6]=(a[6]&15)|64;a[8]=(a[8]&63)|128;
        return Array.from(a,(x,i)=>([4,6,8,10].includes(i)?'-':'')+x.toString(16).padStart(2,'0')).join('');
    }
    $('create').onclick=()=>task(async()=>{
        const pending=review.filter(r=>ready(r)&&r.selected);let done=0;
        if(!batch)batch=uuid();
        for(const group of chunks(pending)){
            if(paused)break;
            meter(done,pending.length,'Import');
            const out=await request('import',{batch,rows:group.map(({record,token})=>({record,token}))});
            if(out.length!==group.length)throw Error('Check History before resuming.');
            group.forEach((r,i)=>{
                Object.assign(r,out[i],{selected:false});
                for(const v of display(r,r.tr))r.tr.insertCell().append(v);
            });
            done+=group.length;summary();
        }
        renderReview();status((paused?t('Paused. ','বিরতি। '):'')+counts());
    },true);
    $('report').onclick=()=>download({batch,results:review.map(r=>({file:r.name,source_id:r.record.source_id,
        status:r.state,post_id:r.id,slug:r.slug,message:r.message}))},'Shongshoy-results-'+(batch||'preview')+'.json');
    async function history(){
        $('detail').replaceChildren();
        const rows=await request('history');
        table($('batches'),['Batch',t('Latest post','সর্বশেষ পোস্ট'),'Posts','Drafts',''],rows,
            r=>[r.batch.slice(0,8),r.last_date,r.n,r.drafts,btn(t('Review','দেখুন'),()=>task(()=>detail(r.batch)))]);
        status(rows.length?'':t('No imports yet.','কোনো Import নেই।'));
    }
    async function detail(key){
        const rows=await request('history',{batch:key}), drafts=rows.filter(p=>p.status==='draft');
        const box=$('detail');
        table(box,['Source','Post','Title','Status'],rows,p=>[String(p.source),String(p.id),p.edit?link(p.title,p.edit):p.title,p.status]);
        const undo=btn(t('Undo unchanged drafts','অপরিবর্তিত খসড়া ট্র্যাশে দিন')+' ('+drafts.length+')',()=>{
            if(!confirm(t('Move unchanged drafts in this batch to Trash and disconnect their language links?','এই ব্যাচের অপরিবর্তিত খসড়া ট্র্যাশে পাঠিয়ে ভাষার সংযোগ সরাবেন?')))return;
            task(async()=>{
                let done=0,moved=0;const kept=[];
                for(const group of chunks(drafts)){
                    if(paused)break;
                    meter(done,drafts.length,'Undo');
                    const result=await request('undo',{batch:key,rows:group.map(({id})=>({id}))});
                    result.forEach((r,i)=>r.state==='trashed'?moved++:kept.push('#'+group[i].id+' '+r.message));
                    done+=group.length;
                }
                await history();await detail(key);
                status(moved+' → Trash · '+(drafts.length-moved)+t(' kept','টি রাখা হয়েছে'));
                if(kept.length)box.append(el('p',kept.join(' · ')));
            },true);
        });
        undo.disabled=!drafts.length;
        box.prepend(el('h3','Batch '+key.slice(0,8)),undo);status('');
        box.scrollIntoView({block:'nearest'});
    }
    const tabs=root.querySelectorAll('[data-tab]');
    for(const button of tabs)button.onclick=()=>{
        if(busy)return;
        for(const b of tabs){
            const active=b===button;$(''+b.dataset.tab).hidden=!active;
            b.setAttribute('aria-pressed',active?'true':'false');
        }
        status('');
        if(button.dataset.tab==='export')load();
        if(button.dataset.tab==='history')task(history);
    };
    tabs[0].click();
})();
