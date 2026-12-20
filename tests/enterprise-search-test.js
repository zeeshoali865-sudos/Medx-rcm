"use strict";
// Lightweight behavior test of the actual module filtering script; no web server/PHI.
const assert=require("node:assert/strict"),vm=require("node:vm"),fs=require("node:fs"),path=require("node:path");
function makeItem(name){return {dataset:{entName:name},hidden:false,textContent:name};}
const a=makeItem("PATIENT CARE Appointments"),b=makeItem("REVENUE CYCLE Claims"),c=makeItem("REVENUE CYCLE Denials");
const groups=[[a],[b,c]].map(items=>({hidden:false,querySelectorAll:()=>items}));
const empty={hidden:true};
let onInput=null;
const field={value:"",addEventListener:(ev,fn)=>{assert.equal(ev,"input");onInput=fn;}};
const root={querySelector:(s)=>s==="[data-ent-filter]"?field:empty,querySelectorAll:()=>groups};
const doc={readyState:"complete",querySelectorAll:()=>[root],getElementById:()=>null};
vm.runInNewContext(fs.readFileSync(path.join(__dirname,"../assets/js/enterprise.js"),"utf8"),{document:doc});
assert.equal(a.hidden,false);assert.equal(b.hidden,false);
field.value="revenue claims";onInput();
assert.equal(a.hidden,true);assert.equal(b.hidden,false);assert.equal(c.hidden,true);assert.equal(groups[0].hidden,true);assert.equal(empty.hidden,true);
field.value="unavailable";onInput();
assert.equal(empty.hidden,false);assert.equal(groups[1].hidden,true);
field.value="";onInput();assert.equal(empty.hidden,true);assert.equal(c.hidden,false);
console.log("PASS: filter, group visibility, multiple search terms, empty state, clear.");
