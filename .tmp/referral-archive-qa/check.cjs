const {chromium} = require(process.env.PLAYWRIGHT_MODULE);
const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');
const markup = name => fs.readFileSync(path.join(__dirname, name+'.html'),'utf8')
    .replace(/<script\b[^>]*>[\s\S]*?<\/script>/gi,'')
    .replace(/<link\b[^>]*>/gi,tag=>{
        const href=tag.match(/href="([^"]+)"/i)?.[1];
        if(!href||!/rel="stylesheet"/i.test(tag))return '';
        const {hostname,pathname}=new URL(href,'http://localhost');
        const file=path.join('public',pathname);
        if(hostname!=='localhost'||!fs.existsSync(file))return '';
        const media=tag.match(/media="([^"]+)"/i)?.[1];
        return '<style'+(media?' media="'+media+'"':'')+'>'+fs.readFileSync(file,'utf8')+'</style>';
    });
(async()=>{
    const browser=await chromium.launch({executablePath:'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe',headless:true});
    try{
        const page=await browser.newPage();
        await page.route('**/*',route=>route.abort());
        for(const name of ['active','archived']){
            for(const width of [320,390,768,1440]){
                await page.setViewportSize({width,height:850});
                await page.setContent(markup(name));
                const state=await page.evaluate(()=>{
                    const controls=[...document.querySelectorAll('.referral-filter-links a')];
                    const archive=document.querySelector('.referral-archive');
                    const download=document.querySelector('.referral-record-actions .btn-primary');
                    const skin=document.querySelector('.referral-record');
                    const row=skin.getBoundingClientRect(), a=archive.getBoundingClientRect(), d=download.getBoundingClientRect();
                    const rect = element => {const {x,y,width,height,right}=element.getBoundingClientRect(); return {x,y,width,height,right};};
                    return {labels:controls.map(el=>el.textContent.trim()),selected:controls.find(el=>el.ariaCurrent==='page')?.textContent.trim(),form:archive.form.action,label:archive.textContent.trim(),separated:a.right<=d.left+1,aligned:Math.abs(a.y-d.y)<1,inside:a.left>=row.left && d.right<=row.right,hit:a.height>=44 && d.height>=44,layout:getComputedStyle(skin).display,boxes:[skin,archive,download,archive.form,archive.closest('.referral-record-actions'),archive.closest('td')].map(rect)};
                });
                assert.deepEqual(state.labels,['All','Recent','Downloaded','Archived']);
                assert.equal(state.label,name==='active'?'Archive':'Restore');
                assert.equal(state.selected,name==='active'?'All':'Archived');
                assert.match(new URL(state.form).pathname,name==='active'?/\/archive$/:/\/restore$/);
                if(width<=768)assert.ok(state.separated&&state.aligned&&state.inside&&state.hit&&state.layout==='grid',JSON.stringify(state));
                else assert.equal(state.layout,'table-row');
                console.log(name+' '+width+'px passed');
            }
        }
    }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1});
