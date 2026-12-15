/**
 * Flipbook for "view online only" materials. Pages arrive one at a time as images already stamped
 * with the reader's details and are painted on canvas, so there is no file or image to save.
 */
import { PageFlip } from 'page-flip';

const KEEP = 6; // pages either side of the reader that stay in memory
const calm = matchMedia('(prefers-reduced-motion: reduce)').matches;

class Flipbook {
    constructor(root) {
        this.root = root;
        this.$ = (name) => root.querySelector(`[data-fb="${name}"]`);
        this.page = 0;
        this.zoom = 1;
        this.nodes = [];
        this.$('toggle').addEventListener('click', () => this.toggle());
        this.$('prev').addEventListener('click', () => this.turn(-1));
        this.$('next').addEventListener('click', () => this.turn(1));
        this.$('in').addEventListener('click', () => this.setZoom(this.zoom + 0.5));
        this.$('out').addEventListener('click', () => this.setZoom(this.zoom - 0.5));
        this.$('full').addEventListener('click', () => this.setFull(!this.full));
        this.$('number').addEventListener('change', (e) => this.goTo((parseInt(e.target.value, 10) || 1) - 1));
        document.addEventListener('keydown', (e) => this.key(e));
        // The browser's own way out of full screen (Esc, back gesture) closes ours as well
        document.addEventListener('fullscreenchange', () => { if (this.full && !document.fullscreenElement) this.setFull(false); });
        if (root.hasAttribute('data-open')) this.toggle();
    }

    get open() { return !this.$('panel').hidden; }

    async toggle() {
        const open = !this.open;
        this.$('panel').hidden = !open;
        this.$('toggle').setAttribute('aria-expanded', open);
        this.$('toggle-label').textContent = open ? 'Close' : 'View online';
        if (open && !this.manifest) await this.load();
        else if (open) this.build();
    }

    message(text) {
        this.$('message').textContent = text ?? '';
        this.$('message').hidden = !text;
        this.$('tools').hidden = !!text;
        this.$('stage').hidden = !!text;
    }

    get(url) {
        return fetch(url, { headers: { 'X-Flipbook': '1', Accept: 'application/json, image/jpeg' }, credentials: 'same-origin', cache: 'no-store' });
    }

    async load() {
        this.message('Opening…');
        try {
            const res = await this.get(this.root.dataset.url);
            if (!res.ok) throw new Error(res.status);
            const m = await res.json();
            if (m.status !== 'ready') {
                return this.message(m.status === 'failed'
                    ? 'This material cannot be shown at the moment. Please contact the ACPM Training Hub team.'
                    : 'This material is being prepared for online viewing. Please check back in a few minutes.');
            }
            this.manifest = m;
        } catch {
            return this.message('This material could not be opened. Refresh the page and try again.');
        }
        this.message();
        this.total = this.manifest.pages.length;
        this.$('number').max = this.total;
        this.nodes = this.manifest.pages.map((_, i) => this.makePage(i));
        new ResizeObserver(() => {
            const { clientWidth: w, clientHeight: h } = this.$('stage');
            // Rotating a phone changes both; inline, the height follows the book itself, so ignore it
            if (this.open && w && (Math.abs(w - this.builtFor[0]) > 8 || (this.full && Math.abs(h - this.builtFor[1]) > 8))) this.build();
        }).observe(this.$('stage'));
        this.build();
    }

    makePage(i) {
        const el = document.createElement('div');
        el.className = 'fb-page';
        el.setAttribute('role', 'img');
        el.setAttribute('aria-label', `Page ${i + 1} of ${this.total}`);
        const canvas = document.createElement('canvas');
        el.append(canvas);
        // The page-turn effect clones pages, and a cloned canvas is empty unless it is painted again
        el.cloneNode = (deep) => {
            const copy = Node.prototype.cloneNode.call(el, deep);
            const to = copy.querySelector('canvas');
            if (to && canvas.width) to.getContext('2d').drawImage(canvas, 0, 0);
            return copy;
        };
        return { el, canvas, state: 'empty' };
    }

    async paint(i) {
        const node = this.nodes[i];
        if (!node || node.state !== 'empty') return;
        node.state = 'loading';
        try {
            let res = await this.get(this.manifest.pages[i]);
            if (res.status === 403) { // page links last two hours; ask for new ones
                const again = await this.get(this.root.dataset.url);
                if (again.ok) { this.manifest = await again.json(); res = await this.get(this.manifest.pages[i]); }
            }
            if (!res.ok) throw new Error(res.status);
            const bmp = await createImageBitmap(await res.blob());
            node.canvas.width = bmp.width;
            node.canvas.height = bmp.height;
            node.canvas.getContext('2d').drawImage(bmp, 0, 0);
            bmp.close();
            node.state = 'ready';
            node.el.classList.add('is-ready');
        } catch {
            node.state = 'empty';
        }
    }

