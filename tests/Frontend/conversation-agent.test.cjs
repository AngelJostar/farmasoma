const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const { webcrypto } = require('node:crypto');

const source = fs.readFileSync(path.join(__dirname, '../../public/js/conversation-agent.js'), 'utf8');
const storageKey = 'farmasoma:reply-requests:7:12';

class Element {
    constructor(properties = {}) {
        Object.assign(this, { value: '', textContent: '', disabled: false, readOnly: false, hidden: false, dataset: {}, listeners: {}, attributes: {}, open: false }, properties);
    }
    addEventListener(type, listener) { (this.listeners[type] ??= []).push(listener); }
    async dispatch(type) { for (const listener of this.listeners[type] ?? []) await listener({ preventDefault() {} }); }
    setAttribute(name, value) { this.attributes[name] = value; }
    getAttribute(name) { return this.attributes[name] ?? null; }
    removeAttribute(name) { delete this.attributes[name]; }
    focus() { this.focused = true; }
    showModal() { this.open = true; }
    close() { this.open = false; }
    querySelector(selector) { return this.selectors?.[selector] ?? null; }
    querySelectorAll(selector) { return this.collections?.[selector] ?? []; }
}
class FakeFormData {
    constructor(form) {
        this.values = [];
        for (const control of form?.controls ?? []) {
            if (!control.disabled && control.name && (!['checkbox', 'radio'].includes(control.type) || control.checked)) this.values.push([control.name, control.value]);
        }
    }
    set(name, value) { this.values = this.values.filter(([key]) => key !== name); this.values.push([name, String(value)]); }
    get(name) { return this.values.find(([key]) => key === name)?.[1] ?? null; }
    getAll(name) { return this.values.filter(([key]) => key === name).map(([, value]) => value); }
}
function memoryStorage() {
    const data = new Map();
    return { getItem: key => data.get(key) ?? null, setItem: (key, value) => data.set(key, value), removeItem: key => data.delete(key) };
}
function response(status, result) { return { status, ok: status >= 200 && status < 300, json: async () => result }; }
function fixture({ storage = memoryStorage(), results = [], settled = [], mode = 'supervised', attentionMode = 'per_conversation', assignedToCurrentUser = false, questionApi } = {}) {
    const body = new Element({ name: 'body', maxLength: 4096 });
    const draft = new Element({ name: 'draft_id' });
    const requestId = new Element({ name: 'request_id' });
    const questionId = new Element({ name: 'question_id' });
    const token = new Element({ name: '_token', value: 'test-csrf' });
    const send = new Element({ textContent: 'Enviar por WhatsApp' });
    const suggest = new Element();
    const label = new Element({ hidden: true });
    const attachmentPreview=new Element({hidden:true});
    attachmentPreview.selectors={'[data-attachment-name]':new Element(),'[data-attachment-details]':new Element(),'[data-attachment-help]':new Element()};
    const removeAttachment=new Element();
    const pause = new Element({ dataset: { agentAction: 'pause' } });
    const take = new Element({ dataset: { agentAction: 'take' }, disabled: assignedToCurrentUser && mode === 'off', textContent: assignedToCurrentUser ? (mode === 'off' ? 'Asignada a mí' : 'Atender manualmente') : 'Tomar conversación' });
    const composer = new Element({ action: '/reply', controls: [body, draft, requestId, questionId, token], dataset: {
        assignedToCurrentUser: assignedToCurrentUser ? '1' : '0', userId: '7', conversationId: '12', companyId: '1', campaignId: '8', agentMode: mode, agentEnabled: '0', agentReady: '0', agentPaused: '0', replyReady: '1', draftUrl: '/draft', agentUrl: '/agent'
    }});
    composer.elements = { namedItem: name => composer.controls.find(control => control.name === name) };
    composer.selectors = { 'button[type="submit"]': send, '[data-suggest-reply]': suggest, '[data-reply-count]': new Element(), '[data-agent-draft-label]': label, '[data-agent-action="pause"],[data-agent-action="resume"]': pause, '[data-agent-action="take"]': take,'[data-attachment-preview]':attachmentPreview,'[data-remove-attachment]':removeAttachment };
    composer.collections = { '[data-agent-action]': [pause, take] };
    const settingsDialog = new Element({ open: true });
    const save = new Element({ textContent: 'Guardar agente' });
    const enabled = new Element({ name: 'enabled', value: '1', type: 'checkbox', checked: true });
    const attention = new Element({ name: 'attention_mode', value: attentionMode });
    const attentionHelp = new Element();
    const instructionsEditor = new Element({attributes:{contenteditable:'true'},textContent:'Texto destacado aún sin guardar'});
    const settings = new Element({ action: '/settings', dataset: { companyId: '1', campaignId: '8' }, controls: [new Element({ name: 'enabled', value: '0' }), enabled, new Element({ name: 'name', value: 'Asistente' }), attention] });
    settings.selectors = { 'button[type="submit"]': save, '[name="attention_mode"]': attention, '[data-attention-mode-help]': attentionHelp };
    settings.closest = () => settingsDialog;
    settings.collections = {'[data-instructions-content]':[instructionsEditor]};
    const feedback = new Element();
    const feedbackText = new Element();
    feedback.selectors = { '#conversation-feedback-title': new Element(), '#conversation-feedback-body': feedbackText };
    const replace = new Element();
    replace.selectors = { '[data-confirm-replace]': new Element() };
    const modeButtons = ['12', '12', '13'].map((id, index) => {
        const button = new Element({ dataset: { conversationId: id, companyId: '1', campaignId: '8', attentionMode, agentMode: index < 2 ? mode : 'supervised', agentSavedMode: index < 2 ? mode : 'supervised', contactName: id === '12' ? 'Contacto actual' : 'Otro contacto', agentUrl: `/agent/${id}` } });
        button.selectors = { '[data-mode-label]': new Element({ textContent: 'Supervisado' }) };
        button.collections = { '[data-mode-icon]': ['automatic', 'supervised', 'off'].map(value => new Element({ dataset: { modeIcon: value }, hidden: value !== mode })) };
        return button;
    });
    const modeOptions = ['automatic', 'supervised', 'off'].map(value => new Element({ name: 'mode', value, type: 'radio', checked: value === mode }));
    const modeSave = new Element({ textContent: 'Guardar estado' });
    const modeForm = new Element({ controls: [new Element({ name: '_token', value: 'test-csrf' }), new Element({ name: '_method', value: 'PATCH' }), ...modeOptions] });
    modeForm.selectors = { 'button[type="submit"]': modeSave };
    modeForm.collections = { 'input[name="mode"]': modeOptions };
    const modeDialog = new Element();
    modeDialog.selectors = { '#conversation-mode-contact': new Element() };
    const documentListeners = {};
    const document = {
        addEventListener: (type, listener) => (documentListeners[type] ??= []).push(listener),
        dispatchEvent: event => (documentListeners[event.type] ?? []).forEach(listener => listener(event)),
        querySelector: selector => ({ '[data-conversation-composer]': composer, '[data-agent-settings-form]': settings, '[data-conversation-mode-form]': modeForm })[selector] ?? null,
        getElementById: id => ({ 'conversation-feedback': feedback, 'conversation-replace-draft': replace, 'conversation-mode-dialog': modeDialog })[id] ?? null,
        querySelectorAll: selector => selector === '[data-conversation-mode]' ? modeButtons : selector === '[data-own-send-request]' ? settled.map(([id, status]) => new Element({ dataset: { ownSendRequest: id, ownSendStatus: status } })) : [send, suggest, pause, take, save, ...settings.controls, ...modeButtons, modeSave, ...modeForm.controls]
    };
    const calls = [];
    let reloads = 0;
    vm.runInNewContext(source, {
        document, sessionStorage: storage, FormData: FakeFormData, crypto: webcrypto, TextEncoder, Event, CustomEvent: class { constructor(type,options){ this.type=type; this.detail=options.detail; } },
        window: { FarmasomaQuestions: questionApi, location: { reload() { reloads++; } } },
        fetch: async (url, options) => {
            calls.push({ url, body: options.body, attentionDisabled: attention.disabled, instructionsEditable: instructionsEditor.getAttribute('contenteditable') });
            const next = results.shift();
            if (next instanceof Error) throw next;
            return next ?? response(200, { delivery_status: 'sent', message_id: 20 });
        }
    });
    return { refresh: detail => document.dispatchEvent({type:'farmasoma:conversations-refreshed', detail}), body, draft, requestId, questionId, label, take, composer, settings, instructionsEditor, attention, attentionHelp, settingsDialog, feedback, feedbackText, suggest, modeButtons, modeOptions, modeForm, modeDialog, storage, calls,attachmentPreview,removeAttachment, selectMode: mode => modeOptions.forEach(option => { option.checked = option.value === mode; }), get reloads() { return reloads; }, send: () => composer.dispatch('submit') };
}

