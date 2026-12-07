/**
 * Tells the server when a conversation has ended, so the analysis and the
 * report are generated.
 *
 * Three separate paths are needed because each one covers a case the others
 * cannot:
 *
 *  1. An idle timer fires after the configured quiet period.
 *  2. An "End chat" button sends a normal authenticated request.
 *  3. The tab is closed or navigated away from, which is covered by a
 *     `sendBeacon` call during `pagehide`.
 *
 * `pagehide` is used rather than `unload` because mobile browsers do not fire
 * `unload` reliably. A beacon cannot carry a CSRF token, so the close endpoint
 * is protected by a signed URL instead, and the conversation id alone is not
 * enough to act on someone else's chat.
 */
export class ConversationReporter {
    constructor({
        idleSeconds = 60,
        endUrl = '',
        closeUrl = '',
        isBusy = () => false,
        onReporting = () => {},
        onReported = () => {},
        onFailed = () => {},
    }) {
        this.idleSeconds = idleSeconds;
        this.endUrl = endUrl;
        this.closeUrl = closeUrl;
        this.isBusy = isBusy;
        this.onReporting = onReporting;
        this.onReported = onReported;
        this.onFailed = onFailed;

        this.idleTimer = null;
        this.reported = false;
        this.hasExchangedMessages = this.hasStudentMessages();

        this.watchForPageHide();
        this.resetIdleTimer();
    }

    /**
     * Only a conversation the student actually used is worth reporting.
     */
    hasStudentMessages() {
        return document.querySelector('[data-student-message-count]')?.dataset.studentMessageCount !== '0';
    }

    /**
     * The student has just sent a message, so this chat is worth reporting
     * even though the page loaded with none.
     */
    markActive() {
        this.hasExchangedMessages = true;
        this.resetIdleTimer();
    }

    resetIdleTimer() {
        window.clearTimeout(this.idleTimer);

        if (this.reported || this.idleSeconds <= 0) return;

        this.idleTimer = window.setTimeout(() => {
            // Never end a chat mid-sentence or while a reply is on its way.
            if (this.isBusy()) {
                this.resetIdleTimer();
                return;
            }

            this.report('idle');
        }, this.idleSeconds * 1000);
    }

    /**
     * Ask the server to analyse and report this conversation. The server
     * answers once the analysis is done and emailed, with the result.
     */
    async report(source) {
        if (this.reported || !this.endUrl || !this.hasExchangedMessages) return;

        this.reported = true;
        window.clearTimeout(this.idleTimer);
        this.onReporting(source);

        const body = JSON.stringify({ source });

        try {
            const response = await fetch(this.endUrl, {
                method: 'POST',
                keepalive: true,
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': this.csrfToken(),
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body,
            });

            if (response.ok) {
                this.onReported(await response.json().catch(() => null), source);
            } else {
                this.reported = false;
                this.onFailed(source);
            }
        } catch (error) {
            this.reported = false;
            this.onFailed(source);
        }
    }

    /**
     * The last-ditch report for a tab that is going away.
     *
     * A beacon is used because it survives the page being torn down, unlike a
     * normal fetch.
     */
    reportOnPageHide() {
        if (this.reported || !this.closeUrl || !this.hasExchangedMessages) return;

        this.reported = true;
        window.clearTimeout(this.idleTimer);

        const sent = navigator.sendBeacon(this.closeUrl, new Blob([], { type: 'text/plain' }));

        if (!sent) {
            // Some browsers refuse a beacon on a slow connection. Fall back to a
            // keepalive fetch, which is the next best thing.
            fetch(this.closeUrl, {
                method: 'POST',
                keepalive: true,
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                body: '',
            }).catch(() => {});
        }
    }

    watchForPageHide() {
        window.addEventListener('pagehide', () => this.reportOnPageHide());

        // Only a real navigation away should end the chat. A bfcache restore
        // means the student is still there, so the timer picks up where it left.
        window.addEventListener('pageshow', (event) => {
            if (event.persisted) {
                this.reported = false;
                this.resetIdleTimer();
            }
        });
    }

    csrfToken() {
        return document.querySelector('meta[name="csrf-token"]')?.content ?? '';
    }
}