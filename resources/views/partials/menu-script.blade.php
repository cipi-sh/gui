{{--
    A menu that opens under its button — a row's actions, a filter, the account, the server switcher — stays on
    the screen. It is looked at once it is shown: one that would end below the screen opens upward when there is
    room above its button, and is given the height the screen has left when there is not; one that would cross a
    side is moved in. The tables are containers (their width decides their columns), so what spills out of one
    does not make the page longer: without this, the menu of a last row could not be reached.
--}}
<script>
    (() => {
        const MENUS = '.dropdown-menu, .filter-menu-panel, .server-switch-menu';
        const reset = (menu) => { menu.classList.remove('drop-up'); menu.style.removeProperty('--menu-shift'); menu.style.removeProperty('max-height'); menu.style.removeProperty('overflow-y'); delete menu.dataset.placed; };
        const place = () => {
            const vw = document.documentElement.clientWidth;
            const vh = window.innerHeight;
            document.querySelectorAll(MENUS).forEach((menu) => {
                if (menu.offsetParent === null) { if (menu.dataset.placed) reset(menu); return; }
                if (menu.dataset.placed) return;
                reset(menu);
                menu.dataset.placed = '1';
                let box = menu.getBoundingClientRect();
                const anchor = (menu.parentElement ?? menu).getBoundingClientRect();
                if (box.bottom > vh - 8) {
                    if (anchor.top - box.height - 14 >= 0) {
                        menu.classList.add('drop-up');
                    } else {
                        // Neither way: the larger side, and a list that scrolls in it.
                        const below = vh - box.top - 8, above = anchor.top - 14;
                        if (above > below) menu.classList.add('drop-up');
                        menu.style.maxHeight = Math.max(120, Math.max(above, below)) + 'px';
                        menu.style.overflowY = 'auto';
                    }
                    box = menu.getBoundingClientRect();
                }
                if (box.right > vw - 8) menu.style.setProperty('--menu-shift', Math.round(vw - 8 - box.right) + 'px');
                else if (box.left < 8) menu.style.setProperty('--menu-shift', Math.round(8 - box.left) + 'px');
            });
        };
        // Alpine shows a menu a frame after the click that opens it (x-transition): two frames, then look.
        const soon = () => requestAnimationFrame(() => requestAnimationFrame(place));
        document.addEventListener('click', soon, true);
        document.addEventListener('keyup', (e) => { if (e.key === 'Enter' || e.key === ' ' || e.key === 'Escape') soon(); }, true);
        window.addEventListener('resize', () => { document.querySelectorAll(MENUS).forEach((m) => { if (m.dataset.placed) reset(m); }); soon(); });
    })();
</script>
