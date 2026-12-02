{{--
    A table gives up columns as its room shrinks: the stylesheet does that by width (.at-xl … .at-sm in a
    .table-scroll), for ordinary values. This measures what is there — a table still wider than its room, for a
    name longer than a column expected, drops the next set of columns (.drop-1 … .drop-4, the order of the widths),
    and one that cannot drop more scrolls in its card (.is-wide). A look starts from nothing dropped, so a table
    gets its columns back as soon as they fit. Tables that scroll on purpose (no .table-fit, no .table-stack) are
    left alone.
--}}
<script>
    (() => {
        const DROPS = ['drop-1', 'drop-2', 'drop-3', 'drop-4'];
        const seen = new WeakMap();
        const wide = (scroller, table) => table.offsetWidth > scroller.clientWidth + 1;
        const fit = () => {
            document.querySelectorAll('.table-scroll').forEach((scroller) => {
                const table = scroller.querySelector(':scope > table:is(.table-fit, .table-stack)');
                if (! table) return;
                // Nothing to do for the table looked at already: same room, same contents, and the classes still there
                // (Livewire puts the ones of the server back at every update).
                const was = seen.get(scroller);
                const now = scroller.clientWidth + ':' + table.rows.length + ':' + table.textContent.length;
                if (was && was.now === now && was.classes.every((c) => scroller.classList.contains(c)) && ! wide(scroller, table)) return;
                scroller.classList.remove(...DROPS, 'is-wide');
                let dropped = [];
                for (const drop of DROPS) {
                    if (! wide(scroller, table)) break;
                    scroller.classList.remove(...DROPS);
                    scroller.classList.add(drop);
                    dropped = [drop];
                }
                if (wide(scroller, table)) { scroller.classList.add('is-wide'); dropped.push('is-wide'); }
                seen.set(scroller, { now, classes: dropped });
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
        if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', watch); else watch();
    })();
</script>
