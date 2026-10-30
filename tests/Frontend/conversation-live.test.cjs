const test=require('node:test');
const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const vm=require('node:vm');
const source=fs.readFileSync(path.join(__dirname,'../../public/js/conversation-live.js'),'utf8');
function fixture(){
    const listeners={},windows={},timers=new Map();let sequence=0,calls=0,fetchResult=null;
    const composer={dataset:{conversationId:'2',agentMode:'automatic'},value:'Borrador sin guardar',draftId:'17'};
    const regions={};const nextRegions={};
    function region(key,html){return {dataset:{conversationFragment:key},innerHTML:html,childNodes:[{html}],writes:0,scrollTop:10,scrollHeight:300,clientHeight:100,contains:()=>false,querySelectorAll:()=>[],replaceChildren(...children){this.writes++;this.innerHTML=children.map(child=>child.html).join('');}};}
    ['counters','inbox','contact','messages'].forEach(key=>{regions[key]=region(key,`old-${key}`);nextRegions[key]=region(key,`new-${key}`);});
    const root={dataset:{selectedConversation:'2'},querySelector:s=>s==='[data-conversation-composer]'?composer:regions[/="(.+)"/.exec(s)?.[1]]};
    const nextComposer={dataset:{conversationId:'2',agentMode:'automatic'},querySelector:()=>({dataset:{attentionMode:'automatic'}})};
    const nextRoot={dataset:{selectedConversation:'2'},querySelector:s=>s==='[data-conversation-composer]'?nextComposer:nextRegions[/="(.+)"/.exec(s)?.[1]]};
    const state={blocked:false,hidden:false,selectedText:'',refreshEvents:[],redirect:false};
    const document={activeElement:null,get hidden(){return state.hidden;},querySelector:s=>s==='[data-conversation-live]'?root:state.blocked?{}:null,addEventListener:(type,fn)=>(listeners[type]??=[]).push(fn),dispatchEvent:event=>{if(event.type==='farmasoma:conversations-refreshed')state.refreshEvents.push(event.detail);for(const fn of listeners[event.type]??[])fn(event);}};
    const window={location:{href:'http://localhost/marketing/conversations?company_id=1&campaign_id=all&conversation=2&q=hola'},getSelection:()=>({toString:()=>state.selectedText}),addEventListener:(type,fn)=>windows[type]=fn};
    const responses=[];
    vm.runInNewContext(source,{document,window,AbortController,CustomEvent:class {constructor(type,options){this.type=type;this.detail=options.detail;}},DOMParser:class{parseFromString(){return {querySelector:()=>nextRoot};}},setTimeout:(fn,delay)=>{const id=++sequence;timers.set(id,{fn,delay});return id;},clearTimeout:id=>timers.delete(id),fetch:async(url,options)=>{calls++;responses.push({url,options});return fetchResult?await fetchResult:{ok:true,redirected:state.redirect,text:async()=>'<snapshot>'};}});
    return {root,nextRoot,composer,regions,nextRegions,document,window,state,responses,get calls(){return calls;},setFetch(result){fetchResult=result;},async tick(){const entry=[...timers].find(([,timer])=>timer.delay!==10000);assert.ok(entry,'scheduled refresh');timers.delete(entry[0]);return entry[1].fn();},mutate(){document.dispatchEvent({type:'farmasoma:conversation-mutating'});},hide(){windows.pagehide();}};
}
test('refresh updates display regions while keeping composer values, selection URL and filter',async()=>{
    const p=fixture();const same=p.composer;const url=p.window.location.href;
    await p.tick();
    assert.equal(p.regions.inbox.innerHTML,'new-inbox');assert.equal(p.regions.messages.innerHTML,'new-messages');
    assert.equal(p.composer,same);assert.equal(p.composer.value,'Borrador sin guardar');assert.equal(p.composer.draftId,'17');
    assert.equal(p.window.location.href,url);assert.equal(p.responses[0].url,url);
    assert.equal(p.responses[0].options.credentials,'same-origin');assert.equal(p.responses[0].options.cache,'no-store');
    assert.equal(p.state.refreshEvents.length,1);
});
test('open dialog or busy form postpones polling without changing display',async()=>{
    const p=fixture();p.state.blocked=true;await p.tick();assert.equal(p.calls,0);assert.equal(p.regions.inbox.writes,0);
    p.state.blocked=false;await p.tick();assert.equal(p.calls,1);
});
test('hidden page and selected text postpone polling',async()=>{
    const p=fixture();p.state.hidden=true;await p.tick();assert.equal(p.calls,0);
    p.state.hidden=false;p.state.selectedText='texto seleccionado';await p.tick();assert.equal(p.calls,0);
});
test('a mutation during a request discards its stale snapshot even after work ends',async()=>{
    const p=fixture();let finish;p.setFetch(new Promise(resolve=>finish=resolve));const pending=p.tick();
    p.mutate();assert.equal(p.responses[0].options.signal.aborted,true);
    finish({ok:true,redirected:false,text:async()=>'<stale>'});await pending;
    assert.equal(p.regions.inbox.writes,0);assert.equal(p.state.refreshEvents.length,0);
});
test('navigation and authentication redirects cannot replace conversation markup',async()=>{
    const p=fixture();let finish;p.setFetch(new Promise(resolve=>finish=resolve));const pending=p.tick();
    p.window.location.href='http://localhost/another';finish({ok:true,redirected:false,text:async()=>'<stale>'});await pending;
    assert.equal(p.regions.messages.writes,0);
    const expired=fixture();expired.state.redirect=true;await expired.tick();assert.equal(expired.regions.inbox.writes,0);
});
test('history preserves reading position and follows messages only near the bottom',async()=>{
    const p=fixture();p.regions.messages.scrollTop=10;await p.tick();assert.equal(p.regions.messages.scrollTop,10);
    const following=fixture();following.regions.messages.scrollTop=195;await following.tick();assert.equal(following.regions.messages.scrollTop,300);
});
test('unchanged markup does not replace nodes and changed selection is ignored',async()=>{
    const p=fixture();p.nextRegions.inbox.innerHTML=p.regions.inbox.innerHTML;await p.tick();assert.equal(p.regions.inbox.writes,0);
    const changed=fixture();changed.nextRoot.dataset.selectedConversation='3';await changed.tick();assert.equal(changed.regions.inbox.writes,0);
});
test('dialog opened during fetch postpones applying the snapshot',async()=>{
    const p=fixture();let finish;p.setFetch(new Promise(resolve=>finish=resolve));const pending=p.tick();p.state.blocked=true;
    finish({ok:true,redirected:false,text:async()=>'<stale>'});await pending;assert.equal(p.regions.messages.writes,0);
});