test('saving agent settings preserves the composed response and closes without reload', async () => {
    const page = fixture({ results: [response(200, { message: 'Guardado' })] });
    page.body.value = 'Respuesta aún en revisión';
    await page.settings.dispatch('submit');
    assert.equal(page.body.value, 'Respuesta aún en revisión');
    assert.equal(page.composer.dataset.agentEnabled, '1');
    assert.equal(page.settingsDialog.open, false);
    assert.equal(page.reloads, 0);
    assert.equal(page.body.readOnly, false);
});

test('timeout, expired-session retry and reload retain the original UUID and draft for the same trimmed text', async () => {
    const storage = memoryStorage();
    const first = fixture({ storage, results: [new Error('offline'), response(419, { message: 'Expired' })] });
    first.body.value = '  Respuesta revisada  ';
    first.draft.value = '31';
    await first.send();
    const original = first.calls[0].body.get('request_id');
    await first.send();
    assert.equal(first.calls[1].body.get('request_id'), original);
    const saved = storage.getItem(storageKey);
    assert.ok(saved);
    assert.ok(!saved.includes('Respuesta revisada'));
    assert.ok(!saved.includes('test-csrf'));
    const second = fixture({ storage, results: [response(503, { delivery_status: 'unknown', message: 'Pendiente' })] });
    second.body.value = 'Respuesta revisada';
    await second.send();
    assert.equal(second.calls[0].body.get('request_id'), original);
    assert.equal(second.calls[0].body.get('draft_id'), '31');
    assert.equal(second.body.value, 'Respuesta revisada');
    assert.equal(second.reloads, 0);
});

