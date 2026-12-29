/* Enhance only WordPress's reset form. Never put the password in browser storage. */
(() => {
    'use strict';
    const form = document.getElementById('resetpassform');
    if (!form) return;
    const input = form.querySelector('#pass1');
    const confirm = form.querySelector('#pass2');
    const second = form.querySelector('.user-pass2-wrap');
    const weak = form.querySelector('#pw-weak');
    const meter = form.querySelector('#pass-strength-result');
    const submit = form.querySelector('#wp-submit');
    const generate = form.querySelector('.wp-generate-pw');
    const toggle = form.querySelector('.wp-hide-pw');
    const strength = window.wp?.passwordStrength;
    const labels = window.hfResetLabels;
    if (!input || !confirm || !second || !weak || !meter || !submit || !generate || !toggle ||
        !strength || !window.pwsL10n || !labels || !window.wp.ajax) return;

    const notice = document.createElement('p');
    notice.setAttribute('role', 'status');
    notice.hidden = true;
    meter.after(notice);
    const weakRow = weak.closest('.pw-weak');
    const emptyLabel = meter.textContent;
    let edit = 0;

    function reveal(show) {
        input.type = show ? 'text' : 'password';
        toggle.setAttribute('aria-label', show ? labels.hide : labels.show);
        const icon = toggle.querySelector('.dashicons');
        icon?.classList.toggle('dashicons-hidden', show);
        icon?.classList.toggle('dashicons-visibility', !show);
    }

    // A late library load may change the score, never the field or its selection.
    function score() {
        const empty = !input.value.trim();
        const rating = empty ? -1 : strength.meter(input.value, strength.userInputDisallowedList(), input.value);
        const grade = ['short', 'short', 'bad', 'good', 'strong'][rating] || 'unknown';
        const needsConsent = !empty && rating < 3;
        meter.classList.remove('empty', 'short', 'bad', 'good', 'strong');
        meter.classList.add(empty ? 'empty' : grade === 'unknown' ? 'bad' : grade);
        meter.textContent = empty ? emptyLabel : window.pwsL10n[grade];
        weakRow.style.display = needsConsent ? 'block' : 'none';
        if (!needsConsent) weak.checked = false;
        submit.disabled = empty || (needsConsent && !weak.checked);
    }

    function changed() {
        edit++;
        weak.checked = false;
        notice.hidden = true;
        score();
    }

    function suggest(value) {
        input.value = value;
        reveal(true);
        changed();
    }

    input.addEventListener('input', changed);
    input.addEventListener('change', score);
    weak.addEventListener('change', score);
    toggle.addEventListener('click', () => reveal(input.type === 'password'));
    input.addEventListener('keydown', event => {
        if (!event.getModifierState || event.key.length !== 1) return;
        notice.textContent = labels.caps;
        notice.hidden = !event.getModifierState('CapsLock');
    });
    input.addEventListener('blur', () => { notice.hidden = true; });

    generate.addEventListener('click', async () => {
        const request = ++edit;
        generate.disabled = true;
        try {
            const value = await window.wp.ajax.post('generate-password');
            if (request !== edit) return;
            if (typeof value !== 'string' || !value) throw new Error();
            suggest(value);
            input.focus();
            input.select();
        } catch {
            if (request === edit) {
                notice.textContent = labels.failed;
                notice.hidden = false;
            }
        } finally {
            generate.disabled = false;
        }
    });

    form.addEventListener('submit', event => {
        edit++;
        score();
        if (submit.disabled) {
            event.preventDefault();
            (input.value.trim() ? weak : input).focus();
            return;
        }
        reveal(false);
        confirm.value = input.value;
    });

    // Native confirmation stays available without JavaScript. Respect autofill
    // even if it happened before the footer scripts ran.
    second.hidden = true;
    meter.style.display = 'block';
    if (!input.value && !confirm.value && input.dataset.pw) {
        suggest(input.dataset.pw);
    } else {
        reveal(false);
        score();
    }
    if (typeof window.zxcvbn !== 'function') {
        const ready = () => {
            if (typeof window.zxcvbn !== 'function') return;
            document.removeEventListener('load', ready, true);
            score();
        };
        document.addEventListener('load', ready, true);
    }
})();
