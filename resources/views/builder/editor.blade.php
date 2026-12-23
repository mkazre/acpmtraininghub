<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex">
    <title>{{ $title }} · Visual builder · ACPM Training Hub</title>
    <link rel="icon" href="{{ asset('images/favicon.png') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Open+Sans:wght@400;600;700&family=Source+Sans+3:wght@600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://unpkg.com/grapesjs@0.21.13/dist/css/grapes.min.css">
    <style>
        :root { --navy: #012D6B; --gold: #A29061; --gold-l: #E2D6B4; --ink: #12263F; --muted: #4A5A6E; --line: #E3E7ED; --surface: #F5F7FA; }
        * { box-sizing: border-box; border-radius: 0 !important; }
        html, body { margin: 0; height: 100%; overflow: hidden; font-family: 'Open Sans', system-ui, sans-serif; color: var(--ink); background: var(--surface); }
        button { font: inherit; cursor: pointer; }
        .app { display: grid; grid-template-rows: 56px 1fr; height: 100vh; }
        .top { display: flex; align-items: center; gap: 6px; padding: 0 12px; background: var(--navy); color: #fff; }
        .top .brand { display: flex; align-items: center; gap: 10px; padding-right: 14px; margin-right: 6px; border-right: 1px solid rgba(255,255,255,.15); height: 100%; }
        .top .brand a { color: #fff; text-decoration: none; display: flex; align-items: center; gap: 8px; font-weight: 600; font-size: 14px; }
        .top .title { font-family: 'Source Sans 3', sans-serif; font-weight: 600; font-size: 17px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; max-width: 30vw; }
        .top .status { font-size: 11px; font-weight: 700; letter-spacing: .6px; text-transform: uppercase; padding: 3px 8px; background: rgba(255,255,255,.12); color: var(--gold-l); }
        .top .status.published { background: #17663A; color: #fff; }
        .tb { background: transparent; border: 0; color: #D5DEEA; height: 36px; min-width: 36px; padding: 0 10px; display: inline-flex; align-items: center; justify-content: center; gap: 6px; font-size: 13px; font-weight: 600; }
        .tb:hover { background: rgba(255,255,255,.1); color: #fff; }
        .tb.on { background: rgba(255,255,255,.16); color: #fff; box-shadow: inset 0 -2px 0 var(--gold); }
        .tb svg { width: 18px; height: 18px; }
        .sep { width: 1px; height: 26px; background: rgba(255,255,255,.15); margin: 0 6px; }
        .grow { flex: 1; }
        .btn-save { background: #fff; color: var(--navy); border: 0; height: 36px; padding: 0 16px; font-weight: 700; font-size: 13.5px; }
        .btn-save:hover { background: var(--gold-l); }
        .btn-pub { background: var(--gold); color: var(--ink); border: 0; height: 36px; padding: 0 16px; font-weight: 700; font-size: 13.5px; }
        .btn-pub:hover { background: #8f7e52; }
        .saved { font-size: 12px; color: #A9B8CC; margin-right: 6px; white-space: nowrap; }
        .main { display: grid; grid-template-columns: 290px 1fr 300px; min-height: 0; }
        .side { background: #fff; border-right: 1px solid var(--line); display: flex; flex-direction: column; min-height: 0; }
        .side.right { border-right: 0; border-left: 1px solid var(--line); }
        .tabs { display: flex; border-bottom: 1px solid var(--line); flex-shrink: 0; }
        .tabs button { flex: 1; border: 0; background: var(--surface); padding: 12px 6px; font-size: 12.5px; font-weight: 700; color: var(--muted); text-transform: uppercase; letter-spacing: .5px; }
        .tabs button.on { background: #fff; color: var(--navy); box-shadow: inset 0 -2px 0 var(--navy); }
        .pane { flex: 1; overflow-y: auto; min-height: 0; }
        .pane[hidden] { display: none; }
        .search { padding: 10px; border-bottom: 1px solid var(--line); }
        .search input { width: 100%; border: 1px solid var(--line); padding: 8px 10px; font-size: 13px; }
        .canvas-wrap { position: relative; min-width: 0; background: #E9EDF2; }
        #gjs { height: 100%; }
        .hint { padding: 16px; font-size: 13px; color: var(--muted); line-height: 1.5; }
        .rev { display: flex; justify-content: space-between; align-items: center; gap: 8px; padding: 10px 14px; border-bottom: 1px solid var(--line); font-size: 13px; }
        .rev button { border: 1px solid var(--line); background: #fff; padding: 4px 10px; font-size: 12px; font-weight: 600; }
        .rev button:hover { border-color: var(--navy); }
        .toast { position: fixed; bottom: 20px; left: 50%; transform: translateX(-50%) translateY(20px); background: var(--ink); color: #fff; padding: 12px 20px; font-size: 14px; font-weight: 600; opacity: 0; transition: .2s; pointer-events: none; z-index: 99; border-left: 4px solid var(--gold); }
        .toast.show { opacity: 1; transform: translateX(-50%); }

        /* GrapesJS theme → ACPM light */
        .gjs-one-bg { background-color: #fff; }
        .gjs-two-color { color: var(--ink); }
        .gjs-three-bg { background-color: var(--navy); color: #fff; }
        .gjs-four-color, .gjs-four-color-h:hover { color: var(--navy); }
        .gjs-editor { font-family: 'Open Sans', sans-serif; }
        .gjs-cv-canvas { width: 100%; height: 100%; top: 0; }
        .gjs-block-categories { background: #fff; }
        .gjs-block-category .gjs-title { background: var(--surface); border-bottom: 1px solid var(--line); font-size: 11.5px; font-weight: 700; letter-spacing: .6px; text-transform: uppercase; color: var(--muted); padding: 11px 12px; }
        .gjs-blocks-c { padding: 8px; gap: 6px; display: grid !important; grid-template-columns: 1fr 1fr 1fr; }
        .gjs-block { width: auto; min-height: 74px; margin: 0; padding: 10px 4px 8px; border: 1px solid var(--line); box-shadow: none; color: var(--ink); background: #fff; transition: border-color .12s, color .12s; }
        .gjs-block:hover { border-color: var(--navy); color: var(--navy); box-shadow: 0 6px 16px -8px rgba(1,45,107,.35); }
        .gjs-block-label { font-size: 11px; font-weight: 600; line-height: 1.25; margin-top: 4px; }
        .gjs-block svg { color: var(--navy); }
        .gjs-sm-sector .gjs-sm-sector-title, .gjs-trt-header, .gjs-layer-title { background: var(--surface); border-bottom: 1px solid var(--line); color: var(--ink); font-weight: 600; font-size: 12.5px; }
        .gjs-sm-property, .gjs-trt-trait { color: var(--ink); }
        .gjs-field { background: var(--surface); border: 1px solid var(--line); color: var(--ink); }
        .gjs-field input, .gjs-field select, .gjs-field textarea { color: var(--ink); }
        .gjs-clm-tags { background: #fff; border-bottom: 1px solid var(--line); padding: 10px; }
        .gjs-clm-tag { background: var(--navy); color: #fff; }
        .gjs-layer { background: #fff; color: var(--ink); }
        .gjs-layer.gjs-selected .gjs-layer-item { background: #E8EEF7; }
        .gjs-selected { outline: 2px solid var(--gold) !important; }
        .gjs-toolbar { background: var(--navy); }
        .gjs-badge { background: var(--navy); }
        .gjs-placeholder, .gjs-placeholder-int { border-color: var(--gold) !important; background: var(--gold) !important; }
        .gjs-mdl-dialog { border-top: 4px solid var(--navy); }
        .gjs-mdl-header { background: #fff; color: var(--ink); }
        .gjs-mdl-content { background: #fff; color: var(--ink); }
        .gjs-am-assets-cont, .gjs-am-file-uploader > form { background: var(--surface); }
        .gjs-rte-toolbar { background: var(--navy); border: 0; }
        .gjs-rte-action { border-right-color: rgba(255,255,255,.15); color: #fff; }
        .gjs-pn-panels, .gjs-pn-panel { display: none; }
        @media (max-width: 1100px) { .main { grid-template-columns: 240px 1fr 260px; } .tb .lbl { display: none; } }
    </style>
</head>
<body>
<div class="app">
    <header class="top">
        <div class="brand">
            <a href="{{ $backUrl }}" title="Back to admin" onclick="return confirmLeave()">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M15 18 9 12l6-6"/></svg>
                Exit
            </a>
        </div>
        <span class="title" title="{{ $title }}">{{ $title }}</span>
        @if($type === 'page')<span class="status {{ $record->status === 'published' ? 'published' : '' }}" id="status">{{ $record->status }}</span>@else<span class="status">{{ $type === 'block' ? 'Reusable block' : 'Template' }}</span>@endif
        <div class="grow"></div>
        <button class="tb on" data-device="Desktop" title="Desktop"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="2" y="4" width="20" height="13"/><path d="M8 21h8M12 17v4"/></svg></button>
        <button class="tb" data-device="Tablet" title="Tablet"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="5" y="2" width="14" height="20"/><path d="M11 18h2"/></svg></button>
        <button class="tb" data-device="Mobile" title="Mobile"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="7" y="3" width="10" height="18"/><path d="M11 17h2"/></svg></button>
        <span class="sep"></span>
        <button class="tb" id="undo" title="Undo (Ctrl+Z)"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M9 14 4 9l5-5"/><path d="M4 9h10a6 6 0 0 1 0 12h-3"/></svg></button>
        <button class="tb" id="redo" title="Redo (Ctrl+Shift+Z)"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="m15 14 5-5-5-5"/><path d="M20 9H10a6 6 0 0 0 0 12h3"/></svg></button>
        <button class="tb" id="outline" title="Show outlines"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-dasharray="3 2"><rect x="3" y="3" width="18" height="18"/></svg></button>
        <button class="tb" id="code" title="View / edit code"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="m8 8-4 4 4 4M16 8l4 4-4 4"/></svg><span class="lbl">Code</span></button>
        <button class="tb" id="preview" title="Preview"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg><span class="lbl">Preview</span></button>
        @if($viewUrl)<a class="tb" href="{{ $viewUrl }}" target="_blank" title="Open live page"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M14 4h6v6M20 4l-9 9M18 14v6H4V6h6"/></svg></a>@endif
        <span class="sep"></span>
        <span class="saved" id="saved">All changes saved</span>
        <button class="btn-save" id="save" title="Save draft (Ctrl+S)">Save</button>
        @if($type === 'page')<button class="btn-pub" id="publish">Publish</button>@endif
    </header>

    <div class="main">
        <aside class="side">
            <div class="tabs"><button class="on" data-tab="blocks">Add</button><button data-tab="layers">Navigator</button><button data-tab="history">History</button></div>
            <div class="pane" data-pane="blocks">
                <div class="search"><input type="search" id="blockSearch" placeholder="Search blocks…"></div>
                <div id="blocks"></div>
            </div>
            <div class="pane" data-pane="layers" hidden><div id="layers"></div></div>
            <div class="pane" data-pane="history" hidden>
                <p class="hint">Every save creates a revision. Restoring saves the current version first.</p>
                @forelse($revisions as $rev)
                    <form class="rev" method="POST" action="{{ route('builder.restore', [$type, $record->id, $rev->id]) }}" onsubmit="return confirm('Restore this revision? Unsaved changes will be lost.')">
                        @csrf
                        <span><strong>{{ $rev->created_at->format('j M, H:i') }}</strong><br><span style="color:var(--muted)">{{ $rev->note ?? 'Saved' }}</span></span>
                        <button>Restore</button>
                    </form>
                @empty
                    <p class="hint">No revisions yet.</p>
                @endforelse
            </div>
        </aside>
        <div class="canvas-wrap"><div id="gjs"></div></div>
        <aside class="side right">
            <div class="tabs"><button class="on" data-tab="style">Style</button><button data-tab="settings">Settings</button></div>
            <div class="pane" data-pane="style"><div id="selectors"></div><div id="styles"></div><p class="hint" id="styleHint">Select an element on the canvas to style it. Styles apply per device: switch to Tablet or Mobile to set responsive overrides.</p></div>
            <div class="pane" data-pane="settings" hidden><div id="traits"></div><p class="hint">Settings include links, alt text, dynamic data options and <strong>visibility conditions</strong> (show only to logged-in users, specific roles, or learners enrolled in a programme).</p></div>
        </aside>
    </div>
</div>
<div class="toast" id="toast"></div>

<x-session-keeper />
<script src="https://unpkg.com/grapesjs@0.21.13/dist/grapes.min.js"></script>
<script>
(() => {
    const CSRF = () => document.querySelector('meta[name=csrf-token]').content;
    const cfg = {
        project: @json($project),
        html: @json($html),
        css: @json($css),
        saveUrl: @json($saveUrl),
        previewUrl: @json(route('builder.dynamic')),
        uploadUrl: @json(route('builder.upload')),
        canvasCss: [@json(\Illuminate\Support\Facades\Vite::asset('resources/css/app.css')), 'https://fonts.googleapis.com/css2?family=Open+Sans:wght@400;600;700&family=Source+Sans+3:wght@600;700&display=swap'],
        blocks: @json(\App\Support\BuilderBlocks::all()),
        saved: @json($blocks),
        forms: @json($forms),
        categories: @json($categories),
        assets: @json($assets),
        formats: @json(\App\Models\Course::FORMATS),
    };

    const toast = (msg) => { const t = document.getElementById('toast'); t.textContent = msg; t.classList.add('show'); clearTimeout(t._h); t._h = setTimeout(() => t.classList.remove('show'), 2200); };
    let dirty = false;
    const savedEl = document.getElementById('saved');
    const markDirty = () => { if (!dirty) { dirty = true; savedEl.textContent = 'Unsaved changes'; savedEl.style.color = '#E2D6B4'; } };
    window.confirmLeave = () => !dirty || confirm('You have unsaved changes. Leave anyway?');
    window.addEventListener('beforeunload', e => { if (dirty) { e.preventDefault(); e.returnValue = ''; } });

    const editor = grapesjs.init({
        container: '#gjs',
        height: '100%',
        width: 'auto',
        fromElement: false,
        storageManager: false,
        undoManager: { trackSelection: false },
        projectData: cfg.project || undefined,
        components: cfg.project ? undefined : cfg.html,
        style: cfg.project ? undefined : cfg.css,
        canvas: { styles: cfg.canvasCss },
        protectedCss: '* { box-sizing: border-box; } body { margin: 0; background: #fff; } x-dynamic { display: block; min-height: 40px; }',
        panels: { defaults: [] },
        blockManager: { appendTo: '#blocks' },
        layerManager: { appendTo: '#layers' },
        styleManager: {
            appendTo: '#styles',
            sectors: [
                { name: 'Layout', open: true, properties: ['display', 'flex-direction', 'justify-content', 'align-items', 'gap', 'width', 'max-width', 'min-height'] },
                { name: 'Spacing', open: false, properties: ['margin', 'padding'] },
                { name: 'Typography', open: false, properties: ['font-size', 'font-weight', 'line-height', 'letter-spacing', 'color', 'text-align', 'text-transform'] },
                { name: 'Background', open: false, properties: ['background-color', 'background'] },
                { name: 'Border', open: false, properties: ['border', 'box-shadow'] },
                { name: 'Advanced', open: false, properties: ['position', 'top', 'right', 'bottom', 'left', 'z-index', 'opacity', 'overflow'] },
            ],
        },
        selectorManager: { appendTo: '#selectors', componentFirst: true },
        traitManager: { appendTo: '#traits' },
        deviceManager: {
            devices: [
                { id: 'Desktop', name: 'Desktop', width: '' },
                { id: 'Tablet', name: 'Tablet', width: '820px', widthMedia: '1024px' },
                { id: 'Mobile', name: 'Mobile', width: '390px', widthMedia: '640px' },
            ],
        },
        assetManager: {
            assets: cfg.assets,
            upload: cfg.uploadUrl,
            uploadName: 'files',
            headers: { 'X-CSRF-TOKEN': CSRF(), 'Accept': 'application/json' },
            multiUpload: true,
            autoAdd: true,
        },
        colorPicker: { appendTo: 'parent', offset: { top: 26, left: -166 } },
    });

    addEventListener('acpm:token', (e) => { editor.AssetManager.getConfig().headers['X-CSRF-TOKEN'] = e.detail; });

    // ── Brand colour swatches in colour pickers
    editor.on('load', () => {
        editor.getWrapper().addClass('b-root');
        editor.getWrapper().set({ selectable: true });
        editor.setDevice('Desktop');
        editor.UndoManager.clear();
        dirty = false;
    });

    // ── Dynamic (server-rendered) components
    const traitDefs = {
        limit: { type: 'number', name: 'data-limit', label: 'How many', min: 1, max: 48 },
        sort: { type: 'select', name: 'data-sort', label: 'Order', options: [{ id: 'order', name: 'Our order (Courses list)' }, { id: 'newest', name: 'Newest' }, { id: 'featured', name: 'Featured first' }, { id: 'title', name: 'A–Z' }, { id: 'cpd', name: 'Most CPD credits' }, { id: 'price', name: 'Lowest price' }] },
        category: { type: 'select', name: 'data-category', label: 'Category', options: [{ id: '', name: 'All categories' }, ...Object.entries(cfg.categories).map(([id, name]) => ({ id, name }))] },
        format: { type: 'select', name: 'data-format', label: 'Format', options: [{ id: '', name: 'All formats' }, ...Object.entries(cfg.formats).map(([id, name]) => ({ id, name }))] },
        price: { type: 'select', name: 'data-price', label: 'Price', options: [{ id: '', name: 'Any' }, { id: 'free', name: 'Free only' }, { id: 'paid', name: 'Paid only' }] },
        min: { type: 'number', name: 'data-min', label: 'Min card width (px)' },
        form: { type: 'select', name: 'data-form', label: 'Form', options: Object.entries(cfg.forms).map(([id, name]) => ({ id, name })) },
        block: { type: 'select', name: 'data-id', label: 'Block', options: cfg.saved.map(b => ({ id: String(b.id), name: b.name })) },
        placeholder: { type: 'text', name: 'data-placeholder', label: 'Placeholder' },
    };
    const traitsFor = (t) => ({
        'course-grid': ['limit', 'sort', 'category', 'format', 'price', 'min'],
        'category-grid': ['limit'],
        'upcoming-sessions': ['limit'],
        'latest-posts': ['limit'],
        'learner-progress': ['limit'],
        'form': ['form'],
        'reusable-block': ['block'],
        'search': ['placeholder'],
    }[t] || []).map(k => traitDefs[k]);
    const dynLabels = { 'course-grid': 'Programme grid', 'category-grid': 'Category cards', 'upcoming-sessions': 'Upcoming sessions', 'latest-posts': 'Latest insights', 'learner-progress': 'Learner progress', 'cpd-summary': 'CPD summary', 'form': 'Form', 'reusable-block': 'Global block', 'search': 'Search bar', 'announcement': 'Announcement' };

    editor.DomComponents.addType('dynamic', {
        isComponent: el => el.tagName === 'X-DYNAMIC' && { type: 'dynamic' },
        model: {
            defaults: { tagName: 'x-dynamic', droppable: false, editable: false, components: [], name: 'Dynamic block', copyable: true },
            init() {
                const t = this.getAttributes().type;
                this.set('name', '⚡ ' + (dynLabels[t] || t));
                this.set('traits', traitsFor(t));
                this.on('change:attributes', () => this.view && this.view.renderPreview());
            },
            // Export without the server-rendered preview markup
            toHTML() {
                const a = this.getAttributes();
                return '<\u0078-dynamic ' + Object.entries(a).filter(([k, v]) => v !== '' && v != null && k !== 'id').map(([k, v]) => `${k}="${String(v).replace(/"/g, '&quot;')}"`).join(' ') + '></\u0078-dynamic>';
            },
        },
        view: {
            onRender() { this.renderPreview(); },
            renderPreview() {
                const a = this.model.getAttributes();
                const q = new URLSearchParams(Object.fromEntries(Object.entries(a).filter(([k, v]) => v !== '' && k !== 'id')));
                this.el.innerHTML = '<div style="padding:24px;border:1px dashed #A29061;color:#4A5A6E;font:600 13px Open Sans">Loading ' + (dynLabels[a.type] || a.type) + '…</div>';
                fetch(cfg.previewUrl + '?' + q, { credentials: 'same-origin' }).then(r => r.text()).then(h => {
                    const html = h.trim() || '<div style="padding:24px;border:1px dashed #A29061;color:#4A5A6E;font:600 13px Open Sans">' + (dynLabels[a.type] || a.type) + ' · shows live data (nothing to display yet)</div>';
                    this.el.innerHTML = '<div style="pointer-events:none;position:relative">' + html + '<span style="position:absolute;top:0;right:0;background:#A29061;color:#12263F;font:700 10px Open Sans;letter-spacing:.6px;padding:3px 7px;text-transform:uppercase">Live · ' + (dynLabels[a.type] || a.type) + '</span></div>';
                });
            },
        },
    });

    // ── Visibility conditions + common settings on every element
    const visTraits = [
        { type: 'select', name: 'data-visibility', label: 'Visible to', options: [{ id: '', name: 'Everyone' }, { id: 'auth', name: 'Logged-in users' }, { id: 'guests', name: 'Logged-out visitors' }] },
        { type: 'text', name: 'data-roles', label: 'Only roles', placeholder: 'e.g. learner,group_leader' },
        { type: 'text', name: 'data-enrolled', label: 'Only if enrolled in', placeholder: 'programme-slug' },
    ];
    editor.on('component:selected', (c) => {
        if (!c || c.get('type') === 'wrapper') return;
        const names = c.getTraits().map(t => t.get('name'));
        visTraits.forEach(t => { if (!names.includes(t.name)) c.addTrait(t); });
        if (!names.includes('id')) c.addTrait({ type: 'text', name: 'id', label: 'Anchor ID' }, { at: 0 });
        document.getElementById('styleHint').style.display = 'none';
    });

    // ── Blocks
    const bm = editor.BlockManager;
    cfg.blocks.forEach(b => bm.add(b.id, { label: b.label, category: b.category, media: b.media, content: b.content, activate: b.content && b.content.type === 'image' }));
    cfg.saved.forEach(b => bm.add('saved-' + b.id, {
        label: b.name + (b.is_global ? ' ⟳' : ''), category: 'Saved blocks' + (b.category ? ' · ' + b.category : ''),
        media: '<svg viewBox="0 0 24 24" width="34" height="34" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M4 4h7v7H4zM13 4h7v7h-7zM4 13h7v7H4z"/><path d="M16.5 13v7M13 16.5h7"/></svg>',
        content: b.is_global ? `<\u0078-dynamic type="reusable-block" data-id="${b.id}"></\u0078-dynamic>` : (b.html || '') + (b.css ? `<style>${b.css}</style>` : ''),
    }));
    // collapse all categories except the first two
    editor.on('load', () => bm.getCategories().each((cat, i) => cat.set('open', i < 2)));

    document.getElementById('blockSearch').addEventListener('input', (e) => {
        const q = e.target.value.toLowerCase();
        document.querySelectorAll('#blocks .gjs-block').forEach(el => { el.style.display = el.textContent.toLowerCase().includes(q) ? '' : 'none'; });
        if (q) bm.getCategories().each(c => c.set('open', true));
    });

    // ── Toolbar
    document.querySelectorAll('[data-device]').forEach(b => b.addEventListener('click', () => {
        editor.setDevice(b.dataset.device);
        document.querySelectorAll('[data-device]').forEach(x => x.classList.toggle('on', x === b));
    }));
    document.getElementById('undo').onclick = () => editor.UndoManager.undo();
    document.getElementById('redo').onclick = () => editor.UndoManager.redo();
    document.getElementById('outline').onclick = (e) => {
        const on = editor.Commands.isActive('core:component-outline');
        on ? editor.Commands.stop('core:component-outline') : editor.Commands.run('core:component-outline');
        e.currentTarget.classList.toggle('on', !on);
    };
    editor.Commands.run('core:component-outline');
    document.getElementById('outline').classList.add('on');
    document.getElementById('preview').onclick = () => editor.Commands.run('preview');
    document.getElementById('code').onclick = () => {
        const m = editor.Modal;
        const wrap = document.createElement('div');
        wrap.innerHTML = `<p style="margin:0 0 8px;font-size:13px;color:#4A5A6E">Edit the HTML and CSS directly. Scripts and inline event handlers are removed on save.</p>
            <label style="font-weight:700;font-size:12px">HTML</label><textarea id="codeHtml" spellcheck="false" style="width:100%;height:260px;font:12.5px ui-monospace,monospace;border:1px solid #E3E7ED;padding:10px"></textarea>
            <label style="font-weight:700;font-size:12px">CSS</label><textarea id="codeCss" spellcheck="false" style="width:100%;height:140px;font:12.5px ui-monospace,monospace;border:1px solid #E3E7ED;padding:10px"></textarea>
            <div style="text-align:right;margin-top:10px"><button id="codeApply" style="background:#012D6B;color:#fff;border:0;padding:10px 18px;font-weight:700">Apply changes</button></div>`;
        m.setTitle('Code').setContent(wrap).open();
        wrap.querySelector('#codeHtml').value = editor.getHtml().replace(/^<body[^>]*>|<\/body>$/g, '');
        wrap.querySelector('#codeCss').value = editor.getCss({ avoidProtected: true });
        wrap.querySelector('#codeApply').onclick = () => {
            editor.setComponents(wrap.querySelector('#codeHtml').value);
            editor.setStyle(wrap.querySelector('#codeCss').value);
            m.close(); markDirty(); toast('Code applied');
        };
    };

    // ── Panels / tabs
    document.querySelectorAll('.tabs').forEach(tabs => tabs.addEventListener('click', (e) => {
        const btn = e.target.closest('button[data-tab]'); if (!btn) return;
        const side = tabs.parentElement;
        tabs.querySelectorAll('button').forEach(b => b.classList.toggle('on', b === btn));
        side.querySelectorAll('.pane').forEach(p => p.hidden = p.dataset.pane !== btn.dataset.tab);
    }));

    // ── Save / publish
    // Loading (and async dynamic-block previews) fire 'update'; only track real edits after settling.
    editor.on('load', () => setTimeout(() => {
        if (editor.clearDirtyCount) editor.clearDirtyCount();
        dirty = false;
        savedEl.textContent = 'All changes saved';
        savedEl.style.color = '';
        editor.on('update', markDirty);
    }, 2000));
    const save = async (publish = false) => {
        const body = new FormData();
        body.append('html', editor.getHtml());
        body.append('css', editor.getCss({ avoidProtected: true }));
        body.append('project', JSON.stringify(editor.getProjectData()));
        if (publish) body.append('publish', '1');
        savedEl.textContent = 'Saving…';
        try {
            await window.acpmSession?.fresh();
            const res = await fetch(cfg.saveUrl, { method: 'POST', body, headers: { 'X-CSRF-TOKEN': CSRF(), 'Accept': 'application/json' }, credentials: 'same-origin' });
            if (!res.ok) throw new Error(res.status);
            const j = await res.json();
            dirty = false;
            savedEl.textContent = 'Saved at ' + j.saved_at; savedEl.style.color = '';
            const st = document.getElementById('status');
            if (st && j.status) { st.textContent = j.status; st.classList.toggle('published', j.status === 'published'); }
            toast(publish ? 'Published. Your page is live.' : 'Draft saved');
        } catch (err) {
            savedEl.textContent = 'Save failed'; savedEl.style.color = '#FCA5A5';
            toast('Could not save. Check your connection and try again.');
        }
    };
    document.getElementById('save').onclick = () => save(false);
    const pub = document.getElementById('publish'); if (pub) pub.onclick = () => save(true);
    document.addEventListener('keydown', (e) => { if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 's') { e.preventDefault(); save(false); } });
    editor.Keymaps.add('acpm:save', '⌘+s, ctrl+s', () => save(false), { prevent: true });
})();
</script>
</body>
</html>
