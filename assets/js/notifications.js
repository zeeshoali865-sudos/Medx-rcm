document.addEventListener('DOMContentLoaded', () => {

    document.querySelectorAll(
        'form[action="action.php"]'
    ).forEach(form => {

        form.addEventListener('submit', event => {

            const action =
                form.querySelector('[name="action"]');

            if (!action) return;

            if (action.value === 'read_all') {

                const confirmed = confirm(
                    'Mark all accessible notifications as read?'
                );

                if (!confirmed) {
                    event.preventDefault();
                    return;
                }
            }

            const button =
                form.querySelector('button[type="submit"], button');

            if (button) {

                button.disabled = true;

                button.textContent =
                    action.value === 'refresh'
                        ? 'Refreshing alerts...'
                        : 'Processing...';
            }
        });
    });
});