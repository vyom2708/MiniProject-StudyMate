import Alpine from 'alpinejs';
import focus from '@alpinejs/focus';

/*
| StudyMate UI behaviour (Alpine.js). Markup lives in Blade components;
| this file only holds shared state and the few interactive widgets.
*/

Alpine.plugin(focus);

const storage = {
    get(key) {
        try {
            return window.localStorage.getItem(key);
        } catch {
            return null;
        }
    },
    set(key, value) {
        try {
            window.localStorage.setItem(key, value);
        } catch {
            // Private mode / storage disabled: the choice just isn't remembered.
        }
    },
};

/* Theme: light / dark, remembered. The initial class is set in <head>. */
Alpine.store('theme', {
    dark: document.documentElement.classList.contains('dark'),
    toggle() {
        this.dark = !this.dark;
        document.documentElement.classList.toggle('dark', this.dark);
        storage.set('sm-theme', this.dark ? 'dark' : 'light');
    },
});

/* Desktop sidebar collapse, remembered. The initial class is set in <head>. */
Alpine.store('sidebar', {
    collapsed: document.documentElement.classList.contains('sidebar-collapsed'),
    toggle() {
        this.collapsed = !this.collapsed;
        document.documentElement.classList.toggle('sidebar-collapsed', this.collapsed);
        storage.set('sm-sidebar', this.collapsed ? 'collapsed' : 'expanded');
    },
});

/* Toasts: Alpine.store('toasts').push('success', 'Saved.') or window.toast('Saved.'). */
Alpine.store('toasts', {
    items: [],
    push(type, message, timeout = 5000) {
        const id = `${Date.now()}-${Math.random()}`;
        this.items.push({ id, type, message });
        if (timeout) {
            setTimeout(() => this.dismiss(id), timeout);
        }
    },
    dismiss(id) {
        this.items = this.items.filter((toast) => toast.id !== id);
    },
});
window.toast = (message, type = 'success') => Alpine.store('toasts').push(type, message);

const cookie = (name) =>
    decodeURIComponent(
        document.cookie
            .split('; ')
            .find((row) => row.startsWith(`${name}=`))
            ?.slice(name.length + 1) ?? '',
    );

/* UUID v4. crypto.randomUUID() needs https or localhost; phones on the LAN use plain http. */
const newUuid = () => {
    const bytes = window.crypto.getRandomValues(new Uint8Array(16));
    bytes[6] = (bytes[6] & 0x0f) | 0x40;
    bytes[8] = (bytes[8] & 0x3f) | 0x80;
    const hex = [...bytes].map((byte) => byte.toString(16).padStart(2, '0')).join('');
    return [hex.slice(0, 8), hex.slice(8, 12), hex.slice(12, 16), hex.slice(16, 20), hex.slice(20)].join('-');
};

const csrfToken = () => document.querySelector('meta[name="csrf-token"]')?.content ?? '';

