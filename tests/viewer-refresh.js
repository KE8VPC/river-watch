'use strict';
const fs=require('node:fs'),vm=require('node:vm'),assert=require('node:assert/strict');
const source=fs.readFileSync(require('node:path').join(__dirname,'../public/app.js'),'utf8');
const start=source.indexOf('function schedule()'),end=source.indexOf('async function init()',start);assert(start>=0&&end>start);
const schedule=source.slice(start,end);let checks=0;
function scenario(role,value,hidden){const calls=[],ctx={session:{user:{role}},document:{hidden},timer:null,$:()=>({value}),clearInterval:()=>{},setInterval:(fn,ms)=>{ctx.callback=fn;ctx.delay=ms;return 1},run:fn=>fn(),refresh:poll=>calls.push(poll)};vm.runInNewContext(schedule+';schedule();',ctx);return {ctx,calls};}
let t=scenario('viewer','0',true);assert.equal(t.ctx.delay,300000);t.ctx.callback();assert.deepEqual(t.calls,[false]);checks++;
t=scenario('viewer','30',false);assert.equal(t.ctx.delay,300000);t.ctx.callback();assert.deepEqual(t.calls,[false]);checks++;
t=scenario('admin','60',false);assert.equal(t.ctx.delay,60000);t.ctx.callback();assert.deepEqual(t.calls,[true]);checks++;
t=scenario('admin','60',true);t.ctx.callback();assert.deepEqual(t.calls,[]);checks++;
t=scenario('admin','0',false);assert.equal(t.ctx.callback,undefined);checks++;
console.log(`${checks} refresh policy checks passed.`);