test('validation 422 allows a later retry with the same reference', async () => {
    const page = fixture({ results: [response(422, { errors: { body: ['Revisa la respuesta.'] } }), response(200, { delivery_status: 'sent' })] });
    page.body.value = 'Respuesta válida';
    await page.send();
    const original = page.calls[0].body.get('request_id');
    assert.equal(page.body.value, 'Respuesta válida');
    await page.send();
    assert.equal(page.calls[1].body.get('request_id'), original);
    assert.equal(page.reloads, 1);
    assert.equal(page.storage.getItem(storageKey), null);
});

test('a confirmed failed delivery clears the consumed draft and permits a new manual attempt', async () => {
    const page = fixture({ results: [response(422, { delivery_status: 'failed', message: 'Rechazado' }), response(200, { delivery_status: 'sent' })] });
    page.body.value = 'Respuesta revisada';
    page.draft.value = '32';
    page.label.hidden = false;
    await page.send();
    assert.equal(page.draft.value, '');
    assert.equal(page.label.hidden, true);
    assert.equal(page.storage.getItem(storageKey), null);
    await page.send();
    assert.notEqual(page.calls[1].body.get('request_id'), page.calls[0].body.get('request_id'));
    assert.equal(page.calls[1].body.get('draft_id'), '');
});

test('successful send clears recovery state and guards concurrent double submission', async () => {
    const page = fixture();
    page.body.value = 'Respuesta manual';
    await Promise.all([page.send(), page.send()]);
    assert.equal(page.calls.length, 1);
    assert.equal(page.reloads, 1);
    assert.equal(page.storage.getItem(storageKey), null);
});

test('rendered own settled message reconciles an ambiguous request after reload', async () => {
    const storage = memoryStorage();
    const first = fixture({ storage, results: [new Error('offline')] });
    first.body.value = 'Respuesta anterior';
    await first.send();
    const original = first.calls[0].body.get('request_id');
    fixture({ storage, settled: [[original, 'delivered']] });
    assert.equal(storage.getItem(storageKey), null);
});

test('missing OpenAI configuration shows a closeable modal and leaves manual response untouched', async () => {
    const page = fixture();
    page.body.value = 'Conservar esta respuesta';
    await page.suggest.dispatch('click');
    assert.equal(page.calls.length, 0);
    assert.equal(page.feedback.open, true);
    assert.match(page.feedbackText.textContent, /clave de OpenAI/);
    assert.equal(page.body.value, 'Conservar esta respuesta');
});


test('mode button opens choices for its conversation without changing any state or sending', async () => {
    const page = fixture();
    page.body.value = 'Respuesta en revisión';
    await page.modeButtons[2].dispatch('click');
    assert.equal(page.modeDialog.open, true);
    assert.equal(page.modeForm.action, '/agent/13');
    assert.equal(page.modeForm.dataset.conversationId, '13');
    assert.equal(page.modeOptions.find(option => option.checked).value, 'supervised');
    assert.equal(page.modeDialog.querySelector('#conversation-mode-contact').textContent, 'Otro contacto');
    assert.equal(page.calls.length, 0);
    assert.equal(page.body.value, 'Respuesta en revisión');
});