/*
| Upload page: drag & drop, client-side checks for instant feedback (the
| server re-validates everything), real upload progress via XHR, inline
| validation errors. Without JS the forms still post normally.
*/
Alpine.data('materialUpload', (config) => ({
    tab: config.tab ?? 'file',
    file: null,
    dragging: false,
    uploading: false,
    progress: 0,
    errors: config.errors ?? {},
    title: config.title ?? '',
    titleTouched: Boolean(config.title),

    get fileSize() {
        if (!this.file) return '';
        const kb = this.file.size / 1024;
        return kb < 1024 ? `${Math.max(1, Math.round(kb))} KB` : `${(kb / 1024).toFixed(1)} MB`;
    },

    get processing() {
        return this.uploading && this.progress >= 100;
    },

    error(field) {
        return this.errors[field]?.[0] ?? '';
    },

    pick(event) {
        this.setFile(event.target.files[0] ?? null);
    },

    drop(event) {
        this.dragging = false;
        const file = event.dataTransfer?.files?.[0];
        if (!file) return;
        const transfer = new DataTransfer();
        transfer.items.add(file);
        this.$refs.file.files = transfer.files;
        this.setFile(file);
    },

    setFile(file) {
        this.errors = {};
        if (!file) {
            this.file = null;
            return;
        }
        const extension = file.name.split('.').pop().toLowerCase();
        if (!config.types.includes(extension)) {
            this.errors = { file: [config.messages.type] };
            this.clearFile();
            return;
        }
        if (file.size > config.maxBytes) {
            this.errors = { file: [config.messages.size] };
            this.clearFile();
            return;
        }
        this.file = file;
        if (!this.titleTouched) {
            this.title = file.name.replace(/\.[^.]+$/, '').replace(/[_-]+/g, ' ').trim();
        }
    },

    clearFile() {
        this.file = null;
        if (this.$refs.file) this.$refs.file.value = '';
    },

    submit(event) {
        const form = event.target;
        const xhr = new XMLHttpRequest();

        this.errors = {};
        this.uploading = true;
        this.progress = 0;

        xhr.open('POST', form.action);
        xhr.setRequestHeader('Accept', 'application/json');
        xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
        xhr.setRequestHeader('X-CSRF-TOKEN', csrfToken());

        xhr.upload.addEventListener('progress', (e) => {
            if (e.lengthComputable) this.progress = Math.round((e.loaded / e.total) * 100);
        });

        xhr.addEventListener('load', () => {
            let body = {};
            try {
                body = JSON.parse(xhr.responseText);
            } catch {
                // Non-JSON (e.g. an HTML error page).
            }

            if (xhr.status >= 200 && xhr.status < 300 && body.redirect) {
                window.location.assign(body.redirect);
                return;
            }

            this.uploading = false;
            this.progress = 0;
            this.errors =
                {
                    422: body.errors,
                    413: { file: [config.messages.size] },
                    419: { material: ['Your session expired. Refresh the page and try again.'] },
                    429: { material: ['Too many uploads in a short time. Wait a minute and try again.'] },
                }[xhr.status] ?? { material: ['The upload failed. Please try again.'] };
        });

        xhr.addEventListener('error', () => {
            this.uploading = false;
            this.errors = { material: ['Network error. Check your connection and try again.'] };
        });

        xhr.send(new FormData(form));
    },
}));

/*
| Reloads the page once any of the given materials leaves uploaded /
| processing. Backs off gradually and gives up after ~10 minutes.
*/
Alpine.data('statusPoller', (ids, url) => ({
    timer: null,
    init() {
        if (!ids.length) return;
        let attempt = 0;
        const query = ids.map((id) => `ids[]=${encodeURIComponent(id)}`).join('&');

        const tick = async () => {
            attempt += 1;
            try {
                const response = await fetch(`${url}?${query}`, { headers: { Accept: 'application/json' } });
                if (response.ok) {
                    const { statuses } = await response.json();
                    const finished = ids.some((id) => statuses[id] && !['uploaded', 'processing'].includes(statuses[id]));
                    if (finished) {
                        window.location.reload();
                        return;
                    }
                }
            } catch {
                // Offline for a moment: try again later.
            }
            if (attempt < 80) {
                this.timer = setTimeout(tick, Math.min(2500 + attempt * 500, 10000));
            }
        };

        this.timer = setTimeout(tick, 2500);
    },
    destroy() {
        clearTimeout(this.timer);
    },
}));

/*
| Polls the AI status of one material while a generation is pending /
| generating, and reloads the page once a status changes.
*/
Alpine.data('aiStatusPoller', (url, initial) => ({
    timer: null,
    init() {
        let attempt = 0;
        const tick = async () => {
            attempt += 1;
            try {
                const response = await fetch(url, { headers: { Accept: 'application/json' } });
                if (response.ok) {
                    const { statuses } = await response.json();
                    const changed = Object.keys(initial).some((type) => statuses[type] !== initial[type]);
                    if (changed) {
                        window.location.reload();
                        return;
                    }
                }
            } catch {
                // Offline for a moment: try again later.
            }
            if (attempt < 120) {
                this.timer = setTimeout(tick, Math.min(3000 + attempt * 500, 10000));
            }
        };
        this.timer = setTimeout(tick, 3000);
    },
    destroy() {
        clearTimeout(this.timer);
    },
}));

