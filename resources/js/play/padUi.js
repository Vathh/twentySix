/** Wspólny pad scoringu web — ten sam układ i skróty co sędziowanie turniejowe. */

const CHECKOUT_BOGEYS = [159, 162, 163, 165, 166, 168, 169];

export function padMixin() {
    return {
        input: '',
        error: '',
        busy: false,
        checkoutOpen: false,
        checkoutDartsOpen: false,
        pendingCheckoutScore: null,

        padLocked() {
            if (this.busy) {
                return true;
            }
            if (this.finished || this.isFinished) {
                return true;
            }
            if (typeof this.canInput === 'boolean' && !this.canInput) {
                return true;
            }
            return false;
        },

        showsX01Pad() {
            return true;
        },

        padRemaining() {
            return 501;
        },

        inputValue() {
            if (this.input === '') {
                return null;
            }
            const value = Number(this.input);
            return Number.isFinite(value) ? value : null;
        },

        checkoutAllowed(remaining) {
            const score = Number(remaining);
            return Number.isInteger(score) && score >= 2 && score <= 170 && !CHECKOUT_BOGEYS.includes(score);
        },

        canCheck() {
            if (this.padLocked() || !this.showsX01Pad()) {
                return false;
            }
            if (this.checkoutOpen || this.checkoutDartsOpen) {
                return false;
            }
            return this.checkoutAllowed(this.padRemaining());
        },

        submitCheck() {
            if (!this.canCheck()) {
                return;
            }
            this.input = String(this.padRemaining());
            this.submitVisit();
        },

        canRemaining() {
            if (this.padLocked() || !this.showsX01Pad()) {
                return false;
            }
            if (this.checkoutOpen || this.checkoutDartsOpen) {
                return false;
            }
            const typed = this.inputValue();
            if (typed == null || typed < 0) {
                return false;
            }
            const visitScore = Number(this.padRemaining()) - typed;
            return visitScore >= 0 && visitScore <= 180;
        },

        submitRemaining() {
            if (!this.canRemaining()) {
                return;
            }
            const visitScore = Number(this.padRemaining()) - this.inputValue();
            this.input = String(visitScore);
            this.submitVisit();
        },

        appendDigit(d) {
            this.pressDigit(d);
        },

        pressDigit(d) {
            if (this.padLocked() || this.checkoutOpen || this.checkoutDartsOpen) {
                return;
            }
            if (this.input.length >= 3) {
                return;
            }
            this.input = `${this.input}${d}`;
            this.error = '';
        },

        clearInput() {
            this.input = '';
            this.error = '';
        },

        backspace() {
            this.input = this.input.slice(0, -1);
            this.error = '';
        },

        submitVisit() {
            if (typeof this.submit === 'function') {
                this.submit();
            }
        },

        handleScorePadKey(event) {
            if (this.padLocked()) {
                return;
            }

            if (this.checkoutOpen) {
                if (event.key === 'Enter') {
                    event.preventDefault();
                    this.confirmCheckout();
                }
                if (event.key === 'Escape') {
                    event.preventDefault();
                    this.cancelCheckout();
                }
                return;
            }

            if (this.checkoutDartsOpen) {
                if (event.key === '1' || event.key === '2' || event.key === '3') {
                    event.preventDefault();
                    this.finishCheckout(Number(event.key));
                }
                if (event.key === 'Escape') {
                    event.preventDefault();
                    this.cancelCheckout();
                }
                return;
            }

            if (event.key >= '0' && event.key <= '9') {
                this.pressDigit(event.key);
            }
            if (event.key === 'Backspace') {
                event.preventDefault();
                this.backspace();
            }
            if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'z' && !event.shiftKey && !event.altKey) {
                event.preventDefault();
                if (!event.repeat) {
                    this.undo();
                }
            }
            if (event.key === 'Enter') {
                event.preventDefault();
                if (!event.repeat) {
                    this.submitVisit();
                }
            }
            if (event.key === 'Escape') {
                this.clearInput();
            }
        },
    };
}
