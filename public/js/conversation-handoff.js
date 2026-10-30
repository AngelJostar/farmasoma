(() => {
    const root=document.querySelector('[data-conversation-live]');
    const dialog=document.querySelector('#conversation-handoff-dialog');
    if(!root||!dialog)return;
    const composer=document.querySelector('[data-conversation-composer]');
    const reply=composer?.querySelector('[name="body"]');
    const take=dialog.querySelector('[data-handoff-take]');
    const open=dialog.querySelector('[data-handoff-open]');
    const seen=new Set();
    const bound=new WeakSet();
    let opener=null,currentConversation=null;
    const key=id=>`farmasoma:human-handoff:${root.dataset.userId}:${id}`;
    function wasSeen(id){try{return seen.has(id)||sessionStorage.getItem(key(id))==='1';}catch{return seen.has(id);}}
    function remember(id){seen.add(id);try{sessionStorage.setItem(key(id),'1');}catch{/* The in-memory set still avoids repeated notices on this page. */}}
    function show(button){
        if(document.querySelector('dialog[open], [aria-busy="true"]'))return;
        opener=button;currentConversation=button.dataset.conversationId;
        dialog.querySelector('#conversation-handoff-contact').textContent=button.dataset.contactName;
        const selected=composer?.dataset.conversationId===currentConversation;
        take.hidden=!selected;
        open.hidden=selected;
        open.setAttribute('href',button.dataset.conversationUrl);
        dialog.showModal();
        remember(button.dataset.handoffRequestId);
    }
    function refresh(){
        const buttons=[...root.querySelectorAll('[data-human-handoff]')];
        buttons.forEach(button=>{
            if(bound.has(button))return;
            bound.add(button);
            button.addEventListener('click',()=>show(button));
        });
        // Preserve drafts and focused editing; a compact pending action remains visible.
        if(document.hidden||document.querySelector('dialog[open], [aria-busy="true"]')||reply?.value.trim()
            ||document.activeElement?.matches?.('input,textarea,select,[contenteditable="true"]')
            ||window.getSelection?.().toString())return;
        const pending=buttons.filter(button=>!wasSeen(button.dataset.handoffRequestId));
        const next=pending.find(button=>button.dataset.conversationId===root.dataset.selectedConversation)||pending[0];
        if(next)show(next);
    }
    dialog.querySelectorAll('[data-handoff-close]').forEach(button=>button.addEventListener('click',()=>dialog.close()));
    dialog.addEventListener('close',()=>{if(opener?.isConnected)opener.focus({preventScroll:true});});
    take.addEventListener('click',()=>{
        const control=composer?.querySelector('[data-agent-action="take"]');
        if(composer?.dataset.conversationId!==currentConversation||!control||control.disabled)return;
        dialog.close();control.click();
    });
    document.addEventListener('farmasoma:human-handoff-taken',event=>{
        const id=String(event.detail?.conversationId);
        root.querySelectorAll('[data-human-handoff]').forEach(button=>{if(button.dataset.conversationId===id)button.remove();});
        if(currentConversation===id&&dialog.open)dialog.close();
    });
    document.addEventListener('farmasoma:conversations-refreshed',refresh);
    refresh();
})();
