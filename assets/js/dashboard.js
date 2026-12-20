/* ==========================================
   MEDX SOFT - GLOBAL DASHBOARD CONTROLS
   Updated Clock & Dropdown Fix
========================================== */

(function () {

    "use strict";

    function initializeDashboard() {

        // ==================================
        // SIDEBAR CONTROLS
        // ==================================

        const layout =
            document.getElementById("medxLayout");

        const sidebarToggle =
            document.getElementById("medxSidebarToggle");

        const sidebarOverlay =
            document.getElementById("medxSidebarOverlay");

        const mobileScreen =
            window.matchMedia("(max-width: 1000px)");

        function updateSidebarState() {

            if (!layout || !sidebarToggle) return;

            const isOpen = mobileScreen.matches
                ? layout.classList.contains("mobile-sidebar-open")
                : !layout.classList.contains("sidebar-collapsed");

            sidebarToggle.setAttribute(
                "aria-expanded",
                String(isOpen)
            );
        }

        if (sidebarToggle && layout) {

            sidebarToggle.onclick = function (event) {

                event.stopPropagation();

                if (mobileScreen.matches) {

                    layout.classList.toggle(
                        "mobile-sidebar-open"
                    );

                } else {

                    layout.classList.toggle(
                        "sidebar-collapsed"
                    );
                }

                updateSidebarState();
            };
        }

        if (sidebarOverlay && layout) {

            sidebarOverlay.onclick = function () {

                layout.classList.remove(
                    "mobile-sidebar-open"
                );

                updateSidebarState();
            };
        }

        updateSidebarState();

        // ==================================
        // NOTIFICATION & PROFILE DROPDOWNS
        // ==================================

        const bellButton =
            document.getElementById("medxNotificationToggle");

        const bellMenu =
            document.getElementById("medxNotificationMenu");

        const profileButton =
            document.getElementById("medxProfileToggle");

        const profileMenu =
            document.getElementById("medxProfileMenu");

        function closeMenu(button, menu) {

            if (!button || !menu) return;

            menu.hidden = true;

            menu.style.display = "none";

            button.setAttribute(
                "aria-expanded",
                "false"
            );
        }

        function openMenu(button, menu) {

            if (!button || !menu) return;

            menu.hidden = false;

            menu.style.display = "block";

            button.setAttribute(
                "aria-expanded",
                "true"
            );
        }

        closeMenu(bellButton, bellMenu);

        closeMenu(profileButton, profileMenu);

        if (bellButton && bellMenu) {

            bellButton.onclick = function (event) {

                event.preventDefault();

                event.stopPropagation();

                const wasOpen = !bellMenu.hidden;

                closeMenu(profileButton, profileMenu);

                if (wasOpen) {

                    closeMenu(bellButton, bellMenu);

                } else {

                    openMenu(bellButton, bellMenu);
                }
            };

            bellMenu.addEventListener(
                "click",
                function (event) {

                    event.stopPropagation();
                }
            );
        }

        if (profileButton && profileMenu) {

            profileButton.onclick = function (event) {

                event.preventDefault();

                event.stopPropagation();

                const wasOpen = !profileMenu.hidden;

                closeMenu(bellButton, bellMenu);

                if (wasOpen) {

                    closeMenu(profileButton, profileMenu);

                } else {

                    openMenu(profileButton, profileMenu);
                }
            };

            profileMenu.addEventListener(
                "click",
                function (event) {

                    event.stopPropagation();
                }
            );
        }

        document.addEventListener(
            "click",
            function () {

                closeMenu(bellButton, bellMenu);

                closeMenu(profileButton, profileMenu);
            }
        );

        document.addEventListener(
            "keydown",
            function (event) {

                if (event.key === "Escape") {

                    closeMenu(bellButton, bellMenu);

                    closeMenu(profileButton, profileMenu);

                    if (layout) {

                        layout.classList.remove(
                            "mobile-sidebar-open"
                        );

                        updateSidebarState();
                    }
                }
            }
        );

        // ==================================
        // LIVE UNITED STATES CLOCK
        // ==================================

        const clock =
            document.getElementById("medxClock");

        const clockZone =
            document.getElementById("medxClockZone");

        if (clock) {

            let timezone =
                clock.dataset.timezone ||
                "America/New_York";

            try {

                new Intl.DateTimeFormat(
                    "en-US",
                    { timeZone: timezone }
                );

            } catch (error) {

                timezone = "America/New_York";
            }

            function updateUSClock() {

                const now = new Date();

                clock.textContent =
                    now.toLocaleTimeString("en-US", {

                        timeZone: timezone,

                        hour: "2-digit",

                        minute: "2-digit",

                        second: "2-digit",

                        hour12: true
                    });

                if (clockZone) {

                    const formatter =
                        new Intl.DateTimeFormat("en-US", {

                            timeZone: timezone,

                            timeZoneName: "short"
                        });

                    const zone =
                        formatter.formatToParts(now)
                            .find(function (part) {

                                return part.type ===
                                    "timeZoneName";
                            });

                    clockZone.textContent = zone

                        ? zone.value + " | USA"

                        : timezone;
                }
            }

            updateUSClock();

            setInterval(updateUSClock, 1000);
        }

        // ==================================
        // GLOBAL TOAST
        // ==================================

        window.showToast = function (message, type) {

            const previous =
                document.getElementById("medxGlobalToast");

            if (previous) previous.remove();

            const toast =
                document.createElement("div");

            toast.id = "medxGlobalToast";

            toast.textContent = String(message);

            toast.setAttribute("role", "status");

            Object.assign(toast.style, {

                position: "fixed",

                bottom: "25px",

                right: "25px",

                maxWidth: "calc(100vw - 50px)",

                padding: "16px 22px",

                background: "#131f30",

                color: "#f1f5f9",

                border: type === "error"
                    ? "1px solid #f87171"
                    : "1px solid #2dd4bf",

                borderRadius: "10px",

                boxShadow: "0 10px 35px rgba(0,0,0,.35)",

                fontSize: "13px",

                zIndex: "9999"
            });

            document.body.appendChild(toast);

            setTimeout(function () {

                toast.remove();

            }, 3500);
        };

        // ==================================
        // CONFIRMATION BUTTONS
        // ==================================

        document.querySelectorAll(
            "[data-confirm]"
        ).forEach(function (element) {

            element.addEventListener(
                "click",
                function (event) {

                    if (!window.confirm(
                        element.dataset.confirm ||
                        "Are you sure?"
                    )) {

                        event.preventDefault();
                    }
                }
            );
        });

        // ==================================
        // LUCIDE ICONS - SAFE INITIALIZATION
        // ==================================

        try {

            if (
                window.lucide &&
                typeof window.lucide.createIcons === "function"
            ) {

                window.lucide.createIcons();
            }

        } catch (error) {

            console.warn(
                "MEDX icon initialization:",
                error
            );
        }

        console.log(
            "MEDX SOFT Dashboard JS loaded successfully."
        );
    }

    if (document.readyState === "loading") {

        document.addEventListener(
            "DOMContentLoaded",
            initializeDashboard
        );

    } else {

        initializeDashboard();
    }

})();