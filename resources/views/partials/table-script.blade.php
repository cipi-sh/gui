{{--
    A table shows the columns it has room for. The stylesheet has a first answer by width (.at-xl … .at-sm in a
    .table-scroll), right for a wide table of ordinary values; this measures what is there and decides: a table
    with room for everything keeps everything, one wider than its room — more columns, or a name longer than a
    column expected — drops its next set (.drop-1 … .drop-4, the order of the widths) until it fits, and one that
    cannot drop more scrolls in its card (.is-wide). A look starts from nothing dropped, so a table gets its
    columns back as soon as they fit. Under the narrowest width the stylesheet alone decides (every set gone, a
    .table-stack in blocks). Tables that scroll on purpose (no .table-fit, no .table-stack) are left alone.
--}}
<script>
    (() => {
        const DROPS = ['drop-1', 'drop-2', 'drop-3', 'drop-4'];
        const NARROWEST = 33.99; // rem: the last width of the stylesheet (@container tbl)
        const seen = new WeakMap();
        const wide = (scroller, table) => table.offsetWidth > scroller.clientWidth + 1;
        const fit = () => {
            const rem = parseFloat(getComputedStyle(document.documentElement).fontSize) || 16;
            document.querySelectorAll('.table-scroll').forEach((scroller) => {
                const table = scroller.querySelector(':scope > table:is(.table-fit, .table-stack)');
                if (! table) return;
                // Nothing to do for the table looked at already: same room, same contents, and the classes still there
                // (Livewire puts the ones of the server back at every update).
                const was = seen.get(scroller);
                const now = scroller.clientWidth + ':' + table.rows.length + ':' + table.textContent.length;
                if (was && was.now === now && was.classes.every((c) => scroller.classList.contains(c)) && ! wide(scroller, table)) return;
                scroller.classList.remove('measured', ...DROPS, 'is-wide');
                const classes = [];
                if (scroller.clientWidth > 0 && scroller.getBoundingClientRect().width > NARROWEST * rem) {
                    scroller.classList.add('measured'); classes.push('measured');
                    for (const drop of DROPS) {
                        if (! wide(scroller, table)) break;
                        scroller.classList.remove(...DROPS);
                        scroller.classList.add(drop);
                        classes[1] = drop;
                    }
                }
                if (wide(scroller, table)) { scroller.classList.add('is-wide'); classes.push('is-wide'); }
                seen.set(scroller, { now, classes });
            });
            // What this just changed is not news.
            observer.takeRecords();
        };
        let queued = false;
        const fitSoon = () => { if (queued) return; queued = true; requestAnimationFrame(() => { queued = false; fit(); }); };
        const observer = new MutationObserver(fitSoon);
        const watch = () => {
            fit();
            observer.observe(document.body, { childList: true, subtree: true, characterData: true, attributes: true, attributeFilter: ['class'] });
        };
        window.addEventListener('resize', fitSoon);
        // The tables of the page are above this script: measured before the first paint, then watched.
        fit();
        if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', watch); else watch();
    })();
</script>
