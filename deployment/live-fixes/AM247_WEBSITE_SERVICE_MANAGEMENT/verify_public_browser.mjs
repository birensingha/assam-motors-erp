// AM247 read-only public website browser QA. Does NOT submit a booking/OTP/payment.
import { chromium } from 'playwright';
import fs from 'node:fs';
const result = { url: 'https://assammotors.com/', checks: [], pageErrors: [] };
const browser = await chromium.launch({headless:true,args:['--no-sandbox']});
const page = await browser.newPage({viewport:{width:1365,height:920}});
page.on('pageerror',e=>result.pageErrors.push(String(e.message).slice(0,240)));
try {
  const resp = await page.goto(result.url,{waitUntil:'domcontentloaded',timeout:55000});
  if (!resp || resp.status() >= 400) throw new Error('Homepage HTTP '+resp?.status());
  await page.waitForFunction(()=>
    document.querySelectorAll('#am247-website-service-cards article').length===7,
    {timeout:35000});
  result.checks.push('Seven ERP-managed service cards rendered');
  const cards=await page.locator('#am247-website-service-cards article').allInnerTexts();
  const required=[
    'General Service','Oil Change','AC Service','Brake Repair',
    'Wheel Alignment','Denting / Painting','Diagnostics'
  ];
  for(const name of required) {
    if(!cards.some(s=>s.includes(name)))throw new Error('Missing live service card '+name);
  }
  if(!cards.every(s=>s.includes('Price after inspection')))
    throw new Error('Quotation-only service was displayed with incorrect fixed price');
  result.checks.push('All existing live services listed with quotation label, no invented prices');

  await page.waitForFunction(()=>
    document.querySelector('.pdi-topbar-price')?.textContent?.includes('2,250'),{timeout:35000});
  const banner=await page.locator('.pdi-topbar-price').innerText();
  if(!banner.includes('2,500'))throw new Error('Original PDI rate absent from banner');
  result.checks.push('Production PDI banner ₹2,500 / ₹2,250');

  const options=await page.locator('#bService option').allTextContents();
  for(const name of required){
    if(!options.some(s=>s.trim()===name)) throw new Error('Missing booking option '+name);
  }
  result.checks.push('All seven existing services selectable in booking form');
  const entry=page.locator('#am247-website-service-cards article button').first();
  await entry.click();
  const selected=await page.locator('#bService').inputValue();
  if(!required.includes(selected))throw new Error('Service card did not select booking service');
  result.checks.push('Service card opens preselected booking flow without submitting');
  await page.screenshot({path:'am247-public-website.png',fullPage:true}).catch(()=>{});
  console.log(JSON.stringify({...result,status:'PASS'},null,2));
} catch (err) {
  console.error(JSON.stringify({...result,status:'FAIL',error:String(err?.message||err)},null,2));
  await page.screenshot({path:'am247-public-website-failure.png',fullPage:true}).catch(()=>{});
  process.exitCode=1;
} finally {
  await browser.close();
}