test('automatic mode updates both buttons and hides suggestions while preserving text and draft', async () => {
    const page = fixture({ results: [response(200, { mode: 'automatic', paused: false })] });
    page.body.value = 'Borrador humano pendiente';
    page.draft.value = '52';
    await page.modeButtons[0].dispatch('click');
    page.selectMode('automatic');
    await page.modeForm.dispatch('submit');
    assert.equal(page.calls.length, 1);
    assert.equal(page.calls[0].url, '/agent/12');
    assert.equal(page.calls[0].body.get('mode'), 'automatic');
    assert.equal(page.calls[0].body.get('_method'), 'PATCH');
    assert.equal(page.calls[0].body.get('_token'), 'test-csrf');
    assert.equal(page.composer.dataset.agentMode, 'automatic');
    assert.equal(page.modeButtons[0].dataset.agentMode, 'automatic');
    assert.equal(page.modeButtons[1].dataset.agentMode, 'automatic');
    assert.equal(page.modeButtons[2].dataset.agentMode, 'supervised');
    assert.equal(page.modeButtons[0].querySelector('[data-mode-label]').textContent, 'Automático');
    assert.match(page.modeButtons[0].attributes['aria-label'], /Automático/);
    assert.equal(page.suggest.hidden, true);
    assert.equal(page.body.value, 'Borrador humano pendiente');
    assert.equal(page.draft.value, '52');
    assert.equal(page.modeDialog.open, false);
    assert.equal(page.reloads, 0);
});

test('disabling AI blocks suggestions, leaves manual composer intact and can return to supervised', async () => {
    const page = fixture({ results: [response(200, { mode: 'off', paused: true }), response(200, { mode: 'supervised', paused: false })] });
    page.body.value = 'Respuesta manual';
    page.composer.dataset.agentEnabled = '1';
    page.composer.dataset.agentReady = '1';
    await page.modeButtons[0].dispatch('click');
    page.selectMode('off');
    await page.modeForm.dispatch('submit');
    await page.suggest.dispatch('click');
    assert.equal(page.calls.length, 1);
    assert.equal(page.suggest.hidden, true);
    assert.equal(page.composer.dataset.agentPaused, '1');
    assert.equal(page.feedback.open, true);
    assert.match(page.feedbackText.textContent, /Supervisado/);
    assert.equal(page.body.value, 'Respuesta manual');
    await page.modeButtons[1].dispatch('click');
    page.selectMode('supervised');
    await page.modeForm.dispatch('submit');
    assert.equal(page.suggest.hidden, false);
    assert.equal(page.composer.dataset.agentPaused, '0');
    assert.equal(page.calls.length, 2);
    assert.ok(page.calls.every(call => call.url === '/agent/12'));
});

test('failed mode update keeps previous status and pending text with a closeable error modal', async () => {
    const page = fixture({ results: [response(403, { message: 'Forbidden' })] });
    page.body.value = 'No perder esta respuesta';
    await page.modeButtons[0].dispatch('click');
    page.selectMode('automatic');
    await page.modeForm.dispatch('submit');
    assert.equal(page.composer.dataset.agentMode, 'supervised');
    assert.equal(page.modeButtons[0].dataset.agentMode, 'supervised');
    assert.equal(page.modeDialog.open, true);
    assert.equal(page.feedback.open, true);
    assert.match(page.feedbackText.textContent, /permiso/);
    assert.equal(page.body.value, 'No perder esta respuesta');
    assert.equal(page.body.readOnly, false);
    assert.equal(page.reloads, 0);
});

test('company disable resets conversation modes and re-enable does not restore automatic replies', async () => {
    const page = fixture({ mode: 'automatic', results: [response(200, { message: 'Guardado' }), response(200, { message: 'Guardado' })] });
    const enabled = page.settings.controls.find(control => control.type === 'checkbox');
    enabled.checked = false;
    await page.settings.dispatch('submit');
    assert.equal(page.composer.dataset.agentEnabled, '0');
    assert.equal(page.modeButtons[0].dataset.agentMode, 'off');
    assert.equal(page.modeButtons[0].dataset.agentSavedMode, 'off');
    assert.equal(page.modeButtons[2].dataset.agentSavedMode, 'off');
    enabled.checked = true;
    await page.settings.dispatch('submit');
    assert.equal(page.modeButtons[0].dataset.agentMode, 'off');
    assert.equal(page.composer.dataset.agentMode, 'off');
    assert.equal(page.composer.dataset.agentEnabled, '1');
    assert.equal(page.suggest.hidden, true);
    assert.equal(page.calls.length, 2);
});


