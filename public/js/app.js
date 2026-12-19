const css=n=>getComputedStyle(document.documentElement).getPropertyValue(n)||'#888',COL=['#0E6B57','#B8892B','#10243A','#B3261E','#6B7F94'];
function draw(c){const L=JSON.parse(c.dataset.labels),V=JSON.parse(c.dataset.values),r=devicePixelRatio||1,w=c.clientWidth,h=c.clientHeight;c.width=w*r;c.height=h*r;const x=c.getContext('2d');x.scale(r,r);x.font='13px system-ui';x.fillStyle=getComputedStyle(document.body).color;
 const t=V.reduce((a,b)=>a+b,0);if(!t){x.fillText('No data yet',10,20);return}
 if(c.dataset.chart==='donut'){let a=-Math.PI/2;V.forEach((v,i)=>{const d=v/t*2*Math.PI;x.beginPath();x.moveTo(90,h/2);x.arc(90,h/2,80,a,a+d);x.fillStyle=COL[i%5];x.fill();a+=d;x.fillStyle=COL[i%5];x.fillRect(190,20+i*22,12,12);x.fillStyle=getComputedStyle(document.body).color;x.fillText(`${L[i]}: ${v}`,208,31+i*22)});
  x.beginPath();x.arc(90,h/2,40,0,7);x.fillStyle=getComputedStyle(document.body).backgroundColor==='rgba(0, 0, 0, 0)'?'#fff':getComputedStyle(document.querySelector('.card')).backgroundColor;x.fill()}
 else{const m=Math.max(...V),bw=w/V.length;V.forEach((v,i)=>{const bh=(h-50)*v/m;x.fillStyle=COL[i%5];x.fillRect(i*bw+8,h-30-bh,bw-16,bh);x.fillStyle=getComputedStyle(document.body).color;x.fillText(L[i],i*bw+8,h-10);x.fillText(Number(v).toLocaleString(),i*bw+8,h-34-bh)})}}
document.querySelectorAll('canvas[data-chart]').forEach(draw);
document.querySelectorAll('.event-tabs').forEach(tabList=>{
 const tabs=[...tabList.querySelectorAll('[role="tab"]')];
 const activate=activeTab=>{
  tabs.forEach(tab=>{
   const selected=tab===activeTab;
   tab.setAttribute('aria-selected',String(selected));
   tab.tabIndex=selected?0:-1;
   document.getElementById(tab.dataset.eventTab).hidden=!selected
  })
 };
 tabs.forEach((tab,index)=>{
  tab.addEventListener('click',()=>activate(tab));
  tab.addEventListener('keydown',event=>{
   if(event.key!=='ArrowLeft'&&event.key!=='ArrowRight')return;
   event.preventDefault();
   const direction=event.key==='ArrowRight'?1:-1;
   const next=tabs[(index+direction+tabs.length)%tabs.length];
   next.focus();
   activate(next)
  })
 })
});
const f=document.getElementById('brief');if(f){const steps=[...f.querySelectorAll('.fs')];let s=0,key='temer_'+f.dataset.draft+'_v3';
 try{const d=JSON.parse(localStorage[key]||'{}');for(const[k,v]of Object.entries(d)){const i=f.elements[k];if(i)i.type==='checkbox'?i.checked=v:i.value=v}}catch{}
 const save=()=>{try{const d={};[...f.elements].forEach(i=>{if(i.name&&i.name[0]!=='_')d[i.name]=i.type==='checkbox'?i.checked:i.value});localStorage[key]=JSON.stringify(d)}catch{}};
 const businessCase=f.elements.business_case,businessCaseField=document.getElementById('business-case-field');
 const fastingOption=f.elements.fasting_option,fastingOptionField=document.getElementById('fasting-option-field');
 const justification=f.elements.justification,justificationField=document.getElementById('justification-field');
 const syncConditionalFields=()=>{
  const isExternal=f.elements.event_type.value==='external';
  businessCaseField.hidden=!isExternal;businessCase.required=isExternal;
  const hasExternalProvider=f.elements.trainer.value==='external';
  justificationField.hidden=!hasExternalProvider;justification.required=hasExternalProvider;
  const includesFood=['snacks','lunch','lunch_dinner'].includes(f.elements.refreshment.value);
  fastingOptionField.hidden=!includesFood;
  if(!includesFood)fastingOption.checked=false;
 };
 const show=()=>{steps.forEach((e,i)=>e.classList.toggle('on',i===s));document.getElementById('bk').style.display=s?'':'none';const n=document.getElementById('nx');n.textContent=s<2?'Next':f.dataset.submitLabel;n.type=s<2?'button':'submit'};
 document.getElementById('nx').onclick=e=>{if(s<2){e.preventDefault();s++;show()}};document.getElementById('bk').onclick=()=>{s--;show()};
 f.addEventListener('submit',()=>{try{localStorage.removeItem(key)}catch{}});
 const prev=async()=>{if(!f.event_date.value)return;const r=await fetch('/events/preview',{method:'POST',headers:{'X-CSRF-TOKEN':document.querySelector('meta[name=csrf-token]').content,Accept:'application/json'},body:new FormData(f)});if(!r.ok)return;const p=await r.json();
  const e=t=>{const d=document.createElement('div');d.textContent=t;return d.innerHTML};
  const approvalPath=p.level===1?'L&D approves; CCSO is informed.':'L&D and Department Head are consulted; CCSO approves.';
  document.getElementById('prev').innerHTML=`<div class=ok>Approval path: <span class="lvl l${p.level}">Level ${p.level}</span><div class=muted>${e(approvalPath)} ${e(p.why.join('; '))}</div></div>`+p.issues.map(i=>`<div class=warn>${e(i)}</div>`).join('')+(p.quotes?`<div class=warn>Upload ${p.quotes} written quote(s) before submitting.</div>`:'')};
 f.addEventListener('change',()=>{syncConditionalFields();save();prev()});syncConditionalFields();show();prev()}
(async function initCapacitorShell(){
 const cap=window.Capacitor;
 if(!cap||!cap.isNativePlatform||!cap.isNativePlatform())return;
 const plugins=cap.Plugins||{};
 try{await plugins.SystemBars?.setStyle?.({style:'DARK'})}catch{}
 try{await plugins.StatusBar?.setStyle?.({style:'DARK'});await plugins.StatusBar?.setBackgroundColor?.({color:'#202b12'})}catch{}
 try{await plugins.SplashScreen?.hide?.()}catch{}
 if(plugins.App?.addListener){
  plugins.App.addListener('backButton',({canGoBack})=>{
   const brief=document.getElementById('brief');
   if(brief){
    const steps=[...brief.querySelectorAll('.fs')];
    const activeIndex=steps.findIndex(el=>el.classList.contains('on'));
    const backBtn=document.getElementById('bk');
    if(activeIndex>0&&backBtn){backBtn.click();return}
   }
   const atRoot=location.pathname==='/'||location.pathname==='/login';
   if(canGoBack&&!atRoot){window.history.back()}
   else{plugins.App.exitApp()}
  });
 }
})();
