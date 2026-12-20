// Live public workshop banner browser smoke; never submits OTP/booking/payment.
import {chromium} from 'playwright';
const browser=await chromium.launch({headless:true,args:['--no-sandbox']});
const page=await browser.newPage({viewport:{width:1330,height:870}});
const checks=[];
const errors=[];
page.on('pageerror', e=>errors.push(String(e.message).slice(0,220)));
try {
  const resp=await page.goto('https://assammotors.com/?am247_banner_qa=v3',
    {waitUntil:'domcontentloaded',timeout:50000});
  if(!resp || resp.status()>=400)throw new Error('Home HTTP '+resp?.status());
  await page.waitForFunction(()=>{
    const tags=document.querySelectorAll('.service-banner .service-features .service-tag');
    return tags.length===5 &&
      [...tags].some(x=>x.dataset.service==='Repair & Replacement' && x.hasAttribute('aria-pressed')) &&
      !!document.querySelector('#bService option[data-website-service-key="repair-replacement"]');
  },{timeout:30000});
  const values=await page.locator('.service-banner .service-features .service-tag').evaluateAll(
    els=>els.map(x=>x.dataset.service));
  const expected=['General Service','Diagnostics','Repair & Replacement','AC Service','Wheel Alignment'];
  if(JSON.stringify(values)!==JSON.stringify(expected))
    throw new Error('Mismatch displayed banner services '+JSON.stringify(values));
  checks.push('Blue homepage service banner displays exactly five ERP-managed buttons');

  const serviceOptions=await page.locator('#bService option').allTextContents();
  if(!serviceOptions.includes('Repair & Replacement'))
    throw new Error('Imported Repair & Replacement absent from booking dropdown');
  checks.push('New Repair & Replacement master item is selectable for booking');

  await page.locator('.service-banner .service-features .service-tag[data-service="Diagnostics"]').click();
  await page.locator('.service-banner .service-btn').click();
  if(await page.locator('#bService').inputValue()!=='Diagnostics')
    throw new Error('Blue banner did not open Diagnostics booking');
  checks.push('Blue banner selected service opens corresponding booking form');

  const catalog=await page.evaluate(async()=>{
    const res=await fetch('/api/website-services.php',{cache:'no-store'});
    return await res.json();
  });
  if(catalog.services.filter(x=>x.show_in_banner).length!==5)
    throw new Error('Public API does not expose exactly five featured services');
  checks.push('Public service catalog matches ERP featured flags');
  await page.waitForFunction(()=>document.querySelector('.pdi-topbar-price')?.textContent?.includes('2,250'),
    {timeout:20000});
  checks.push('PDI price preserved at ₹2,250');
  if(errors.length)throw new Error('Browser JavaScript exceptions: '+errors.join(' / '));
  await page.screenshot({path:'am247-workshop-banner-v3.png',fullPage:true}).catch(()=>{});
  console.log(JSON.stringify({status:'PASS',checks,errors},null,2));
}catch(err){
  await page.screenshot({path:'am247-workshop-banner-v3-failed.png',fullPage:true}).catch(()=>{});
  console.error(JSON.stringify({status:'FAIL',error:String(err?.message||err),checks,errors},null,2));
  process.exitCode=1;
}finally{await browser.close();}
