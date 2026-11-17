import {SIZE,A5_RATIO,angleRad,clamp,dimensions,localPoint,worldPoint,containsPoint,arrange,centerPapers,validateProject} from './mockup-core.mjs?v=2';

const $ = id => document.getElementById(id);
const canvas = $('stage'), ctx = canvas.getContext('2d');
const sampleNames = {b:'Cat & Matcha',c:'Cat Café',g:'Matcha Treats',h:'Cat Ice Cream'};
const images = new Map(), history = [], future = [];
let state = {format:'paperbell-mockup',version:1,background:{color:'#edf0e5',src:'assets/mockup-backgrounds/matcha-cafe.jpg'},objects:[]};
let selected = null, gesture = null, frame = 0, autosaveTimer, toastTimer, pdfGeneration = 0, pdfModule;
let database, saving = false, saveAgain = false;
const selectedObject = () => state.objects.find(o => o.id === selected);
const snapshot = () => JSON.stringify(state);
const uid = () => crypto.randomUUID?.() || `object-${Date.now()}-${Math.random().toString(36).slice(2)}`;
function toast(message, error = false) {
  $('toast').textContent = message; $('toast').dataset.error = String(error); $('toast').hidden = false;
  clearTimeout(toastTimer); toastTimer = setTimeout(() => { $('toast').hidden = true; }, error ? 7000 : 3500);
}
function guarded(fn) { return async (...args) => { try { await fn(...args); } catch(e) { console.error(e); toast(e.message || 'Ada kendala. Silakan coba lagi.',true); } }; }
function getImage(src) {
  if (!src) return Promise.resolve(null);
  if (!images.has(src)) images.set(src,new Promise((resolve,reject) => {
    const img = new Image(); img.onload = () => resolve(img); img.onerror = () => { images.delete(src); reject(new Error('Gambar tidak dapat dibaca. Coba upload ulang.')); }; img.src = src;
  }));
  return images.get(src);
}
let readyImages = new Map();
async function preload(project = state) {
  const sources = [...new Set([project.background.src,...project.objects.map(o=>o.src)].filter(Boolean))];
  await Promise.all(sources.map(async src => { readyImages.set(src,await getImage(src)); }));
}
function cover(context,img,w,h) {
  const scale = Math.max(w/img.width,h/img.height), width=img.width*scale,height=img.height*scale;
  context.drawImage(img,(w-width)/2,(h-height)/2,width,height);
}
function holePositions(object,height) {
  if (object.holes === 6) return [35,54,73,137,156,175].map(mm=>height*mm/210);
  if (object.holes === 20) return Array.from({length:20},(_,i)=>height*(10+i*10)/210);
  return [];
}
function drawObject(context,object) {
  const {width,height} = dimensions(object), img = readyImages.get(object.src);
  context.save(); context.translate(object.x,object.y); context.rotate(angleRad(object.angle));
  if (object.shadow) {
    context.shadowColor = 'rgba(42,39,24,.22)'; context.shadowBlur = 18; context.shadowOffsetX = 5; context.shadowOffsetY = 13;
  }
  if (object.kind === 'paper') {
    // Build an even-odd paper path. Holes reveal the actual scene below.
    const path = new Path2D(); path.rect(-width/2,-height/2,width,height);
    const holes = holePositions(object,height), hx=-width/2+width*6/148,r=width*2.5/148;
    holes.forEach(y=>{ path.moveTo(hx+r,y-height/2);path.arc(hx,y-height/2,r,0,Math.PI*2); });
    const depth=object.thickness??4;
    context.fillStyle='#e2e1db';
    context.save();context.translate(depth*.12,depth);context.fill(path,'evenodd');context.restore();
    context.shadowColor='transparent';
    // Thin alternating edge layers add volume without touching the original artwork.
    for(let offset=depth;offset>0;offset-=1){
      context.save();context.translate(offset*.12,offset);context.fillStyle=Math.round(offset)%3===0?'#deded6':'#f2f1eb';context.fill(path,'evenodd');context.restore();
    }
    context.fillStyle='#fff';context.fill(path,'evenodd');
    context.save();context.clip(path,'evenodd');
    if (img) {
      // Fit the complete page uniformly. Never stretch imported artwork to a new aspect ratio.
      const scale=Math.min(width/img.width,height/img.height),iw=img.width*scale,ih=img.height*scale;
      context.drawImage(img,-iw/2,-ih/2,iw,ih);
    }
    context.restore();
    context.strokeStyle='rgba(50,50,30,.12)';context.lineWidth=.8;context.strokeRect(-width/2,-height/2,width,height);
    // A faint inner rim makes punched holes read naturally without painting over artwork.
    context.strokeStyle='rgba(60,55,35,.1)';holes.forEach(y=>{context.beginPath();context.arc(hx,y-height/2,r,0,Math.PI*2);context.stroke();});
  } else if (img) context.drawImage(img,-width/2,-height/2,width,height);
  context.restore();
}
function handlePoints(object) {
  const {width,height}=dimensions(object);
  return { rotate:worldPoint({x:0,y:-height/2-65},object), scale:worldPoint({x:width/2,y:height/2},object) };
}
function drawSelection(context,object) {
  const {width,height}=dimensions(object);
  context.save();context.translate(object.x,object.y);context.rotate(angleRad(object.angle));
  context.strokeStyle='#42684b';context.lineWidth=3;context.setLineDash([10,8]);context.strokeRect(-width/2-3,-height/2-3,width+6,height+6);context.setLineDash([]);
  context.beginPath();context.moveTo(0,-height/2);context.lineTo(0,-height/2-65);context.stroke();
  context.fillStyle='#fff';context.beginPath();context.arc(0,-height/2-65,15,0,Math.PI*2);context.fill();context.stroke();
  context.fillRect(width/2-13,height/2-13,26,26);context.strokeRect(width/2-13,height/2-13,26,26);context.restore();
}
function render(context,editor = false) {
  context.clearRect(0,0,SIZE,SIZE);context.fillStyle=state.background.color;context.fillRect(0,0,SIZE,SIZE);
  const bg=readyImages.get(state.background.src);if(bg)cover(context,bg,SIZE,SIZE);
  state.objects.forEach(o=>drawObject(context,o));
  if (editor && $('guides').checked) {
    context.save();context.strokeStyle='rgba(60,91,66,.45)';context.lineWidth=2;context.setLineDash([12,14]);context.strokeRect(200,200,1600,1600);context.restore();
  }
  const object=selectedObject();if(editor&&object)drawSelection(context,object);
}
function scheduleDraw() { if(!frame) frame=requestAnimationFrame(()=>{frame=0;render(ctx,true);}); }
function syncUI() {
  const o=selectedObject();$('object-controls').hidden=!o;$('empty-selection').hidden=!!o;
  $('selection-title').textContent=o ? (o.kind==='paper'?'Kertas A5':'Ornamen') : 'Pilih kertas';
  if(o){
    $('object-name').value=o.name;$('object-x').value=(o.x/SIZE*100).toFixed(1);$('object-y').value=(o.y/SIZE*100).toFixed(1);
    $('object-width').value=o.width/SIZE*100;$('object-width-number').value=(o.width/SIZE*100).toFixed(1);
    $('object-angle').value=o.angle;$('object-angle-number').value=o.angle.toFixed(1);$('angle-value').textContent=`${o.angle.toFixed(1)}°`;
    $('object-shadow').checked=o.shadow;$('object-holes').value=o.holes;$('hole-label').hidden=o.kind!=='paper';$('paper-size').hidden=o.kind!=='paper';
    $('thickness-label').hidden=o.kind!=='paper';$('object-thickness').value=o.thickness??4;
    $('backward').disabled=state.objects.indexOf(o)===0;$('forward').disabled=state.objects.indexOf(o)===state.objects.length-1;
  }
  $('undo').disabled=!history.length;$('redo').disabled=!future.length;
  $('layers').replaceChildren();
  [...state.objects].reverse().forEach(o=>{
    const b=document.createElement('button');b.className=`layer${o.id===selected?' selected':''}`;
    const thumb=document.createElement('img');thumb.alt='';if(o.src)thumb.src=o.src;
    const name=document.createElement('span');name.className='layer-name';name.textContent=o.name;
    const type=document.createElement('small');type.textContent=o.kind==='paper'?'A5':'PNG';
    b.append(thumb,name,type);b.onclick=()=>{selected=o.id;syncUI();scheduleDraw();};$('layers').append(b);
  });
}
function saveSoon() { $('save-status').textContent='Menyimpan…';clearTimeout(autosaveTimer);autosaveTimer=setTimeout(saveBrowser,600); }
function record(before) {
  if(before===snapshot())return;
  history.push(before);if(history.length>40)history.shift();future.length=0;syncUI();scheduleDraw();saveSoon();
}
function mutate(fn){const before=snapshot();fn();record(before);}
function newObject(kind,src,name,ratio=A5_RATIO){
  if(state.objects.length>=60)throw new Error('Maksimum 60 objek per proyek.');
  return {id:uid(),kind,src,name:name.slice(0,100),ratio:kind==='paper'?A5_RATIO:ratio,x:SIZE/2,y:SIZE/2,width:kind==='paper'?690:320,angle:0,holes:0,shadow:true,thickness:kind==='paper'?4:0};
}
async function addObject(kind,src,name){
  const img=src?await getImage(src):null;if(img)readyImages.set(src,img);
  mutate(()=>{const object=newObject(kind,src,name,img?img.width/img.height:A5_RATIO);state.objects.push(object);selected=object.id;});
}
function point(event){const r=canvas.getBoundingClientRect();return{x:(event.clientX-r.left)*SIZE/r.width,y:(event.clientY-r.top)*SIZE/r.height};}
canvas.addEventListener('pointerdown',event=>{
  if(event.button!==0)return;
  const p=point(event),o=selectedObject();let mode='move',hit;
  if(o){const handles=handlePoints(o),radius=24*SIZE/canvas.getBoundingClientRect().width;for(const key of ['rotate','scale'])if(Math.hypot(p.x-handles[key].x,p.y-handles[key].y)<radius){mode=key;hit=o;break;}}
  hit ||= [...state.objects].reverse().find(o=>containsPoint(p,o));
  selected=hit?.id??null;syncUI();scheduleDraw();canvas.focus();
  if(!hit)return;
  gesture={before:snapshot(),mode,start:p,original:{...hit},angle:Math.atan2(p.y-hit.y,p.x-hit.x),distance:Math.hypot(p.x-hit.x,p.y-hit.y)};
  canvas.setPointerCapture(event.pointerId);event.preventDefault();
});
canvas.addEventListener('pointermove',event=>{
  const p=point(event);if(!gesture)return;
  const o=selectedObject(),g=gesture;if(!o)return;
  if(g.mode==='move'){o.x=clamp(g.original.x+p.x-g.start.x,-SIZE,SIZE*2);o.y=clamp(g.original.y+p.y-g.start.y,-SIZE,SIZE*2);}
  if(g.mode==='rotate'){
    let angle=g.original.angle+(Math.atan2(p.y-o.y,p.x-o.x)-g.angle)*180/Math.PI;
    angle=((angle+180)%360+360)%360-180;o.angle=event.shiftKey?Math.round(angle/15)*15:angle;
  }
  if(g.mode==='scale')o.width=clamp(g.original.width*Math.hypot(p.x-o.x,p.y-o.y)/Math.max(1,g.distance),100,2000);
  scheduleDraw();
});
function finishGesture(){if(!gesture)return;const before=gesture.before;gesture=null;record(before);syncUI();}
canvas.addEventListener('pointerup',finishGesture);canvas.addEventListener('pointercancel',finishGesture);canvas.addEventListener('lostpointercapture',finishGesture);
const bind=(id,fn)=>{$(id).addEventListener('change',()=>{const o=selectedObject();if(o)mutate(()=>fn(o,$(id).value));});};
bind('object-name',(o,v)=>{o.name=v.trim().slice(0,100)||'Kertas';});
bind('object-x',(o,v)=>{o.x=clamp(Number(v)||0,-100,200)*SIZE/100;});bind('object-y',(o,v)=>{o.y=clamp(Number(v)||0,-100,200)*SIZE/100;});
bind('object-width-number',(o,v)=>{o.width=clamp(Number(v)||5,5,100)*SIZE/100;});bind('object-angle-number',(o,v)=>{o.angle=clamp(Number(v)||0,-180,180);});
bind('object-holes',(o,v)=>{o.holes=Number(v);});$('object-shadow').onchange=()=>{const o=selectedObject();if(o)mutate(()=>{o.shadow=$('object-shadow').checked;});};
bind('object-thickness',(o,v)=>{o.thickness=clamp(Number(v)||0,0,40);});
for(const [id,key,convert]of [['object-width','width',v=>Number(v)*SIZE/100],['object-angle','angle',Number]]){
  let before;$(id).addEventListener('input',()=>{const o=selectedObject();if(!o)return;before??=snapshot();o[key]=convert($(id).value);$(key==='width'?'object-width-number':'object-angle-number').value=key==='width'?(o.width/SIZE*100).toFixed(1):o.angle.toFixed(1);$('angle-value').textContent=`${o.angle.toFixed(1)}°`;scheduleDraw();});
  $(id).addEventListener('change',()=>{if(before){record(before);before=null;}});
}
function reorder(direction){const o=selectedObject();if(!o)return;mutate(()=>{const i=state.objects.indexOf(o),j=clamp(i+direction,0,state.objects.length-1);state.objects.splice(i,1);state.objects.splice(j,0,o);});}
$('backward').onclick=()=>reorder(-1);$('forward').onclick=()=>reorder(1);
$('duplicate').onclick=guarded(()=>{const o=selectedObject();if(!o)return;if(state.objects.length>=60)throw new Error('Maksimum 60 objek.');mutate(()=>{const clone={...o,id:uid(),x:o.x+30,y:o.y+30,name:`${o.name.slice(0,90)} (copy)`};state.objects.push(clone);selected=clone.id;});});
$('remove').onclick=()=>{if(selected)mutate(()=>{state.objects=state.objects.filter(o=>o.id!==selected);selected=null;});};
async function travel(from,to){if(!from.length)return;const next=validateProject(JSON.parse(from[from.length-1]));await preload(next);to.push(snapshot());from.pop();state=next;selected=state.objects.some(o=>o.id===selected)?selected:null;syncUI();scheduleDraw();saveSoon();}
$('undo').onclick=guarded(()=>travel(history,future));$('redo').onclick=guarded(()=>travel(future,history));
document.addEventListener('keydown',event=>{
  if(/INPUT|TEXTAREA|SELECT/.test(event.target.tagName)||event.target.isContentEditable||$('pdf-dialog').open)return;
  if((event.ctrlKey||event.metaKey)&&event.key.toLowerCase()==='z'){event.preventDefault();guarded(()=>event.shiftKey?travel(future,history):travel(history,future))();return;}
  if((event.ctrlKey||event.metaKey)&&event.key.toLowerCase()==='s'){event.preventDefault();$('save-project').click();return;}
  const o=selectedObject();if(!o)return;
  if(event.key==='Delete'||event.key==='Backspace'){event.preventDefault();$('remove').click();}
  if(['ArrowUp','ArrowDown','ArrowLeft','ArrowRight'].includes(event.key)){event.preventDefault();const step=event.shiftKey?20:2;mutate(()=>{if(event.key==='ArrowLeft')o.x-=step;if(event.key==='ArrowRight')o.x+=step;if(event.key==='ArrowUp')o.y-=step;if(event.key==='ArrowDown')o.y+=step;});}
});
$('guides').onchange=scheduleDraw;
document.querySelectorAll('[data-layout]').forEach(b=>{b.onclick=()=>mutate(()=>arrange(state.objects,b.dataset.layout));});
$('center-group').onclick=()=>mutate(()=>centerPapers(state.objects));
$('add-blank').onclick=guarded(()=>addObject('paper','','Kertas A5'));
async function changeBackground(src,color=state.background.color){if(src)readyImages.set(src,await getImage(src));mutate(()=>{state.background={src,color};});}
document.querySelectorAll('[data-color]').forEach(b=>{b.onclick=guarded(()=>{ $('background-color').value=b.dataset.color;return changeBackground('',b.dataset.color); });});
$('background-color').onchange=guarded(()=>changeBackground('',$('background-color').value));
$('cafe-background').onclick=guarded(()=>changeBackground('assets/mockup-backgrounds/matcha-cafe.jpg'));
function readFile(file){return new Promise((resolve,reject)=>{const reader=new FileReader();reader.onload=()=>resolve(reader.result);reader.onerror=()=>reject(new Error('File tidak dapat dibaca.'));reader.readAsDataURL(file);});}
async function imageFile(file){if(file.size>30*1024*1024)throw new Error('Ukuran gambar maksimum 30 MB.');if(!['image/png','image/jpeg','image/webp'].includes(file.type))throw new Error('Gunakan JPG, PNG, atau WebP.');return readFile(file);}
$('background-file').onchange=guarded(async event=>{const file=event.target.files[0];if(file)await changeBackground(await imageFile(file));event.target.value='';});
async function pdfLibrary(){return pdfModule??=import('./pdfjs/pdf.min.mjs').then(lib=>{lib.GlobalWorkerOptions.workerSrc=new URL('./pdfjs/pdf.worker.min.mjs',import.meta.url).href;return lib;});}
async function importPdf(file){
  if(file.size>60*1024*1024)throw new Error('Ukuran PDF maksimum 60 MB.');
  const generation=++pdfGeneration,lib=await pdfLibrary();
  const doc=await lib.getDocument({data:new Uint8Array(await file.arrayBuffer()),cMapUrl:new URL('./pdfjs/cmaps/',import.meta.url).href,cMapPacked:true,standardFontDataUrl:new URL('./pdfjs/standard_fonts/',import.meta.url).href,wasmUrl:new URL('./pdfjs/wasm/',import.meta.url).href,isEvalSupported:false}).promise;
  $('pdf-title').textContent=file.name;$('pdf-pages').replaceChildren();if(!$('pdf-dialog').open)$('pdf-dialog').showModal();
  try{
    // Keep the document alive until the dialog closes; chosen page is rendered at export quality.
    const closed=new Promise(resolve=>$('pdf-dialog').addEventListener('close',resolve,{once:true}));
    for(let i=1;i<=Math.min(doc.numPages,80);i++){
      if(generation!==pdfGeneration||!$('pdf-dialog').open)break;
      const page=await doc.getPage(i),v=page.getViewport({scale:.34}),thumb=document.createElement('canvas');thumb.width=v.width;thumb.height=v.height;
      await page.render({canvasContext:thumb.getContext('2d'),viewport:v}).promise;
      const button=document.createElement('button');button.type='button';const label=document.createElement('span');label.textContent=`Halaman ${i}`;button.append(thumb,label);
      button.onclick=guarded(async()=>{
        button.disabled=true;label.textContent='Menambahkan…';
        try{
          const view=page.getViewport({scale:1600/page.getViewport({scale:1}).height}),render=document.createElement('canvas');render.width=Math.round(view.width);render.height=Math.round(view.height);
          await page.render({canvasContext:render.getContext('2d'),viewport:view}).promise;
          await addObject('paper',render.toDataURL('image/png'),`${file.name.replace(/\.pdf$/i,'')} · p${i}`);
          toast(`Halaman ${i} ditambahkan. Pilih halaman lain atau tutup.`);
        }finally{button.disabled=false;label.textContent=`Halaman ${i}`;}
      });$('pdf-pages').append(button);
    }
    if(doc.numPages>80)toast('Menampilkan 80 halaman pertama. Pecah PDF untuk halaman berikutnya.');
    await closed;
  }finally{await doc.destroy();}
}
async function importFiles(files,kind='paper'){
  for(const file of files){if(file.type==='application/pdf'||/\.pdf$/i.test(file.name)){await importPdf(file);}else{await addObject(kind,await imageFile(file),file.name.replace(/\.[^.]+$/,''));}}
}
for(const [id,kind]of [['art-file','paper'],['prop-file','prop']])$(id).onchange=guarded(async event=>{try{await importFiles([...event.target.files],kind);}finally{event.target.value='';}});
$('canvas-wrap').addEventListener('dragover',e=>{e.preventDefault();$('canvas-wrap').classList.add('drag-over');});
$('canvas-wrap').addEventListener('dragleave',()=>{$('canvas-wrap').classList.remove('drag-over');});
$('canvas-wrap').addEventListener('drop',guarded(async e=>{e.preventDefault();$('canvas-wrap').classList.remove('drag-over');await importFiles([...e.dataTransfer.files]);}));
for(const [key,name]of Object.entries(sampleNames)){
  const b=document.createElement('button'),img=document.createElement('img'),label=document.createElement('span');img.src=`assets/mockup-samples/matcha-${key}.png`;img.alt='';label.textContent=name;b.append(img,label);b.onclick=guarded(()=>addObject('paper',img.getAttribute('src'),name));$('samples').append(b);
}
$('load-demo').onclick=guarded(async()=>{
  const before=snapshot();if(state.objects.length>56)throw new Error('Tidak cukup ruang untuk empat contoh.');
  const objects=[];for(const key of ['h','c','g','b']){const src=`assets/mockup-samples/matcha-${key}.png`;readyImages.set(src,await getImage(src));objects.push(newObject('paper',src,sampleNames[key]));}
  objects.forEach(o=>{o.holes=6;});arrange(objects,'natural');state.objects.push(...objects);selected=objects[objects.length-1].id;record(before);
});
function download(blob,name){const url=URL.createObjectURL(blob),a=document.createElement('a');a.href=url;a.download=name;a.click();setTimeout(()=>URL.revokeObjectURL(url),30000);}
$('export').onclick=guarded(async()=>{
  const button=$('export');button.disabled=true;
  try{await preload();const output=document.createElement('canvas');output.width=SIZE;output.height=SIZE;render(output.getContext('2d'),false);const blob=await new Promise(resolve=>output.toBlob(resolve,'image/png'));if(!blob)throw new Error('Ekspor gagal.');download(blob,`paperbell-mockup-${new Date().toISOString().slice(0,10)}.png`);toast('PNG 2000 × 2000 siap. Panduan dan seleksi tidak ikut.');}finally{button.disabled=false;}
});
async function portableProject(){
  const result=JSON.parse(snapshot());const sources=[result.background,...result.objects];
  for(const object of sources)if(object.src&&!object.src.startsWith('data:')){const response=await fetch(object.src);if(!response.ok)throw new Error('Asset proyek tidak tersedia.');object.src=await readFile(await response.blob());}
  return result;
}
$('save-project').onclick=guarded(async()=>{download(new Blob([JSON.stringify(await portableProject())],{type:'application/json'}),'paperbell-mockup.project.json');toast('Proyek disimpan beserta gambar aslinya.');});
$('open-project').onclick=()=>$('project-file').click();
$('project-file').onchange=guarded(async event=>{
  const file=event.target.files[0];if(!file)return;
  try{
    if(file.size>120*1024*1024)throw new Error('File proyek maksimum 120 MB.');
    const next=validateProject(JSON.parse(await file.text()));await preload(next);const before=snapshot();state=next;selected=null;record(before);syncUI();scheduleDraw();toast('Proyek dibuka.');
  }finally{event.target.value='';}
});
$('copy-prompt').onclick=guarded(async()=>{
  const theme=$('background-theme').value.trim()||'light pastel stationery';
  const prompt=`Create a square 2000x2000 photorealistic overhead flat lay background for an Etsy A5 stationery mockup. Theme: ${theme}. Very light airy matte tabletop, soft natural daylight. Small varied kawaii desk accessories only at extreme outer corners, partially cropped is fine. Keep the entire central 90% width and central 70% height completely empty and evenly lit for adding paper later. No paper, no notebook, no binder, no text, no lettering, no watermark. Gentle contact shadows under accessories, cohesive pastel colors.`;
  try{await navigator.clipboard.writeText(prompt);toast('Prompt disalin. Tempel di chat untuk generate background.');}catch{const area=document.createElement('textarea');area.value=prompt;$('pdf-pages').replaceChildren(area);$('pdf-title').textContent='Salin prompt background';$('pdf-dialog').showModal();area.select();}
});
function openDatabase(){return new Promise((resolve,reject)=>{const request=indexedDB.open('paperbell-mockup-studio',1);request.onupgradeneeded=()=>request.result.createObjectStore('projects');request.onsuccess=()=>resolve(request.result);request.onerror=()=>reject(request.error);});}
async function saveBrowser(){
  if(saving){saveAgain=true;return;}saving=true;
  try{database??=await openDatabase();const value=JSON.parse(snapshot());await new Promise((resolve,reject)=>{const tx=database.transaction('projects','readwrite');tx.objectStore('projects').put(value,'current');tx.oncomplete=resolve;tx.onerror=()=>reject(tx.error);tx.onabort=()=>reject(tx.error);});$('save-status').textContent='Tersimpan otomatis di browser ini';}
  catch{$('save-status').textContent='Penyimpanan browser tidak tersedia. Unduh proyek untuk menyimpan.';}
  finally{saving=false;if(saveAgain){saveAgain=false;saveBrowser();}}
}
async function boot(){
  try{database=await openDatabase();const saved=await new Promise((resolve,reject)=>{const tx=database.transaction('projects','readonly'),request=tx.objectStore('projects').get('current');request.onsuccess=()=>resolve(request.result);request.onerror=()=>reject(request.error);});if(saved){const next=validateProject(saved);await preload(next);state=next;$('save-status').textContent='Proyek terakhir dipulihkan';}}
  catch{$('save-status').textContent='Gunakan Simpan proyek untuk backup.';}
  await preload();syncUI();scheduleDraw();
}
document.addEventListener('visibilitychange',()=>{if(document.hidden){clearTimeout(autosaveTimer);saveBrowser();}});
guarded(boot)();
