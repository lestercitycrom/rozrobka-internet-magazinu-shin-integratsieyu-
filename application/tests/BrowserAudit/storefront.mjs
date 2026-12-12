/* Read-only public-page inventory. Never submits forms, follows callbacks or opens customer orders. */
import {chromium} from 'playwright';
import {mkdir,writeFile} from 'node:fs/promises';
import path from 'node:path';
const base=new URL(process.env.AUDIT_URL??'http://127.0.0.1:8000'), out=process.env.AUDIT_OUTPUT;
if(!out) throw new Error('Set AUDIT_OUTPUT to a private evidence directory.');
const executablePath=process.env.AUDIT_BROWSER, width=Number(process.env.AUDIT_WIDTH??1440), prefix=process.env.AUDIT_LANG==='ru'?'/ru':'';
const browser=await chromium.launch({executablePath,headless:true});
const ctx=await browser.newContext({viewport:{width,height:900},reducedMotion:'reduce',deviceScaleFactor:1});
await mkdir(out,{recursive:true});
const page=await ctx.newPage();page.setDefaultTimeout(12000);
const rows=[],issues=[],assets=new Set(),anchors=[], products=new Map();
const targets=new Set(['/','/tjenester','/dekk','/felger','/dekk-og-felger','/biloppslag','/sok','/priser','/om-oss','/kontakt','/informasjonskapsler','/personvern','/kjopsvilkar','/easybps','/handlekurv','/kasse']);
const photos=new Set(['/','/dekkhotell-tromso','/dekkskift-tromso','/oljeskift-tromso','/tpms-sensor-tromso','/tjenester/bobil-og-varebil','/tjenester','/easybps','/priser','/dekk','/kontakt','/tjenester/oljeskift/foresporsel']);
const eligible=s=>s==='/' || /^\/(?:[a-z0-9-]+)(?:\/[a-z0-9-]+){0,2}$/i.test(s)&&!/^\/(?:admin|ru|betaling|bestilling|foresporsel|booking|andre-tjenester|logout|storage|media|build|brand|assets|api|produkter)(?:\/|$)/i.test(s);
let current='';
page.on('pageerror',e=>issues.push([current,'pageerror',e.name+': '+e.message.slice(0,140)]));
page.on('response',r=>{const u=new URL(r.url());if(u.origin===base.origin&&r.status()>=400&&['stylesheet','script','image','font'].includes(r.request().resourceType()))assets.add(u.pathname+' '+r.status())});
try {
 const map=await page.request.get(new URL('/sitemap.xml',base).href);if(!map.ok())throw Error('sitemap '+map.status());
 for(const m of (await map.text()).matchAll(/<loc>([^<]+)<\/loc>/g)){const u=new URL(m[1]);if(eligible(u.pathname))targets.add(u.pathname)}
 for(const route of targets){
  if(targets.size>180)throw Error('Unexpected URL fan-out.');
  const uri=prefix+(route==='/'?'':route)||'/';current=uri;
  try{
   const r=await page.goto(new URL(uri,base).href,{waitUntil:'domcontentloaded'});await page.evaluate(()=>document.fonts.ready);
   if(!r?.ok()){issues.push([uri,'HTTP',r?.status()]);continue}
   if(rows.length===0){const deny=page.getByRole('button',{name:prefix?'Отклонить карту':'Avvis kartet',exact:true});if(await deny.isVisible())await deny.click()}
   const d=await page.evaluate(()=>{
    const shown=e=>e.getClientRects().length&&getComputedStyle(e).visibility!=='hidden';
    const a=[...document.querySelectorAll('a[href]')].filter(e=>e.origin===location.origin).map(e=>[e.pathname,e.hash]);
    const measure=e=>{const s=getComputedStyle(e),r=e.getBoundingClientRect();return [e.tagName,e.className.toString().slice(0,90),Math.round(r.height),s.fontSize,s.fontWeight,s.paddingBlockStart,s.paddingInlineStart,s.borderRadius,s.backgroundColor]};
    const headings=[...document.querySelectorAll('h1')].filter(shown);
    return {url:location.pathname,h1:headings.map(e=>e.innerText),overflow:document.documentElement.scrollWidth-innerWidth,
     offenders:[...document.querySelectorAll('main *')].filter(e=>shown(e)&&e.getBoundingClientRect().right>innerWidth+2).slice(0,6).map(e=>e.tagName+'.'+e.className),
     links:a,ids:[...document.querySelectorAll('[id]')].map(e=>e.id),forms:[...document.forms].map(f=>[f.method,new URL(f.action).pathname]),
     controls:[...document.querySelectorAll('main :is(.et-btn, .et-action-link, input:not([type=hidden]),select,textarea)')].filter(shown).slice(0,60).map(measure),
     hero:document.querySelector('.et-service-hero__content')?measure(document.querySelector('.et-service-hero__content')):null,
     imgsWithoutAlt:[...document.querySelectorAll('main img:not([alt])')].length,
    };
   });
   if(d.overflow>1)issues.push([uri,'overflow',d.overflow,d.offenders]);
   if(d.h1.length!==1)issues.push([uri,'h1-count',d.h1.length]);
   if(d.imgsWithoutAlt)issues.push([uri,'missing-alt',d.imgsWithoutAlt]);
   for(const [p,hash] of d.links){
    if(hash&&hash!=='#'){anchors.push([d.url,p,decodeURIComponent(hash.slice(1))]);}
    if(p.startsWith('/ru')&&!prefix)continue;
    const n=p.replace(/^\/ru(?:\/|$)/,'/')||'/';
    if(n.startsWith('/produkter/')&&['/dekk','/felger'].includes(route)&&!products.has(route)){products.set(route,n);targets.add(n)}
    else if(eligible(n))targets.add(n);
   }
   delete d.links; rows.push({requested:uri,...d});
   if(photos.has(route))await page.screenshot({path:path.join(out,route==='/'?'home.png':route.slice(1).replaceAll('/','_')+'.png'),animations:'disabled'});
   const nav=page.locator('.et-service-anchor a[href="#service-request-final"]');
   if(process.env.AUDIT_ANCHORS==='1' && await nav.isVisible()){
     for(const how of ['link','direct']){
       if(how==='link'){await nav.click();}else{
         // A fresh document exercises initial fragment scrolling, not just same-page navigation.
         await page.goto('about:blank');await page.goto(new URL(uri+'#service-request-final',base).href);
       }
       await page.evaluate(()=>document.fonts.ready);
       const getGap=()=>page.locator('#service-request-final').evaluate(el=>Math.round(el.getBoundingClientRect().top-document.querySelector('.et-service-anchor').getBoundingClientRect().bottom));
       for(let i=0;i<12&&await getGap()<8;i++)await page.waitForTimeout(100);
       const gap=await getGap();rows.at(-1)['anchorGap_'+how]=gap;
       if(gap<8)issues.push([uri,'anchor-obscured-'+how,gap]);
     }
   }
  }catch(e){issues.push([uri,'navigation',e.message.split('\n')[0].slice(0,160)])}
 }
 const lookup=new Map(rows.map(r=>[r.url,r.ids])); const dead=new Set();
 for(const [from,to,id] of anchors){if(lookup.has(to)&&!lookup.get(to).includes(id))dead.add(JSON.stringify([from,'missing-target',to+'#'+id]));}
 issues.push(...[...dead].map(t=>JSON.parse(t)));
 const data={browser:browser.version(),width,locale:prefix?'ru':'nb',sampledProducts:products.size,rows:rows.map(({ids,...r})=>r),issues,assetErrors:[...assets]};
 await writeFile(path.join(out,'survey.json'),JSON.stringify(data,null,2));console.log(JSON.stringify({browser:data.browser,pages:rows.length,issues:issues.slice(0,20),assetErrors:[...assets].slice(0,7)}));if(issues.length||assets.size)process.exitCode=1;
} finally {await browser.close()}
