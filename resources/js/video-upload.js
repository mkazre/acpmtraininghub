/**
 * Admin: sends a video from this browser straight to Bunny Stream. Our server only signs the upload, so large
 * files use no space or bandwidth on the hosting. A broken connection continues where it stopped.
 */
import * as tus from 'tus-js-client';

let busy = 0;
window.addEventListener('beforeunload', (e) => { if (busy) e.preventDefault(); });

window.acpmVideoUpload = (path) => ({
    state: 'idle', percent: 0, name: '', error: '', upload: null,
    async pick(file) {
        if (!file) return;
        if (!/^video\//.test(file.type) && !/\.(mp4|mov|m4v|webm|mkv|avi|wmv|mpe?g)$/i.test(file.name)) {
            this.error = 'Please choose a video file.';
            this.state = 'failed';
            return;
        }
        this.name = file.name; this.error = ''; this.percent = 0; this.state = 'uploading'; busy++;
        const title = file.name.replace(/\.[^.]+$/, '').replace(/[-_]+/g, ' ').trim() || 'Video';
        try {
            const cfg = window.acpmVideos;
            const res = await fetch(cfg.start, {
                method: 'POST', credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content || cfg.token },
                body: JSON.stringify({ title }),
            });
            const data = await res.json().catch(() => ({}));
            if (!res.ok) throw new Error(data.message || 'The upload could not start. Refresh the page and try again.');
            await new Promise((resolve, reject) => {
                this.upload = new tus.Upload(file, {
                    endpoint: data.endpoint, headers: data.headers, chunkSize: 50 * 1024 * 1024,
                    retryDelays: [0, 2000, 5000, 15000, 30000, 60000], storeFingerprintForResuming: false,
                    metadata: { filetype: file.type || 'video/mp4', title },
                    onProgress: (sent, total) => { this.percent = total ? Math.floor((sent / total) * 100) : 0; },
                    onSuccess: resolve, onError: reject,
                });
                this.stop = () => { this.upload.abort(); reject(new Error('stopped')); };
                this.upload.start();
            });
            this.percent = 100;
            this.state = 'done';
            if (path) this.$wire.set(path, data.url);
            else this.$dispatch('video-uploaded');
        } catch (e) {
            this.state = e.message === 'stopped' ? 'idle' : 'failed';
            this.error = e.originalRequest ? 'The upload stopped. Check the internet connection and try again.' : e.message;
        } finally {
            busy--;
        }
    },
    stop() {},
});