test('company attention selector sends the selected policy and uses returned conversation states without replacing the draft', async () => {
    const page = fixture({ results: [response(200, {
        attention_mode: 'automatic', enabled: true,
        conversation_modes: { 12: { mode: 'automatic', paused: false }, 13: { mode: 'off', paused: true } }
    })] });
    page.body.value = 'Texto editado sin enviar';
    page.draft.value = '42';
    page.attention.value = 'automatic';
    await page.attention.dispatch('change');
    assert.match(page.attentionHelp.textContent, /mensajes nuevos/);
    await page.settings.dispatch('submit');
    assert.equal(page.calls.length, 1);
    assert.equal(page.calls[0].url, '/settings');
    assert.equal(page.calls[0].body.get('attention_mode'), 'automatic');
    assert.equal(page.calls[0].attentionDisabled, true);
    assert.equal(page.attention.disabled, false);
    assert.equal(page.modeButtons[0].dataset.attentionMode, 'automatic');
    assert.equal(page.modeButtons[0].dataset.agentMode, 'automatic');
    assert.equal(page.modeButtons[1].dataset.agentMode, 'automatic');
    assert.equal(page.modeButtons[2].dataset.agentMode, 'off');
    assert.equal(page.composer.dataset.agentMode, 'automatic');
    assert.equal(page.suggest.hidden, true);
    assert.equal(page.body.value, 'Texto editado sin enviar');
    assert.equal(page.draft.value, '42');
    assert.equal(page.reloads, 0);
});

test('global mode directs individual changes to company settings without generating or sending', async () => {
    const page = fixture({ attentionMode: 'supervised' });
    await page.modeButtons[0].dispatch('click');
    assert.equal(page.modeDialog.open, false);
    assert.equal(page.feedback.open, true);
    assert.match(page.feedbackText.textContent, /Por conversación en Configurar agente/);
    assert.equal(page.calls.length, 0);
});

test('returning to per-conversation unlocks individual controls and keeps authoritative modes', async () => {
    const page = fixture({ mode: 'automatic', attentionMode: 'automatic', results: [response(200, {
        attention_mode: 'per_conversation', enabled: true,
        conversation_modes: { 12: { mode: 'automatic', paused: false }, 13: { mode: 'supervised', paused: false } }
    })] });
    page.attention.value = 'per_conversation';
    await page.settings.dispatch('submit');
    assert.equal(page.modeButtons[0].dataset.attentionMode, 'per_conversation');
    assert.equal(page.modeButtons[0].dataset.agentMode, 'automatic');
    await page.modeButtons[0].dispatch('click');
    assert.equal(page.modeDialog.open, true);
    assert.equal(page.modeOptions.find(option => option.checked).value, 'automatic');
    assert.equal(page.calls.length, 1);
});

test('rejected global mode preserves the selection for correction and leaves current policy and draft intact', async () => {
    const page = fixture({ results: [response(422, { errors: { attention_mode: ['Configura WhatsApp primero.'] } })] });
    page.body.value = 'No perder respuesta';
    page.attention.value = 'automatic';
    await page.settings.dispatch('submit');
    assert.equal(page.settingsDialog.open, true);
    assert.equal(page.attention.value, 'automatic');
    assert.equal(page.modeButtons[0].dataset.attentionMode, 'per_conversation');
    assert.equal(page.modeButtons[0].dataset.agentMode, 'supervised');
    assert.equal(page.feedback.open, true);
    assert.match(page.feedbackText.textContent, /Configura WhatsApp primero/);
    assert.equal(page.body.value, 'No perder respuesta');
    assert.equal(page.reloads, 0);
});


