import assert from 'node:assert/strict';
import {A5_RATIO,dimensions,worldPoint,localPoint,containsPoint,bounds,arrange,centerPapers,validateProject} from '../assets/mockup-core.mjs';
const paper=(id='a')=>({id,kind:'paper',name:'Original PDF',src:'',ratio:1,x:430,y:900,width:691,angle:27,holes:6,shadow:true});
const object=paper();
assert.equal(dimensions(object).width/dimensions(object).height,A5_RATIO,'A5 is derived, even if stored ratio is wrong');
const local={x:82,y:-210},world=worldPoint(local,object),roundtrip=localPoint(world,object);
assert.ok(Math.abs(local.x-roundtrip.x)<1e-9&&Math.abs(local.y-roundtrip.y)<1e-9,'Rotated dragging coordinates round trip');
assert.equal(containsPoint(world,object),true);assert.equal(containsPoint(worldPoint({x:500,y:0},object),object),false);
for(const n of [1,2,4,8,12])for(const layout of ['row','natural','grid']){
  const papers=Array.from({length:n},(_,i)=>paper(String(i))),prop={...paper('prop'),kind:'prop',x:30,y:40,ratio:1};
  arrange([...papers,prop],layout);
  for(const o of papers)assert.ok(Math.abs(dimensions(o).width/dimensions(o).height-A5_RATIO)<1e-12);
  const all=papers.map(bounds);assert.ok(Math.abs((Math.min(...all.map(o=>o.left))+Math.max(...all.map(o=>o.right)))/2-1000)<1e-9);
  assert.ok(Math.abs((Math.min(...all.map(o=>o.top))+Math.max(...all.map(o=>o.bottom)))/2-1000)<1e-9);
  assert.equal(prop.x,30);assert.equal(prop.y,40,'Auto layouts must not move ornaments');
}
const original=[paper('a'),{...paper('b'),x:1100,y:1200}];const delta={x:original[1].x-original[0].x,y:original[1].y-original[0].y};centerPapers(original);
assert.equal(original[1].x-original[0].x,delta.x);assert.equal(original[1].y-original[0].y,delta.y,'Centering preserves arrangement');
const project=()=>({format:'paperbell-mockup',version:1,background:{src:'',color:'#f6eee5'},objects:[paper()]});
assert.equal(validateProject(project()).objects[0].ratio,A5_RATIO);
assert.equal(validateProject(project()).objects[0].thickness,4,'Old projects retain their original thin edge');
const thick=project();thick.objects[0].thickness=14;assert.equal(validateProject(thick).objects[0].thickness,14);
thick.objects[0].thickness=Infinity;assert.throws(()=>validateProject(thick),/Ketebalan/);
for(const src of ['https://outside.example/a.png','javascript:alert(1)','assets/../../config.php','data:image/svg+xml;base64,PHN2Zz4=']){
  const value=project();value.objects[0].src=src;assert.throws(()=>validateProject(value),/Objek/,'Projects cannot load arbitrary network or executable content');
}
const invalid=project();invalid.objects[0].width=NaN;assert.throws(()=>validateProject(invalid),/Ukuran/);
const duplicate=project();duplicate.objects.push(paper());assert.throws(()=>validateProject(duplicate),/Objek/);
console.log('PASS: A5 invariants, rotated hit testing, crop-centered layouts, ornament preservation, and project validation.');