/*
| Flashcard study mode: click / Space flips, arrow keys move, shuffle,
| progress "7 / 20". Cards: [{ id, front, back, topic }].
*/
Alpine.data('flashcardDeck', (cards) => ({
    original: cards,
    cards: [...cards],
    index: 0,
    flipped: false,
    shuffled: false,
    announcement: '',
    get current() {
        return this.cards[this.index] ?? { id: null, front: '', back: '', topic: null };
    },
    flip() {
        this.flipped = !this.flipped;
        this.announcement = this.flipped ? `Answer: ${this.current.back}` : `Question: ${this.current.front}`;
    },
    go(index) {
        if (index < 0 || index >= this.cards.length) return;
        this.index = index;
        this.flipped = false;
        this.announcement = `Card ${index + 1} of ${this.cards.length}. Question: ${this.current.front}`;
    },
    next() {
        this.go(this.index + 1);
    },
    prev() {
        this.go(this.index - 1);
    },
    toggleShuffle() {
        this.shuffled = !this.shuffled;
        if (this.shuffled) {
            const deck = [...this.original];
            for (let i = deck.length - 1; i > 0; i -= 1) {
                const j = Math.floor(Math.random() * (i + 1));
                [deck[i], deck[j]] = [deck[j], deck[i]];
            }
            this.cards = deck;
        } else {
            this.cards = [...this.original];
        }
        this.go(0);
    },
    onKey(event) {
        const target = event.target;
        // Leave typing, open dialogs and modifier shortcuts alone.
        if (event.altKey || event.ctrlKey || event.metaKey) return;
        if (target.closest('input, textarea, select, [contenteditable], [role="dialog"]')) return;

        if (event.key === 'ArrowRight') {
            event.preventDefault();
            this.next();
        } else if (event.key === 'ArrowLeft') {
            event.preventDefault();
            this.prev();
        } else if (event.key === ' ' || event.key === 'Spacebar') {
            // Space on a focused button/link already "clicks" it.
            if (target.closest('button, a, summary')) return;
            event.preventDefault();
            this.flip();
        }
    },
}));