test('company mode changes keep manual takeover available for the assigned advisor', async () => {
    const page = fixture({ mode: 'off', assignedToCurrentUser: true, results: [
        response(200, { enabled: true, attention_mode: 'automatic', conversation_modes: { 12: { mode: 'automatic', paused: false } } }),
        response(200, { mode: 'off', paused: true }),
        response(200, { enabled: true, attention_mode: 'automatic', conversation_modes: { 12: { mode: 'automatic', paused: false } } }),
        response(200, { enabled: true, attention_mode: 'off', conversation_modes: { 12: { mode: 'off', paused: true } } })
    ] });
    page.body.value = 'Respuesta conservada';
    assert.equal(page.take.disabled, true);
    page.attention.value = 'automatic';
    await page.settings.dispatch('submit');
    assert.equal(page.take.disabled, false);
    assert.equal(page.take.textContent, 'Atender manualmente');
    await page.take.dispatch('click');
    assert.equal(page.calls[1].body.get('action'), 'take');
    assert.equal(page.take.disabled, true);
    assert.equal(page.take.textContent, 'Asignada a mí');
    await page.settings.dispatch('submit');
    assert.equal(page.take.disabled, false);
    assert.equal(page.composer.dataset.assignedToCurrentUser, '1');
    page.attention.value = 'off';
    await page.settings.dispatch('submit');
    assert.equal(page.take.disabled, true);
    assert.equal(page.take.textContent, 'Asignada a mí');
    assert.equal(page.body.value, 'Respuesta conservada');
    assert.equal(page.reloads, 0);
});


test('live refresh binds new conversation mode controls without replacing the existing draft', async () => {
    const page=fixture();
    page.body.value='Borrador que debe permanecer';page.draft.value='17';
    const added=new Element({dataset:{conversationId:'99',companyId:'1',attentionMode:'per_conversation',agentMode:'supervised',agentSavedMode:'supervised',contactName:'Nuevo contacto',agentUrl:'/agent/99'}});
    added.selectors={'[data-mode-label]':new Element()};added.collections={'[data-mode-icon]':[]};
    page.modeButtons.push(added);
    page.refresh({composerState:{conversationId:'12',agentMode:'supervised',agentEnabled:'1',assignedToCurrentUser:'0'},modeState:{attentionMode:'per_conversation',agentSavedMode:'supervised'}});
    await added.dispatch('click');
    assert.equal(page.modeForm.action,'/agent/99');assert.equal(page.modeForm.dataset.conversationId,'99');assert.equal(page.modeDialog.open,true);
    assert.equal(page.body.value,'Borrador que debe permanecer');assert.equal(page.draft.value,'17');assert.equal(page.calls.length,0);
});

test('live refresh updates current AI status and takeover state without touching text', async () => {
    const page=fixture({mode:'automatic',assignedToCurrentUser:true});page.body.value='Texto pendiente';
    page.refresh({composerState:{conversationId:'12',agentMode:'off',agentEnabled:'1',assignedToCurrentUser:'1'}});
    assert.equal(page.composer.dataset.agentMode,'off');assert.equal(page.take.disabled,true);assert.equal(page.take.textContent,'Asignada a mí');
    assert.equal(page.body.value,'Texto pendiente');assert.equal(page.calls.length,0);assert.equal(page.reloads,0);
});


test('pending human request keeps takeover available even if already assigned with AI off', async () => {
    const page=fixture({mode:'off',assignedToCurrentUser:true,results:[response(200,{mode:'off',assigned_to:7})]});
    page.refresh({composerState:{conversationId:'12',agentMode:'off',assignedToCurrentUser:'1',handoffRequestId:'42'}});
    assert.equal(page.take.disabled,false);assert.equal(page.take.textContent,'Tomar conversación');
    await page.take.dispatch('click');
    assert.equal(page.composer.dataset.handoffRequestId,'');assert.equal(page.take.disabled,true);
    assert.equal(page.take.textContent,'Asignada a mí');
});


test('saving locks the rich editor and failed save restores it without losing its draft', async () => {
    const page = fixture({results:[response(422,{errors:{instructions:['Revisa las instrucciones.']}})]});
    await page.settings.dispatch('submit');
    assert.equal(page.calls[0].instructionsEditable,'false');
    assert.equal(page.instructionsEditor.getAttribute('contenteditable'),'true');
    assert.equal(page.instructionsEditor.getAttribute('aria-disabled'),null);
    assert.equal(page.instructionsEditor.textContent,'Texto destacado aún sin guardar');
    assert.equal(page.settingsDialog.open,true);
    assert.equal(page.feedback.open,true);
});

test('campaign settings update only the matching campaign even within the same company', async () => {
    const page=fixture({results:[response(200,{enabled:false,attention_mode:'off'})]});
    page.modeButtons[2].dataset.campaignId='9';
    await page.settings.dispatch('submit');
    assert.equal(page.modeButtons[0].dataset.agentMode,'off');
    assert.equal(page.modeButtons[2].dataset.agentMode,'supervised');
    assert.equal(page.modeButtons[2].dataset.attentionMode,'per_conversation');
});

