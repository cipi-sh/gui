<script>
(function () {
    var key = 'cipi-gui-theme';

    function stored() {
        try { return localStorage.getItem(key); } catch (e) { return null; }
    }

    function resolveTheme() {
        var value = stored();
        if (value === 'light' || value === 'dark') {
            return value;
        }
        return window.matchMedia('(prefers-color-scheme: light)').matches ? 'light' : 'dark';
    }

    function apply(theme) {
        document.documentElement.setAttribute('data-theme', theme);
        try { localStorage.setItem(key, theme); } catch (e) {}
    }

    apply(resolveTheme());

    document.addEventListener('click', function (e) {
        var btn = e.target.closest('[data-theme-toggle]');
        if (!btn) return;
        apply(document.documentElement.getAttribute('data-theme') === 'light' ? 'dark' : 'light');
    });

    document.addEventListener('livewire:navigated', function () { apply(resolveTheme()); });

    // Clipboard helper shared by the copy buttons, terminals and secret rows.
    window.cipiCopy = function (text) {
        var done = function () {
            window.dispatchEvent(new CustomEvent('notify', { detail: { type: 'success', message: 'Copied to clipboard' } }));
        };
        if (navigator.clipboard && window.isSecureContext) {
            return navigator.clipboard.writeText(text).then(done);
        }
        var ta = document.createElement('textarea');
        ta.value = text;
        ta.setAttribute('readonly', '');
        ta.style.position = 'fixed';
        ta.style.opacity = '0';
        document.body.appendChild(ta);
        ta.select();
        try { document.execCommand('copy'); } catch (e) {}
        document.body.removeChild(ta);
        done();
        return Promise.resolve();
    };

    // The text of the terminal a button is in: its data-copy, as the server last drew it. Read at
    // the click, so it is never the text of an earlier render (partials/terminal.blade.php).
    window.cipiTerminalText = function (el) {
        var terminal = el && el.closest ? el.closest('[data-terminal]') : null;
        return terminal ? (terminal.getAttribute('data-copy') || '') : '';
    };

    // A text as a Markdown code block. The fence is longer than any run of backticks in the text,
    // so an output that has ``` in it does not close the block early.
    window.cipiCodeBlock = function (text) {
        text = String(text == null ? '' : text);
        var fence = '```';
        while (text.indexOf(fence) !== -1) fence += '`';
        return fence + 'text\n' + text + (text !== '' ? '\n' : '') + fence;
    };

    // A duration as the panel writes it (DeployLog::format) and Cipi on the server:
    // 45s, 9m 14s, 1h 5m, with a space that does not break. For the clocks that count here.
    window.cipiDuration = function (s) {
        s = Math.max(0, Math.round(Number(s) || 0));
        var nb = '\u00A0';
        if (s < 60) return s + 's';
        if (s < 3600) return Math.floor(s / 60) + 'm' + (s % 60 ? nb + (s % 60) + 's' : '');
        var m = Math.floor((s % 3600) / 60);
        return Math.floor(s / 3600) + 'h' + (m ? nb + m + 'm' : '');
    };
})();
</script>
