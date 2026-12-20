(function () {
    "use strict";
    function init() {
        document.querySelectorAll("[data-ent-filter-root]").forEach(root => {
            const input = root.querySelector("[data-ent-filter]");
            if (!input) return;
            const groups = root.querySelectorAll("[data-ent-group]");
            const empty = root.querySelector("[data-ent-empty]");
            function filter() {
                const terms = input.value.toLocaleLowerCase().trim().split(/\s+/).filter(Boolean);
                let total = 0;
                groups.forEach(group => {
                    let matches = 0;
                    group.querySelectorAll("[data-ent-item]").forEach(item => {
                        const target = (item.dataset.entName || item.textContent).toLocaleLowerCase();
                        const match = terms.every(term => target.includes(term));
                        item.hidden = !match;
                        if (match) matches++;
                    });
                    group.hidden = matches === 0;
                    total += matches;
                });
                if (empty) empty.hidden = total !== 0;
            }
            input.addEventListener("input", filter);
            filter();
        });
        const dialog = document.getElementById("ent-module-dialog");
        const launcher = document.getElementById("ent-launcher");
        const search = document.getElementById("ent-dialog-search");
        const close = document.getElementById("ent-dialog-close");
        if (!dialog || !launcher || !search) return;
        if (typeof dialog.showModal !== "function") {
            launcher.addEventListener("click", () => {
                const link = document.querySelector('a[href$="modules/enterprise/catalog.php"]');
                if (link) window.location.assign(link.href);
            });
            return;
        }
        let previous;
        function open() {
            if (dialog.open) return;
            previous = document.activeElement;
            search.value = "";
            search.dispatchEvent(new Event("input"));
            dialog.showModal();
            search.focus();
        }
        launcher.addEventListener("click", open);
        if (close) close.addEventListener("click", () => dialog.close());
        dialog.addEventListener("close", () => { if (previous && previous.isConnected) previous.focus(); });
        dialog.addEventListener("click", event => {
            if (event.target !== dialog) return;
            const box = dialog.getBoundingClientRect();
            if (event.clientX < box.left || event.clientX > box.right || event.clientY < box.top || event.clientY > box.bottom) dialog.close();
        });
        document.addEventListener("keydown", event => {
            if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === "k" && !event.altKey && !event.shiftKey) {
                event.preventDefault();
                open();
            }
        });
        search.addEventListener("keydown", event => {
            if (event.key !== "ArrowDown") return;
            const item = [...dialog.querySelectorAll("[data-ent-item]")].find(el => !el.hidden && !el.closest("[data-ent-group]").hidden);
            if (item) { event.preventDefault();item.focus(); }
        });
    }
    if (document.readyState === "loading") document.addEventListener("DOMContentLoaded", init); else init();
})();