test('invalid question configuration is preserved and never submitted', async () => {
    const page=fixture({questionApi:{validateSettings(){throw Error('Cada botón admite 20 caracteres.');}}});
    await page.settings.dispatch('submit');
    assert.equal(page.calls.length,0);assert.equal(page.settingsDialog.open,true);
    assert.match(page.feedbackText.textContent,/20 caracteres/);
});

test('interactive send identity includes question and options, while identical retry keeps its UUID', async () => {
    let selection={question_id:'interest',body:'¿Continuamos?',buttons:[{id:'yes',title:'Sí',action:'continue'}]};
    const page=fixture({questionApi:{validateSelection(){},selectedPayload(){return selection;}},results:[new Error('offline'),new Error('offline'),new Error('offline'),new Error('offline')]});
    page.body.value='¿Continuamos?';page.questionId.value='interest';
    await page.send();await page.send();
    assert.equal(page.calls[0].body.get('question_id'),'interest');
    assert.equal(page.calls[0].body.get('request_id'),page.calls[1].body.get('request_id'));
    selection={...selection,buttons:[{id:'yes',title:'Continuar',action:'continue'}]};
    await page.send();assert.notEqual(page.calls[1].body.get('request_id'),page.calls[2].body.get('request_id'));
    page.questionId.value='';await page.send();assert.notEqual(page.calls[2].body.get('request_id'),page.calls[3].body.get('request_id'));
});

test('stale selected question stops sending without clearing the response', async () => {
    const page=fixture({questionApi:{validateSelection(){throw Error('Vuelve a seleccionarla.');}}});
    page.body.value='¿Continuamos?';page.questionId.value='interest';
    await page.send();assert.equal(page.calls.length,0);assert.equal(page.body.value,'¿Continuamos?');assert.match(page.feedbackText.textContent,/seleccionarla/);
});

test('AI interactive draft is projected into preview before marking it for review', async () => {
    const interactive={question_id:'interest',body:'¿Continuamos?',buttons:[{id:'yes',title:'Sí',action:'continue'}]};
    const projected=[];
    const page=fixture({questionApi:{applyInteractive(...args){projected.push(args);}},results:[response(200,{draft_id:45,body:'¿Continuamos?',interactive})]});
    page.composer.dataset.agentReady='1';page.composer.dataset.agentEnabled='1';
    await page.suggest.dispatch('click');
    assert.deepEqual(projected,[[interactive,'¿Continuamos?']]);assert.equal(page.draft.value,'45');assert.equal(page.label.hidden,false);
});

test('live question refresh preserves a pending composer selection and text', async () => {
    const refreshed=[];
    const page=fixture({questionApi:{refreshChoices(value){refreshed.push(value);}}});
    page.body.value='Pregunta pendiente';page.questionId.value='interest';page.draft.value='45';
    page.refresh({composerState:{conversationId:'12',agentMode:'supervised',questions:'[]'}});
    assert.deepEqual(refreshed,['[]']);assert.equal(page.body.value,'Pregunta pendiente');assert.equal(page.questionId.value,'interest');assert.equal(page.draft.value,'45');
});

