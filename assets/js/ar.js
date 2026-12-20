document.addEventListener('DOMContentLoaded', () => {

    const search = document.getElementById('arSearch');

    const priorityFilter =
        document.getElementById('arPriorityFilter');

    function filterAccounts() {

        const query = search
            ? search.value.toLowerCase().trim()
            : '';

        const priority = priorityFilter
            ? priorityFilter.value
            : '';

        document.querySelectorAll(
            '#arTable tbody tr'
        ).forEach(row => {

            const matchesSearch = row.textContent
                .toLowerCase()
                .includes(query);

            const matchesPriority =
                !priority ||
                row.dataset.priority === priority;

            row.style.display =
                matchesSearch && matchesPriority
                    ? ''
                    : 'none';
        });
    }

    if (search) {

        search.addEventListener(
            'input',
            filterAccounts
        );
    }

    if (priorityFilter) {

        priorityFilter.addEventListener(
            'change',
            filterAccounts
        );
    }

    filterAccounts();
});