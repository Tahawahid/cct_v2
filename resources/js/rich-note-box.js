export default function richNoteBox(initialBody = '') {
    return {
        body: initialBody,

        format(command) {
            const el = this.$refs.editor;
            if (!el) {
                return;
            }
            el.focus();
            document.execCommand(command, false, null);
            this.body = el.innerHTML;
        },

        sync() {
            if (this.$refs.editor) {
                this.body = this.$refs.editor.innerHTML;
            }
        },

        pastePlain(event) {
            event.preventDefault();
            const text = (event.clipboardData || window.clipboardData).getData('text/plain');
            document.execCommand('insertText', false, text);
            this.sync();
        },
    };
}