test('focused mode button is restored by conversation while the inbox keeps refreshing',async()=>{
    const p=fixture();const active={dataset:{conversationId:'2'}};let restored=false;
    const replacement={dataset:{conversationId:'2'},focus(options){restored=options.preventScroll;}};
    p.document.activeElement=active;p.regions.inbox.contains=node=>node===active;
    p.nextRegions.inbox.querySelectorAll=selector=>selector==='[data-conversation-mode]'?[replacement]:[];
    await p.tick();assert.equal(p.regions.inbox.writes,1);assert.equal(restored,true);assert.equal(p.regions.messages.writes,1);
});
test('an unmatched focused control only defers its own region',async()=>{
    const p=fixture();const active={};p.document.activeElement=active;p.regions.counters.contains=node=>node===active;
    await p.tick();assert.equal(p.regions.counters.writes,0);assert.equal(p.regions.inbox.writes,1);assert.equal(p.regions.messages.writes,1);
});


test('focused human-request action is preserved across a refreshed inbox',async()=>{
    const p=fixture();const active={dataset:{conversationId:'2',handoffRequestId:'14'}};let restored=false;
    const replacement={dataset:{conversationId:'2',handoffRequestId:'14'},focus(options){restored=options.preventScroll;}};
    p.document.activeElement=active;p.regions.inbox.contains=node=>node===active;
    p.nextRegions.inbox.querySelectorAll=selector=>selector==='[data-human-handoff]'?[replacement]:[];
    await p.tick();assert.equal(p.regions.inbox.writes,1);assert.equal(restored,true);
});