    /** Load around the reader first, and let go of pages far away. */
    async window() {
        const want = [0, 1, 2, -1, 3, -2].map((d) => this.page + d);
        this.nodes.forEach((n, i) => {
            if (n.state === 'ready' && Math.abs(i - this.page) > KEEP) {
                n.canvas.width = n.canvas.height = 0;
                n.state = 'empty';
                n.el.classList.remove('is-ready');
            }
        });
        for (const i of want) await this.paint(i);
    }

    build() {
        const stage = this.$('stage');
        const ratio = this.manifest.width / this.manifest.height;
        const box = getComputedStyle(stage);
        const W = stage.clientWidth - parseFloat(box.paddingLeft) * 2;
        const H = (this.full ? stage.clientHeight : Math.max(260, Math.min(innerHeight * 0.78, 820))) - parseFloat(box.paddingTop) * 2;
        if (W <= 0 || H <= 0) return;
        this.builtFor = [stage.clientWidth, stage.clientHeight];
        // Two pages side by side when they stay readable; slides and phones show one at a time
        const spread = this.total > 1 && ratio < 1.1 && W >= 640;
        const width = Math.floor(Math.min(W / (spread ? 2 : 1), H * ratio) * this.zoom);
        const height = Math.floor(width / ratio);

        this.flip?.destroy();
        const book = document.createElement('div');
        book.style.width = (spread ? width * 2 : width) + 'px';
        book.style.height = height + 'px';
        book.style.flex = 'none';
        book.style.margin = 'auto';
        stage.replaceChildren(book);
        this.nodes.forEach((n) => { n.el.removeAttribute('style'); n.el.className = 'fb-page' + (n.state === 'ready' ? ' is-ready' : ''); });

        this.flip = new PageFlip(book, {
            width, height, size: 'fixed', usePortrait: true, showCover: true, startPage: this.page,
            maxShadowOpacity: 0.35, flippingTime: calm ? 1 : 700, showPageCorners: !calm,
            useMouseEvents: this.zoom === 1, mobileScrollSupport: true,
        });
        this.flip.loadFromHTML(this.nodes.map((n) => n.el));
        this.flip.on('flip', (e) => { this.page = e.data; this.refresh(); });
        this.spread = spread;
        this.refresh();
    }

    refresh() {
        const last = this.spread && this.page > 0 ? Math.min(this.page + 2, this.total) : this.page + 1;
        this.$('number').value = this.page + 1;
        this.$('count').textContent = last > this.page + 1 ? `– ${last} of ${this.total}` : `of ${this.total}`;
        this.$('prev').disabled = this.page === 0;
        this.$('next').disabled = last >= this.total;
        this.$('out').disabled = this.zoom <= 1;
        this.$('in').disabled = this.zoom >= 3;
        this.window();
    }

    turn(by) { by > 0 ? this.flip?.flipNext('bottom') : this.flip?.flipPrev('bottom'); }

    goTo(i) {
        if (!this.flip) return;
        this.flip.turnToPage(Math.max(0, Math.min(this.total - 1, i)));
        this.page = this.flip.getCurrentPageIndex();
        this.refresh();
    }

    setZoom(z) {
        this.zoom = Math.max(1, Math.min(3, z));
        this.build();
    }

    setFull(on) {
        this.full = on;
        this.$('panel').classList.toggle('is-full', on);
        document.documentElement.style.overflow = on ? 'hidden' : '';
        this.$('full').setAttribute('aria-pressed', on);
        this.$('full-label').textContent = on ? 'Exit full screen' : 'Full screen';
        this.$('rotate').hidden = !(on && this.manifest.width > this.manifest.height);
        this.build();
        // Phones that allow it turn to landscape for slides by themselves. iPhones have no full screen
        // for pages, so there the panel simply covers the browser window and the reader rotates the phone.
        const panel = this.$('panel');
        if (on && panel.requestFullscreen) {
            panel.requestFullscreen().then(() => {
                if (this.manifest.width > this.manifest.height && matchMedia('(pointer: coarse)').matches) return screen.orientation?.lock?.('landscape');
            }).catch(() => {});
        } else if (!on && document.fullscreenElement) {
            document.exitFullscreen().catch(() => {});
        }
    }

    key(e) {
        if (!this.open || !this.flip || e.target.closest?.('input,textarea,select,[contenteditable]')) return;
        if (!this.full && !this.root.contains(document.activeElement)) return;
        if (e.key === 'ArrowRight') this.turn(1);
        else if (e.key === 'ArrowLeft') this.turn(-1);
        else if (e.key === 'Escape' && this.full) this.setFull(false);
    }
}

document.querySelectorAll('[data-flipbook]').forEach((el) => new Flipbook(el));
