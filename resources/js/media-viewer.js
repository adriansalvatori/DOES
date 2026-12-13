/**
 * Full-screen file viewer for attachments (<x-media.viewer>). A tile dispatches `media-preview` with the file id; the
 * viewer reads the current file list from its data-items attribute, so files added since the page loaded are included.
 * Arrow keys step through the files, Escape closes. It sits on the modal stack, so Escape never also closes the panel.
 */
function registerMediaViewer() {
    window.Alpine.data('mediaViewer', () => ({
        items: [],
        index: -1,
        state: 'idle', // loading | ready | failed

        get current() {
            return this.items[this.index] ?? null;
        },

        show(id) {
            this.items = JSON.parse(this.$el.dataset.items || '[]');
            const index = this.items.findIndex((item) => item.id === id);
            if (index === -1) {
                return;
            }
            this.go(index);
            this.$nextTick(() => window.KudosModalStack?.register('media-viewer', this.$refs.overlay, () => this.close()));
        },

        go(index) {
            const count = this.items.length;
            this.index = ((index % count) + count) % count;
            this.state = ['image', 'pdf', 'video'].includes(this.current.kind) || this.current.thumb ? 'loading' : 'ready';
        },

        next() {
            if (this.items.length > 1) {
                this.go(this.index + 1);
            }
        },

        previous() {
            if (this.items.length > 1) {
                this.go(this.index - 1);
            }
        },

        close() {
            if (this.index === -1) {
                return;
            }
            this.index = -1;
            this.state = 'idle';
            window.KudosModalStack?.unregister('media-viewer');
        },

        onKey(event) {
            if (this.index === -1 || (window.KudosModalStack && ! window.KudosModalStack.isTop('media-viewer'))) {
                return;
            }
            if (event.key === 'Escape') {
                event.preventDefault();
                this.close();
            } else if (event.key === 'ArrowRight') {
                event.preventDefault();
                this.next();
            } else if (event.key === 'ArrowLeft') {
                event.preventDefault();
                this.previous();
            }
        },
    }));
}

if (window.Alpine) {
    registerMediaViewer();
} else {
    document.addEventListener('alpine:init', registerMediaViewer);
}
