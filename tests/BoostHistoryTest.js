const fs=require('node:fs'),vm=require('node:vm'),assert=require('node:assert/strict');
const scope={window:{}};
vm.runInNewContext(fs.readFileSync('assets/boost-history.js','utf8'),scope);
const component=scope.window.PaperbellBoostHistory;
function context(){const c=Object.assign(component.data(),component.methods);for(const [key,get] of Object.entries(component.computed))Object.defineProperty(c,key,{get:()=>get.call(c)});return c;}
async function test(){
 const c=context();c.api=async action=>{assert.equal(action,'shopee_boost_history');return{items:Array.from({length:25},(_,i)=>({at:'2026-12-22T03:00:00Z',item_id:String(i),name:i===0?'<img src=x onerror=alert(1)>':'Planner',sku:'SKU-'+i}))}};
 await c.load();assert.equal(c.rows.length,20);assert.equal(c.pages,2);c.page=2;assert.equal(c.rows.length,5);
 c.search='sku-24';component.watch.search.call(c);assert.equal(c.page,1);assert.equal(c.rows[0].item_id,'24');
 c.search='missing';assert.equal(c.rows.length,0);
 assert.match(c.time('2026-12-22T03:00:00Z'),/10[.:]00.*WIB/);
 c.api=async()=>{throw new Error('Connection failed')};await c.load();assert.equal(c.loading,false);assert.equal(c.error,'Connection failed');
 assert(!component.template.includes('v-html'),'Product names must use escaped interpolation.');
 console.log('Boost history UI tests passed');
}
test().catch(e=>{console.error(e);process.exitCode=1});