const flyer={resource_id:4,name:'Flyer de la plataforma',original_name:'flyer.pdf',mime_type:'application/pdf',size:2048};
async function requestFlyer(page){page.composer.dataset.agentReady='1';page.composer.dataset.agentEnabled='1';await page.suggest.dispatch('click');}
test('a verified file choice permits preparing the supervised draft without claiming an OpenAI connection',async()=>{
    const page=fixture({results:[response(201,{draft_id:80,body:'Te comparto el flyer.',attachment:flyer})]});
    page.composer.dataset.agentEnabled='1';page.composer.dataset.resourceChoiceReady='1';
    await page.suggest.dispatch('click');assert.equal(page.calls.length,1);assert.equal(page.calls[0].url,'/draft');assert.equal(page.composer.dataset.agentReady,'0');assert.equal(page.draft.value,'80');assert.equal(page.attachmentPreview.hidden,false);assert.equal(page.reloads,0);
});
test('live refresh adds and removes file-choice availability without preparing or sending on its own',async()=>{
    const page=fixture();page.composer.dataset.agentEnabled='1';
    page.refresh({composerState:{conversationId:'12',agentMode:'supervised',resourceChoiceReady:'1',agentReady:'0'}});assert.equal(page.composer.dataset.resourceChoiceReady,'1');assert.equal(page.calls.length,0);
    page.refresh({composerState:{conversationId:'12',agentMode:'supervised',resourceChoiceReady:'0',agentReady:'0'}});await page.suggest.dispatch('click');assert.equal(page.calls.length,0);assert.match(page.feedbackText.textContent,/clave de OpenAI/);
});
test('supervised file preview and caption are linked to the server draft without client attachment data',async()=>{
    const page=fixture({results:[response(201,{draft_id:80,body:'Te comparto el flyer.',attachment:flyer}),response(200,{delivery_status:'sent'})]});
    await requestFlyer(page);
    assert.equal(page.attachmentPreview.hidden,false);assert.equal(page.attachmentPreview.querySelector('[data-attachment-name]').textContent,flyer.name);assert.equal(page.body.maxLength,1024);assert.equal(page.draft.value,'80');
    await page.send();assert.equal(page.calls[1].body.get('draft_id'),'80');assert.equal(page.calls[1].body.get('attachment'),null);assert.equal(page.calls[1].body.get('resource_id'),null);
});
test('file retries retain the request and draft and cannot become a plain text duplicate after reload',async()=>{
    const storage=memoryStorage();
    const page=fixture({storage,results:[response(201,{draft_id:80,body:'Te comparto el flyer.',attachment:flyer}),new Error('offline'),new Error('offline')]});
    await requestFlyer(page);await page.send();await page.send();
    assert.equal(page.calls[1].body.get('request_id'),page.calls[2].body.get('request_id'));assert.equal(page.calls[2].body.get('draft_id'),'80');
    assert.ok(!storage.getItem(storageKey).includes('flyer.pdf'));assert.ok(!storage.getItem(storageKey).includes('Te comparto'));
    const reloaded=fixture({storage});reloaded.body.value='Te comparto el flyer.';await reloaded.send();assert.equal(reloaded.calls.length,0);assert.match(reloaded.feedbackText.textContent,/archivo pendiente de confirmar/);
});
test('caption changes preserve file draft but create a separate idempotency reference',async()=>{
    const page=fixture({results:[response(201,{draft_id:80,body:'Te comparto el flyer.',attachment:flyer}),new Error('offline'),new Error('offline')]});
    await requestFlyer(page);await page.send();page.body.value='Aquí tienes el flyer solicitado.';await page.body.dispatch('input');await page.send();
    assert.notEqual(page.calls[1].body.get('request_id'),page.calls[2].body.get('request_id'));assert.equal(page.calls[2].body.get('draft_id'),'80');assert.equal(page.attachmentPreview.hidden,false);
});
test('confirmed failed file send keeps the file visible and blocks an accidental text-only retry',async()=>{
    const page=fixture({results:[response(201,{draft_id:80,body:'Te comparto el flyer.',attachment:flyer}),response(422,{delivery_status:'failed',message:'Falló el envío.'})]});
    await requestFlyer(page);await page.send();await page.send();
    assert.equal(page.calls.length,2);assert.equal(page.draft.value,'');assert.equal(page.attachmentPreview.hidden,false);assert.match(page.feedbackText.textContent,/nueva sugerencia/);
    await page.removeAttachment.dispatch('click');assert.equal(page.attachmentPreview.hidden,true);assert.equal(page.body.maxLength,4096);assert.equal(page.body.value,'Te comparto el flyer.');
});
test('caption length and malformed or incompatible AI attachments never produce a send',async()=>{
    const page=fixture({results:[response(201,{draft_id:80,body:'Te comparto el flyer.',attachment:flyer})]});
    await requestFlyer(page);page.body.value='x'.repeat(1025);await page.send();assert.equal(page.calls.length,1);assert.match(page.feedbackText.textContent,/1024/);
    for(const result of [{attachment:{...flyer,mime_type:'text/html'}},{attachment:{...flyer,mime_type:'image/png',size:5*1048576+1}},{attachment:flyer,interactive:{question_id:'interest'}}]){
        const invalid=fixture({results:[response(201,{draft_id:81,body:'Una respuesta',...result})]});await requestFlyer(invalid);assert.equal(invalid.draft.value,'');assert.equal(invalid.attachmentPreview.hidden,true);assert.equal(invalid.feedback.open,true);
    }
});
test('choosing a manual question clears the previous file preview after the question resets its draft',async()=>{
    const page=fixture({results:[response(201,{draft_id:80,body:'Te comparto el flyer.',attachment:flyer})]});await requestFlyer(page);
    page.draft.value='';page.questionId.value='interest';page.body.value='¿Continuamos?';await page.body.dispatch('input');
    assert.equal(page.attachmentPreview.hidden,true);assert.equal(page.body.maxLength,1024);assert.equal(page.questionId.value,'interest');
});
