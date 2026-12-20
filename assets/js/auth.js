document.addEventListener("DOMContentLoaded", () => {

    const password =
        document.getElementById("password");

    const toggle =
        document.getElementById("togglePassword");

    const form =
        document.getElementById("loginForm");

    const button =
        document.getElementById("loginButton");

    if (password && toggle) {

        toggle.addEventListener("click", () => {

            const show =
                password.type === "password";

            password.type =
                show ? "text" : "password";

            toggle.textContent =
                show ? "Hide" : "Show";

            toggle.setAttribute(
                "aria-label",
                show ? "Hide password" : "Show password"
            );

        });

    }

    if (form && button) {

        form.addEventListener("submit", () => {

            button.disabled = true;

            button.textContent =
                "Authenticating...";

        });

        window.addEventListener("pageshow", () => {

            button.disabled = false;

            button.textContent =
                "Sign In to Workspace →";

        });

    }

});