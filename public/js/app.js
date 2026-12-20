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
const f=document.getElementById('brief');if(f){const steps=[...f.querySelectorAll('.fs')];let s=0,key='temer_'+f.dataset.draft+'_v4';
 try{const d=JSON.parse(localStorage[key]||'{}');for(const[k,v]of Object.entries(d)){[...f.elements].filter(i=>i.name===k).forEach(i=>i.type==='checkbox'?i.checked=v:i.value=v)}}catch{}
 const save=()=>{try{const d={};[...f.elements].forEach(i=>{if(i.name&&i.name[0]!=='_'&&(i.name!=='total_cost'||!i.disabled))d[i.name]=i.type==='checkbox'?i.checked:i.value});localStorage[key]=JSON.stringify(d)}catch{}};
 const businessCase=f.elements.business_case,businessCaseField=document.getElementById('business-case-field');
 const fastingOption=f.elements.fasting_option,fastingOptionField=document.getElementById('fasting-option-field');
 const justification=f.elements.justification,justificationField=document.getElementById('justification-field');
 const recurring=f.elements.is_recurring,dateField=document.getElementById('single-date-field'),recurrenceFields=document.getElementById('recurrence-fields');
 const occurrenceList=document.getElementById('occurrence-list'),recurrenceWarning=document.getElementById('recurrence-warning');
 const recurrenceStart=f.elements.recurrence_start,recurrenceEnd=f.elements.recurrence_end,frequency=f.elements.recurrence_frequency;
 const singleCostField=document.getElementById('single-cost-field'),recurringCostField=document.getElementById('recurring-cost-field');
 const singleCost=f.querySelector('#single-cost-field [name="total_cost"]'),calculatedCost=document.getElementById('calculated-total-cost');
 const costPerEvent=f.elements.cost_per_event;
 const dateValue=date=>`${date.getFullYear()}-${String(date.getMonth()+1).padStart(2,'0')}-${String(date.getDate()).padStart(2,'0')}`;
 const parseDate=value=>value?new Date(`${value}T00:00:00`):null;
 const lastDay=(year,month)=>new Date(year,month+1,0).getDate();
 const addMonths=(date,months)=>{const year=date.getFullYear(),month=date.getMonth()+months,day=Math.min(date.getDate(),lastDay(year,month));return new Date(year,month,day)};
 const generateDates=()=>{
  const start=parseDate(recurrenceStart.value),end=parseDate(recurrenceEnd.value),step=frequency.value;
  if(!start||!end||!step||end<start)return [];
  const maxEnd=addMonths(start,3);
  if(end>maxEnd)return [];
  const dates=[];
  for(let index=0;;index++){
   let date=new Date(start);
   if(step==='daily')date.setDate(start.getDate()+index);
   if(step==='weekly')date.setDate(start.getDate()+index*7);
   if(step==='biweekly')date.setDate(start.getDate()+index*14);
   if(step==='monthly')date=addMonths(start,index);
   if(date>end)break;
   dates.push(dateValue(date));
  }
  return dates
 };
 const updateRecurrence=()=>{
  const isRecurring=recurring.checked;
  dateField.hidden=isRecurring;recurrenceFields.hidden=!isRecurring;
  f.elements.event_date.disabled=isRecurring;f.elements.event_date.required=!isRecurring;
  frequency.disabled=!isRecurring;frequency.required=isRecurring;
  recurrenceStart.disabled=!isRecurring;recurrenceStart.required=isRecurring;
  recurrenceEnd.disabled=!isRecurring;recurrenceEnd.required=isRecurring;
  if(costPerEvent){costPerEvent.disabled=!isRecurring;costPerEvent.required=isRecurring}
  if(singleCostField)singleCostField.hidden=isRecurring;
  if(singleCost)singleCost.disabled=isRecurring;
  if(recurringCostField)recurringCostField.hidden=!isRecurring;
  if(calculatedCost)calculatedCost.disabled=!isRecurring;
  recurrenceEnd.setCustomValidity('');
  recurrenceWarning.hidden=true;occurrenceList.replaceChildren();
  if(!isRecurring)return;
  const start=parseDate(recurrenceStart.value),end=parseDate(recurrenceEnd.value);
  if(start){
   const maxEnd=addMonths(start,3);recurrenceEnd.max=dateValue(maxEnd);
   if(end&&end>maxEnd){
    const message='The end date exceeds the maximum recurring period of 3 months.';
    recurrenceWarning.textContent=message;recurrenceWarning.hidden=false;recurrenceEnd.setCustomValidity(message);
    return;
   }
  }else{recurrenceEnd.removeAttribute('max')}
  const dates=generateDates();
  if(dates.length){
   const title=document.createElement('p');title.className='muted';title.textContent=`${dates.length} occurrence${dates.length===1?'':'s'}:`;
   const list=document.createElement('ul');dates.forEach(value=>{const item=document.createElement('li');item.textContent=value;list.append(item)});
   occurrenceList.append(title,list)
  }
  const total=(Number(costPerEvent?costPerEvent.value:0)||0)*dates.length;
  const calculatedTotalLabel=document.getElementById('calculated-total-label');
  if(calculatedTotalLabel)calculatedTotalLabel.textContent=`${total.toFixed(2)} ETB`;
  if(calculatedCost)calculatedCost.value=total.toFixed(2)
 };
 const syncConditionalFields=()=>{
  const isExternal=f.elements.event_type.value==='external';
  businessCaseField.hidden=!isExternal;businessCase.required=isExternal;
  const hasExternalProvider=f.elements.trainer.value==='external';
  justificationField.hidden=!hasExternalProvider;justification.required=hasExternalProvider;
  const includesFood=['snacks','lunch','lunch_dinner'].includes(f.elements.refreshment.value);
  fastingOptionField.hidden=!includesFood;
  if(!includesFood)fastingOption.checked=false;
  updateRecurrence()
 };
 const show=()=>{steps.forEach((e,i)=>e.classList.toggle('on',i===s));document.getElementById('bk').style.display=s?'':'none';const n=document.getElementById('nx');n.textContent=s<2?'Next':f.dataset.submitLabel;n.type=s<2?'button':'submit'};
 document.getElementById('nx').onclick=e=>{
  if(s<2){
   e.preventDefault();
   const invalid=s===0?[...steps[s].querySelectorAll('input,select,textarea')].find(field=>field.required&&!field.disabled&&!field.checkValidity()):null;
   if(invalid){invalid.reportValidity();return}
   s++;show()
  }
 };
 document.getElementById('bk').onclick=()=>{s--;show()};
 f.addEventListener('submit',()=>{try{localStorage.removeItem(key)}catch{}});
 const prev=async()=>{const r=await fetch('/events/preview',{method:'POST',headers:{'X-CSRF-TOKEN':document.querySelector('meta[name=csrf-token]').content,Accept:'application/json'},body:new FormData(f)});if(!r.ok)return;const p=await r.json();
  const e=t=>{const d=document.createElement('div');d.textContent=t;return d.innerHTML};
  const approvalPath=p.level===1?'L&D approves.':'L&D and Department Head are consulted; CCSO approves.';
  document.getElementById('package-preview').innerHTML=`<div class=ok>Approval path: <span class="lvl l${p.level}">Level ${p.level}</span><div class=muted>${e(approvalPath)} ${e(p.why.join('; '))}</div></div>`+p.issues.map(i=>`<div class=warn>${e(i)}</div>`).join('')+(p.quotes?`<div class=warn>Upload ${p.quotes} written quote(s) before submitting.</div>`:'')};
 f.addEventListener('change',()=>{syncConditionalFields();save();prev()});
 f.addEventListener('input',()=>{updateRecurrence();save()});
 syncConditionalFields();show();prev()}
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
