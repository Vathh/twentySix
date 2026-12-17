/** Wspólny pad numeryczny + modal checkout dla scoringu web. */

export function padMixin() {
    return {
        input: '',
        error: '',
        busy: false,
        checkoutOpen: false,
        checkoutDartsOpen: false,
        pendingCheckoutScore: null,

        appendDigit(d) {
            if (this.busy) {
                return;
            }
            const next = `${this.input}${d}`;
            if (Number(next) > 180) {
                return;
            }
            this.input = next;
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
    };
}
