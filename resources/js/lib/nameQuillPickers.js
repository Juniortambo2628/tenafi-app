/** The text editor's drop-downs come without a name for screen readers: a ref that gives them one. */
export default function nameQuillPickers(quill) {
    const bar = quill?.getEditor?.().getModule('toolbar')?.container;
    bar?.querySelectorAll('.ql-header .ql-picker-label').forEach((label) => label.setAttribute('aria-label', 'Text style'));
}
