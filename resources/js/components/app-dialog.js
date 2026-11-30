const defaults = {
    title: '',
    message: '',
    confirmLabel: 'Confirm',
    cancelLabel: 'Cancel',
    variant: 'primary',
    choices: [],
    choiceValue: '',
};

export function registerAppDialog(Alpine) {
    Alpine.store('dialog', {
        open: false,
        mode: 'confirm',
        title: '',
        message: '',
        confirmLabel: 'Confirm',
        cancelLabel: 'Cancel',
        variant: 'primary',
        choices: [],
        choiceValue: '',
        _resolve: null,

        confirm(options = {}) {
            return this._open('confirm', {
                confirmLabel: 'Confirm',
                cancelLabel: 'Cancel',
                ...options,
            });
        },

        alert(options = {}) {
            return this._open('alert', {
                confirmLabel: 'Got it',
                ...options,
            });
        },

        /**
         * Radio-choice confirm. Resolves to the selected value string, or false if cancelled.
         * choices: [{ value, label, hint? }]
         */
        choose(options = {}) {
            const choices = Array.isArray(options.choices) ? options.choices : [];
            const initial = options.choiceValue
                || choices.find((c) => c?.selected)?.value
                || choices[0]?.value
                || '';

            return this._open('choose', {
                confirmLabel: 'Continue',
                cancelLabel: 'Cancel',
                ...options,
                choices,
                choiceValue: initial,
            });
        },

        async confirmSubmit(form, options = {}) {
            if (!form) {
                return false;
            }

            if (Array.isArray(options.choices) && options.choices.length > 0) {
                const selected = await this.choose(options);
                if (! selected) {
                    return false;
                }
                if (options.choiceInputName) {
                    let input = form.querySelector(`input[name="${options.choiceInputName}"]`);
                    if (! input) {
                        input = document.createElement('input');
                        input.type = 'hidden';
                        input.name = options.choiceInputName;
                        form.appendChild(input);
                    }
                    input.value = selected;
                }
                form.submit();

                return selected;
            }

            const ok = await this.confirm(options);

            if (ok) {
                form.submit();
            }

            return ok;
        },

        _open(mode, options) {
            return new Promise((resolve) => {
                const merged = { ...defaults, ...options };

                this.mode = mode;
                this.title = merged.title || (mode === 'confirm' || mode === 'choose' ? 'Please confirm' : 'Notice');
                this.message = merged.message || '';
                this.confirmLabel = merged.confirmLabel;
                this.cancelLabel = merged.cancelLabel;
                this.variant = merged.variant;
                this.choices = Array.isArray(merged.choices) ? merged.choices : [];
                this.choiceValue = merged.choiceValue || '';
                this._resolve = resolve;
                this.open = true;
                document.body.style.overflow = 'hidden';
            });
        },

        accept() {
            if (this.mode === 'choose') {
                this._resolve?.(this.choiceValue || false);
            } else {
                this._resolve?.(true);
            }
            this._close();
        },

        dismiss() {
            this._resolve?.(false);
            this._close();
        },

        _close() {
            this.open = false;
            this.choices = [];
            this.choiceValue = '';
            this._resolve = null;
            document.body.style.overflow = '';
        },
    });

    window.appConfirm = (options) => Alpine.store('dialog').confirm(options);
    window.appAlert = (options) => Alpine.store('dialog').alert(options);
    window.appChoose = (options) => Alpine.store('dialog').choose(options);
}
