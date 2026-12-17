/**
 * Video progression for lessons/topics: resume where left off, report position every 15s,
 * and report "ended" so the server can unlock completion (video_completion_required).
 * Supports YouTube (IFrame API), Vimeo (Player.js), Bunny Stream (player.js postMessage) and HTML5 <video>.
 */
const loadScript = (src) => new Promise((resolve) => {
    if (document.querySelector(`script[src="${src}"]`)) return resolve();
    const s = document.createElement('script');
    s.src = src; s.async = true; s.onload = resolve; document.head.appendChild(s);
});

window.videoTracker = (cfg) => ({
    position: cfg.start || 0,
    duration: 0,
    lastSent: 0,
    init() {
        const el = this.$refs.player;
        if (!el) return;
        if (cfg.provider === 'file') return this.html5(el);
        if (cfg.provider === 'youtube') return this.youtube(el);
        if (cfg.provider === 'vimeo') return this.vimeo(el);
        if (cfg.provider === 'bunny') return this.bunny(el);
    },
    send(ended = false) {
        if (!cfg.tracking) return;
        const now = Date.now();
        if (!ended && now - this.lastSent < 15000) return;
        this.lastSent = now;
        fetch(cfg.url, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content },
            body: JSON.stringify({ type: cfg.type, id: cfg.id, position: Math.floor(this.position), duration: Math.floor(this.duration) || null, ended }),
        }).then(r => r.json()).then(d => {
            if (ended && d.video_completed) window.dispatchEvent(new CustomEvent('video-completed'));
        }).catch(() => {});
    },
    tick(pos, dur) { this.position = pos; if (dur) this.duration = dur; this.send(false); },
    html5(v) {
        v.addEventListener('loadedmetadata', () => { this.duration = v.duration; if (cfg.start && cfg.start < v.duration - 5) v.currentTime = cfg.start; });
        v.addEventListener('timeupdate', () => this.tick(v.currentTime, v.duration));
        v.addEventListener('ended', () => { this.position = v.duration; this.send(true); });
        v.addEventListener('pause', () => { this.lastSent = 0; this.send(false); });
    },
    async youtube(iframe) {
        await loadScript('https://www.youtube.com/iframe_api');
        const ready = () => new Promise(r => (window.YT && window.YT.Player) ? r() : (window.onYouTubeIframeAPIReady = r));
        await ready();
        const p = new YT.Player(iframe, {
            events: {
                onReady: () => { this.duration = p.getDuration(); if (cfg.start > 5) p.seekTo(cfg.start, true); setInterval(() => { if (p.getPlayerState && p.getPlayerState() === 1) this.tick(p.getCurrentTime(), p.getDuration()); }, 5000); },
                onStateChange: (e) => { if (e.data === 0) { this.position = p.getDuration(); this.send(true); } if (e.data === 2) { this.lastSent = 0; this.tick(p.getCurrentTime(), p.getDuration()); } },
            },
        });
    },
    async vimeo(iframe) {
        await loadScript('https://player.vimeo.com/api/player.js');
        const p = new Vimeo.Player(iframe);
        p.getDuration().then(d => { this.duration = d; if (cfg.start > 5 && cfg.start < d - 5) p.setCurrentTime(cfg.start); });
        p.on('timeupdate', (d) => this.tick(d.seconds, d.duration));
        p.on('ended', () => { this.position = this.duration; this.send(true); });
        p.on('pause', (d) => { this.lastSent = 0; this.tick(d.seconds, d.duration); });
    },
    async bunny(iframe) {
        await loadScript('https://assets.mediadelivery.net/playerjs/playerjs-latest.min.js');
        const p = new playerjs.Player(iframe);
        p.on('ready', () => {
            p.getDuration(d => { this.duration = d; if (cfg.start > 5) p.setCurrentTime(cfg.start); });
            p.on('timeupdate', (d) => this.tick(d.seconds, d.duration));
            p.on('ended', () => { this.position = this.duration; this.send(true); });
        });
    },
});
