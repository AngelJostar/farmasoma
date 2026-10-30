(() => {
    const root=document.querySelector('[data-conversation-live]');
    if(!root)return;
    const selectors=['counters','inbox','contact','messages'].map(key=>`[data-conversation-fragment="${key}"]`);
    let timer=null,inflight=null,epoch=0,delay=5000,stopped=false;
    function blocked(){
        return document.hidden||document.querySelector('dialog[open], [aria-busy="true"]')
            ||Boolean(window.getSelection?.().toString());
    }
    function schedule(){if(!stopped)timer=setTimeout(refresh,delay);}
    async function refresh(){
        if(stopped||inflight)return;
        if(blocked()){schedule();return;}
        const url=window.location.href;
        const version=epoch;
        const controller=new AbortController();
        inflight=controller;
        const timeout=setTimeout(()=>controller.abort(),10000);
        try{
            const response=await fetch(url,{credentials:'same-origin',cache:'no-store',headers:{Accept:'text/html','X-Requested-With':'XMLHttpRequest'},signal:controller.signal});
            if(!response.ok||response.redirected)throw new Error('refresh_unavailable');
            const html=await response.text();
            if(stopped||version!==epoch||url!==window.location.href||blocked())return;
            const snapshot=new DOMParser().parseFromString(html,'text/html');
            const nextRoot=snapshot.querySelector('[data-conversation-live]');
            if(!nextRoot||nextRoot.dataset.selectedConversation!==root.dataset.selectedConversation)return;
            selectors.forEach(selector=>{
                const current=root.querySelector(selector),next=nextRoot.querySelector(selector);
                if(!current||!next||current.innerHTML===next.innerHTML)return;
                const active=document.activeElement;
                let restoreFocus=null;
                if(current.contains(active)){
                    if(active?.dataset?.handoffRequestId){
                        restoreFocus=[...next.querySelectorAll('[data-human-handoff]')].find(button=>button.dataset.handoffRequestId===active.dataset.handoffRequestId);
                    }else if(active?.dataset?.conversationId){
                        restoreFocus=[...next.querySelectorAll('[data-conversation-mode]')].find(button=>button.dataset.conversationId===active.dataset.conversationId);
                    }else if(active?.matches?.('a[href]')){
                        restoreFocus=[...next.querySelectorAll('a[href]')].find(link=>link.getAttribute('href')===active.getAttribute('href'));
                    }
                    // Keep an unmatched focused control, while other regions continue to update.
                    if(!restoreFocus)return;
                }
                // Imported inert markup is confined to display regions, never the composer or dialogs.
                next.querySelectorAll('script').forEach(script=>script.remove());
                const top=current.scrollTop;
                const follow=current.dataset.conversationFragment==='messages'&&current.scrollHeight-current.clientHeight-top<48;
                current.replaceChildren(...Array.from(next.childNodes));
                restoreFocus?.focus({preventScroll:true});
                current.scrollTop=follow?current.scrollHeight:top;
            });
            const nextComposer=nextRoot.querySelector('[data-conversation-composer]');
            const nextMode=nextComposer?.querySelector('[data-conversation-mode]');
            document.dispatchEvent(new CustomEvent('farmasoma:conversations-refreshed',{detail:{
                composerState:nextComposer?{...nextComposer.dataset}:null,
                modeState:nextMode?{...nextMode.dataset}:null
            }}));
            delay=5000;
        }catch{delay=Math.min(delay*2,30000);}
        finally{clearTimeout(timeout);inflight=null;schedule();}
    }
    document.addEventListener('farmasoma:conversation-mutating',()=>{
        epoch++;
        inflight?.abort();
    });
    window.addEventListener('pagehide',()=>{stopped=true;clearTimeout(timer);inflight?.abort();});
    window.addEventListener('pageshow',()=>{if(stopped){stopped=false;delay=5000;schedule();}});
    schedule();
})();
