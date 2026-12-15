/**
 * Runs in the admin panel. Takes "view online only" files that have no pages yet, draws every page
 * to an image in this browser and stores it on the server. Learners only ever receive those images,
 * so the server needs no extra software and the original file stays private.
 */
const cfg = window.acpmMaterialPages;
const LONG_SIDE = 1800;
const MAX_PAGES = 600;
const owner = sessionStorage.acpmPagesOwner ??= Math.random().toString(36).slice(2) + Date.now();

/** A network or session problem: worth trying again later, unlike a file that cannot be read. */
class TemporaryError extends Error {}

async function api(path, { method = 'POST', body, raw } = {}) {
    for (let attempt = 1; ; attempt++) {
        let res;
        try {
            res = await fetch(cfg.base + path, {
                method, credentials: 'same-origin',
                headers: { 'X-CSRF-TOKEN': cfg.token, 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' },
                body,
            });
        } catch { res = null; }
        if (res?.ok) return raw ? res.arrayBuffer() : res.json();
        if (attempt >= 3 || [401, 404, 409, 413, 419].includes(res?.status)) throw new TemporaryError('HTTP ' + (res?.status ?? 'offline'));
        await new Promise((r) => setTimeout(r, 1500 * attempt));
    }
}

function form(data) {
    const f = new FormData();
    for (const [k, v] of Object.entries({ owner, ...data })) f.append(k, v);
    return f;
}

function newCanvas(w, h) {
    const c = document.createElement('canvas');
    c.width = Math.round(w);
    c.height = Math.round(h);
    const ctx = c.getContext('2d');
    ctx.fillStyle = '#fff';
    ctx.fillRect(0, 0, c.width, c.height);
    return c;
}

/** Off-screen but laid out, so the browser can measure and draw it. */
function stage() {
    const el = document.createElement('div');
    el.style.cssText = 'position:fixed;left:-30000px;top:0;background:#fff;color:#000;z-index:-1';
    document.body.append(el);
    return el;
}

async function shoot(el, width, height) {
    const { domToCanvas } = await import('modern-screenshot');
    const shot = await domToCanvas(el, { scale: LONG_SIDE / Math.max(width, height), width, height, backgroundColor: '#ffffff', timeout: 30000 });
    return shot;
}

// Each reader yields { total, canvas } per page. `skip` pages are already stored from an earlier run.

async function* readPdf(data, skip) {
    const pdfjs = await import('pdfjs-dist/legacy/build/pdf.min.mjs');
    pdfjs.GlobalWorkerOptions.workerSrc = (await import('pdfjs-dist/legacy/build/pdf.worker.min.mjs?url')).default;
    const task = pdfjs.getDocument({
        data, cMapUrl: cfg.pdfAssets + '/cmaps/', cMapPacked: true,
        standardFontDataUrl: cfg.pdfAssets + '/standard_fonts/', wasmUrl: cfg.pdfAssets + '/wasm/',
    });
    const doc = await task.promise;
    for (let n = skip + 1; n <= doc.numPages; n++) {
        const page = await doc.getPage(n);
        const base = page.getViewport({ scale: 1 });
        const viewport = page.getViewport({ scale: LONG_SIDE / Math.max(base.width, base.height) });
        const canvas = newCanvas(viewport.width, viewport.height);
        // "print" keeps drawing when this tab is in the background
        await page.render({ canvas, viewport, intent: 'print' }).promise;
        page.cleanup();
        yield { total: doc.numPages, canvas };
    }
    await task.destroy();
}

async function* readPptx(data, skip) {
    const { PptxViewer, buildPresentation, parseZip } = await import('@aiden0z/pptx-renderer');
    const workerUrl = (await import('pdfjs-dist/legacy/build/pdf.worker.min.mjs?url')).default;
    const host = stage();
    try {
        // The viewer redraws its own container whenever that is resized, so it must not share ours
        const viewer = new PptxViewer(document.createElement('div'), { pdfjs: { workerUrl }, externalMedia: 'block' });
        const files = await parseZip(data);
        const lost = slidesMissingDiagrams(files);
        if (lost.length) throw new Error(`The diagram on slide ${lost.join(', ')} can only be drawn by PowerPoint.`);
        viewer.load(buildPresentation(files));
        const { slideWidth: w, slideHeight: h, slideCount: total } = viewer;
        for (let i = skip; i < total; i++) {
            const box = document.createElement('div');
            box.style.cssText = `position:relative;overflow:hidden;background:#fff;width:${w}px;height:${h}px`;
            host.replaceChildren(box);
            const handle = viewer.renderSlideToContainer(i, box, 1);
            await handle?.ready;
            await document.fonts.ready;
            await Promise.all([...box.querySelectorAll('img')].map((img) => img.decode().catch(() => {})));
            await new Promise((r) => setTimeout(r, box.querySelector('canvas') ? 1200 : 120)); // charts draw over a few frames
            yield { total, canvas: await shoot(box, w, h) };
            handle?.dispose();
        }
        viewer.destroy();
    } finally { host.remove(); }
}

/**
 * SmartArt is drawn from a ready-made picture that PowerPoint normally saves with it. Some files have
 * an empty one, and the diagram would silently be left out, so those files are refused instead.
 */
function slidesMissingDiagrams({ slides, slideRels, diagramDrawings }) {
    const drawings = new Map([...diagramDrawings].map(([path, xml]) => [path.split('/').pop(), xml]));
    const numberOf = (path) => +path.match(/(\d+)\.xml/)?.[1];
    const rels = new Map([...slideRels].map(([path, xml]) => [numberOf(path), xml]));
    const missing = [];
    for (const [path, xml] of slides) {
        const diagrams = xml.match(/<dgm:relIds\b/g)?.length ?? 0;
        if (!diagrams) continue;
        const targets = [...(rels.get(numberOf(path)) ?? '').matchAll(/Target="[^"]*?([^"/]+)"/g)].map((m) => m[1]);
        const drawn = new Set(targets.filter((t) => /<dsp:sp[\s>]/.test(drawings.get(t) ?? '')));
        if (drawn.size < diagrams) missing.push(numberOf(path));
    }
    return missing.sort((x, y) => x - y);
}

async function* readDocx(data, skip) {
    const { renderAsync } = await import('docx-preview');
    const host = stage();
    try {
        await renderAsync(new Blob([data]), host, host, { inWrapper: false, breakPages: true, ignoreHeight: true, useBase64URL: true });
        await document.fonts.ready;
        const pages = [];
        for (const section of host.querySelectorAll('section.docx')) {
            const pageH = Math.round(section.offsetWidth * 1.4142);
            for (const cut of pageCuts(section, pageH)) pages.push({ section, pageH, ...cut });
        }
        for (let i = skip; i < pages.length; i++) {
            const { section, pageH, top, bottom, margin } = pages[i];
            const w = section.offsetWidth;
            // A window onto one page's worth of the section
            const frame = document.createElement('div');
            frame.style.cssText = `position:relative;width:${w}px;height:${pageH}px;background:#fff;overflow:hidden`;
            const view = document.createElement('div');
            view.style.cssText = `position:absolute;left:0;top:${margin}px;width:${w}px;height:${bottom - top}px;overflow:hidden`;
            const copy = section.cloneNode(true);
            copy.style.position = 'absolute'; copy.style.left = '0'; copy.style.top = `${-top}px`; copy.style.margin = '0';
            view.append(copy); frame.append(view); host.append(frame);
            const canvas = await shoot(frame, w, pageH);
            frame.remove();
            yield { total: pages.length, canvas };
        }
    } finally { host.remove(); }
}

/** Splits a long Word section into pages without cutting through a line, a picture or a table row. */
function pageCuts(section, pageH) {
    const origin = section.getBoundingClientRect().top;
    const boxes = [];
    const walker = document.createTreeWalker(section, NodeFilter.SHOW_TEXT);
    const range = document.createRange();
    const add = (r, heading = false) => { if (r.height > 0 && r.width > 0) boxes.push({ top: r.top - origin, bottom: r.bottom - origin, heading }); };
    while (walker.nextNode()) {
        if (!walker.currentNode.data.trim()) continue;
        range.selectNodeContents(walker.currentNode);
        const heading = /heading|title/i.test(walker.currentNode.parentElement.closest('p')?.className ?? '');
        for (const r of range.getClientRects()) add(r, heading);
    }
    section.querySelectorAll('img,svg,canvas,tr').forEach((el) => add(el.getBoundingClientRect()));
    boxes.sort((x, y) => x.top - y.top);
    const end = boxes.length ? Math.max(...boxes.map((x) => x.bottom)) : 0;
    if (end <= pageH) return [{ top: 0, bottom: Math.min(pageH, section.offsetHeight), margin: 0 }];

    const cuts = [];
    const edge = 56;
    for (let top = 0; top < end - 1;) {
        const margin = cuts.length ? edge : 0;
        let bottom = top + pageH - margin - edge;
        if (bottom < end) {
            const limit = bottom;
            for (let moved = true; moved;) {
                moved = false;
                for (const x of boxes) if (x.top < bottom - 0.5 && x.bottom > bottom + 0.5 && x.bottom - x.top < pageH / 2) { bottom = x.top; moved = true; }
                // A heading stays with the text that follows it
                const last = boxes.filter((x) => x.bottom <= bottom + 0.5 && x.top >= top).at(-1);
                if (last?.heading && last.top > top + 1) { bottom = last.top; moved = true; }
            }
            if (bottom <= top + pageH / 4) bottom = limit; // one very tall item: cut it rather than leave a page empty
        }
        cuts.push({ top, bottom, margin });
        top = bottom;
    }
    return cuts;
}

async function* readSheet(data, skip) {
    const XLSX = await import('xlsx');
    const book = XLSX.read(data, { cellStyles: true, cellDates: true });
    const W = 1123, H = 794, PAD = 36, HEAD = 34; // A4 landscape at 96 dpi
    const esc = (s) => String(s).replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
    const host = stage();
    await document.fonts.load('12px "Open Sans"').catch(() => {});
    try {
        const pages = [];
        for (const [s, name] of book.SheetNames.entries()) {
            const ws = book.Sheets[name];
            if (!ws['!ref'] || book.Workbook?.Sheets?.[s]?.Hidden) continue;
            const ref = XLSX.utils.decode_range(ws['!ref']);
            // Ignore the empty rows and columns Excel often keeps around the data
            let lastRow = -1, lastCol = -1;
            for (const a of Object.keys(ws)) {
                if (a[0] === '!' || ws[a].v === undefined || ws[a].v === '') continue;
                const c = XLSX.utils.decode_cell(a);
                lastRow = Math.max(lastRow, c.r); lastCol = Math.max(lastCol, c.c);
            }
            if (lastRow < 0) continue;
            const merges = (ws['!merges'] ?? []).filter((m) => m.s.r <= lastRow);
            for (const m of merges) lastCol = Math.max(lastCol, m.e.c);

            // Columns without a set width (all of them in a CSV) are sized to their content
            const natural = (c) => {
                let longest = 0;
                for (let r = ref.s.r; r <= lastRow; r++) {
                    const cell = ws[XLSX.utils.encode_cell({ r, c })];
                    if (cell && !merges.some((m) => r === m.s.r && c === m.s.c)) longest = Math.max(longest, String(cell.w ?? cell.v ?? '').length);
                }
                return Math.min(320, Math.max(60, longest * 8 + 16));
            };
            const cols = [];
            for (let c = ref.s.c; c <= lastCol; c++) if (!ws['!cols']?.[c]?.hidden) cols.push({ c, w: Math.min(480, Math.max(28, ws['!cols']?.[c]?.wpx ?? natural(c))) });
            const usable = W - PAD * 2;
            const all = cols.reduce((t, c) => t + c.w, 0);
            const zoom = all > usable ? Math.max(0.8, usable / all) : Math.min(1.25, usable / all);
            const groups = [[]];
            let used = 0;
            for (const col of cols) {
                const w = col.w * zoom;
                if (used + w > usable + 1 && groups.at(-1).length) { groups.push([]); used = 0; }
                groups.at(-1).push({ c: col.c, w }); used += w;
            }

            const row = (r, group, first) => {
                let html = '';
                for (let i = 0; i < group.length; i++) {
                    const { c } = group[i];
                    const m = merges.find((x) => r >= x.s.r && r <= x.e.r && c >= x.s.c && c <= x.e.c);
                    let span = 1, cell = ws[XLSX.utils.encode_cell({ r, c })];
                    if (m) {
                        while (i + span < group.length && group[i + span].c <= m.e.c) span++;
                        cell = r === m.s.r || first ? ws[XLSX.utils.encode_cell(m.s)] : undefined;
                        i += span - 1;
                    }
                    const fill = cell?.s?.patternType === 'solid' && cell.s.fgColor?.rgb ? '#' + cell.s.fgColor.rgb.slice(-6) : '';
                    const n = parseInt(fill.slice(1), 16);
                    const ink = fill && ((n >> 16) * 299 + ((n >> 8) & 255) * 587 + (n & 255) * 114) / 1000 < 128 ? '#fff' : '#1a2433';
                    html += `<td colspan="${span}" style="border:1px solid #cfd6e0;padding:2px 5px;vertical-align:top;overflow:hidden;overflow-wrap:anywhere;color:${ink};background:${fill || '#fff'};text-align:${cell && (cell.t === 'n' || cell.t === 'd') ? 'right' : 'left'}">${cell ? esc(cell.w ?? cell.v ?? '') : ''}</td>`;
                }
                return `<tr style="height:${Math.round(20 * zoom)}px">${html}</tr>`;
            };
            const table = (group, body) => `<table style="border-collapse:collapse;table-layout:fixed;width:${group.reduce((t, c) => t + c.w, 0)}px;font:${12.5 * zoom}px/1.35 'Open Sans',Arial,sans-serif"><colgroup>${group.map((c) => `<col style="width:${c.w}px">`).join('')}</colgroup><tbody>${body}</tbody></table>`;

            for (const group of groups) {
                const rows = [];
                for (let r = ref.s.r; r <= lastRow; r++) if (!ws['!rows']?.[r]?.hidden) rows.push(r);
                host.innerHTML = table(group, rows.map((r) => row(r, group)).join(''));
                const heights = [...host.querySelectorAll('tr')].map((tr) => tr.offsetHeight);
                let body = '', h = 0;
                const room = H - PAD * 2 - HEAD - 16;
                const push = () => { pages.push({ name, html: table(group, body) }); body = ''; h = 0; };
                rows.forEach((r, i) => {
                    if (h + heights[i] > room && body) push();
                    body += row(r, group, !body); h += heights[i];
                });
                if (body) push();
                if (pages.length > MAX_PAGES) throw new Error('This workbook is too large to show online.');
            }
        }
        if (!pages.length) throw new Error('This workbook is empty.');
        for (let i = skip; i < pages.length; i++) {
            host.innerHTML = `<div style="width:${W}px;height:${H}px;box-sizing:border-box;padding:${PAD}px;background:#fff;overflow:hidden"><div style="height:${HEAD}px;font:600 15px 'Open Sans',Arial,sans-serif;color:#012D6B">${esc(pages[i].name)}</div>${pages[i].html}</div>`;
            yield { total: pages.length, canvas: await shoot(host.firstChild, W, H) };
        }
    } finally { host.remove(); }
}

async function* readImage(data) {
    const bmp = await createImageBitmap(new Blob([data]));
    const k = Math.min(1, LONG_SIDE / Math.max(bmp.width, bmp.height));
    const canvas = newCanvas(bmp.width * k, bmp.height * k);
    canvas.getContext('2d').drawImage(bmp, 0, 0, canvas.width, canvas.height);
    yield { total: 1, canvas };
}

const readers = { pdf: readPdf, pptx: readPptx, docx: readDocx, xlsx: readSheet, xls: readSheet, csv: readSheet };

// ── Progress bar at the foot of the admin panel ──
const bar = document.createElement('div');
bar.setAttribute('role', 'status');
bar.style.cssText = 'display:none;position:fixed;right:16px;bottom:16px;z-index:60;max-width:420px;padding:14px 18px;background:#012D6B;color:#fff;font:14px/1.45 "Open Sans",sans-serif;border-left:4px solid #A29061';
document.body.append(bar);
function say(text, error = false) {
    bar.style.display = text ? 'block' : 'none';
    bar.style.background = error ? '#9B1C1C' : '#012D6B';
    bar.textContent = text ?? '';
}

async function convert(job) {
    const left = job.remaining > 1 ? ` (${job.remaining - 1} more after this)` : '';
    say(`Preparing “${job.name}” for online viewing${left}. Keep the admin panel open.`);
    const data = await api(`/${job.key}/source`, { method: 'GET', raw: true });
    let n = job.done, total = job.done;
    for await (const page of (readers[job.ext] ?? readImage)(data, job.done)) {
        total = page.total;
        if (total > MAX_PAGES) throw new Error(`More than ${MAX_PAGES} pages.`);
        n++;
        const blob = await new Promise((r) => page.canvas.toBlob(r, 'image/jpeg', 0.86));
        page.canvas.width = page.canvas.height = 0; // frees the memory straight away
        await api(`/${job.key}/pages/${n}`, { body: form({ image: new File([blob], n + '.jpg', { type: 'image/jpeg' }) }) });
        say(`Preparing “${job.name}”: page ${n} of ${total}${left}. Keep the admin panel open.`);
    }
    if (!n) throw new Error('No pages found.');
    await api(`/${job.key}/finish`, { body: form({ pages: n }) });
}

let busy = false;
async function run() {
    if (busy) return;
    busy = true;
    let made = 0, failed = null;
    try {
        for (;;) {
            const job = await api('/next', { body: form({}) });
            if (!job.key) break;
            try {
                await convert(job);
                made++;
            } catch (e) {
                // The second case: the site was updated while this page was open, so a script has moved
                if (e instanceof TemporaryError || /dynamically imported|importing a module/i.test(e?.message)) throw e;
                console.error('Material pages:', job.name, e);
                failed = job.name;
                await api(`/${job.key}/fail`, { body: form({ error: String(e?.message ?? e) }) });
            }
        }
        if (failed) say(`“${failed}” could not be prepared. Save it as a PDF and upload that instead.`, true);
        else if (made) { say(made === 1 ? 'Ready. Learners can now view it online.' : `Ready. Learners can now view all ${made} files online.`); setTimeout(() => say(), 8000); }
    } catch (e) {
        if (bar.style.display !== 'none') say('Preparing materials was interrupted. It continues by itself in a moment.', true);
    } finally { busy = false; }
}

// Moving to another admin page is fine: preparation picks up there at the page it had reached.
run();
setInterval(run, 15000);