/*
| Taking a quiz: instructions -> one question at a time -> review -> submit.
| Questions come without the correct answers; the server scores the attempt.
| config: { questions: [{ id, text, options, topic }], submitUrl, timeLimit }
*/
Alpine.data('quizPlayer', (config) => ({
    questions: config.questions,
    stage: 'intro', // intro | question | review
    index: 0,
    answers: {}, // question id -> option index
    reviewed: false,
    submitting: false,
    done: false,
    error: '',
    remaining: config.timeLimit,
    expired: false,
    uuid: null,
    startedAt: null,
    timer: null,
    onLeave: null,

    init() {
        this.onLeave = (event) => {
            if (this.stage === 'intro' || this.done || this.answeredCount === 0) return;
            event.preventDefault();
            event.returnValue = '';
        };
        window.addEventListener('beforeunload', this.onLeave);
    },
    destroy() {
        window.removeEventListener('beforeunload', this.onLeave);
        clearInterval(this.timer);
    },

    get total() {
        return this.questions.length;
    },
    get current() {
        return this.questions[this.index] ?? { id: null, text: '', options: [], topic: null };
    },
    get isLast() {
        return this.index === this.total - 1;
    },
    get answeredCount() {
        return Object.keys(this.answers).length;
    },
    get unansweredCount() {
        return this.total - this.answeredCount;
    },
    get clock() {
        const seconds = Math.max(0, this.remaining ?? 0);
        return `${Math.floor(seconds / 60)}:${String(seconds % 60).padStart(2, '0')}`;
    },

    isAnswered(question) {
        return this.answers[question.id] !== undefined;
    },

    start() {
        this.uuid = newUuid();
        this.startedAt = new Date();
        this.stage = 'question';
        // On phones a leftover toast would cover the Next button.
        Alpine.store('toasts').items = [];
        if (config.timeLimit) {
            this.timer = setInterval(() => this.tick(), 1000);
        }
        this.focusHeading();
    },
    elapsed() {
        return Math.max(0, Math.round((Date.now() - this.startedAt.getTime()) / 1000));
    },
    tick() {
        this.remaining = config.timeLimit - this.elapsed();
        if (this.remaining > 0) return;
        clearInterval(this.timer);
        this.remaining = 0;
        this.expired = true;
        this.$dispatch('close-modal', 'submit-quiz');
        this.stage = 'review';
        this.submit();
    },

    select(option) {
        if (this.expired || this.submitting || option >= this.current.options.length) return;
        this.answers[this.current.id] = option;
    },
    clear() {
        if (!this.expired) delete this.answers[this.current.id];
    },
    go(index) {
        if (this.expired || index < 0 || index >= this.total) return;
        this.index = index;
        this.stage = 'question';
        this.focusHeading();
    },
    next() {
        if (this.isLast) {
            this.review();
        } else {
            this.go(this.index + 1);
        }
    },
    prev() {
        this.go(this.index - 1);
    },
    review() {
        this.reviewed = true;
        this.stage = 'review';
        this.focusHeading();
    },
    /* Moves focus to the new screen's heading, so screen readers read it. */
    focusHeading() {
        this.$nextTick(() => {
            this.$root.querySelector(`[data-heading="${this.stage}"]`)?.focus();
        });
    },

    onKey(event) {
        if (this.stage !== 'question' || event.altKey || event.ctrlKey || event.metaKey) return;
        const target = event.target;
        if (target.closest('input:not([type="radio"]), textarea, select, [contenteditable], [role="dialog"]')) return;

        if (['1', '2', '3', '4'].includes(event.key)) {
            event.preventDefault();
            this.select(Number(event.key) - 1);
        } else if (event.key === 'ArrowRight') {
            event.preventDefault();
            if (!this.isLast) this.go(this.index + 1);
        } else if (event.key === 'ArrowLeft') {
            event.preventDefault();
            this.prev();
        } else if (event.key === 'Enter' && !event.repeat) {
            // Enter on a focused button or link activates that control.
            if (target.closest('button, a, summary')) return;
            event.preventDefault();
            if (this.isAnswered(this.current)) this.next();
        }
    },

    /* Safe to call again after an error: the same uuid never saves twice. */
    async submit() {
        if (this.submitting || this.done) return;
        this.submitting = true;
        this.error = '';

        try {
            const response = await fetch(config.submitUrl, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    // From the cookie, so it stays valid after logging in again in another tab.
                    'X-XSRF-TOKEN': cookie('XSRF-TOKEN'),
                },
                body: JSON.stringify({
                    client_uuid: this.uuid,
                    started_at: this.startedAt.toISOString(),
                    time_spent_seconds: this.elapsed(),
                    answers: this.questions.map((question) => ({
                        question_id: question.id,
                        selected_index: this.answers[question.id] ?? null,
                    })),
                }),
            });
            const body = await response.json().catch(() => ({}));

            if (response.ok && body.redirect) {
                this.done = true;
                clearInterval(this.timer);
                // Replace, so Back does not return to a finished quiz.
                window.location.replace(body.redirect);
                return;
            }

            this.error =
                {
                    401: 'Your session expired. Log in again in another tab, then submit here. Your answers are still on this page.',
                    404: 'This quiz no longer exists.',
                    419: 'Your session expired. Log in again in another tab, then submit here. Your answers are still on this page.',
                    429: 'Too many attempts in a short time. Wait a minute and submit again.',
                    409: body.message,
                    422: body.message,
                }[response.status] ?? 'The quiz could not be submitted. Please try again.';
        } catch {
            this.error = 'Network error. Check your connection and submit again. Your answers are still on this page.';
        }
        this.submitting = false;
    },
}));

window.Alpine = Alpine;
Alpine.start();
