{{--
    Stops "page expired". While a page is open this keeps the visitor's session alive, and after the
    computer slept or the tab was restored it fetches a new security token before anything is sent.
    Used on the website, in the admin panel and in the visual builder.
--}}
<script data-navigate-once>
(() => {
    if (window.acpmSession) return;
    const url = @js(route('session.refresh', absolute: false));
    const signInUrl = @js(request()->is('admin*') ? null : route('login'));
    const EVERY = 10 * 60 * 1000;  // keep the session alive while the page is open
    const STALE = 4 * 60 * 1000;   // older than this: check again before sending a form
    let user = @js(auth()->id()), last = Date.now(), running = null;

    const meta = () => document.querySelector('meta[name="csrf-token"]');
    const token = () => meta()?.content;

    const apply = (fresh) => {
        let tag = meta();
        if (!tag) { tag = document.createElement('meta'); tag.name = 'csrf-token'; document.head.append(tag); }
        tag.content = fresh;
        document.querySelectorAll('input[name="_token"]').forEach((i) => { i.value = fresh; });
        document.querySelectorAll('[data-csrf]').forEach((i) => i.setAttribute('data-csrf', fresh));
        if (window.livewireScriptConfig?.csrf) window.livewireScriptConfig.csrf = fresh;
        if (window.acpmMaterialPages) window.acpmMaterialPages.token = fresh;
        dispatchEvent(new CustomEvent('acpm:token', { detail: fresh }));
    };

    const bar = (text, label, action) => {
        document.getElementById('acpm-session-bar')?.remove();
        const box = document.createElement('div');
        box.id = 'acpm-session-bar';
        box.setAttribute('role', 'alert');
        box.style.cssText = 'position:fixed;left:0;right:0;bottom:0;z-index:99999;display:flex;flex-wrap:wrap;gap:14px;align-items:center;justify-content:center;padding:14px 20px;background:#012D6B;color:#fff;font:15px/1.45 "Open Sans",system-ui,sans-serif';
        const span = document.createElement('span');
        span.textContent = text;
        const button = document.createElement('button');
        button.type = 'button';
        button.textContent = label;
        button.style.cssText = 'background:#fff;color:#012D6B;border:0;border-radius:0;padding:8px 16px;font-weight:600;cursor:pointer';
        button.onclick = () => { box.remove(); action?.(); };
        box.append(span, button);
        document.body.append(box);
    };

    /** Resolves to true when the page has a working token again. */
    const refresh = () => running ??= (async () => {
        const stop = new AbortController();
        const timer = setTimeout(() => stop.abort(), 8000);
        try {
            const res = await fetch(url, { credentials: 'same-origin', cache: 'no-store', signal: stop.signal, headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
            if (!res.ok) return false;
            const data = await res.json();
            if (!data.token) return false;
            apply(data.token);
            last = Date.now();
            if (user && !data.user) bar(data.message || 'You have been signed out because this page was not used for a long time.', 'Sign in', () => { signInUrl ? location.href = signInUrl + '?redirect=' + encodeURIComponent(location.href) : location.reload(); });
            user = data.user;
            return true;
        } catch { return false; } finally { clearTimeout(timer); running = null; }
    })();

    const fresh = async (age = STALE) => Date.now() - last > age ? refresh() : true;
    window.acpmSession = { refresh, fresh, token };

    setInterval(() => fresh(EVERY - 5000), 60 * 1000);
    document.addEventListener('visibilitychange', () => { if (!document.hidden) fresh(); });
    addEventListener('focus', () => fresh());
    addEventListener('online', () => fresh());
    // Back button: the browser may show an old copy of the page, from before signing in or out
    addEventListener('pageshow', async (e) => {
        if (!e.persisted) return;
        const before = user;
        if (await refresh() && before !== user) location.reload();
    });

    // A form on a page that has been open for a while waits for a new token before it is sent
    document.addEventListener('submit', async (e) => {
        const form = e.target, button = e.submitter;
        if (form._acpmFresh) { form._acpmFresh = false; return; }
        if ((form.getAttribute('method') || '').toLowerCase() !== 'post' || !form.querySelector('input[name="_token"]') || Date.now() - last <= STALE) return;
        e.preventDefault();
        e.stopImmediatePropagation();
        await refresh();
        form._acpmFresh = true;
        button && button.form === form ? form.requestSubmit(button) : form.requestSubmit();
        form._acpmFresh = false;
    }, true);

    // Buttons that work without reloading the page (admin panel, discussions, quizzes)
    const hook = () => window.Livewire?.hook('request', ({ succeed, fail }) => {
        succeed(() => { if (user) document.getElementById('acpm-session-bar')?.remove(); });
        fail(async ({ status, preventDefault }) => {
        if (status !== 419) return;
        preventDefault();
        const before = token();
        const ok = await refresh();
        if (ok && !user && document.getElementById('acpm-session-bar')) return;
        if (ok && before !== token()) bar('This page was open for a long time, so that last click was not saved. It is ready again: please try once more.', 'OK');
        else bar('This page has been updated since you opened it. Please reload it to continue.', 'Reload', () => location.reload());
        });
    });
    window.Livewire ? hook() : document.addEventListener('livewire:init', hook);
})();
</script>
