// UI fit check (round 27): signs in with the demo accounts, opens every page in urls.txt at 1440, 1024 and 390px,
// and lists inputs, selects and placeholders whose text does not fit, and pages that scroll sideways.
// Run: php artisan serve --port=8123, then node tools/ui-check/fit.js. Detail-page IDs in urls.txt come from the demo database.
const {chromium}=require('playwright');const {execSync}=require('child_process');const fs=require('fs');
const code=()=>execSync(`php -r "require '/home/user/dataatease/vendor/autoload.php'; echo (new PragmaRX\\Google2FA\\Google2FA)->getCurrentOtp('JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP');"`).toString().trim();
const B='http://127.0.0.1:8123';const urls=fs.readFileSync(__dirname+'/urls.txt','utf8').trim().split('\n');
const check=()=>{const cv=document.createElement('canvas').getContext('2d');const out=[];
 const vis=e=>{const r=e.getBoundingClientRect();return r.width>0&&r.height>0&&getComputedStyle(e).visibility!=='hidden'&&!e.closest('dialog:not([open]),details:not([open]) > :not(summary),[hidden]');};
 document.querySelectorAll('input:not([type=hidden]):not([type=checkbox]):not([type=radio]):not([type=file]):not([type=date]):not([type=month]):not([type=color]),textarea,select').forEach(e=>{
  if(!vis(e))return;const cs=getComputedStyle(e);cv.font=`${cs.fontStyle} ${cs.fontWeight} ${cs.fontSize} ${cs.fontFamily}`;
  let text=e.tagName==='SELECT'?(e.options[e.selectedIndex]||{}).text||'':(e.value||e.placeholder||'');if(!text||e.tagName==='TEXTAREA')return;
  const avail=e.clientWidth-parseFloat(cs.paddingLeft)-parseFloat(cs.paddingRight)-(e.type==='search'&&e.value?16:0);
  const w=cv.measureText(text).width;if(w>avail+1)out.push(`${e.tagName.toLowerCase()}[${e.name||e.id}] "${text.slice(0,60)}" ${Math.round(w)}>${Math.round(avail)}`);});
 if(document.documentElement.scrollWidth>innerWidth+1)out.push(`PAGE scrolls sideways ${document.documentElement.scrollWidth}>${innerWidth}`);
 return out;};
(async()=>{const b=await chromium.launch();
 const ops=await (await b.newContext()).newPage();const por=await (await b.newContext()).newPage();
 await new Promise(r=>setTimeout(r,31000));
 await ops.goto(B+'/ops/login');await ops.fill('#f-email','owner@dataatease.test');await ops.fill('#f-password','Demo-Password-2026!');await Promise.all([ops.waitForNavigation(),ops.click('button[type=submit]')]);
 if(/challenge/.test(ops.url())){await ops.fill('#f-code',code());await ops.waitForURL(u=>!/challenge/.test(u.toString()));}
 await por.goto(B+'/portal/login');await por.fill('#f-email','admin@sampleclient.test');await por.fill('#f-password','Demo-Password-2026!');await Promise.all([por.waitForNavigation(),por.click('button[type=submit]')]);
 if(/challenge/.test(por.url())){await new Promise(r=>setTimeout(r,31000));await por.fill('#f-code',code());await por.waitForURL(u=>!/challenge/.test(u.toString()));}
 for(const w of [1440,1024,390]){for(const p of [ops,por])await p.setViewportSize({width:w,height:900});
  for(const u of urls){const p=u.startsWith('ops')?ops:por;const r=await p.goto(B+'/'+u);await p.waitForTimeout(150);
   if(!r||r.status()>=400){console.log(w,u,'HTTP',r&&r.status());continue;}
   const issues=await p.evaluate(check);issues.forEach(i=>console.log(w,u,i));}}
 await b.close();})();
